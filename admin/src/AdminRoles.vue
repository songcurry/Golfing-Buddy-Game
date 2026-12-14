<script setup>
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from "vue";
import { ElMessage } from "element-plus";
import { adminApi, adminDate } from "./api";
import { can } from "./permissions";

const props = defineProps({ account: Object, metadata: Object });
const emit = defineEmits(["changed"]);
const rows = ref([]), total = ref(0), page = ref(1), query = ref("");
const loading = ref(false), error = ref(""), opening = ref(null);
const visible = ref(false), selected = ref(null), busy = ref(false), formError = ref("");
const form = reactive({ code: "", name: "", description: "", permissions: [], is_enabled: true, reason: "" });
const catalog = computed(() => props.metadata.permission_catalog || []);
const fixed = computed(() => selected.value?.code === "owner");
const ready = computed(() => props.metadata.role_management_ready);
const assignable = computed(() => catalog.value.filter((section) => !section.owner_only));
let alive = true, requestId = 0;

async function load() {
    if (!ready.value) return;
    const id = ++requestId;
    loading.value = true;
    error.value = "";
    try {
        const result = await adminApi(`/roles?${new URLSearchParams({ q: query.value.trim(), page: page.value })}`);
        if (!alive || id !== requestId) return;
        rows.value = result.data;
        total.value = result.meta.total;
    } catch (failure) {
        if (alive && id === requestId) error.value = failure.message;
    } finally {
        if (alive && id === requestId) loading.value = false;
    }
}
function search() { page.value = 1; load(); }
function paginate(value) { page.value = value; load(); }
async function open(row = null) {
    if (opening.value !== null) return;
    opening.value = row?.id || 0;
    try {
        const role = row ? (await adminApi(`/roles/${row.id}`)).data : null;
        if (!alive) return;
        selected.value = role;
        Object.assign(form, { code: role?.code || "", name: role?.name || "", description: role?.description || "", permissions: [...(role?.permissions || [])], is_enabled: role ? !!role.is_enabled : true, reason: "" });
        formError.value = "";
        visible.value = true;
    } catch (failure) {
        ElMessage.error(failure.message);
    } finally {
        if (alive) opening.value = null;
    }
}
function menuChanged(section, enabled) {
    const related = [section.key, ...Object.keys(section.actions)];
    form.permissions = form.permissions.filter((key) => !related.includes(key));
    if (enabled) form.permissions.push(section.key);
}
function actionChanged(section, key, enabled) {
    form.permissions = form.permissions.filter((permission) => permission !== key);
    if (enabled) form.permissions = [...new Set([...form.permissions, section.key, key])];
}
function selectPermissions(withActions) {
    form.permissions = assignable.value.flatMap((section) => [section.key, ...(withActions ? Object.keys(section.actions) : [])]);
}
function menuCount(role) { return catalog.value.filter((section) => role.permissions.includes(section.key)).length; }
async function save(removing = false) {
    if (busy.value || fixed.value) return;
    busy.value = true;
    formError.value = "";
    try {
        const role = selected.value;
        const payload = removing ? { reason: form.reason.trim(), updated_at: role.updated_at } : {
            name: form.name.trim(), description: form.description.trim(), is_enabled: form.is_enabled,
            permissions: form.permissions, reason: form.reason.trim(),
            ...(role ? { updated_at: role.updated_at } : { code: form.code.trim() }),
        };
        await adminApi(`/roles${role ? `/${role.id}` : ""}`, removing ? "DELETE" : "POST", payload);
        visible.value = false;
        ElMessage.success(removing ? "角色已删除" : "角色已保存，相关账号重新登录后使用新权限");
        emit("changed");
        await load();
    } catch (failure) {
        formError.value = failure.message;
    } finally {
        busy.value = false;
    }
}
onMounted(load);
watch(ready, (enabled) => { if (enabled) load(); });
onBeforeUnmount(() => { alive = false; requestId++; });
</script>

<template>
    <section class="admin-panel admin-list-panel">
        <p v-if="!ready" class="admin-empty">角色管理尚待启用。启用后可在这里配置菜单与操作权限。</p>
        <template v-else>
            <form class="admin-filter-bar" @submit.prevent="search">
                <input v-model="query" aria-label="搜索角色" placeholder="搜索角色名称 / 标识" maxlength="80" />
                <button class="admin-primary" :disabled="loading">查询</button>
                <button v-if="can(account, 'roles.create')" class="admin-secondary" type="button" :disabled="opening !== null" @click="open()">＋ 新建角色</button>
            </form>
            <div class="admin-table-caption"><span>共 {{ total }} 个角色</span><span>先配置角色，再到“管理员账号”分配</span></div>
            <p class="admin-hint">菜单决定可查看的页面，操作权限决定可执行的管理动作。管理员账号与角色配置由超级管理员负责。</p>
            <p v-if="error" class="admin-error" role="alert">{{ error }} <button class="admin-link" @click="load">重试</button></p>
            <p v-else-if="loading && !rows.length" class="admin-empty">正在读取角色…</p>
            <div v-else class="admin-table-wrap" :aria-busy="loading">
                <table class="admin-table admin-role-table">
                    <thead><tr><th>角色</th><th>职责说明</th><th>权限范围</th><th>已分配账号</th><th>状态</th><th>更新时间</th><th>操作</th></tr></thead>
                    <tbody>
                        <tr v-for="role in rows" :key="role.id">
                            <td><strong>{{ role.name }}</strong><small>{{ role.code }}{{ role.is_builtin ? ' · 内置' : '' }}</small></td>
                            <td class="admin-cell-copy"><p>{{ role.description || '—' }}</p></td>
                            <td>{{ role.code === 'owner' ? '全部菜单与操作' : `${menuCount(role)} 个菜单 · ${role.permissions.length - menuCount(role)} 项操作` }}</td>
                            <td>{{ role.accounts_count }} 个</td>
                            <td><span class="admin-status" :class="{ danger: !role.is_enabled }">{{ role.is_enabled ? '已启用' : '已停用' }}</span></td>
                            <td>{{ adminDate(role.updated_at) }}</td>
                            <td><button class="admin-link" :disabled="opening !== null" @click="open(role)">{{ role.code === 'owner' ? '查看权限' : '配置权限' }}</button></td>
                        </tr>
                        <tr v-if="!rows.length"><td colspan="7" class="admin-empty">没有符合条件的角色</td></tr>
                    </tbody>
                </table>
            </div>
            <div class="admin-pagination"><el-pagination v-if="total > 20" :current-page="page" :page-size="20" :total="total" layout="prev, pager, next" @current-change="paginate" /></div>
        </template>
    </section>
    <el-dialog v-model="visible" :title="fixed ? '超级管理员权限' : selected ? '配置角色权限' : '新建角色'" width="760px" class="ballmate-dialog admin-dialog" :close-on-click-modal="!busy" :close-on-press-escape="!busy" :show-close="!busy">
        <form class="admin-form" @submit.prevent="save()">
            <fieldset class="admin-editor-fields" :disabled="fixed || busy">
                <div class="admin-form-grid">
                    <label>角色名称<input v-model="form.name" required maxlength="32" placeholder="例如：球局运营" /></label>
                    <label>角色标识<input v-model="form.code" :disabled="!!selected" required pattern="[a-z][a-z0-9_]{1,19}" maxlength="20" placeholder="例如：game_operator" /></label>
                </div>
                <p class="admin-hint">标识以小写字母开头，使用 2–20 位字母、数字或下划线，创建后保持固定。</p>
                <label>职责说明<textarea v-model="form.description" maxlength="200" rows="2" placeholder="说明该角色负责的管理工作" /></label>
                <label class="admin-check"><input v-model="form.is_enabled" type="checkbox" />启用角色</label>
                <div class="admin-permission-heading"><h3>菜单与操作权限</h3><div v-if="!fixed"><button type="button" class="admin-link" @click="selectPermissions(false)">全部只读</button><button type="button" class="admin-link" @click="selectPermissions(true)">全选</button><button type="button" class="admin-link" @click="form.permissions = []">清空</button></div></div>
                <p class="admin-hint">只勾选菜单即可查看；勾选操作会同时开启对应菜单。</p>
                <div class="admin-role-matrix">
                    <div class="admin-role-matrix-header"><span>可见菜单 / 查看详情</span><span>允许操作</span></div>
                    <div v-for="section in catalog" :key="section.key" class="admin-role-matrix-row" :class="{ locked: section.owner_only && !fixed }">
                        <div><small v-if="section.column_path?.length" class="admin-hint">{{ section.column_path.join(' / ') }}</small><label class="admin-check"><input type="checkbox" :checked="form.permissions.includes(section.key)" :disabled="section.owner_only" @change="menuChanged(section, $event.target.checked)" />{{ section.label }}</label><code class="admin-permission-code">{{ section.key }}</code></div>
                        <div class="admin-role-actions">
                            <span v-if="section.owner_only && !fixed" class="admin-hint">仅超级管理员</span>
                            <div v-for="(label, key) in section.owner_only && !fixed ? {} : section.actions" :key="key"><label class="admin-check"><input type="checkbox" :checked="form.permissions.includes(key)" @change="actionChanged(section, key, $event.target.checked)" />{{ label }}</label><code class="admin-permission-code">{{ key }}</code></div>
                            <span v-if="!Object.keys(section.actions).length" class="admin-hint">查看即可使用</span>
                        </div>
                    </div>
                </div>
                <template v-if="!fixed"><p class="admin-hint">保存后，使用该角色的管理员需重新登录。停用角色后，该角色的账号将无法登录。删除前须先为所有关联账号更换角色。</p><label>本次调整原因<textarea v-model="form.reason" required minlength="2" maxlength="300" rows="2" placeholder="记录调整原因，便于追溯" /></label></template>
            </fieldset>
            <p v-if="fixed" class="admin-hint">超级管理员拥有固定完整权限，负责账号和角色配置。</p>
            <p v-if="formError" class="admin-error" role="alert">{{ formError }}</p>
            <div class="admin-dialog-actions">
                <button v-if="selected && !selected.is_builtin && can(account, 'roles.delete')" type="button" class="admin-secondary admin-role-delete" :disabled="busy || selected.accounts_count > 0 || form.reason.trim().length < 2" @click="save(true)">删除角色</button>
                <button type="button" class="admin-secondary" :disabled="busy" @click="visible = false">{{ fixed ? '关闭' : '取消' }}</button>
                <button v-if="!fixed" class="admin-primary" :disabled="busy">{{ busy ? '正在保存…' : '保存角色权限' }}</button>
            </div>
        </form>
    </el-dialog>
</template>
