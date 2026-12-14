<script setup>
import {
    computed,
    onMounted,
    onBeforeUnmount,
    reactive,
    ref,
    watch,
} from "vue";
import { ElMessage } from "element-plus";
import {
    adminApi,
    adminDate,
    adminSections,
    actionLabels,
    statusLabels,
    targetLabels,
} from "./api";
import AdminEditor from "./AdminEditor.vue";
import { can, canEdit } from "./permissions";
const props = defineProps({
    kind: String,
    initialQuery: { type: Object, default: () => ({}) },
    metadata: Object,
    account: Object,
});
const emit = defineEmits(["navigate"]);
const rows = ref([]),
    loading = ref(false),
    error = ref(""),
    page = ref(1),
    total = ref(0),
    editing = ref(false),
    selected = ref(null),
    opening = ref(null);
const filters = reactive({
    q: "",
    state:
        props.kind === "reports" && !props.initialQuery.target_id
            ? "pending"
            : "",
    target_type: props.initialQuery.target_type || "",
    target_id: props.initialQuery.target_id || "",
    action: "",
});
const section = computed(() =>
    adminSections.find((item) => item.key === props.kind),
);
const contentKind = computed(() =>
    ["posts", "comments", "groups"].includes(props.kind),
);
let alive = true,
    requestId = 0;
async function load() {
    const current = ++requestId;
    loading.value = true;
    error.value = "";
    const params = new URLSearchParams({ page: page.value });
    if (filters.q.trim()) params.set("q", filters.q.trim());
    if (filters.state)
        params.set(contentKind.value ? "visibility" : "status", filters.state);
    if (["reports", "audit"].includes(props.kind)) {
        for (const key of ["target_type", "target_id", "action"])
            if (filters[key]) params.set(key, filters[key]);
    }
    try {
        const result = await adminApi(`${section.value.endpoint}?${params}`);
        if (!alive || current !== requestId) return;
        rows.value = result.data;
        total.value = result.meta.total;
    } catch (failure) {
        if (alive && current === requestId) error.value = failure.message;
    } finally {
        if (alive && current === requestId) loading.value = false;
    }
}
function search() {
    if (page.value === 1) load();
    else page.value = 1;
}
function reset() {
    Object.assign(filters, {
        q: "",
        state: "",
        target_type: "",
        target_id: "",
        action: "",
    });
    search();
}
async function open(row = null) {
    if (opening.value !== null) return;
    opening.value = row?.id || 0;
    try {
        let detail = row;
        if (
            row &&
            [
                "users",
                "posts",
                "comments",
                "games",
                "groups",
                "reports",
            ].includes(props.kind)
        )
            detail = (await adminApi(`${section.value.endpoint}/${row.id}`))
                .data;
        if (!alive) return;
        selected.value = detail;
        editing.value = true;
    } catch (failure) {
        ElMessage.error(failure.message);
    } finally {
        if (alive) opening.value = null;
    }
}
function reportTarget(row) {
    const destination = {
        post: "posts",
        comment: "comments",
        game: "games",
        group: "groups",
    }[row.target_type];
    const item = adminSections.find((section) => section.key === destination);
    return can(props.account, item?.key)
        ? destination
        : null;
}
watch(page, load);
onMounted(() => {
    load();
    if (props.initialQuery.id) open({ id: props.initialQuery.id });
});
onBeforeUnmount(() => {
    alive = false;
    requestId++;
});
</script>
<template>
    <section class="admin-panel admin-list-panel">
        <form class="admin-filter-bar" @submit.prevent="search">
            <input
                v-model="filters.q"
                aria-label="后台列表搜索"
                maxlength="80"
                :placeholder="
                    kind === 'users'
                        ? '搜索昵称、邮箱或用户编号'
                        : kind === 'accounts'
                          ? '搜索管理员姓名或账号'
                          : kind === 'audit'
                            ? '搜索操作者、操作或原因'
                            : kind === 'reports'
                              ? '搜索举报原因或举报编号'
                              : '搜索内容或编号'
                "
            />
            <select
                v-if="kind === 'users'"
                v-model="filters.state"
                aria-label="账号状态"
            >
                <option value="">全部账号状态</option>
                <option value="active">正常</option>
                <option value="suspended">已停用</option>
            </select>
            <select
                v-if="contentKind"
                v-model="filters.state"
                aria-label="内容状态"
            >
                <option value="">全部管理状态</option>
                <option value="visible">
                    {{ kind === "groups" ? "正常使用" : "正常展示" }}
                </option>
                <option value="hidden">
                    {{ kind === "groups" ? "已停用" : "已下架" }}
                </option>
            </select>
            <select
                v-if="kind === 'games'"
                v-model="filters.state"
                aria-label="球局状态"
            >
                <option value="">全部球局状态</option>
                <option value="open">招募中</option>
                <option value="cancelled">已取消</option>
                <option value="finished">已结束</option>
            </select>
            <template v-if="kind === 'reports'"
                ><select v-model="filters.state" aria-label="举报状态">
                    <option value="">全部举报状态</option>
                    <option
                        v-for="(label, value) in metadata.report_statuses"
                        :key="value"
                        :value="value"
                    >
                        {{ label }}
                    </option></select
                ><select v-model="filters.target_type" aria-label="举报类型">
                    <option value="">全部举报类型</option>
                    <option
                        v-for="(label, value) in metadata.target_types"
                        :key="value"
                        :value="value"
                    >
                        {{ label }}
                    </option>
                </select></template
            >
            <template v-if="kind === 'audit'"
                ><select v-model="filters.action" aria-label="操作类型">
                    <option value="">全部操作类型</option>
                    <option
                        v-for="(label, value) in actionLabels"
                        :key="value"
                        :value="value"
                    >
                        {{ label }}
                    </option></select
                ><select
                    v-model="filters.target_type"
                    aria-label="管理对象类型"
                >
                    <option value="">全部对象类型</option>
                    <option
                        v-for="(label, value) in targetLabels"
                        :key="value"
                        :value="value"
                    >
                        {{ label }}
                    </option>
                </select></template
            >
            <input
                v-if="['audit', 'reports'].includes(kind)"
                v-model="filters.target_id"
                type="number"
                min="1"
                step="1"
                aria-label="对象编号"
                placeholder="对象编号"
                class="admin-target-id"
            />
            <button class="admin-primary" :disabled="loading">查询</button
            ><button
                class="admin-secondary"
                type="button"
                :disabled="loading"
                @click="reset"
            >
                重置</button
            ><button
                v-if="kind === 'accounts' && canEdit(account, kind)"
                class="admin-primary admin-filter-create"
                type="button"
                @click="open()"
            >
                ＋ 新建管理员
            </button>
        </form>
        <div class="admin-table-caption">
            <span>共 {{ total }} 条记录</span
            ><span>{{
                kind === "groups"
                    ? "仅管理群聊名称、成员和状态"
                    : kind === "accounts"
                      ? "仅超级管理员可管理后台账号"
                      : "每页 20 条"
            }}</span>
        </div>
        <p v-if="error" class="admin-error" role="alert">
            {{ error }} <button class="admin-link" @click="load">重试</button>
        </p>
        <p v-else-if="loading && !rows.length" class="admin-empty">
            正在读取记录…
        </p>
        <div v-else class="admin-table-wrap" :aria-busy="loading">
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>编号</th>
                        <template v-if="kind === 'users'"
                            ><th>球友</th>
                            <th>账号邮箱</th>
                            <th>城市 / 位置</th>
                            <th>组织球局</th>
                            <th>账号状态</th>
                            <th>受限功能</th>
                            <th>注册时间</th></template
                        >
                        <template v-else-if="kind === 'posts'"
                            ><th>帖子</th>
                            <th>作者</th>
                            <th>城市</th>
                            <th>展示状态</th>
                            <th>发布时间</th></template
                        >
                        <template v-else-if="kind === 'comments'"
                            ><th>评论内容</th>
                            <th>作者</th>
                            <th>所属帖子</th>
                            <th>展示状态</th>
                            <th>发布时间</th></template
                        >
                        <template v-else-if="kind === 'games'"
                            ><th>球局 / 球场</th>
                            <th>组织者</th>
                            <th>报名</th>
                            <th>状态</th>
                            <th>开打时间</th></template
                        >
                        <template v-else-if="kind === 'groups'"
                            ><th>群聊名称</th>
                            <th>群主</th>
                            <th>成员</th>
                            <th>状态</th>
                            <th>建立时间</th></template
                        >
                        <template v-else-if="kind === 'reports'"
                            ><th>举报对象</th>
                            <th>举报人</th>
                            <th>举报原因</th>
                            <th>状态</th>
                            <th>提交时间</th></template
                        >
                        <template v-else-if="kind === 'accounts'"
                            ><th>后台账号</th>
                            <th>管理员</th>
                            <th>角色</th>
                            <th>状态</th>
                            <th>最近登录</th></template
                        >
                        <template v-else-if="kind === 'audit'"
                            ><th>操作者</th>
                            <th>操作</th>
                            <th>对象</th>
                            <th>原因</th>
                            <th>时间</th></template
                        >
                        <th>操作</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="row in rows" :key="row.id">
                        <td class="admin-id">#{{ row.id }}</td>
                        <template v-if="kind === 'users'"
                            ><td>
                                <strong>{{ row.name }}</strong>
                            </td>
                            <td>{{ row.email }}</td>
                            <td>
                                {{ row.city || "—"
                                }}<small>{{ row.position }}</small>
                            </td>
                            <td>{{ row.games_count }}</td>
                            <td>
                                <span
                                    class="admin-status"
                                    :class="{ danger: row.is_suspended }"
                                    >{{
                                        row.is_suspended ? "已停用" : "正常"
                                    }}</span
                                >
                            </td>
                            <td>
                                {{
                                    row.denied_features.length
                                        ? `${row.denied_features.length} 项受限`
                                        : "全部可用"
                                }}
                            </td>
                            <td>{{ adminDate(row.created_at) }}</td></template
                        >
                        <template v-else-if="kind === 'posts'"
                            ><td class="admin-cell-copy">
                                <strong>{{ row.title }}</strong>
                                <p>{{ row.content }}</p>
                            </td>
                            <td>{{ row.author?.name || "已注销球友" }}</td>
                            <td>{{ row.city || "—" }}</td>
                            <td>
                                <span
                                    class="admin-status"
                                    :class="{ danger: row.is_hidden }"
                                    >{{
                                        row.is_hidden ? "已下架" : "正常展示"
                                    }}</span
                                >
                            </td>
                            <td>{{ adminDate(row.created_at) }}</td></template
                        >
                        <template v-else-if="kind === 'comments'"
                            ><td class="admin-cell-copy">
                                <p>{{ row.content }}</p>
                            </td>
                            <td>{{ row.author?.name || "已注销球友" }}</td>
                            <td>#{{ row.post_id }}</td>
                            <td>
                                <span
                                    class="admin-status"
                                    :class="{ danger: row.is_hidden }"
                                    >{{
                                        row.is_hidden ? "已下架" : "正常展示"
                                    }}</span
                                >
                            </td>
                            <td>{{ adminDate(row.created_at) }}</td></template
                        >
                        <template v-else-if="kind === 'games'"
                            ><td class="admin-cell-copy">
                                <strong>{{ row.title }}</strong><small
                                    >{{ row.city }} ·
                                    {{ row.court_name }}</small
                                >
                            </td>
                            <td>{{ row.organizer?.name || "已注销球友" }}</td>
                            <td>
                                {{ row.signups_count }} / {{ row.capacity }}
                            </td>
                            <td>
                                <span
                                    class="admin-status"
                                    :class="{
                                        danger: row.status === 'cancelled',
                                    }"
                                    >{{ statusLabels[row.status] }}</span
                                >
                            </td>
                            <td>{{ adminDate(row.starts_at) }}</td></template
                        >
                        <template v-else-if="kind === 'groups'"
                            ><td>
                                <strong>{{ row.name }}</strong>
                            </td>
                            <td>{{ row.owner?.name || "已注销球友" }}</td>
                            <td>{{ row.members_count }} 人</td>
                            <td>
                                <span
                                    class="admin-status"
                                    :class="{ danger: row.is_hidden }"
                                    >{{
                                        row.is_hidden ? "已停用" : "正常"
                                    }}</span
                                >
                            </td>
                            <td>{{ adminDate(row.created_at) }}</td></template
                        >
                        <template v-else-if="kind === 'reports'"
                            ><td>
                                {{ metadata.target_types[row.target_type] }} #{{
                                    row.target_id
                                }}<button
                                    v-if="reportTarget(row)"
                                    class="admin-link admin-under-link"
                                    @click="
                                        emit('navigate', reportTarget(row), {
                                            id: row.target_id,
                                        })
                                    "
                                >
                                    查看对象
                                </button>
                            </td>
                            <td>{{ row.reporter?.name || "已注销球友" }}</td>
                            <td class="admin-cell-copy">
                                <p>{{ row.reason }}</p>
                            </td>
                            <td>
                                <span
                                    class="admin-status"
                                    :class="{
                                        warning: row.status === 'pending',
                                    }"
                                    >{{ statusLabels[row.status] }}</span
                                >
                            </td>
                            <td>{{ adminDate(row.created_at) }}</td></template
                        >
                        <template v-else-if="kind === 'accounts'"
                            ><td>
                                <strong>{{ row.username }}</strong><small
                                    v-if="row.id === account.id"
                                    >当前登录</small
                                >
                            </td>
                            <td>{{ row.name }}</td>
                            <td>{{ row.role_label }}</td>
                            <td>
                                <span
                                    class="admin-status"
                                    :class="{ danger: !row.is_on }"
                                    >{{ row.is_on ? "正常" : "已停用" }}</span
                                >
                            </td>
                            <td>
                                {{ adminDate(row.last_login_at) }}
                            </td></template
                        >
                        <template v-else-if="kind === 'audit'"
                            ><td>{{ row.admin_name }}</td>
                            <td>
                                {{ actionLabels[row.action] || row.action }}
                            </td>
                            <td>
                                {{
                                    {
                                        user: "球友",
                                        post: "帖子",
                                        comment: "评论",
                                        game: "球局",
                                        group: "群聊",
                                        report: "举报",
                                        admin: "管理员",
                                        role: "角色",
                                        navigation: "栏目菜单权限",
                                    }[row.target_type]
                                }}
                                #{{ row.target_id }}
                            </td>
                            <td class="admin-cell-copy">
                                <p>{{ row.reason }}</p>
                            </td>
                            <td>{{ adminDate(row.created_at) }}</td></template
                        >
                        <td>
                            <button
                                class="admin-link"
                                :disabled="opening !== null"
                                @click="open(row)"
                            >
                                {{
                                    !canEdit(account, kind, row)
                                        ? "查看详情"
                                        : kind === "users"
                                        ? "管理权限"
                                        : kind === "accounts"
                                          ? "编辑账号"
                                          : kind === "reports" &&
                                              row.status === "pending"
                                            ? "处理举报"
                                            : kind === "audit"
                                              ? "查看记录"
                                              : "查看 / 管理"
                                }}
                            </button>
                        </td>
                    </tr>
                    <tr v-if="!rows.length">
                        <td colspan="10" class="admin-empty">
                            没有符合条件的记录
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <div class="admin-pagination">
            <el-pagination
                v-if="total > 20"
                v-model:current-page="page"
                :page-size="20"
                :total="total"
                :pager-count="5"
                layout="prev, pager, next"
            />
        </div>
    </section>
    <AdminEditor
        v-model="editing"
        :kind="kind"
        :row="selected"
        :metadata="metadata"
        :account="account"
        @saved="load"
        @navigate="(key, query) => emit('navigate', key, query)"
    />
</template>
