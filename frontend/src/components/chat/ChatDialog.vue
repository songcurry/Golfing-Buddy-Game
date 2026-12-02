<script setup>
import { computed, nextTick, onMounted, onBeforeUnmount, ref } from "vue";
import { api } from "../../api";
import { createUuid, formatTime } from "../../utils";
import GameIcon from "../GameIcon.vue";
import CreateChatDialog from "./CreateChatDialog.vue";
import GroupManageDialog from "./GroupManageDialog.vue";
import "./chat.css";
const props = defineProps({
    modelValue: Boolean,
    user: { type: Object, required: true },
    targetPlayer: { type: Object, default: null },
});
const emit = defineEmits(["update:modelValue", "changed"]);
const visible = computed({
    get: () => props.modelValue,
    set: (value) => emit("update:modelValue", value),
});
const conversations = ref([]),
    listLoading = ref(false),
    listError = ref(""),
    page = ref(1),
    total = ref(0),
    active = ref(null),
    messages = ref([]),
    threadLoading = ref(false),
    threadError = ref(""),
    connectionError = ref(""),
    sendError = ref(""),
    draft = ref(""),
    sending = ref(false),
    syncing = ref(false),
    olderLoading = ref(false),
    hasOlder = ref(false),
    newCount = ref(0),
    messageBox = ref(),
    composer = ref(),
    creator = ref(),
    showManage = ref(false),
    starting = ref(false);
let alive = true,
    epoch = 0,
    listRequest = 0,
    cursor = 0,
    interval,
    ticks = 0,
    scrollTimer,
    pendingMessage = null,
    reading = false,
    pendingRead = 0;
const dateLabel = (timestamp) =>
    new Intl.DateTimeFormat("zh-CN", {
        timeZone: "Asia/Shanghai",
        year: "numeric",
        month: "numeric",
        day: "numeric",
    }).format(new Date(timestamp));
function nearBottom() {
    const element = messageBox.value;
    return (
        !element ||
        element.scrollHeight - element.scrollTop - element.clientHeight < 70
    );
}
function merge(rows) {
    const map = new Map(messages.value.map((row) => [row.id, row]));
    for (const row of rows) map.set(row.id, row);
    messages.value = [...map.values()].sort((a, b) => a.id - b.id);
}
async function bottom() {
    await nextTick();
    if (messageBox.value)
        messageBox.value.scrollTop = messageBox.value.scrollHeight;
    newCount.value = 0;
}
async function read(id = cursor) {
    if (!active.value || !id || document.hidden) return;
    pendingRead = Math.max(pendingRead, id);
    if (reading) return;
    reading = true;
    const current = epoch,
        conversationId = active.value.id;
    try {
        while (
            alive &&
            current === epoch &&
            pendingRead > active.value.last_read_message_id
        ) {
            const target = pendingRead;
            const { data } = await api(
                `/chat/conversations/${conversationId}/read`,
                "POST",
                { message_id: target },
            );
            if (!alive || current !== epoch) return;
            active.value.last_read_message_id = data.last_read_message_id;
            const item = conversations.value.find(
                (row) => row.id === conversationId,
            );
            if (
                item &&
                (!item.last_message ||
                    item.last_message.id <= data.last_read_message_id)
            )
                item.unread_count = 0;
            emit("changed");
        }
    } catch (failure) {
        if (alive && current === epoch) connectionError.value = failure.message;
    } finally {
        reading = false;
    }
}
async function loadList() {
    const request = ++listRequest;
    listLoading.value = conversations.value.length === 0;
    listError.value = "";
    try {
        const result = await api(`/chat/conversations?page=${page.value}`);
        if (!alive || request !== listRequest) return;
        if (page.value > result.meta.last_page) {
            page.value = result.meta.last_page;
            return loadList();
        }
        conversations.value = result.data;
        total.value = result.meta.total;
    } catch (failure) {
        if (alive && request === listRequest) listError.value = failure.message;
    } finally {
        if (alive && request === listRequest) listLoading.value = false;
    }
}
function unavailable(failure) {
    epoch++;
    active.value = null;
    messages.value = [];
    draft.value = "";
    pendingMessage = null;
    showManage.value = false;
    threadError.value = failure.message;
    loadList();
    emit("changed");
}
async function selectConversation(conversation) {
    if (sending.value || starting.value) return;
    const current = ++epoch;
    active.value = conversation;
    messages.value = [];
    draft.value = "";
    pendingMessage = null;
    pendingRead = 0;
    cursor = 0;
    hasOlder.value = false;
    newCount.value = 0;
    threadLoading.value = true;
    threadError.value = "";
    connectionError.value = "";
    sendError.value = "";
    try {
        const [detail, result] = await Promise.all([
            api(`/chat/conversations/${conversation.id}`),
            api(`/chat/conversations/${conversation.id}/messages`),
        ]);
        if (!alive || current !== epoch) return;
        active.value = detail.data;
        messages.value = result.data.messages;
        cursor = result.data.last_id;
        hasOlder.value = result.data.has_older;
        threadLoading.value = false;
        await bottom();
        await read();
    } catch (failure) {
        if (alive && current === epoch) {
            if ([403, 404].includes(failure.status)) unavailable(failure);
            else threadError.value = failure.message;
        }
    } finally {
        if (alive && current === epoch) threadLoading.value = false;
    }
}
async function startDirect(player) {
    if (starting.value || sending.value) return;
    starting.value = true;
    threadError.value = "";
    try {
        const { data } = await api("/chat/direct", "POST", {
            user_id: player.id,
        });
        if (!alive) return;
        starting.value = false;
        page.value = 1;
        await loadList();
        await selectConversation(data);
    } catch (failure) {
        if (alive) threadError.value = failure.message;
    } finally {
        starting.value = false;
    }
}
async function sync(forceBottom = false) {
    if (
        !active.value ||
        threadLoading.value ||
        syncing.value ||
        document.hidden
    )
        return;
    const current = epoch,
        id = active.value.id;
    syncing.value = true;
    try {
        let more = true,
            rounds = 0;
        while (more && rounds++ < 3) {
            const wasBottom = forceBottom || nearBottom();
            const { data } = await api(
                `/chat/conversations/${id}/messages?after_id=${cursor}`,
            );
            if (!alive || current !== epoch) return;
            const fresh = data.messages.filter(
                (row) => row.id > cursor && !row.is_mine,
            ).length;
            merge(data.messages);
            cursor = data.last_id;
            more = data.has_more;
            if (wasBottom) {
                await bottom();
                await read();
            } else newCount.value += fresh;
        }
        connectionError.value = "";
    } catch (failure) {
        if (alive && current === epoch) {
            if ([403, 404].includes(failure.status)) unavailable(failure);
            else connectionError.value = "消息暂时未更新，请检查网络后重试";
        }
    } finally {
        if (alive) syncing.value = false;
    }
}
async function older() {
    if (!active.value || olderLoading.value || !messages.value.length) return;
    const current = epoch,
        id = active.value.id,
        oldHeight = messageBox.value?.scrollHeight || 0;
    olderLoading.value = true;
    try {
        const { data } = await api(
            `/chat/conversations/${id}/messages?before_id=${messages.value[0].id}`,
        );
        if (!alive || current !== epoch) return;
        merge(data.messages);
        hasOlder.value = data.has_older;
        await nextTick();
        messageBox.value.scrollTop += messageBox.value.scrollHeight - oldHeight;
    } catch (failure) {
        if (alive && current === epoch) connectionError.value = failure.message;
    } finally {
        if (alive) olderLoading.value = false;
    }
}
async function send() {
    const body = draft.value.trim();
    if (!active.value || !body || sending.value || threadLoading.value) return;
    const current = epoch,
        id = active.value.id;
    if (
        !pendingMessage ||
        pendingMessage.body !== body ||
        pendingMessage.conversationId !== id
    )
        pendingMessage = {
            body,
            client_id: createUuid(),
            conversationId: id,
        };
    sending.value = true;
    sendError.value = "";
    try {
        const { data } = await api(
            `/chat/conversations/${id}/messages`,
            "POST",
            { body, client_id: pendingMessage.client_id },
        );
        if (!alive || current !== epoch) return;
        merge([data]);
        draft.value = "";
        pendingMessage = null;
        await bottom();
        await sync(true);
        await loadList();
        emit("changed");
    } catch (failure) {
        if (alive && current === epoch) {
            sendError.value = failure.message;
            if ([403, 404].includes(failure.status)) unavailable(failure);
        }
    } finally {
        if (alive) {
            sending.value = false;
            await nextTick();
            if (current === epoch) composer.value?.focus();
        }
    }
}
function keydown(event) {
    if (
        event.key === "Enter" &&
        !event.shiftKey &&
        !event.isComposing &&
        event.keyCode !== 229
    ) {
        event.preventDefault();
        send();
    }
}
function scrolled() {
    clearTimeout(scrollTimer);
    if (nearBottom()) {
        newCount.value = 0;
        scrollTimer = setTimeout(() => read(), 250);
    }
}
async function refreshDetails() {
    if (!active.value) return;
    const current = epoch,
        id = active.value.id;
    try {
        const { data } = await api(`/chat/conversations/${id}`);
        if (alive && current === epoch) active.value = data;
    } catch (failure) {
        if (alive && current === epoch && [403, 404].includes(failure.status))
            unavailable(failure);
    }
}
function resume() {
    if (!document.hidden) {
        sync();
        loadList();
        refreshDetails();
    }
}
async function opened(conversation) {
    page.value = 1;
    await loadList();
    if (alive) await selectConversation(conversation);
}
function groupChanged(conversation) {
    active.value = conversation;
    loadList();
}
function removed() {
    epoch++;
    active.value = null;
    messages.value = [];
    draft.value = "";
    showManage.value = false;
    loadList();
    emit("changed");
}
onMounted(async () => {
    await loadList();
    if (!alive) return;
    if (props.targetPlayer) await startDirect(props.targetPlayer);
    else if (conversations.value[0])
        await selectConversation(conversations.value[0]);
    if (!alive) return;
    interval = setInterval(() => {
        if (document.hidden) return;
        sync();
        if (++ticks % 3 === 0) {
            loadList();
            refreshDetails();
        }
    }, 3000);
    document.addEventListener("visibilitychange", resume);
});
onBeforeUnmount(() => {
    alive = false;
    epoch++;
    listRequest++;
    clearInterval(interval);
    clearTimeout(scrollTimer);
    document.removeEventListener("visibilitychange", resume);
});
</script>
<template>
    <el-dialog
        v-model="visible"
        title="球友聊天"
        width="1040px"
        class="chat-dialog"
        align-center
        :close-on-click-modal="false"
        :close-on-press-escape="!sending && !starting"
        :show-close="!sending && !starting"
    >
        <div class="chat-workspace" :class="{ 'chat-has-active': !!active }">
            <aside class="chat-conversations">
                <div class="chat-list-heading">
                    <div>
                        <strong>最近聊天</strong><small>约个时间，球场见</small>
                    </div>
                    <button
                        class="chat-new"
                        :disabled="sending || starting"
                        aria-label="发起聊天或创建群聊"
                        @click="creator.open()"
                    >
                        <GameIcon name="plus" />
                    </button>
                </div>
                <p v-if="listError" class="chat-error" role="alert">
                    {{ listError }}
                    <button class="chat-link" @click="loadList">重试</button>
                </p>
                <p
                    v-if="!active && threadError"
                    class="chat-error chat-mobile-error"
                    role="alert"
                >
                    {{ threadError }}
                </p>
                <el-skeleton v-else-if="listLoading" :rows="6" animated />
                <div v-else class="chat-conversation-scroll">
                    <p v-if="!conversations.length" class="chat-empty-list">
                        还没有聊天。<br />点右上角 ＋，找球友聊聊。
                    </p>
                    <button
                        v-for="conversation in conversations"
                        :key="conversation.id"
                        class="chat-conversation"
                        :class="{ active: active?.id === conversation.id }"
                        :disabled="sending || starting"
                        @click="selectConversation(conversation)"
                    >
                        <span
                            class="chat-avatar"
                            :class="{ group: conversation.type === 'group' }"
                            ><GameIcon
                                v-if="conversation.type === 'group'"
                                name="users"
                            /><template v-else>{{
                                conversation.name.slice(0, 1)
                            }}</template></span
                        ><span class="chat-conversation-copy"
                            ><span
                                ><strong>{{ conversation.name }}</strong
                                ><time>{{
                                    formatTime(
                                        conversation.last_activity_at,
                                        true,
                                    )
                                }}</time></span
                            ><small>{{
                                conversation.last_message
                                    ? `${conversation.last_message.sender?.name || "球友"}：${conversation.last_message.body}`
                                    : conversation.type === "group"
                                      ? "群聊已创建，和球友打个招呼吧"
                                      : "打个招呼，一起约球吧"
                            }}</small></span
                        ><span
                            v-if="conversation.unread_count"
                            class="chat-unread"
                            >{{
                                conversation.unread_count > 99
                                    ? "99+"
                                    : conversation.unread_count
                            }}</span
                        >
                    </button>
                </div>
                <el-pagination
                    v-if="total > 15"
                    :current-page="page"
                    :page-size="15"
                    :total="total"
                    layout="prev, next"
                    small
                    @current-change="
                        (value) => {
                            page = value;
                            loadList();
                        }
                    "
                /><button
                    class="chat-create-group"
                    :disabled="sending || starting"
                    @click="creator.open('group')"
                >
                    <GameIcon name="users" />创建球友群
                </button>
            </aside>
            <section class="chat-thread">
                <template v-if="active"
                    ><header class="chat-thread-heading">
                        <button
                            class="chat-back"
                            aria-label="返回聊天列表"
                            :disabled="sending"
                            @click="removed"
                        >
                            <GameIcon name="arrow" />
                        </button>
                        <div>
                            <strong>{{ active.name }}</strong><small>{{
                                active.type === "group"
                                    ? `${active.member_count} 位球友`
                                    : "私聊 · 一起约球，聊聊篮球"
                            }}</small>
                        </div>
                        <button
                            v-if="active.type === 'group'"
                            class="chat-secondary"
                            :disabled="sending"
                            @click="showManage = true"
                        >
                            群成员 / 设置
                        </button>
                    </header>
                    <p v-if="threadError" class="chat-error" role="alert">
                        {{ threadError }}
                        <button
                            class="chat-link"
                            @click="selectConversation(active)"
                        >
                            重试
                        </button>
                    </p>
                    <el-skeleton
                        v-else-if="threadLoading"
                        class="chat-thread-skeleton"
                        :rows="8"
                        animated
                    /><template v-else
                        ><div
                            ref="messageBox"
                            class="chat-messages"
                            aria-label="聊天记录"
                            @scroll="scrolled"
                        >
                            <button
                                v-if="hasOlder"
                                class="chat-load-older"
                                :disabled="olderLoading"
                                @click="older"
                            >
                                {{
                                    olderLoading
                                        ? "正在加载…"
                                        : "查看更早的消息"
                                }}
                            </button>
                            <p v-if="!messages.length" class="chat-no-messages">
                                先打个招呼吧，下一场好球从这里开始。
                            </p>
                            <template
                                v-for="(message, index) in messages"
                                :key="message.id"
                                ><p
                                    v-if="
                                        index === 0 ||
                                        dateLabel(
                                            messages[index - 1].created_at,
                                        ) !== dateLabel(message.created_at)
                                    "
                                    class="chat-day"
                                >
                                    {{ dateLabel(message.created_at) }}
                                </p>
                                <article
                                    class="chat-message"
                                    :class="{ mine: message.is_mine }"
                                >
                                    <span class="chat-avatar">{{
                                        message.sender?.name?.slice(0, 1) ||
                                        "球"
                                    }}</span>
                                    <div>
                                        <small
                                            v-if="
                                                !message.is_mine &&
                                                active.type === 'group'
                                            "
                                            class="chat-sender-name"
                                            >{{
                                                message.sender?.name ||
                                                "已注销球友"
                                            }}</small
                                        >
                                        <p class="chat-bubble">
                                            {{ message.body }}
                                        </p>
                                        <time>{{
                                            formatTime(message.created_at, true)
                                        }}</time>
                                    </div>
                                </article></template
                            >
                        </div>
                        <button
                            v-if="newCount"
                            class="chat-new-messages"
                            @click="
                                bottom();
                                read();
                            "
                        >
                            {{ newCount }} 条新消息 ↓
                        </button>
                        <p
                            v-if="connectionError"
                            class="chat-connection"
                            role="status"
                        >
                            {{ connectionError }}
                            <button class="chat-link" @click="sync()">
                                重新连接
                            </button>
                        </p>
                        <form class="chat-composer" @submit.prevent="send">
                            <p v-if="sendError" class="chat-error" role="alert">
                                {{ sendError }}
                            </p>
                            <textarea
                                ref="composer"
                                v-model="draft"
                                aria-label="聊天消息"
                                placeholder="说点什么，约下一场球…"
                                rows="2"
                                maxlength="2000"
                                :disabled="sending"
                                @keydown="keydown"
                            ></textarea>
                            <div>
                                <span>Enter 发送 · Shift + Enter 换行</span
                                ><button
                                    class="chat-primary"
                                    type="submit"
                                    :disabled="sending || !draft.trim()"
                                >
                                    {{ sending ? "发送中…" : "发送" }}
                                </button>
                            </div>
                        </form></template
                    ></template
                >
                <div v-else class="chat-start">
                    <GameIcon name="comment" />
                    <h3>{{ starting ? "正在打开私聊…" : "和球友聊聊" }}</h3>
                    <p v-if="threadError" class="chat-error" role="alert">
                        {{ threadError }}
                    </p>
                    <p v-else>交流场地，分享日常，约好下一次上场。</p>
                    <button
                        class="chat-primary"
                        :disabled="starting"
                        @click="creator.open()"
                    >
                        找球友聊天
                    </button>
                </div>
            </section>
        </div>
    </el-dialog>
    <CreateChatDialog ref="creator" @opened="opened" />
    <GroupManageDialog
        v-if="active?.type === 'group'"
        v-model="showManage"
        :conversation="active"
        :user="user"
        @changed="groupChanged"
        @removed="removed"
    />
</template>
