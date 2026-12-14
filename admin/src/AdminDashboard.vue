<script setup>
import { computed, onMounted, onBeforeUnmount, ref } from "vue";
import { adminApi, adminDate, actionLabels } from "./api";
import { can as hasCapability } from "./permissions";
const props = defineProps({ account: Object });
const emit = defineEmits(["navigate"]);
const data = ref(null),
    error = ref(""),
    loading = ref(false);
let alive = true;
const cards = [
    {
        key: "users",
        title: "平台球友",
        section: "users",
        caption: "注册球友总数",
    },
    {
        key: "posts",
        title: "社区帖子",
        section: "posts",
        caption: "当前可见内容",
    },
    {
        key: "upcoming_games",
        title: "进行中的球局",
        section: "games",
        caption: "招募与进行中的约球",
    },
    {
        key: "pending_reports",
        title: "待处理举报",
        section: "reports",
        caption: "等待核实的球友反馈",
    },
];
const visibleCards = computed(() => cards.filter((card) => can(card.section)));
const trendTypes = computed(() => ['users', 'posts', 'games'].filter(can));
const maxTrend = computed(() =>
    Math.max(
        1,
        ...(data.value?.days || []).flatMap((day) => trendTypes.value.map((type) => day[type] || 0)),
    ),
);
function can(section) {
    return hasCapability(props.account, section);
}
async function load() {
    loading.value = true;
    error.value = "";
    try {
        const response = await adminApi("/overview");
        if (alive) data.value = response.data;
    } catch (failure) {
        if (alive) error.value = failure.message;
    } finally {
        if (alive) loading.value = false;
    }
}
onMounted(load);
onBeforeUnmount(() => (alive = false));
</script>
<template>
    <p v-if="error" class="admin-error" role="alert">
        {{ error }} <button @click="load">重试</button>
    </p>
    <el-skeleton v-else-if="loading && !data" :rows="10" animated />
    <template v-if="data">
        <div class="admin-stat-grid">
            <button
                v-for="card in visibleCards"
                :key="card.key"
                class="admin-stat-card"
                :class="{
                    attention:
                        card.key === 'pending_reports' && data.counts[card.key],
                }"
                :disabled="!can(card.section)"
                @click="emit('navigate', card.section)"
            >
                <span>{{ card.title }}<i>↗</i></span
                ><strong>{{ data.counts[card.key].toLocaleString() }}</strong
                ><small>{{ card.caption }}</small>
            </button>
        </div>
        <div class="admin-dashboard-grid">
            <section v-if="trendTypes.length" class="admin-panel">
                <div class="admin-panel-heading">
                    <div>
                        <h2>近 7 天新增</h2>
                        <p>已授权管理范围的每日变化</p>
                    </div>
                    <div class="admin-legend">
                        <span v-for="type in trendTypes" :key="type" :class="type">{{ { users: '球友', posts: '帖子', games: '球局' }[type] }}</span>
                    </div>
                </div>
                <div class="admin-chart">
                    <div
                        v-for="day in data.days"
                        :key="day.date"
                        class="admin-chart-day"
                    >
                        <div class="admin-bars">
                            <span
                                v-for="type in trendTypes"
                                :key="type"
                                :class="type"
                                :style="{
                                    height: `${Math.max(2, (day[type] / maxTrend) * 100)}%`,
                                }"
                                :title="`${day.date} ${{ users: '球友', posts: '帖子', games: '球局' }[type]}：${day[type]}`"
                            ></span>
                        </div>
                        <small>{{ day.date }}</small>
                    </div>
                </div>
            </section>
            <section class="admin-panel">
                <div class="admin-panel-heading">
                    <div>
                        <h2>管理提醒</h2>
                        <p>保持平台良好秩序</p>
                    </div>
                </div>
                <div class="admin-overview-lines">
                    <div v-if="can('reports')">
                        <span>待核实举报</span
                        ><strong>{{ data.counts.pending_reports }} 条</strong>
                    </div>
                    <div v-if="can('users')">
                        <span>已停用球友账号</span
                        ><strong>{{ data.counts.suspended_users }} 位</strong>
                    </div>
                    <div v-if="can('groups')">
                        <span>正常使用的群聊</span
                        ><strong>{{ data.counts.groups }} 个</strong>
                    </div>
                </div>
                <p class="admin-hint">
                    下架、权限调整和账号管理都会记录操作人与原因。
                </p>
            </section>
        </div>
        <div class="admin-dashboard-grid">
            <section v-if="can('reports')" class="admin-panel">
                <div class="admin-panel-heading">
                    <h2>最新待处理举报</h2>
                    <button
                        class="admin-link"
                        v-if="can('reports')"
                        @click="emit('navigate', 'reports')"
                    >
                        查看全部 →
                    </button>
                </div>
                <p v-if="!data.recent_reports.length" class="admin-empty">
                    暂时没有待处理举报
                </p>
                <div
                    v-for="item in data.recent_reports"
                    :key="item.id"
                    class="admin-recent-row"
                >
                    <span class="admin-id">#{{ item.id }}</span>
                    <p>{{ item.reason }}</p>
                    <button
                        v-if="can('reports')"
                        class="admin-link"
                        @click="emit('navigate', 'reports', { id: item.id })"
                    >
                        {{ can('reports.resolve') ? '处理' : '查看' }}</button
                    ><small>{{ adminDate(item.created_at) }}</small>
                </div>
            </section>
            <section v-if="can('audit')" class="admin-panel">
                <div class="admin-panel-heading">
                    <h2>最近管理记录</h2>
                    <button
                        v-if="can('audit')"
                        class="admin-link"
                        @click="emit('navigate', 'audit')"
                    >
                        查看全部 →
                    </button>
                </div>
                <p v-if="!data.recent_logs.length" class="admin-empty">
                    还没有管理操作记录
                </p>
                <div
                    v-for="item in data.recent_logs"
                    :key="item.id"
                    class="admin-recent-row"
                >
                    <p>
                        <strong>{{ item.admin_name }}</strong> ·
                        {{ actionLabels[item.action] || item.action }}
                    </p>
                    <small>{{ adminDate(item.created_at) }}</small>
                </div>
            </section>
        </div>
    </template>
</template>
