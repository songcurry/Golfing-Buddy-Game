<script setup>
import ReportButton from "./ReportButton.vue";
import { computed, reactive, ref } from "vue";
import { ElMessage, ElMessageBox } from "element-plus";
import { api } from "../api";
import { labels, money, formatTime, gameStatus } from "../utils";
import GameIcon from "./GameIcon.vue";
import TeamLineup from "./TeamLineup.vue";
import DeliveryStatus from "./DeliveryStatus.vue";
import PublishDialog from "./PublishDialog.vue";
const props = defineProps({ user: { type: Object, default: null } });
const emit = defineEmits(["changed", "login", "chat"]);
const visible = ref(false),
    game = ref(null),
    loading = ref(false),
    error = ref(""),
    busy = ref(""),
    showFinish = ref(false),
    showEdit = ref(false);
const result = reactive({
    score_a: undefined,
    score_b: undefined,
    actual_cost: 0,
});
const signedUp = computed(
    () => game.value?.my_signup && game.value.my_signup.status !== "cancelled",
);
const canLeave = computed(
    () => game.value?.status === "open" && Date.now() < game.value.starts_at,
);
async function open(id) {
    visible.value = true;
    loading.value = true;
    error.value = "";
    showFinish.value = false;
    showEdit.value = false;
    try {
        const { data } = await api(`/games/${id}`);
        game.value = data;
    } catch (failure) {
        error.value = failure.message;
    } finally {
        loading.value = false;
    }
}
async function action(name, userId) {
    if (name === "join" && !props.user) {
        emit("login", () => open(game.value.id));
        return;
    }
    if (name === "leave" || name === "cancel") {
        try {
            await ElMessageBox.confirm(
                name === "leave"
                    ? "确定退出吗？若有候补球友，将立即递补。"
                    : "确定取消这场球局吗？报名与候补将一并取消。",
                "确认操作",
                {
                    confirmButtonText: "确定",
                    cancelButtonText: "再想想",
                    type: "warning",
                },
            );
        } catch {
            return;
        }
    }
    busy.value = name + String(userId || "");
    try {
        const endpoint = name === "check-in" ? `check-ins/${userId}` : name;
        const response = await api(
            `/games/${game.value.id}/${endpoint}`,
            "POST",
            {},
        );
        ElMessage.success(
            name === "join"
                ? response.data.status === "waitlisted"
                    ? "已加入候补，有名额时将自动递补"
                    : "报名成功，球场见！"
                : "操作成功",
        );
        await open(game.value.id);
        emit("changed");
    } catch (failure) {
        ElMessage.error(failure.message);
    } finally {
        busy.value = "";
    }
}
async function finish() {
    const hasA = result.score_a !== undefined && result.score_a !== null,
        hasB = result.score_b !== undefined && result.score_b !== null;
    if (hasA !== hasB) {
        ElMessage.warning("请填写双方比分，或将双方比分都留空");
        return;
    }
    busy.value = "finish";
    try {
        await api(`/games/${game.value.id}/finish`, "POST", {
            actual_cost_cents: Math.round(
                Number(result.actual_cost || 0) * 100,
            ),
            score_a: hasA ? result.score_a : null,
            score_b: hasB ? result.score_b : null,
        });
        ElMessage.success("球局已结束，下次再约！");
        await open(game.value.id);
        emit("changed");
    } catch (failure) {
        ElMessage.error(failure.message);
    } finally {
        busy.value = "";
    }
}
function startFinish() {
    result.score_a = undefined;
    result.score_b = undefined;
    result.actual_cost = 0;
    showFinish.value = true;
}
async function saved(id) {
    ElMessage.success("球局已更新，报名球友将收到站内通知");
    await open(id);
    emit("changed");
}
defineExpose({
    open,
    close: () => {
        visible.value = false;
        showEdit.value = false;
    },
});
</script>
<template>
    <el-dialog
        v-model="visible"
        title="球局详情"
        width="600px"
        class="ballmate-dialog"
    >
        <el-skeleton v-if="loading" :rows="7" animated />
        <el-alert
            v-else-if="error"
            :title="error"
            type="error"
            :closable="false"
        />
        <template v-else-if="game">
            <span class="eyebrow muted"
                >{{ gameStatus(game) }} · {{ labels[game.format] }}</span
            >
            <h2>{{ game.title }}</h2>
            <div class="detail-location">
                <GameIcon name="pin" /><span
                    >{{ game.city }} · {{ game.court_name }}<br />{{
                        game.address
                    }}</span
                >
            </div>
            <div class="detail-facts">
                <div>
                    <span>开打时间 · 北京时间</span
                    ><strong>{{ formatTime(game.starts_at) }}</strong>
                </div>
                <div>
                    <span>结束时间</span
                    ><strong>{{ formatTime(game.ends_at) }}</strong>
                </div>
                <div>
                    <span>报名截止</span
                    ><strong>{{ formatTime(game.signup_deadline) }}</strong>
                </div>
                <div>
                    <span>活动强度 / 预计人均</span
                    ><strong
                        >{{ labels[game.intensity] }} / ¥{{
                            money(game.estimated_fee_cents)
                        }}</strong
                    >
                </div>
            </div>
            <div class="detail-description">
                {{ game.description || "带上热爱，一起打球。" }}
            </div>
            <p class="inline-note">
                组织者：{{ game.organizer?.name || "球友" }} · 正式
                {{ game.confirmed_count }}/{{ game.capacity }} 人 · 候补
                {{ game.waitlisted_count }} 人
                <el-button
                    v-if="game.organizer && user?.id !== game.organizer_id"
                    text
                    class="member-chat"
                    @click="emit('chat', game.organizer)"
                    >私聊组织者</el-button
                >
            </p>
            <div v-if="game.status === 'finished'" class="result-box">
                <strong>{{
                    game.score_a === null || game.score_b === null
                        ? "球场见，下次见"
                        : `${game.score_a} : ${game.score_b}`
                }}</strong>
                <p>
                    实际总费用 ¥{{ money(game.actual_cost_cents) }} · 按签到人数
                    AA
                </p>
            </div>
            <div class="members-heading">
                <h3>上场的球友</h3>
                <small>{{ game.members.length }} 位报名 / 候补</small>
            </div>
            <div
                v-for="member in game.members"
                :key="member.user_id"
                class="member"
            >
                <el-avatar :size="32">{{
                    member.name.slice(0, 1)
                }}</el-avatar><span class="member-info"
                    >{{ member.name
                    }}{{
                        member.user_id === game.organizer_id ? " · 组织者" : ""
                    }}<small
                        >{{ member.position
                        }}<template
                            v-if="
                                game.status === 'finished' &&
                                member.checked_in_at
                            "
                        >
                            · AA ¥{{ money(member.fee_cents) }}</template
                        ></small
                    ></span
                ><el-tag
                    :type="member.checked_in_at ? 'success' : 'info'"
                    size="small"
                    >{{
                        member.checked_in_at
                            ? "已到场"
                            : member.status === "waitlisted"
                              ? "候补中"
                              : "正式报名"
                    }}</el-tag
                ><el-button
                    v-if="user?.id !== member.user_id"
                    text
                    class="member-chat"
                    @click="
                        emit('chat', {
                            id: member.user_id,
                            name: member.name,
                            position: member.position,
                        })
                    "
                    >私聊</el-button
                ><el-button
                    v-if="
                        game.can_check_in &&
                        member.status === 'confirmed' &&
                        !member.checked_in_at
                    "
                    size="small"
                    :disabled="!!busy"
                    :loading="busy === `check-in${member.user_id}`"
                    @click="action('check-in', member.user_id)"
                    >签到</el-button
                >
            </div>
            <p v-if="!game.members.length" class="inline-note">
                还没有球友报名，成为第一位吧。
            </p>
            <TeamLineup
                :key="`${game.id}-${game.updated_at}`"
                :game-id="game.id"
                :organizer="game.is_organizer"
                :open="game.status === 'open'"
            />
            <DeliveryStatus v-if="game.is_organizer" :game-id="game.id" />
            <div class="detail-actions">
                <ReportButton
                    v-if="!game.is_organizer"
                    target-type="game"
                    :target-id="game.id"
                    :user="user"
                    :disabled="!!busy"
                    @login="emit('login')"
                />
                <el-button
                    v-if="signedUp && canLeave"
                    :disabled="!!busy"
                    @click="action('leave')"
                    >{{
                        game.my_signup.status === "waitlisted"
                            ? "退出候补"
                            : "退出球局"
                    }}</el-button><el-button
                    v-else-if="!signedUp && game.can_join"
                    type="primary"
                    :disabled="!!busy"
                    @click="action('join')"
                    >{{
                        game.confirmed_count >= game.capacity
                            ? "加入候补"
                            : "报名，一起上场"
                    }}</el-button
                >
                <p v-else-if="game.status === 'open'" class="inline-note">
                    {{
                        signedUp
                            ? "你已报名，球场见！"
                            : "报名已截止，看看其他球局吧。"
                    }}
                </p>
            </div>
            <div
                v-if="game.is_organizer && game.status === 'open'"
                class="organizer-actions"
            >
                <p>组织者管理 · 签到于开打前 30 分钟开放</p>
                <div class="detail-actions">
                    <el-button
                        v-if="game.can_edit"
                        :disabled="!!busy"
                        @click="showEdit = true"
                        >编辑 / 改期</el-button
                    >
                    <el-button :disabled="!!busy" @click="action('cancel')"
                        >取消球局</el-button
                    ><el-button
                        type="primary"
                        :disabled="Date.now() < game.starts_at || !!busy"
                        @click="startFinish"
                        >结束并记录费用</el-button
                    >
                </div>
                <el-form
                    v-if="showFinish"
                    label-position="top"
                    class="finish-form"
                    @submit.prevent="finish"
                    ><div class="form-row">
                        <el-form-item label="A 队得分（选填）"
                            ><el-input-number
                                v-model="result.score_a"
                                :min="0"
                                :max="999"
                                controls-position="right" /></el-form-item
                        ><el-form-item label="B 队得分（选填）"
                            ><el-input-number
                                v-model="result.score_b"
                                :min="0"
                                :max="999"
                                controls-position="right"
                        /></el-form-item>
                    </div>
                    <el-form-item label="实际总费用（元）"
                        ><el-input-number
                            v-model="result.actual_cost"
                            :min="0"
                            :max="10000"
                            :precision="2"
                            controls-position="right"
                    /></el-form-item>
                    <p class="form-note">
                        按实际签到人数分摊费用；仅用于线下 AA，不会在线扣款。
                    </p>
                    <el-button
                        native-type="submit"
                        type="primary"
                        class="wide publish-submit"
                        :loading="busy === 'finish'"
                        >确认结束并保存</el-button
                    ></el-form
                >
            </div>
        </template>
    </el-dialog>
    <PublishDialog
        v-if="game"
        v-model="showEdit"
        :game="game"
        @saved="saved"
        @reload="open(game.id)"
    />
</template>
