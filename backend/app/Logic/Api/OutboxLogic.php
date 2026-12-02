<?php

namespace App\Logic\Api;

use App\Enums\GameStatus;
use App\Enums\NotificationType;
use App\Enums\OutboxStatus;
use App\Enums\SignupStatus;
use App\Jobs\DeliverInboxNotificationJob;
use App\Model\GameModel;
use App\Model\InboxNotificationModel;
use App\Model\OutboxEventModel;
use App\Model\SignupModel;
use App\Model\UserModel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class OutboxLogic
{
    /** Caller holds the game lock: event insertion shares the business transaction. */
    public static function record(GameModel $game, int $userId, string $type, string $key, string $title, string $body, array $context = []): void
    {
        if (OutboxEventModel::where('is_on', 1)->where('dedupe_key', $key)->exists()) {
            return;
        }
        $event = new OutboxEventModel;
        set_save_data($event, ['user_id' => $userId, 'game_id' => $game->id, 'type' => $type, 'dedupe_key' => $key, 'payload_json' => array_merge(['title' => $title, 'body' => $body], $context), 'status' => OutboxStatus::PENDING, 'attempts' => 0, 'available_at' => get_msectime(), 'queued_at' => 0, 'processed_at' => 0, 'last_error' => '']);
        $event->save();
    }

    public static function pump(int $limit = 100, ?int $gameId = null): int
    {
        $now = get_msectime();
        $ids = DB::transaction(function () use ($limit, $now, $gameId) {
            $events = OutboxEventModel::where('is_on', 1)->when($gameId !== null, fn ($query) => $query->where('game_id', $gameId))->where('status', OutboxStatus::PENDING)->where('available_at', '<=', $now)->where('queued_at', '<=', max(0, $now - config('ballmate.outbox_lease_ms')))->orderBy('id')->limit($limit)->lockForUpdate()->get();
            foreach ($events as $event) {
                $event->queued_at = $now;
                $event->save();
            }

            return $events->pluck('id')->all();
        }, 3);
        foreach ($ids as $id) {
            try {
                DeliverInboxNotificationJob::dispatch($id);
            } catch (\Throwable $error) {
                self::recordFailure($id, $error);
            }
        }

        return count($ids);
    }

    public static function deliver(int $id): bool
    {
        try {
            return DB::transaction(function () use ($id) {
                $event = OutboxEventModel::where('is_on', 1)->lockForUpdate()->find($id);
                if (! $event || in_array($event->status, [OutboxStatus::DELIVERED, OutboxStatus::SUPPRESSED], true)) {
                    return true;
                }
                if ($event->status === OutboxStatus::FAILED || $event->available_at > get_msectime()) {
                    return false;
                }
                $event->attempts++;
                if (self::isObsolete($event)) {
                    $event->status = OutboxStatus::SUPPRESSED;
                } else {
                    $notice = InboxNotificationModel::where('is_on', 1)->where('outbox_id', $event->id)->first();
                    if (! $notice) {
                        $notice = new InboxNotificationModel;
                        set_save_data($notice, ['outbox_id' => $event->id, 'user_id' => $event->user_id, 'game_id' => $event->game_id, 'type' => $event->type, 'title' => $event->payload_json['title'], 'body' => $event->payload_json['body'], 'read_at' => 0]);
                        $notice->save();
                    }
                    $event->status = OutboxStatus::DELIVERED;
                }
                $event->processed_at = get_msectime();
                $event->last_error = '';
                $event->save();

                return true;
            }, 3);
        } catch (\Throwable $error) {
            self::recordFailure($id, $error);

            return false;
        }
    }

    public static function recordFailure(int $id, \Throwable $error): void
    {
        DB::transaction(function () use ($id, $error) {
            $event = OutboxEventModel::where('is_on', 1)->lockForUpdate()->find($id);
            if (! $event || $event->status !== OutboxStatus::PENDING) {
                return;
            }
            $event->attempts++;
            $event->last_error = mb_substr($error->getMessage(), 0, 500);
            $event->queued_at = 0;
            $event->available_at = get_msectime() + min(300000, 5000 * (2 ** min(6, $event->attempts - 1)));
            if ($event->attempts >= config('ballmate.outbox_max_attempts')) {
                $event->status = OutboxStatus::FAILED;
            }
            $event->save();
        }, 3);
        Log::warning('Outbox delivery failed', ['event_id' => $id, 'exception' => $error->getMessage()]);
    }

    private static function isObsolete(OutboxEventModel $event): bool
    {
        if (! UserModel::where('is_on', 1)->whereKey($event->user_id)->exists()) {
            return true;
        }
        $game = GameModel::where('is_on', 1)->find($event->game_id);
        if (! $game) {
            return true;
        }
        if ($event->type === NotificationType::CANCELLED) {
            return $game->status !== GameStatus::CANCELLED;
        }
        if ($event->type === NotificationType::FINISHED) {
            return $game->status !== GameStatus::FINISHED;
        }
        if ($game->status !== GameStatus::OPEN) {
            return true;
        }
        $signup = SignupModel::where('is_on', 1)->where('game_id', $game->id)->where('user_id', $event->user_id)->first();
        $expected = $event->type === NotificationType::WAITLISTED ? SignupStatus::WAITLISTED : SignupStatus::CONFIRMED;
        $statuses = $event->type === NotificationType::UPDATED ? [SignupStatus::CONFIRMED, SignupStatus::WAITLISTED] : [$expected];
        if (! $signup || ! in_array($signup->status, $statuses, true)) {
            return true;
        }
        if (isset($event->payload_json['signup_queued_at']) && $signup->queued_at !== $event->payload_json['signup_queued_at']) {
            return true;
        }
        if ($event->type === NotificationType::UPDATED && $game->updated_at !== $event->payload_json['game_updated_at']) {
            return true;
        }
        if ($event->type === NotificationType::REMINDER) {
            // Existing reminders also encode the scheduled start in their dedupe key.
            $scheduledStart = $event->payload_json['game_starts_at'] ?? (int) last(explode(':', $event->dedupe_key));
            $now = get_msectime();
            if ($game->starts_at !== $scheduledStart || $game->starts_at <= $now || $game->starts_at > $now + config('ballmate.reminder_window_ms')) {
                return true;
            }
        }

        return false;
    }

    public static function reminders(): int
    {
        $now = get_msectime();
        $count = 0;
        GameModel::where('is_on', 1)->where('status', GameStatus::OPEN)->whereBetween('starts_at', [$now + 1, $now + config('ballmate.reminder_window_ms')])->orderBy('id')->chunkById(100, function ($games) use (&$count) {
            foreach ($games as $candidate) {
                DB::transaction(function () use ($candidate, &$count) {
                    $game = GameModel::where('is_on', 1)->lockForUpdate()->find($candidate->id);
                    $now = get_msectime();
                    if (! $game || $game->status !== GameStatus::OPEN || $game->starts_at <= $now || $game->starts_at > $now + config('ballmate.reminder_window_ms')) {
                        return;
                    }
                    foreach ($game->signups()->where('status', SignupStatus::CONFIRMED)->get() as $signup) {
                        self::record($game, $signup->user_id, NotificationType::REMINDER, "reminder:{$game->id}:{$signup->user_id}:{$game->starts_at}", '球局即将开始', "「{$game->title}」将在 30 分钟内开打，记得到场签到。", ['game_starts_at' => $game->starts_at, 'signup_queued_at' => $signup->queued_at]);
                        $count++;
                    }
                }, 3);
            }
        });

        return $count;
    }
}
