<script setup>
import { computed, onMounted, onBeforeUnmount, reactive, ref } from "vue";
import { ElMessage } from "element-plus";
import zhCn from "element-plus/es/locale/lang/zh-cn";
import GameIcon from "./components/GameIcon.vue";
import IconSprite from "./components/IconSprite.vue";
import AdminDashboard from "./AdminDashboard.vue";
import AdminResource from "./AdminResource.vue";
import AdminRoles from "./AdminRoles.vue";
import AdminNavigation from "./AdminNavigation.vue";
import AdminNavTree from "./components/AdminNavTree.vue";
import { flattenNavigation, permittedSection, visibleSections } from "./permissions";
import { adminApi, adminSections } from "./api";
import "./style.css";

const account = ref(null),
    metadata = ref({}),
    booting = ref(true),
    busy = ref(false),
    error = ref("");
const active = ref("overview"),
    searchTarget = ref({}),
    navigationId = ref(0),
    showPassword = ref(false),
    passwordBusy = ref(false),
    passwordError = ref("");
const login = reactive({ username: "", password: "" });
const password = reactive({
    current_password: "",
    password: "",
    password_confirmation: "",
});
const sections = computed(() => metadata.value.navigation_ready
    ? flattenNavigation(metadata.value.navigation || [], adminSections).filter((section) => !section.url)
    : visibleSections(adminSections, account.value));
const navigationTree = computed(() => metadata.value.navigation_ready ? metadata.value.navigation || [] : sections.value);
const current = computed(() =>
    sections.value.find((section) => section.key === active.value),
);
let sessionTimer, refreshing = false;
function applySession(data) {
    account.value = data.admin;
    metadata.value = data.metadata;
    active.value = permittedSection(sections.value, account.value, active.value);
}
async function refreshSession() {
    if (refreshing) return;
    refreshing = true;
    try {
        const { data } = await adminApi("/auth/me");
        if (!data.admin) expired();
        else applySession(data);
    } finally {
        refreshing = false;
    }
}
function checkSession() {
    if (account.value && document.visibilityState === "visible") refreshSession().catch(() => {});
}

function navigate(key, query = {}) {
    if (!sections.value.some((section) => section.key === key)) return;
    active.value = key;
    searchTarget.value = query;
    navigationId.value++;
    window.scrollTo({ top: 0 });
}
function expired() {
    account.value = null;
    showPassword.value = false;
}
async function submit() {
    busy.value = true;
    error.value = "";
    try {
        const { data } = await adminApi("/auth/login", "POST", login);
        active.value = "overview";
        applySession(data);
        login.password = "";
    } catch (failure) {
        error.value = failure.message;
    } finally {
        busy.value = false;
    }
}
async function logout() {
    try {
        await adminApi("/auth/logout", "POST", {});
        expired();
    } catch (failure) {
        ElMessage.error(failure.message);
    }
}
async function changePassword() {
    passwordBusy.value = true;
    passwordError.value = "";
    try {
        await adminApi("/auth/password", "POST", password);
        expired();
        Object.assign(password, {
            current_password: "",
            password: "",
            password_confirmation: "",
        });
        ElMessage.success("密码已更新，请重新登录后台");
    } catch (failure) {
        passwordError.value = failure.message;
    } finally {
        passwordBusy.value = false;
    }
}
onMounted(async () => {
    window.addEventListener("ballmate:admin-unauthorized", expired);
    window.addEventListener("ballmate:admin-permissions-changed", checkSession);
    window.addEventListener("focus", checkSession);
    document.addEventListener("visibilitychange", checkSession);
    sessionTimer = window.setInterval(checkSession, 30000);
    try {
        const { data } = await adminApi("/auth/me");
        applySession(data);
    } catch (failure) {
        error.value = failure.message;
    } finally {
        booting.value = false;
    }
});
onBeforeUnmount(() => {
    window.clearInterval(sessionTimer);
    window.removeEventListener("ballmate:admin-unauthorized", expired);
    window.removeEventListener("ballmate:admin-permissions-changed", checkSession);
    window.removeEventListener("focus", checkSession);
    document.removeEventListener("visibilitychange", checkSession);
});
</script>
<template>
    <el-config-provider :locale="zhCn">
        <IconSprite />
        <div v-if="booting" class="admin-boot">正在打开管理后台…</div>
        <div v-else-if="!account" class="admin-login-page">
            <a class="admin-login-brand" href="/"
                ><GameIcon name="ball" />球友局 <small>管理后台</small></a
            >
            <div class="admin-login-card">
                <span class="admin-kicker">BALLMATE CONSOLE</span>
                <h1>让每一场好球，<br />有序发生。</h1>
                <p>使用独立的管理员账号登录。</p>
                <form @submit.prevent="submit">
                    <label
                        >后台账号<input
                            v-model="login.username"
                            required
                            maxlength="40"
                            autocomplete="username"
                            placeholder="请输入管理员账号"
                    /></label>
                    <label
                        >密码<input
                            v-model="login.password"
                            required
                            type="password"
                            maxlength="72"
                            autocomplete="current-password"
                            placeholder="请输入后台密码"
                    /></label>
                    <p v-if="error" class="admin-error" role="alert">
                        {{ error }}
                    </p>
                    <button class="admin-primary" :disabled="busy">
                        {{ busy ? "正在登录…" : "登录管理后台" }}
                    </button>
                </form>
                <a href="/" class="admin-back-link">← 返回球友局</a>
            </div>
            <p class="admin-login-foot">好球场、好球友、好秩序。</p>
        </div>
        <div v-else class="admin-shell">
            <aside class="admin-sidebar">
                <a href="/admin" class="admin-brand"
                    ><GameIcon name="ball" /><span
                        >球友局<small>管理后台 / CONSOLE</small></span
                    ></a
                >
                <p class="admin-nav-label">平台管理</p>
                <nav aria-label="后台导航">
                    <AdminNavTree :nodes="navigationTree" :active="active" @navigate="navigate" />
                </nav>
                <div class="admin-sidebar-bottom">
                    <span>让热爱，更有秩序。</span><a href="/">打开球友局 ↗</a>
                </div>
            </aside>
            <div class="admin-main">
                <header class="admin-topbar">
                    <span
                        >管理工作台 <small>/ {{ current?.label }}</small></span
                    >
                    <div>
                        <span
                            >{{ account.name
                            }}<small class="admin-role-badge">{{
                                account.role_label
                            }}</small></span
                        ><button
                            @click="
                                showPassword = true;
                                passwordError = '';
                            "
                        >
                            修改密码</button
                        ><button @click="logout">退出</button>
                    </div>
                </header>
                <main class="admin-content">
                    <div class="admin-page-heading">
                        <div>
                            <span class="admin-kicker"
                                >BALLMATE / OPERATIONS</span
                            >
                            <h1>{{ current?.label || '暂无可用菜单' }}</h1>
                            <p>
                                {{
                                    active === "overview"
                                        ? "了解平台动态，让下一场好球顺利发生。"
                                        : active === "users"
                                          ? "管理球友账号状态和各项功能的使用权限。"
                                          : active === "audit"
                                            ? "查看管理记录，追溯每一次调整。"
                                            : active === "navigation"
                                              ? "维护后台栏目、菜单和操作权限 code。"
                                            : active === "roles"
                                              ? "按工作职责配置菜单和操作，再为管理员分配角色。"
                                            : active === "accounts"
                                              ? "后台账号独立管理，按工作需要分配角色。"
                                              : active === "reports"
                                                ? "核实球友反馈，并记录处理结果。"
                                                : "查看内容与状态，所有管理调整均保留操作记录。"
                                }}
                            </p>
                        </div>
                        <a href="/">访问前台 ↗</a>
                    </div>
                    <AdminDashboard
                        v-if="active === 'overview'"
                        :account="account"
                        @navigate="navigate"
                    />
                    <AdminResource
                        v-else-if="current && !['roles', 'navigation'].includes(active)"
                        :key="`${active}-${navigationId}`"
                        :kind="active"
                        :initial-query="searchTarget"
                        :metadata="metadata"
                        :account="account"
                        @navigate="navigate"
                    />
                    <AdminRoles v-else-if="active === 'roles'" :account="account" :metadata="metadata" @changed="refreshSession().catch(() => {})" />
                    <AdminNavigation v-else-if="active === 'navigation'" :account="account" :metadata="metadata" @changed="refreshSession().catch(() => {})" />
                    <section v-else class="admin-panel admin-empty">当前角色尚未分配菜单，请联系超级管理员。</section>
                </main>
            </div>
            <el-dialog
                v-model="showPassword"
                title="修改后台密码"
                width="430px"
                class="ballmate-dialog admin-dialog"
                :close-on-click-modal="!passwordBusy"
                :show-close="!passwordBusy"
            >
                <form class="admin-form" @submit.prevent="changePassword">
                    <label
                        >当前密码<input
                            v-model="password.current_password"
                            required
                            type="password"
                            maxlength="72"
                            autocomplete="current-password" /></label
                    ><label
                        >新密码<input
                            v-model="password.password"
                            required
                            type="password"
                            minlength="12"
                            maxlength="72"
                            autocomplete="new-password" /></label
                    ><label
                        >确认新密码<input
                            v-model="password.password_confirmation"
                            required
                            type="password"
                            minlength="12"
                            maxlength="72"
                            autocomplete="new-password"
                    /></label>
                    <p class="admin-hint">
                        至少 12
                        位。修改后其他后台会话也会退出，请用新密码重新登录。
                    </p>
                    <p v-if="passwordError" class="admin-error" role="alert">
                        {{ passwordError }}
                    </p>
                    <button class="admin-primary" :disabled="passwordBusy">
                        {{ passwordBusy ? "正在保存…" : "更新密码并重新登录" }}
                    </button>
                </form>
            </el-dialog>
        </div>
    </el-config-provider>
</template>
