<script setup>
import { ref, watch } from "vue";
import { ElMessage } from "element-plus";
import { api } from "../api";

const props = defineProps({
    targetType: { type: String, required: true },
    targetId: { type: Number, required: true },
    user: { type: Object, default: null },
    disabled: Boolean,
});
const emit = defineEmits(["login"]);
const visible = ref(false),
    reason = ref(""),
    busy = ref(false),
    error = ref("");
function open() {
    if (!props.user) return emit("login");
    reason.value = "";
    error.value = "";
    visible.value = true;
}
async function submit() {
    if (busy.value || reason.value.trim().length < 4) return;
    busy.value = true;
    error.value = "";
    try {
        const { data } = await api("/reports", "POST", {
            target_type: props.targetType,
            target_id: props.targetId,
            reason: reason.value.trim(),
        });
        visible.value = false;
        ElMessage.success(
            data.duplicate
                ? "该举报已在处理中，请等待核实结果"
                : "举报已提交，管理员会核实处理",
        );
    } catch (failure) {
        error.value = failure.message;
    } finally {
        busy.value = false;
    }
}
watch(
    () => [props.user?.id, props.targetId],
    () => {
        visible.value = false;
    },
);
</script>
<template>
    <button
        type="button"
        class="report-trigger"
        :disabled="disabled"
        @click="open"
    >
        举报
    </button>
    <el-dialog
        v-model="visible"
        title="举报反馈"
        width="440px"
        class="ballmate-dialog"
        append-to-body
        :close-on-click-modal="!busy"
        :close-on-press-escape="!busy"
        :show-close="!busy"
    >
        <form class="report-form" @submit.prevent="submit">
            <label
                >举报原因<textarea
                    v-model="reason"
                    required
                    minlength="4"
                    maxlength="500"
                    rows="5"
                    placeholder="请描述具体问题，帮助管理员核实"0
                    :disabled="busy"
                />
            </label>
            <p v-if="error" class="report-error" role="alert">{{ error }}</p>
            <div>
                <el-button :disabled="busy" @click="visible = false"
                    >取消</el-button
                ><el-button
                    native-type="submit"
                    type="primary"
                    :loading="busy"
                    :disabled="reason.trim().length < 4"
                    >提交举报</el-button
                >
            </div>
        </form>
    </el-dialog>
</template>
<style scoped>
.report-trigger {
    border: 0;
    padding: 4px 6px;
    background: none;
    color: #929c85;
    font-size: 11px;
    white-space: nowrap;
    cursor: pointer;
}
.report-trigger:hover {
    color: #b97248;
}
.report-trigger:disabled {
    opacity: 0.5;
    cursor: not-allowed;
}
.report-trigger:focus-visible {
    outline: 2px solid #d98250;
    outline-offset: 2px;
}
.report-form {
    display: grid;
    gap: 18px;
}
.report-form label {
    display: grid;
    gap: 10px;
    color: #66765a;
    font-size: 12px;
}
.report-form textarea {
    width: 100%;
    padding: 12px;
    border: 1px solid #dfe4d8;
    border-radius: 8px;
    font: inherit;
    line-height: 1.7;
    resize: vertical;
}
.report-form > div {
    display: flex;
    justify-content: flex-end;
    gap: 8px;
}
.report-error {
    color: #b26249;
    font-size: 12px;
    margin: 0;
}
</style>
