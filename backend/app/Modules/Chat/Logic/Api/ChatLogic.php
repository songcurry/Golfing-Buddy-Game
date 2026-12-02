<?php

namespace App\Modules\Chat\Logic\Api;

use App\Enums\ConversationType;
use App\Exceptions\ApiException;
use App\Model\UserModel;
use App\Modules\Chat\Model\ConversationModel;
use App\Modules\Chat\Model\MemberModel;
use App\Modules\Chat\Model\MessageModel;
use Illuminate\Support\Facades\DB;

class ChatLogic
{
    private const MAX_MEMBERS = 50;

    public static function players(array $data)
    {
        $keyword = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $data['q']).'%';

        return UserModel::where('is_on', 1)->where('id', '!=', request()->user()->id)->where(function ($query) use ($data, $keyword) {
            $query->where('name', 'like', $keyword);
            if (ctype_digit($data['q'])) {
                $query->orWhere('id', $data['q']);
            }
        })->orderBy('name')->orderBy('id')->paginate(15, ['id', 'name', 'position']);
    }

    public static function list()
    {
        return self::query()->orderByDesc('last_activity_at')->orderByDesc('chat_conversations.id')->paginate(15)->through(fn ($conversation) => self::present($conversation));
    }

    public static function detail(int $id): array
    {
        return self::present(self::query()->find($id) ?? throw new ApiException('会话不存在或你已不在会话中', 404));
    }

    public static function summary(): array
    {
        $userId = request()->user()->id;
        $count = MessageModel::where('is_on', 1)->where('sender_id', '!=', $userId)->whereHas('conversation', fn ($query) => $query->whereHas('members', fn ($members) => $members->where('user_id', $userId)->whereColumn('chat_members.last_read_message_id', '<', 'chat_messages.id')->whereColumn('chat_members.joined_after_message_id', '<', 'chat_messages.id')))->count();

        return ['unread_count' => $count];
    }

    public static function direct(int $userId): array
    {
        $self = request()->user()->id;
        if ($userId === $self) {
            throw new ApiException('请选择其他球友发起私聊');
        }

        return DB::transaction(function () use ($self, $userId) {
            // Sorting the two user locks makes both directions converge on one conversation.
            $ids = [$self, $userId];
            sort($ids);
            if (UserModel::where('is_on', 1)->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get(['id'])->count() !== 2) {
                throw new ApiException('球友不存在', 404);
            }
            $key = implode(':', $ids);
            $conversation = ConversationModel::where('is_on', 1)->where('type', ConversationType::DIRECT)->where('direct_key', $key)->orderBy('id')->lockForUpdate()->first();
            if (! $conversation) {
                $conversation = new ConversationModel;
                set_save_data($conversation, ['type' => ConversationType::DIRECT, 'direct_key' => $key, 'name' => '', 'owner_id' => 0, 'last_message_id' => 0, 'last_activity_at' => get_msectime()]);
                $conversation->save();
                foreach ($ids as $id) {
                    self::addMember($conversation, $id);
                }
            }

            return self::detail($conversation->id);
        }, 3);
    }

    public static function store(array $data): array
    {
        $self = request()->user()->id;
        $ids = array_map('intval', $data['user_ids']);
        if (! $ids || count($ids) + 1 > self::MAX_MEMBERS) {
            throw new ApiException('群聊需要选择1至49位球友');
        }
        if (in_array($self, $ids, true)) {
            throw new ApiException('群成员中不需要重复选择自己');
        }

        return DB::transaction(function () use ($self, $ids, $data) {
            self::assertPlayers($ids);
            $conversation = new ConversationModel;
            set_save_data($conversation, ['type' => ConversationType::GROUP, 'direct_key' => '', 'name' => $data['name'], 'owner_id' => $self, 'last_message_id' => 0, 'last_activity_at' => get_msectime()]);
            $conversation->save();
            foreach ([$self, ...$ids] as $id) {
                self::addMember($conversation, $id);
            }

            return self::detail($conversation->id);
        }, 3);
    }

    public static function messages(array $data, int $id): array
    {
        [$conversation,$member] = self::access($id);
        $query = $conversation->messages()->where('id', '>', $member->joined_after_message_id)->with('sender:id,name,position');
        $incremental = array_key_exists('after_id', $data);
        $cursor = $incremental ? max($member->joined_after_message_id, min((int) $data['after_id'], $conversation->last_message_id)) : $member->joined_after_message_id;
        if ($incremental) {
            $query->where('id', '>', $cursor)->orderBy('id');
        } else {
            if (isset($data['before_id'])) {
                $query->where('id', '<', $data['before_id']);
            }
            $query->orderByDesc('id');
        }
        $limit = $incremental ? 100 : 30;
        $rows = $query->limit($limit + 1)->get();
        $more = $rows->count() > $limit;
        $rows = $rows->take($limit);
        if (! $incremental) {
            $rows = $rows->reverse();
        }

        return ['messages' => $rows->map(fn ($message) => self::message($message))->values()->all(), 'has_more' => $incremental && $more, 'has_older' => ! $incremental && $more, 'before_id' => $rows->first()?->id ?? 0, 'last_id' => $rows->last()?->id ?? $cursor];
    }

    public static function send(array $data, int $id): array
    {
        return DB::transaction(function () use ($data, $id) {
            [$conversation] = self::access($id, true);
            $sender = request()->user()->id;
            $existing = $conversation->messages()->where('sender_id', $sender)->where('client_id', $data['client_id'])->first();
            if ($existing) {
                if ($existing->body !== $data['body']) {
                    throw new ApiException('消息重试标识已使用，请重新发送', 409);
                }

                return self::message($existing->load('sender:id,name,position'));
            }
            $message = new MessageModel;
            set_save_data($message, ['conversation_id' => $id, 'sender_id' => $sender, 'client_id' => $data['client_id'], 'body' => $data['body']]);
            $message->save();
            set_save_data($conversation, ['last_message_id' => $message->id, 'last_activity_at' => get_msectime()]);
            $conversation->save();

            return self::message($message->load('sender:id,name,position'));
        }, 3);
    }

    public static function read(int $id, int $messageId): array
    {
        return DB::transaction(function () use ($id, $messageId) {
            [$conversation,$member] = self::access($id, true);
            if ($messageId > 0 && ! $conversation->messages()->where('id', '>', $member->joined_after_message_id)->whereKey($messageId)->exists()) {
                throw new ApiException('消息不存在', 404);
            }
            if ($messageId > $member->last_read_message_id) {
                $member->last_read_message_id = $messageId;
                $member->save();
            }

            return ['last_read_message_id' => $member->last_read_message_id];
        }, 3);
    }

    public static function invite(int $id, array $userIds): array
    {
        return DB::transaction(function () use ($id, $userIds) {
            [$conversation] = self::access($id, true);
            self::assertOwner($conversation);
            $ids = array_map('intval', $userIds);
            self::assertPlayers($ids);
            $existing = $conversation->members()->pluck('user_id')->all();
            $added = array_values(array_diff($ids, $existing));
            if (count($existing) + count($added) > self::MAX_MEMBERS) {
                throw new ApiException('群聊最多容纳50位球友');
            }
            foreach ($added as $userId) {
                self::addMember($conversation, $userId);
            }
            if ($added) {
                $conversation->last_activity_at = get_msectime();
                $conversation->save();
            }

            return self::detail($id);
        }, 3);
    }

    public static function remove(int $id, int $userId): void
    {
        DB::transaction(function () use ($id, $userId) {
            [$conversation] = self::access($id, true);
            self::assertOwner($conversation);
            if ($conversation->owner_id === $userId) {
                throw new ApiException('请先转让群主，或解散群聊');
            }
            $member = $conversation->members()->where('user_id', $userId)->lockForUpdate()->first();
            if ($member) {
                $member->is_on = 0;
                $member->save();
            }
        }, 3);
    }

    public static function leave(int $id): void
    {
        DB::transaction(function () use ($id) {
            [$conversation,$member] = self::access($id, true);
            self::assertGroup($conversation);
            if ($conversation->owner_id === request()->user()->id) {
                throw new ApiException('请先转让群主，或解散群聊');
            }
            $member->is_on = 0;
            $member->save();
        }, 3);
    }

    public static function transfer(int $id, int $userId): array
    {
        return DB::transaction(function () use ($id, $userId) {
            [$conversation] = self::access($id, true);
            self::assertOwner($conversation);
            if (! $conversation->members()->where('user_id', $userId)->whereHas('user')->exists()) {
                throw new ApiException('新群主必须是当前群成员');
            }
            $conversation->owner_id = $userId;
            $conversation->save();

            return self::detail($id);
        }, 3);
    }

    public static function edit(int $id, string $name): array
    {
        return DB::transaction(function () use ($id, $name) {
            [$conversation] = self::access($id, true);
            self::assertOwner($conversation);
            $conversation->name = $name;
            $conversation->save();

            return self::detail($id);
        }, 3);
    }

    public static function destroy(int $id): void
    {
        DB::transaction(function () use ($id) {
            [$conversation] = self::access($id, true);
            self::assertOwner($conversation);
            $conversation->is_on = 0;
            $conversation->save();
        }, 3);
    }

    private static function access(int $id, bool $lock = false): array
    {
        // All message, membership and read writers lock the conversation before its members.
        $conversation = ConversationModel::where('is_on', 1)->when($lock, fn ($query) => $query->lockForUpdate())->find($id) ?? throw new ApiException('会话不存在或你已不在会话中', 404);
        $member = $conversation->members()->where('user_id', request()->user()->id)->when($lock, fn ($query) => $query->lockForUpdate())->first();
        if (! $member) {
            throw new ApiException('会话不存在或你已不在会话中', 404);
        }

        return [$conversation, $member];
    }

    private static function addMember(ConversationModel $conversation, int $userId): void
    {
        $member = MemberModel::where('conversation_id', $conversation->id)->where('user_id', $userId)->first() ?? new MemberModel;
        set_save_data($member, ['conversation_id' => $conversation->id, 'user_id' => $userId, 'joined_after_message_id' => $conversation->last_message_id, 'last_read_message_id' => $conversation->last_message_id, 'joined_at' => get_msectime(), 'is_on' => 1]);
        $member->save();
    }

    private static function assertPlayers(array $ids): void
    {
        if (count($ids) !== count(array_unique($ids)) || UserModel::where('is_on', 1)->whereIn('id', $ids)->count() !== count($ids)) {
            throw new ApiException('部分球友不存在或已不可用');
        }
    }

    private static function assertGroup(ConversationModel $conversation): void
    {
        if ($conversation->type !== ConversationType::GROUP) {
            throw new ApiException('该操作仅适用于群聊');
        }
    }

    private static function assertOwner(ConversationModel $conversation): void
    {
        self::assertGroup($conversation);
        if ($conversation->owner_id !== request()->user()->id) {
            throw new ApiException('只有群主可以管理群聊', 403);
        }
    }

    private static function query()
    {
        $userId = request()->user()->id;

        return ConversationModel::select('chat_conversations.*', 'viewer.last_read_message_id as my_last_read_message_id', 'viewer.joined_after_message_id as my_joined_after_message_id')->join('chat_members as viewer', 'viewer.conversation_id', '=', 'chat_conversations.id')->where('chat_conversations.is_on', 1)->where('viewer.is_on', 1)->where('viewer.user_id', $userId)->with(['members.user:id,name,position', 'lastMessage.sender:id,name,position'])->withCount(['messages as unread_count' => fn ($query) => $query->where('sender_id', '!=', $userId)->whereColumn('chat_messages.id', '>', 'viewer.last_read_message_id')->whereColumn('chat_messages.id', '>', 'viewer.joined_after_message_id')]);
    }

    private static function present(ConversationModel $conversation): array
    {
        $userId = request()->user()->id;
        $members = $conversation->members->filter(fn ($member) => $member->user)->map(fn ($member) => ['user' => $member->user->toArray(), 'is_owner' => $member->user_id === $conversation->owner_id])->values();
        $other = $members->first(fn ($member) => $member['user']['id'] !== $userId);
        $last = $conversation->lastMessage;

        return ['id' => $conversation->id, 'type' => $conversation->type, 'name' => $conversation->type === ConversationType::DIRECT ? ($other['user']['name'] ?? '已注销球友') : $conversation->name, 'owner_id' => $conversation->owner_id, 'is_owner' => $conversation->type === ConversationType::GROUP && $conversation->owner_id === $userId, 'members' => $members->all(), 'member_count' => $members->count(), 'last_message' => $last && $last->id > (int) $conversation->my_joined_after_message_id ? self::message($last) : null, 'last_activity_at' => $conversation->last_activity_at, 'last_read_message_id' => (int) $conversation->my_last_read_message_id, 'unread_count' => (int) $conversation->unread_count];
    }

    private static function message(MessageModel $message): array
    {
        return [...$message->toArray(), 'is_mine' => $message->sender_id === request()->user()->id];
    }
}
