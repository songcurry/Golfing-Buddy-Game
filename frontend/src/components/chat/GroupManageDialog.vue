<script setup>
import { computed, ref, watch } from "vue";
import { ElMessageBox, ElMessage } from "element-plus";
import { api } from "../../api";
import PlayerPicker from "./PlayerPicker.vue";
import ReportButton from "../ReportButton.vue";
const props = defineProps({
    modelValue: Boolean,
    conversation: { type: Object, required: true },
    user: { type: Object, required: true },
});
const emit = defineEmits(["update:modelValue", "changed", "removed"]);
const busy = ref(false),
    name = ref(""),
    selected = ref([]),
    showInvite = ref(false),
    error = ref("");
const excluded = computed(() =>
    props.conversation.members.map((member) => member.user.id),
);
watch(
    () => props.modelValue,
    (value) => {
        if (value) {
            name.value = props.conversation.name;
            selected.value = [];
            showInvite.value = false;
            error.value = "";
        }
    },
);
async function action(endpoint, body = {}, method = "POST", removed = false) {
    if (busy.value) return;
    busy.value = true;
    error.value = "";
    try {
        await api(
            `/chat/conversations/${props.conversation.id}/${endpoint}`.replace(
                /\/$/,
                "",
            ),
            method,
            method === "DELETE" ? undefined : body,
        );
        if (removed) {
            emit("update:modelValue", false);
            emit("removed");
        } else {
            const { data } = await api(
                `/chat/conversations/${props.conversation.id}`,
            );
            emit("changed", data);
            selected.value = [];
            showInvite.value = false;
            ElMessage.success("已更新");
        }
    } catch (failure) {
        error.value = failure.message;
    } finally {
        busy.value = false;
    }
}
async function confirmAction(
    message,
    endpoint,
    body,
    method = "POST",
    removed = false,
) {
    try {
        await ElMessageBox.confirm(message, "群聊管理", {
            confirmButtonText: "确定",
            cancelButtonText: "取消",
            type: "warning",
        });
    } catch {
        return;
    }
    await action(endpoint, body, method, removed);
}
</script>
<template>
    <el-dialog
        :model-value="modelValue"
        title="群聊成员与设置"
        width="520px"
        class="ballmate-dialog chat-sub-dialog"
        append-to-body
        :close-on-click-modal="!busy"
        :close-on-press-escape="!busy"
        :show-close="!busy"
        @update:model-value="emit('update:modelValue', $event)"
    >
        <form
            v-if="conversation.is_owner"
            class="chat-name-form"
            @submit.prevent="action('name', { name: name.trim() })"
        >
            <label class="chat-field"
                >群名称<input
                    v-model="name"
                    required
                    minlength="2"
                    maxlength="60"
                    :disabled="busy" /></label
            ><button
                type="submit"
                class="chat-secondary"
                :disabled="busy || name.trim().length < 2"
            >
                保存
            </button>
        </form>
        <p class="chat-hint">
            {{ conversation.member_count }} / 50 位球友 ·
            {{ conversation.is_owner ? "你是群主" : "群主可邀请和管理成员" }}
        </p>
        <ReportButton
            v-if="!conversation.is_owner"
            target-type="group"
            :target-id="conversation.id"
            :user="user"
            :disabled="busy"
        />
        <div class="chat-member-list">
            <div
                v-for="member in conversation.members"
                :key="member.user.id"
                class="chat-member-row"
            >
                <span class="chat-avatar">{{
                    member.user.name.slice(0, 1)
                }}</span><span class="chat-member-name"
                    >{{ member.user.name
                    }}<small>{{
                        member.is_owner
                            ? "群主"
                            : member.user.id === user.id
                              ? "我"
                              : member.user.position
                    }}</small></span
                ><template v-if="conversation.is_owner && !member.is_owner"
                    ><button
                        class="chat-link"
                        :disabled="busy"
                        @click="
                            confirmAction(
                                `将群主转让给${member.user.name}？`,
                                'owner',
                                { user_id: member.user.id },
                            )
                        "
                    >
                        转让群主</button
                    ><button
                        class="chat-link danger"
                        :disabled="busy"
                        @click="
                            confirmAction(
                                `将${member.user.name}移出群聊？`,
                                `members/${member.user.id}`,
                                {},
                                'DELETE',
                            )
                        "
                    >
                        移出
                    </button></template
                >
            </div>
        </div>
        <template v-if="conversation.is_owner"
            ><button
                v-if="conversation.member_count < 50"
                class="chat-secondary chat-wide"
                :disabled="busy"
                @click="showInvite = !showInvite"
            >
                {{ showInvite ? "收起邀请" : "＋ 邀请球友进群" }}
            </button>
            <div v-if="showInvite">
                <PlayerPicker
                    v-model="selected"
                    :exclude="excluded"
                    :limit="50 - conversation.member_count"
                    :disabled="busy"
                /><button
                    class="chat-primary chat-wide"
                    :disabled="busy || !selected.length"
                    @click="
                        action('members', {
                            user_ids: selected.map((player) => player.id),
                        })
                    "
                >
                    邀请 {{ selected.length || "" }} 位球友
                </button>
            </div></template
        >
        <p v-if="error" class="chat-error" role="alert">{{ error }}</p>
        <div class="chat-group-exit">
            <button
                v-if="conversation.is_owner"
                class="chat-link danger"
                :disabled="busy"
                @click="
                    confirmAction(
                        '解散后所有成员都将无法继续查看或发送消息。确定解散？',
                        '',
                        {},
                        'DELETE',
                        true,
                    )
                "
            >
                解散群聊</button
            ><button
                v-else
                class="chat-link danger"
                :disabled="busy"
                @click="
                    confirmAction(
                        '退出后你将无法继续查看或发送消息。确定退出？',
                        'leave',
                        {},
                        'POST',
                        true,
                    )
                "
            >
                退出群聊
            </button>
        </div>
    </el-dialog>
</template>
