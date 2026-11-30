<script setup>
import { ref, watch } from "vue";
import { ElMessage } from "element-plus";
import { api } from "../api";
import { formatTime } from "../utils";
const props = defineProps({ modelValue: Boolean });
const emit = defineEmits(["update:modelValue", "changed", "open"]);
const messages = ref([]),
    loading = ref(false),
    error = ref(""),
    unreadOnly = ref(false),
    page = ref(1),
    total = ref(0),
    busy = ref(false);
async function load() {
    loading.value = true;
    error.value = "";
    try {
        const result = await api(
            `/notifications?page=${page.value}${unreadOnly.value ? "&unread=1" : ""}`,
        );
        messages.value = result.data;
        total.value = result.meta.total;
    } catch (failure) {
        error.value = failure.message;
    } finally {
        loading.value = false;
    }
}
async function read(notice, open = false) {
    try {
        if (!notice.read_at) {
            await api(`/notifications/${notice.id}/read`, "POST", {});
            notice.read_at = Date.now();
            emit("changed");
        }
        if (open) {
            emit("update:modelValue", false);
            emit("open", notice.game_id);
        } else if (unreadOnly.value) await load();
    } catch (failure) {
        ElMessage.error(failure.message);
    }
}
async function readAll() {
    busy.value = true;
    try {
        await api("/notifications/read-all", "POST", {});
        emit("changed");
        await load();
    } catch (failure) {
        ElMessage.error(failure.message);
    } finally {
        busy.value = false;
    }
}
watch(
    () => props.modelValue,
    (open) => {
        if (open) {
            page.value = 1;
            load();
        }
    },
);
watch(unreadOnly, () => {
    page.value = 1;
    if (props.modelValue) load();
});
function changePage(value) {
    page.value = value;
    load();
}
</script>
<template>
    <el-dialog
        :model-value="props.modelValue"
        title="消息中心"
        width="620px"
        class="ballmate-dialog"
        @update:model-value="emit('update:modelValue', $event)"
    >
        <div class="inbox-toolbar">
            <el-switch v-model="unreadOnly" active-text="只看未读" /><el-button
                text
                :loading="busy"
                @click="readAll"
                >全部已读</el-button
            >
        </div>
        <el-skeleton v-if="loading" :rows="7" animated /><el-alert
            v-else-if="error"
            :title="error"
            type="error"
            :closable="false"
        /><el-empty
            v-else-if="!messages.length"
            description="暂时没有消息，报名与递补通知会出现在这里"
            :image-size="80"
        />
        <template v-else
            ><article
                v-for="notice in messages"
                :key="notice.id"
                class="inbox-item"
                :class="{ unread: !notice.read_at }"
            >
                <div class="inbox-title">
                    <strong>{{ notice.title }}</strong
                    ><span>{{ formatTime(notice.created_at) }}</span>
                </div>
                <p>{{ notice.body }}</p>
                <div>
                    <el-button text size="small" @click="read(notice, true)"
                        >查看球局</el-button
                    ><el-button
                        v-if="!notice.read_at"
                        text
                        size="small"
                        @click="read(notice)"
                        >标为已读</el-button
                    >
                </div>
            </article>
            <el-pagination
                v-if="total > 15"
                :current-page="page"
                :page-size="15"
                :total="total"
                layout="prev, pager, next"
                class="vue-pagination"
                @current-change="changePage"
        /></template>
    </el-dialog>
</template>
