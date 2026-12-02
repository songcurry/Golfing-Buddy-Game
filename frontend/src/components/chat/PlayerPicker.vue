<script setup>
import { computed, onBeforeUnmount, ref } from "vue";
import { ElMessage } from "element-plus";
import { api } from "../../api";
const props = defineProps({
    modelValue: { type: Array, default: () => [] },
    multiple: { type: Boolean, default: true },
    exclude: { type: Array, default: () => [] },
    limit: { type: Number, default: 49 },
    disabled: Boolean,
});
const emit = defineEmits(["update:modelValue", "selected"]);
const query = ref(""),
    results = ref([]),
    loading = ref(false),
    error = ref("");
const choices = computed(() =>
    results.value.filter((player) => !props.exclude.includes(player.id)),
);
let requestId = 0,
    timer;
async function search() {
    clearTimeout(timer);
    const current = ++requestId;
    if (!query.value.trim()) {
        results.value = [];
        error.value = "";
        loading.value = false;
        return;
    }
    loading.value = true;
    error.value = "";
    try {
        const response = await api(
            `/chat/players?q=${encodeURIComponent(query.value.trim())}`,
        );
        if (current === requestId) results.value = response.data;
    } catch (failure) {
        if (current === requestId) error.value = failure.message;
    } finally {
        if (current === requestId) loading.value = false;
    }
}
function later() {
    clearTimeout(timer);
    requestId++;
    timer = setTimeout(search, 350);
}
function choose(player) {
    if (props.disabled) return;
    if (!props.multiple) {
        emit("selected", player);
        return;
    }
    const selected = props.modelValue.some((item) => item.id === player.id);
    if (!selected && props.modelValue.length >= props.limit) {
        ElMessage.warning(`最多再选择 ${props.limit} 位球友`);
        return;
    }
    emit(
        "update:modelValue",
        selected
            ? props.modelValue.filter((item) => item.id !== player.id)
            : [...props.modelValue, player],
    );
}
onBeforeUnmount(() => {
    clearTimeout(timer);
    requestId++;
});
</script>
<template>
    <div class="chat-player-picker">
        <div class="chat-player-search">
            <input
                v-model="query"
                :disabled="disabled"
                aria-label="搜索聊天球友"
                placeholder="输入昵称或球友编号"
                maxlength="40"
                @input="later"
                @keydown.enter.prevent="search"
            /><button type="button" :disabled="disabled" @click="search">
                搜索
            </button>
        </div>
        <div v-if="multiple && modelValue.length" class="chat-picked">
            <button
                v-for="player in modelValue"
                :key="player.id"
                type="button"
                :disabled="disabled"
                :aria-label="`取消选择${player.name}`"
                @click="choose(player)"
            >
                {{ player.name }} <span>×</span>
            </button>
        </div>
        <p v-if="error" class="chat-error" role="alert">{{ error }}</p>
        <p v-else-if="loading" class="chat-hint">正在寻找球友…</p>
        <p v-else-if="!query.trim()" class="chat-hint">
            搜索昵称，找到想一起打球的人。
        </p>
        <p v-else-if="!choices.length" class="chat-hint">
            没有找到可选择的球友，换个昵称试试。
        </p>
        <div class="chat-player-results">
            <button
                v-for="player in choices"
                :key="player.id"
                type="button"
                class="chat-player-option"
                :disabled="disabled"
                :aria-pressed="modelValue.some((item) => item.id === player.id)"
                @click="choose(player)"
            >
                <span class="chat-avatar">{{
                    player.name.slice(0, 1)
                }}</span><span class="chat-player-copy"
                    ><strong>{{ player.name }}</strong
                    ><small
                        >{{ player.position }} · #{{ player.id }}</small
                    ></span
                ><span class="chat-pick-indicator">{{
                    multiple
                        ? modelValue.some((item) => item.id === player.id)
                            ? "✓"
                            : "＋"
                        : "私聊 →"
                }}</span>
            </button>
        </div>
    </div>
</template>
