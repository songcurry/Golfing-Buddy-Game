<script setup>
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from "vue";
import { ElMessage } from "element-plus";
import { adminApi } from "./api";
import { can } from "./permissions";

const props = defineProps({ account: Object, metadata: Object });
const emit = defineEmits(["changed"]);
const nodes = ref([]), loading = ref(false), error = ref(""), query = ref("");
const visible = ref(false), selected = ref(null), busy = ref(false), formError = ref("");
const labels = { column: "栏目", menu: "菜单", permission: "操作权限" };
const form = reactive({ kind: "column", parent_id: 0, name: "", code: "", view_key: "external", binding: "", url: "", icon: "◇", sort_order: 0, is_enabled: true, reason: "" });
const ready = computed(() => props.metadata.navigation_ready);
const rows = computed(() => {
    const walk = (parentId, depth = 0) => nodes.value.filter((node) => node.parent_id === parentId).flatMap((node) => [{ ...node, depth }, ...walk(node.id, depth + 1)]);
    const tree = walk(0);
    const term = query.value.trim().toLowerCase();
    return term ? tree.filter((node) => `${node.name} ${node.code}`.toLowerCase().includes(term)) : tree;
});
const parents = computed(() => rowsWithoutFilter().filter((node) => node.kind === (form.kind === "permission" ? "menu" : "column") && node.id !== selected.value?.id && !isDescendant(node.id, selected.value?.id)));
const parentMenu = computed(() => nodes.value.find((node) => node.id === form.parent_id));
const bindings = computed(() => (props.metadata.navigation_bindings || []).filter((binding) => binding.view_key === parentMenu.value?.view_key));
const hasChildren = computed(() => selected.value && nodes.value.some((node) => node.parent_id === selected.value.id));
let alive = true;
function rowsWithoutFilter() {
    const walk = (parentId, depth = 0) => nodes.value.filter((node) => node.parent_id === parentId).flatMap((node) => [{ ...node, depth }, ...walk(node.id, depth + 1)]);
    return walk(0);
}
function isDescendant(id, ancestor) {
    if (!ancestor) return false;
    let node = nodes.value.find((node) => node.id === id);
    while (node) {
        if (node.parent_id === ancestor) return true;
        node = nodes.value.find((item) => item.id === node.parent_id);
    }
    return false;
}
async function load() {
    if (!ready.value) return;
    loading.value = true;
    error.value = "";
    try {
        const result = await adminApi("/navigation");
        if (alive) nodes.value = result.data;
    } catch (failure) {
        if (alive) error.value = failure.message;
    } finally {
        if (alive) loading.value = false;
    }
}
function open(row = null, parent = null) {
    selected.value = row;
    Object.assign(form, {
        kind: row?.kind || (parent?.kind === "menu" ? "permission" : parent ? "menu" : "column"),
        parent_id: row?.parent_id ?? parent?.id ?? 0,
        name: row?.name || "", code: row?.code || "", view_key: row?.view_key || "external", binding: row?.binding || "",
        url: row?.url || "", icon: row?.icon || "◇", sort_order: row?.sort_order || 0,
        is_enabled: row ? !!row.is_enabled : true, reason: "",
    });
    formError.value = "";
    visible.value = true;
}
function changeKind() {
    form.parent_id = 0;
    form.binding = "";
}
async function save(removing = false) {
    if (busy.value) return;
    busy.value = true;
    formError.value = "";
    const row = selected.value;
    try {
        const payload = removing ? { reason: form.reason.trim(), updated_at: row.updated_at } : {
            ...form, name: form.name.trim(), code: form.code.trim(), reason: form.reason.trim(),
            view_key: form.kind === "menu" ? form.view_key : "", binding: form.kind === "permission" ? form.binding : "",
            url: form.kind === "menu" && form.view_key === "external" ? form.url.trim() : "",
            ...(row ? { updated_at: row.updated_at } : {}),
        };
        await adminApi(`/navigation${row ? `/${row.id}` : ""}`, removing ? "DELETE" : "POST", payload);
        visible.value = false;
        ElMessage.success(removing ? "配置已删除" : "配置已保存，栏目、菜单与权限已同步更新");
        emit("changed");
        await load();
    } catch (failure) {
        formError.value = failure.message;
    } finally {
        busy.value = false;
    }
}
onMounted(load);
watch(ready, (value) => { if (value) load(); });
onBeforeUnmount(() => { alive = false; });
</script>

<template>
    <section class="admin-panel admin-list-panel">
        <p v-if="!ready" class="admin-empty">栏目菜单配置尚待启用。启用后可在这里维护导航结构与权限 code。</p>
        <template v-else>
            <div class="admin-filter-bar">
                <input v-model="query" aria-label="搜索栏目菜单权限" placeholder="搜索名称 / 权限 code" maxlength="80" />
                <button class="admin-secondary" :disabled="loading" @click="load">刷新</button>
                <button v-if="can(account, 'navigation.create')" class="admin-primary" @click="open()">＋ 新增配置</button>
            </div>
            <div class="admin-table-caption"><span>共 {{ nodes.length }} 项配置</span><span>栏目 → 菜单 → 操作权限 · 数值越小越靠前</span></div>
            <p class="admin-hint">栏目用于导航分组，菜单关联已接入的页面，操作权限通过 code 控制接口。停用栏目会同时停用其下菜单与操作。</p>
            <p v-if="error" class="admin-error" role="alert">{{ error }}</p>
            <p v-else-if="loading && !nodes.length" class="admin-empty">正在读取配置…</p>
            <div v-else class="admin-table-wrap" :aria-busy="loading">
                <table class="admin-table admin-role-table">
                    <thead><tr><th>名称 / 层级</th><th>类型</th><th>权限 code</th><th>关联功能</th><th>排序</th><th>状态</th><th>操作</th></tr></thead>
                    <tbody>
                        <tr v-for="node in rows" :key="node.id">
                            <td><strong :style="{ paddingLeft: `${node.depth * 14}px` }">{{ node.kind === 'column' ? '▸ ' : node.kind === 'menu' ? `${node.icon || '◇'} ` : '· ' }}{{ node.name }}</strong></td>
                            <td>{{ labels[node.kind] }}</td><td><code>{{ node.code }}</code></td>
                            <td>{{ node.kind === 'menu' ? metadata.navigation_views[node.view_key] : node.binding || '—' }}</td>
                            <td>{{ node.sort_order }}</td>
                            <td><span class="admin-status" :class="{ danger: !node.is_enabled }">{{ node.is_enabled ? '启用' : '停用' }}</span></td>
                            <td class="admin-navigation-actions"><button class="admin-link" @click="open(node)">编辑</button><button v-if="node.kind !== 'permission'" class="admin-link" @click="open(null, node)">新增下级</button></td>
                        </tr>
                        <tr v-if="!rows.length"><td colspan="7" class="admin-empty">没有符合条件的配置</td></tr>
                    </tbody>
                </table>
            </div>
        </template>
    </section>
    <el-dialog v-model="visible" :title="`${selected ? '编辑' : '新增'}${labels[form.kind]}`" width="620px" class="ballmate-dialog admin-dialog" :close-on-click-modal="!busy" :close-on-press-escape="!busy" :show-close="!busy">
        <form class="admin-form" @submit.prevent="save()">
            <fieldset class="admin-editor-fields" :disabled="busy">
                <div class="admin-form-grid">
                    <label>配置类型<select v-model="form.kind" :disabled="!!selected" @change="changeKind"><option v-for="(label, key) in labels" :key="key" :value="key">{{ label }}</option></select></label>
                    <label>所属上级<select v-model="form.parent_id" required><option v-if="form.kind !== 'permission'" :value="0">顶级栏目 / 菜单</option><option v-for="parent in parents" :key="parent.id" :value="parent.id">{{ '　'.repeat(parent.depth) }}{{ parent.name }}{{ parent.is_enabled ? '' : '（停用）' }}</option></select></label>
                </div>
                <div class="admin-form-grid"><label>显示名称<input v-model="form.name" required maxlength="40" /></label><label>{{ form.kind === 'column' ? '栏目标识' : '权限 code' }}<input v-model="form.code" required pattern="[a-z][a-z0-9_.:-]{1,79}" maxlength="80" placeholder="例如：content.posts.read" /></label></div>
                <p class="admin-hint">code 全局唯一，以小写字母开头。修改 code 会同步更新角色授权，并让普通管理员的旧会话失效。</p>
                <template v-if="form.kind === 'menu'">
                    <label>关联页面<select v-model="form.view_key" :disabled="!!selected" required><option v-for="(label, key) in metadata.navigation_views" :key="key" :value="key">{{ label }}</option></select></label>
                    <label v-if="form.view_key === 'external'">页面链接<input v-model="form.url" required type="url" maxlength="500" placeholder="https://example.com/page" /></label>
                    <label>菜单图标<input v-model="form.icon" maxlength="8" placeholder="例如：◇" /></label>
                </template>
                <template v-if="form.kind === 'permission'">
                    <label>关联操作<select v-model="form.binding" :disabled="!!selected"><option value="">自定义权限 code</option><option v-for="binding in bindings" :key="binding.value" :value="binding.value">{{ binding.label }}（{{ binding.value }}）</option></select></label>
                    <p class="admin-hint">关联操作用于现有接口校验；自定义 code 可供新增接口使用。操作仍需同时获得所属菜单的查看权限。</p>
                </template>
                <div class="admin-form-grid"><label>显示排序<input v-model.number="form.sort_order" required type="number" min="-9999" max="9999" /></label><label class="admin-check"><input v-model="form.is_enabled" type="checkbox" :disabled="selected?.is_protected" />启用此配置</label></div>
                <p v-if="selected?.is_protected" class="admin-hint">此项是必要的管理配置入口，保持启用。</p>
                <label>本次调整原因<textarea v-model="form.reason" required minlength="2" maxlength="300" rows="3" placeholder="请填写配置调整原因" /></label>
            </fieldset>
            <p v-if="formError" class="admin-error" role="alert">{{ formError }}</p>
            <div class="admin-dialog-actions">
                <button v-if="selected && !selected.is_protected && can(account, 'navigation.delete')" type="button" class="admin-secondary admin-role-delete" :disabled="busy || hasChildren || form.reason.trim().length < 2" @click="save(true)">删除配置</button>
                <button type="button" class="admin-secondary" :disabled="busy" @click="visible = false">取消</button><button class="admin-primary" :disabled="busy">{{ busy ? '正在保存…' : '保存配置' }}</button>
            </div>
            <p v-if="hasChildren" class="admin-hint">删除前请先移动或删除下级配置。</p>
        </form>
    </el-dialog>
</template>
