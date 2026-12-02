<script setup>
import { ref } from "vue";
import { ElMessage } from "element-plus";
import { api } from "../api";
const props = defineProps({ gameId: { type: Number, required: true } });
const data = ref(null),
    loading = ref(false),
    error = ref(""),
    busy = ref(0);
async function load() {
    loading.value = true;
    error.value = "";
    try {
        const response = await api(`/games/${props.gameId}/deliveries`);
        data.value = response.data;
    } catch (failure) {
        error.value = failure.message;
    } finally {
        loading.value = false;
    }
}
async function retry(id) {
    busy.value = id;
    try {
        await api(`/games/${props.gameId}/deliveries/${id}/retry`, "POST", {});
        ElMessage.success("已安排重新发送");
        await load();
    } catch (failure) {
        ElMessage.error(failure.message);
    } finally {
        busy.value = 0;
    }
}
</script>
<template>
    <el-collapse
        class="delivery-panel"
        @change="
            (names) => {
                if (names.length) load();
            }
        "
        ><el-collapse-item title="通知投递情况" name="deliveries"
            ><el-skeleton v-if="loading" :rows="2" animated /><el-alert
                v-else-if="error"
                :title="error"
                type="error"
                :closable="false"
            /><template v-else-if="data"
                ><div class="delivery-counts">
                    <span
                        >待发送 <b>{{ data.counts.pending || 0 }}</b></span
                    ><span
                        >已发送 <b>{{ data.counts.delivered || 0 }}</b></span
                    ><span
                        >失败 <b>{{ data.counts.failed || 0 }}</b></span
                    ><span
                        >已失效 <b>{{ data.counts.suppressed || 0 }}</b></span
                    >
                </div>
                <p class="inline-note">
                    报名、递补、编辑改期与开打提醒会自动发送。改期或取消后失效的旧提醒会被忽略。
                </p>
                <div
                    v-for="event in data.failed_events"
                    :key="event.id"
                    class="delivery-failure"
                >
                    <span
                        >通知 #{{ event.id }} · 已尝试
                        {{ event.attempts }} 次</span
                    ><el-button
                        size="small"
                        :loading="busy === event.id"
                        @click="retry(event.id)"
                        >重新发送</el-button
                    >
                </div>
                <el-button text size="small" @click="load"
                    >刷新状态</el-button
                ></template
            ></el-collapse-item
        ></el-collapse
    >
</template>
