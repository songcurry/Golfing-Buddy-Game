<script setup>
import { ref } from "vue";
import { api } from "../../api";
import PlayerPicker from "./PlayerPicker.vue";
const emit = defineEmits(["opened"]);
const visible = ref(false),
    mode = ref("direct"),
    name = ref(""),
    selected = ref([]),
    busy = ref(false),
    error = ref(""),
    generation = ref(0);
function open(type = "direct") {
    mode.value = type;
    visible.value = true;
    name.value = "";
    selected.value = [];
    error.value = "";
    generation.value++;
}
async function direct(player) {
    if (busy.value) return;
    busy.value = true;
    error.value = "";
    try {
        const { data } = await api("/chat/direct", "POST", {
            user_id: player.id,
        });
        visible.value = false;
        emit("opened", data);
    } catch (failure) {
        error.value = failure.message;
    } finally {
        busy.value = false;
    }
}
async function group() {
    if (busy.value) return;
    busy.value = true;
    error.value = "";
    try {
        const { data } = await api("/chat/groups", "POST", {
            name: name.value.trim(),
            user_ids: selected.value.map((player) => player.id),
        });
        visible.value = false;
        emit("opened", data);
    } catch (failure) {
        error.value = failure.message;
    } finally {
        busy.value = false;
    }
}
defineExpose({ open });
</script>
<template>
    <el-dialog
        v-model="visible"
        title="找球友聊聊"
        width="470px"
        class="ballmate-dialog chat-sub-dialog"
        :close-on-click-modal="!busy"
        :close-on-press-escape="!busy"
        :show-close="!busy"
        append-to-body
    >
        <div class="chat-mode-tabs">
            <button
                :class="{ active: mode === 'direct' }"
                :disabled="busy"
                @click="
                    mode = 'direct';
                    error = '';
                "
            >
                发起私聊</button
            ><button
                :class="{ active: mode === 'group' }"
                :disabled="busy"
                @click="
                    mode = 'group';
                    error = '';
                "
            >
                创建群聊
            </button>
        </div>
        <form v-if="mode === 'group'" @submit.prevent="group">
            <label class="chat-field"
                >群聊名称<input
                    v-model="name"
                    minlength="2"
                    maxlength="60"
                    required
                    :disabled="busy"
                    placeholder="例如：周末篮球搭子" /></label
            ><PlayerPicker
                :key="`group-${generation}`"
                v-model="selected"
                :disabled="busy"
            />
            <p class="chat-hint">
                包含你在内最多 50 人。新成员可看到入群后的消息。
            </p>
            <p v-if="error" class="chat-error" role="alert">{{ error }}</p>
            <button
                class="chat-primary chat-wide"
                type="submit"
                :disabled="busy || !selected.length || name.trim().length < 2"
            >
                {{
                    busy
                        ? "正在创建…"
                        : `创建群聊${selected.length ? `（${selected.length + 1}人）` : ""}`
                }}
            </button>
        </form>
        <template v-else
            ><PlayerPicker
                :key="`direct-${generation}`"
                :multiple="false"
                :disabled="busy"
                @selected="direct"
            />
            <p v-if="error" class="chat-error" role="alert">
                {{ error }}
            </p></template
        >
    </el-dialog>
</template>
