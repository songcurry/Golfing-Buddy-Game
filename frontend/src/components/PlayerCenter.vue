<script setup>
import { onMounted, reactive, ref } from "vue";
import { ElMessage } from "element-plus";
import { api } from "../api";
import { formatTime, money, labels } from "../utils";
import GameIcon from "./GameIcon.vue";
const emit = defineEmits(["updated", "open"]);
const loading = ref(true),
    saving = ref(false),
    error = ref(""),
    data = ref(null),
    editing = ref(false),
    formRef = ref();
const form = reactive({
    name: "",
    position: "不限",
    city: "",
    height_cm: 175,
    skill_level: 3,
    jersey_number: "",
    bio: "",
});
async function load() {
    loading.value = true;
    error.value = "";
    try {
        const response = await api("/player-center");
        data.value = response.data;
        Object.assign(form, response.data.profile, {
            name: response.data.user.name,
            position: response.data.user.position,
        });
    } catch (failure) {
        error.value = failure.message;
    } finally {
        loading.value = false;
    }
}
async function save() {
    try {
        await formRef.value.validate();
    } catch {
        return;
    }
    saving.value = true;
    try {
        const { data: result } = await api("/player-profile", "POST", form);
        emit("updated", result.user);
        ElMessage.success("球员资料已更新");
        editing.value = false;
        await load();
    } catch (failure) {
        ElMessage.error(failure.message);
    } finally {
        saving.value = false;
    }
}
onMounted(load);
</script>
<template>
    <section class="player-center">
        <div class="section-heading">
            <div>
                <span class="eyebrow muted">YOUR BASKETBALL JOURNEY</span>
                <h2>我的篮球档案</h2>
            </div>
            <el-button @click="editing = true" :disabled="!data"
                >编辑资料</el-button
            >
        </div>
        <el-skeleton v-if="loading" :rows="9" animated />
        <el-alert
            v-else-if="error"
            :title="error"
            type="error"
            :closable="false"
            ><el-button text @click="load">重试</el-button></el-alert
        >
        <template v-else-if="data">
            <div class="player-banner">
                <div class="player-avatar">
                    {{
                        data.profile.jersey_number || data.user.name.slice(0, 1)
                    }}
                </div>
                <div>
                    <span class="eyebrow">BALLMATE PLAYER</span>
                    <h1>{{ data.user.name }}</h1>
                    <p>
                        {{ data.user.position }} ·
                        {{ data.profile.height_cm }} cm · 自评球技
                        {{ data.profile.skill_level }}/5<template
                            v-if="data.profile.city"
                        >
                            · {{ data.profile.city }}</template
                        >
                    </p>
                    <p class="player-bio">
                        {{
                            data.profile.bio ||
                            "完善你的球员档案，让球友更了解你。"
                        }}
                    </p>
                </div>
                <GameIcon name="ball" />
            </div>
            <div class="stats-grid">
                <div class="stat-card">
                    <span>已到场</span
                    ><strong
                        >{{ data.stats.attended_games
                        }}<small> 场</small></strong
                    >
                    <p>已结束球局中的实际签到</p>
                </div>
                <div class="stat-card">
                    <span>出勤率</span
                    ><strong>{{
                        data.stats.attendance_rate === null
                            ? "—"
                            : `${data.stats.attendance_rate}%`
                    }}</strong>
                    <p>
                        正式报名 {{ data.stats.completed_games }} 场 · 缺席
                        {{ data.stats.no_show_games }} 场
                    </p>
                </div>
                <div class="stat-card">
                    <span>我组织的</span
                    ><strong
                        >{{ data.stats.organized_games
                        }}<small> 场</small></strong
                    >
                    <p>每一次好球局的发起者</p>
                </div>
                <div class="stat-card">
                    <span>累计 AA 费用</span
                    ><strong>¥{{ money(data.stats.total_fee_cents) }}</strong>
                    <p>仅统计到场且已结算的球局</p>
                </div>
            </div>
            <div class="activity-panel">
                <h3>最近的球局</h3>
                <p class="inline-note">取消的球局和提前退出不计入出勤率。</p>
                <el-empty
                    v-if="!data.recent_games.length"
                    description="从第一场球局开始记录你的篮球生活"
                    :image-size="80"
                />
                <div
                    v-for="game in data.recent_games"
                    :key="game.id"
                    class="activity-row"
                >
                    <div>
                        <strong>{{ game.title }}</strong>
                        <p>
                            {{ formatTime(game.starts_at) }} ·
                            {{ game.court_name }}
                        </p>
                    </div>
                    <el-tag size="small">{{ labels[game.status] }}</el-tag
                    ><el-button text @click="emit('open', game.id)"
                        >查看</el-button
                    >
                </div>
            </div>
        </template>
        <el-dialog
            v-model="editing"
            title="编辑球员资料"
            width="560px"
            class="ballmate-dialog"
        >
            <el-form
                ref="formRef"
                :model="form"
                label-position="top"
                @submit.prevent="save"
            >
                <div class="form-row">
                    <el-form-item
                        label="球场昵称"
                        prop="name"
                        :rules="[{ required: true, message: '请输入昵称' }]"
                        ><el-input
                            v-model="form.name"
                            maxlength="24" /></el-form-item
                    ><el-form-item label="常驻城市"
                        ><el-input v-model="form.city" maxlength="40"
                    /></el-form-item>
                </div>
                <div class="form-row">
                    <el-form-item label="擅长位置"
                        ><el-select v-model="form.position"
                            ><el-option
                                v-for="position in [
                                    '不限',
                                    '控球后卫',
                                    '得分后卫',
                                    '小前锋',
                                    '大前锋',
                                    '中锋',
                                ]"
                                :key="position"
                                :label="position"
                                :value="position" /></el-select></el-form-item
                    ><el-form-item label="球衣号码"
                        ><el-input
                            v-model="form.jersey_number"
                            maxlength="3"
                            placeholder="0–999"
                    /></el-form-item>
                </div>
                <div class="form-row">
                    <el-form-item label="身高（cm）"
                        ><el-input-number
                            v-model="form.height_cm"
                            :min="130"
                            :max="230"
                            controls-position="right" /></el-form-item
                    ><el-form-item label="自评球技（1–5）"
                        ><el-input-number
                            v-model="form.skill_level"
                            :min="1"
                            :max="5"
                            controls-position="right"
                    /></el-form-item>
                </div>
                <el-form-item label="球友介绍"
                    ><el-input
                        v-model="form.bio"
                        type="textarea"
                        :rows="3"
                        maxlength="300"
                        show-word-limit
                /></el-form-item>
                <p class="form-note">
                    球技自评、位置与身高用于分队建议，请按实际情况填写。
                </p>
                <el-button
                    native-type="submit"
                    type="primary"
                    :loading="saving"
                    class="wide publish-submit"
                    >保存资料</el-button
                >
            </el-form>
        </el-dialog>
    </section>
</template>
