<script setup>
import { computed, reactive, ref, watch } from "vue";
import { ElMessage, ElMessageBox } from "element-plus";
import { can, canEdit } from "./permissions";
import {
    adminApi,
    adminDate,
    adminSections,
    actionLabels,
    statusLabels,
} from "./api";
const props = defineProps({
    modelValue: Boolean,
    kind: String,
    row: Object,
    metadata: Object,
    account: Object,
});
const emit = defineEmits(["update:modelValue", "saved", "navigate"]);
const visible = computed({
    get: () => props.modelValue,
    set: (value) => emit("update:modelValue", value),
});
const form = reactive({}),
    busy = ref(false),
    error = ref("");
const contentKind = computed(() =>
    ["posts", "comments", "groups"].includes(props.kind),
);
const readOnly = computed(
    () =>
        !canEdit(props.account, props.kind, props.row),
);
const title = computed(() =>
    props.kind === "accounts"
        ? props.row
            ? "编辑管理员账号"
            : "新建管理员账号"
        : {
              users: "球友账号与权限",
              posts: "帖子详情与管理",
              comments: "评论详情与管理",
              games: "球局详情与管理",
              groups: "群聊成员与管理",
              reports: "举报详情与处理",
              audit: "操作记录",
          }[props.kind],
);
const ownAccount = computed(
    () => props.kind === "accounts" && props.row?.id === props.account.id,
);
const targetType = computed(
    () =>
        ({
            users: "user",
            posts: "post",
            comments: "comment",
            games: "game",
            groups: "group",
            reports: "report",
            accounts: "admin",
        })[props.kind],
);
const reportDestination = computed(() => {
    const key = {
        post: "posts",
        comment: "comments",
        game: "games",
        group: "groups",
    }[props.row?.target_type];
    const section = adminSections.find((item) => item.key === key);
    return section && can(props.account, section.key)
        ? key
        : null;
});
watch(
    () => props.modelValue,
    (value) => {
        if (!value) return;
        error.value = "";
        const row = props.row || {};
        Object.assign(form, {
            name: row.name || "",
            username: row.username || "",
            position: row.position || "不限",
            login_enabled: !row.is_suspended,
            allowed_features: Object.keys(props.metadata.features || {}).filter(
                (key) => !(row.denied_features || []).includes(key),
            ),
            is_hidden: !!row.is_hidden,
            role: row.role || "moderator",
            is_on: row.is_on === undefined ? true : !!row.is_on,
            password: "",
            password_confirmation: "",
            reason: "",
            status: "resolved",
            resolution_note: "",
        });
    },
);
const fieldLabels = {
    name: "昵称",
    username: "后台账号",
    role: "管理员角色",
    is_on: "账号启用",
    is_suspended: "停用登录",
    denied_features: "受限功能",
    reason: "原因",
    is_hidden: "下架 / 停用",
    status: "状态",
    resolution_note: "处理说明",
    target_type: "举报类型",
    target_id: "对象编号",
    sessions_revoked: "已撤销旧会话",
    code: "角色标识",
    description: "职责说明",
    permissions_json: "菜单与操作权限",
    is_enabled: "角色启用",
};
function displayValue(key, value) {
    if (key === "role") return props.metadata.roles?.[value] || value;
    if (key === "permissions_json") {
        const labels = Object.fromEntries((props.metadata.permission_catalog || []).flatMap((section) => [[section.key, `${section.label}（查看）`], ...Object.entries(section.actions)]));
        return value.map((permission) => labels[permission] || permission).join("、") || "无权限";
    }
    if (key === "denied_features")
        return (
            value
                .map((key) => props.metadata.features[key] || key)
                .join("、") || "无"
        );
    if (typeof value === "boolean" || key === "is_on")
        return value ? "是" : "否";
    if (key === "status") return statusLabels[value] || value;
    if (key === "target_type")
        return props.metadata.target_types[value] || value;
    return String(value ?? "—");
}
async function save() {
    if (busy.value || readOnly.value) return;
    if (props.kind === "games") {
        try {
            await ElMessageBox.confirm(
                "取消后，正式和候补报名将一并取消，球友会收到站内通知。",
                "确认取消球局",
                {
                    confirmButtonText: "取消球局并通知",
                    cancelButtonText: "返回",
                    type: "warning",
                },
            );
        } catch {
            return;
        }
    }
    busy.value = true;
    error.value = "";
    try {
        const row = props.row,
            section = adminSections.find((item) => item.key === props.kind);
        let endpoint = `${section.endpoint}${row ? `/${row.id}` : ""}`,
            payload;
        if (props.kind === "users")
            payload = {
                name: form.name.trim(),
                position: form.position,
                is_suspended: !form.login_enabled,
                denied_features: Object.keys(props.metadata.features).filter(
                    (key) => !form.allowed_features.includes(key),
                ),
                reason: form.reason.trim(),
                updated_at: row.updated_at,
                access_version: row.access_version,
            };
        else if (contentKind.value)
            payload = {
                is_hidden: form.is_hidden,
                reason: form.reason.trim(),
                control_version: row.control_version,
            };
        else if (props.kind === "games") {
            endpoint += "/cancel";
            payload = {
                reason: form.reason.trim(),
                updated_at: row.updated_at,
            };
        } else if (props.kind === "reports")
            payload = {
                status: form.status,
                resolution_note: form.resolution_note.trim(),
                updated_at: row.updated_at,
            };
        else if (props.kind === "accounts") {
            payload = {
                username: form.username.trim(),
                name: form.name.trim(),
                role: form.role,
                is_on: form.is_on,
                reason: form.reason.trim(),
                ...(row ? { updated_at: row.updated_at } : {}),
                ...(form.password
                    ? {
                          password: form.password,
                          password_confirmation: form.password_confirmation,
                      }
                    : {}),
            };
        }
        await adminApi(endpoint, "POST", payload);
        visible.value = false;
        emit("saved");
        ElMessage.success("已保存管理操作");
    } catch (failure) {
        error.value = failure.message;
    } finally {
        busy.value = false;
    }
}
</script>
<template>
    <el-dialog
        v-model="visible"
        :title="title"
        width="720px"
        class="admin-dialog"
        append-to-body
        :close-on-click-modal="!busy"
        :close-on-press-escape="!busy"
        :show-close="!busy"
    >
        <form class="admin-form" @submit.prevent="save">
            <p v-if="readOnly && kind !== 'audit'" class="admin-hint">当前为只读详情。</p>
            <fieldset class="admin-editor-fields" :disabled="readOnly || busy">
            <template v-if="kind === 'users' && row">
                <div class="admin-detail-strip">
                    <span>球友 #{{ row.id }}</span
                    ><span>{{ row.email }}</span
                    ><span>注册于 {{ adminDate(row.created_at) }}</span>
                </div>
                <div class="admin-form-grid">
                    <label
                        >昵称<input
                            v-model="form.name"
                            required
                            maxlength="24" /></label
                    ><label
                        >擅长位置<select v-model="form.position">
                            <option
                                v-for="item in [
                                    '不限',
                                    '控球后卫',
                                    '得分后卫',
                                    '小前锋',
                                    '大前锋',
                                    '中锋',
                                ]"
                                :key="item"
                            >
                                {{ item }}
                            </option>
                        </select></label
                    >
                </div>
                <label class="admin-check"
                    ><input
                        v-model="form.login_enabled"
                        type="checkbox"
                    />允许账号登录</label
                >
                <p class="admin-hint">
                    停用后，已有登录会话将在后续请求中失效。球友发布的历史内容会保留。
                </p>
                <h3>允许使用的功能</h3>
                <div class="admin-permission-grid">
                    <label
                        v-for="(label, key) in metadata.features"
                        :key="key"
                        class="admin-check"
                        ><input
                            v-model="form.allowed_features"
                            type="checkbox"
                            :value="key"
                        />{{ label }}</label
                    >
                </div>
                <p v-if="row.reason" class="admin-hint">
                    上次调整：{{ row.reason }}
                </p>
            </template>
            <template v-if="contentKind && row">
                <div class="admin-detail-strip">
                    <span>#{{ row.id }}</span
                    ><span>{{
                        kind === "groups"
                            ? `群主：${row.owner?.name || "已注销球友"}`
                            : `作者：${row.author?.name || "已注销球友"}`
                    }}</span
                    ><span>{{ adminDate(row.created_at) }}</span>
                </div>
                <h3>{{ row.title || row.name || `评论 #${row.id}` }}</h3>
                <p v-if="row.content" class="admin-content-preview">
                    {{ row.content }}
                </p>
                <div v-if="row.images?.length" class="admin-post-photos">
                    <a
                        v-for="image in row.images"
                        :key="image.url"
                        :href="image.url"
                        target="_blank"
                        rel="noopener"
                        ><img :src="image.url" alt="帖子照片"
                    /></a>
                </div>
                <p v-if="row.court_name" class="admin-hint">
                    {{ row.court_name }} · {{ row.address }}
                </p>
                <p v-if="row.post_id" class="admin-hint">
                    所属帖子 #{{ row.post_id }}
                </p>
                <template v-if="kind === 'groups'"
                    ><h3>当前群成员（{{ row.members?.length || 0 }} 人）</h3>
                    <div class="admin-member-chips">
                        <span
                            v-for="(member, index) in row.members"
                            :key="member.user?.id || index"
                            >{{ member.user?.name || "已注销球友"
                            }}<small v-if="member.is_owner">群主</small></span
                        >
                    </div></template
                >
                <label
                    >管理状态<select v-model="form.is_hidden">
                        <option :value="false">
                            {{ kind === "groups" ? "正常使用" : "正常展示" }}
                        </option>
                        <option :value="true">
                            {{ kind === "groups" ? "停用群聊" : "下架内容" }}
                        </option>
                    </select></label
                >
                <p class="admin-hint">
                    {{
                        kind === "groups"
                            ? "停用后群成员无法收发和读取该群消息；恢复后可继续使用。"
                            : "下架后内容不再公开展示，数据和照片保留，可在后台恢复。用户自行删除的内容不能从这里恢复。"
                    }}
                </p>
                <p v-if="row.moderation_reason" class="admin-hint">
                    上次调整：{{ row.moderation_reason }}
                </p>
            </template>
            <template v-if="kind === 'games' && row"
                ><div class="admin-detail-strip">
                    <span>球局 #{{ row.id }}</span
                    ><span>{{ statusLabels[row.status] }}</span
                    ><span>组织者：{{ row.organizer?.name }}</span>
                </div>
                <h3>{{ row.title }}</h3>
                <p class="admin-content-preview">
                    {{ row.city }} · {{ row.court_name }}<br />{{ row.address
                    }}<br />{{ adminDate(row.starts_at) }} —
                    {{ adminDate(row.ends_at) }}
                </p>
                <p v-if="row.description" class="admin-content-preview">
                    {{ row.description }}
                </p>
                <div class="admin-detail-strip">
                    <span>正式名额 {{ row.capacity }}</span
                    ><span
                        >预计人均 ¥{{
                            (row.estimated_fee_cents / 100).toFixed(2)
                        }}</span
                    ><span
                        >实际总费用 ¥{{
                            (row.actual_cost_cents / 100).toFixed(2)
                        }}</span
                    >
                </div>
                <h3>报名名单</h3>
                <div class="admin-member-chips">
                    <span v-for="signup in row.signups" :key="signup.id"
                        >{{ signup.user?.name || "已注销球友"
                        }}<small
                            >{{ statusLabels[signup.status]
                            }}{{
                                signup.checked_in_at ? " · 已签到" : ""
                            }}</small
                        ></span
                    >
                </div>
                <p v-if="row.status !== 'open'" class="admin-hint">
                    该球局已{{
                        row.status === "cancelled" ? "取消" : "结束"
                    }}，保留报名与费用历史记录。
                </p></template
            >
            <template v-if="kind === 'reports' && row"
                ><div class="admin-detail-strip">
                    <span>举报 #{{ row.id }}</span
                    ><span
                        >{{ metadata.target_types[row.target_type] }} #{{
                            row.target_id
                        }}</span
                    ><span>{{ adminDate(row.created_at) }}</span>
                </div>
                <h3>举报理由</h3>
                <p class="admin-content-preview">{{ row.reason }}</p>
                <template v-if="row.status === 'pending'"
                    ><label
                        >处理结果<select v-model="form.status">
                            <option value="resolved">已核实并处理</option>
                            <option value="dismissed">不予处理</option>
                        </select></label
                    ><label
                        >处理说明<textarea
                            v-model="form.resolution_note"
                            required
                            minlength="2"
                            maxlength="500"
                            rows="4"
                            placeholder="说明核实情况及采取的措施"
                        />
                    </label>
                    <p class="admin-hint">
                        内容下架或球局取消请先在对应管理页面执行，再记录处理结果。
                    </p></template
                ><template v-else
                    ><p>处理结果：{{ statusLabels[row.status] }}</p>
                    <p class="admin-content-preview">
                        {{ row.resolution_note }}
                    </p>
                    <small>{{ adminDate(row.resolved_at) }}</small></template
                ></template
            >
            <template v-if="kind === 'accounts'"
                ><div class="admin-form-grid">
                    <label
                        >后台账号<input
                            v-model="form.username"
                            required
                            pattern="[a-zA-Z][a-zA-Z0-9_.-]{2,39}"
                            maxlength="40"
                            autocomplete="off" /></label
                    ><label
                        >显示名称<input
                            v-model="form.name"
                            required
                            maxlength="32"
                    /></label>
                </div>
                <label
                    >管理员角色<select
                        v-model="form.role"
                        :disabled="ownAccount"
                    >
                        <option
                            v-for="(label, key) in metadata.roles"
                            :key="key"
                            :value="key"
                        >
                            {{ label }}
                        </option>
                    </select></label
                >
                <p class="admin-hint">
                    按职责选择已启用的角色。具体可见菜单和操作由“角色权限”统一配置；超级管理员保留完整权限。
                </p>
                <label class="admin-check"
                    ><input
                        v-model="form.is_on"
                        type="checkbox"
                        :disabled="ownAccount"
                    />启用该后台账号</label
                ><template v-if="!ownAccount"
                    ><div class="admin-form-grid">
                        <label
                            >{{ row ? "重置密码（留空保留）" : "登录密码"
                            }}<input
                                v-model="form.password"
                                :required="!row"
                                type="password"
                                minlength="12"
                                maxlength="72"
                                autocomplete="new-password" /></label
                        ><label
                            >确认密码<input
                                v-model="form.password_confirmation"
                                :required="!!form.password"
                                type="password"
                                minlength="12"
                                maxlength="72"
                                autocomplete="new-password"
                        /></label>
                    </div>
                    <p class="admin-hint">
                        密码至少 12
                        位。重置密码、停用账号或更改角色后，原有后台会话会失效。
                    </p></template
                >
                <p v-else class="admin-hint">
                    不能停用自己或更改自己的角色。修改本人密码请使用右上角入口。
                </p></template
            >
            </fieldset>
            <template v-if="kind === 'audit' && row"
                ><div class="admin-detail-strip">
                    <span>{{ row.admin_name }}</span><span>{{
                        actionLabels[row.action] || row.action
                    }}</span
                    ><span>{{ adminDate(row.created_at) }}</span>
                </div>
                <p class="admin-content-preview">{{ row.reason }}</p>
                <div class="admin-form-grid">
                    <section
                        v-for="(snapshot, label) in {
                            调整前: row.before_json,
                            调整后: row.after_json,
                        }"
                        :key="label"
                    >
                        <h3>{{ label }}</h3>
                        <dl class="admin-audit-fields">
                            <template
                                v-for="(value, key) in snapshot"
                                :key="key"
                                ><dt>{{ fieldLabels[key] || key }}</dt>
                                <dd>
                                    {{ displayValue(key, value) }}
                                </dd></template
                            >
                            <dd v-if="!Object.keys(snapshot).length">—</dd>
                        </dl>
                    </section>
                </div></template
            >
            <div v-if="row && targetType" class="admin-detail-links">
                <button
                    v-if="kind === 'reports' && reportDestination"
                    type="button"
                    class="admin-link"
                    :disabled="busy"
                    @click="
                        emit('navigate', reportDestination, {
                            id: row.target_id,
                        })
                    "
                >
                    打开举报对象 →
                </button>
                <button
                    v-if="
                        ['posts', 'comments', 'games', 'groups'].includes(
                            kind,
                        ) && can(account, 'reports')
                    "
                    type="button"
                    class="admin-link"
                    :disabled="busy"
                    @click="
                        emit('navigate', 'reports', {
                            target_type: targetType,
                            target_id: row.id,
                        })
                    "
                >
                    查看相关举报 →
                </button>
                <button
                    v-if="can(account, 'audit')"
                    type="button"
                    class="admin-link"
                    :disabled="busy"
                    @click="
                        emit('navigate', 'audit', {
                            target_type: targetType,
                            target_id: row.id,
                        })
                    "
                >
                    查看操作记录 →
                </button>
            </div>
            <label v-if="!readOnly && kind !== 'reports'"
                >本次调整原因<textarea
                    v-model="form.reason"
                    required
                    minlength="2"
                    maxlength="300"
                    rows="3"
                    placeholder="请填写具体原因，便于后续追溯"
                />
            </label>
            <p v-if="error" class="admin-error" role="alert">{{ error }}</p>
            <div class="admin-dialog-actions">
                <button
                    class="admin-secondary"
                    type="button"
                    :disabled="busy"
                    @click="visible = false"
                >
                    {{ readOnly ? "关闭" : "取消" }}</button><button
                    v-if="!readOnly"
                    class="admin-primary"
                    :class="{ 'admin-danger': kind === 'games' }"
                    :disabled="busy"
                >
                    {{
                        busy
                            ? "正在保存…"
                            : kind === "games"
                              ? "取消球局并通知球友"
                              : "保存管理操作"
                    }}
                </button>
            </div>
        </form>
    </el-dialog>
</template>
