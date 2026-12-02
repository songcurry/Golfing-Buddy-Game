<script setup>
import {
    defineAsyncComponent,
    onMounted,
    onUnmounted,
    nextTick,
    reactive,
    ref,
} from "vue";
import { ElMessage } from "element-plus";
import zhCn from "element-plus/es/locale/lang/zh-cn";
import { api } from "./api";
import IconSprite from "./components/IconSprite.vue";
import GameIcon from "./components/GameIcon.vue";
import CourtArt from "./components/CourtArt.vue";
import GameCard from "./components/GameCard.vue";
import AuthDialog from "./components/AuthDialog.vue";
import PublishDialog from "./components/PublishDialog.vue";
import GameDetail from "./components/GameDetail.vue";
import PlayerCenter from "./components/PlayerCenter.vue";
import InboxDialog from "./components/InboxDialog.vue";
const CommunityView = defineAsyncComponent(
    () => import("./components/community/CommunityView.vue"),
);
const ChatDialog = defineAsyncComponent(
    () => import("./components/chat/ChatDialog.vue"),
);
const showChat = ref(false),
    chatTarget = ref(null),
    chatUnreadCount = ref(0);
const communityRef = ref();
const activeView = ref("games"),
    showInbox = ref(false),
    unreadCount = ref(0);
let inboxTimer;
async function refreshInbox() {
    if (!user.value) return;
    try {
        const { data } = await api("/notifications/summary");
        unreadCount.value = data.unread_count;
    } catch {
        /* Background polling does not interrupt gameplay. */
    }
}
async function refreshChat() {
    const userId = user.value?.id;
    if (!userId) return;
    try {
        const { data } = await api("/chat/summary");
        if (user.value?.id === userId)
            chatUnreadCount.value = data.unread_count;
    } catch {}
}
function openChat(player = null) {
    withAuth(() => {
        chatTarget.value = player;
        showChat.value = true;
    });
}
function openInbox() {
    withAuth(() => {
        showInbox.value = true;
    });
}
function openPlayer() {
    withAuth(() => {
        activeView.value = "player";
        window.scrollTo({ top: 0, behavior: "smooth" });
    });
}
function openCommunity() {
    activeView.value = "community";
    window.scrollTo({ top: 0, behavior: "smooth" });
}
function updatePlayer(account) {
    user.value = account;
    loadGames();
}

const user = ref(null),
    scope = ref("all"),
    page = ref(1),
    games = ref([]),
    loading = ref(true),
    error = ref("");
const meta = reactive({ total: 0, last_page: 1 }),
    filters = reactive({ city: "", date: null, format: "", intensity: "" });
const showAuth = ref(false),
    showPublish = ref(false),
    detailRef = ref(),
    gamesSection = ref();
let requestId = 0,
    afterLogin = null;
function openGame(id) {
    detailRef.value?.open(id);
}
function openAuth(action = null) {
    afterLogin = action;
    showAuth.value = true;
}
function withAuth(action) {
    if (user.value) return action();
    openAuth(action);
}
function publish() {
    withAuth(() => {
        showPublish.value = true;
    });
}
function scrollToGames() {
    gamesSection.value?.scrollIntoView({ behavior: "smooth", block: "start" });
}
function setScope(value) {
    if (value === "mine" && !user.value) return withAuth(() => setScope(value));
    activeView.value = "games";
    scope.value = value;
    page.value = 1;
    loadGames();
    nextTick(scrollToGames);
}
async function loadGames() {
    const id = ++requestId;
    loading.value = true;
    error.value = "";
    const params = new URLSearchParams();
    for (const [key, value] of Object.entries(filters))
        if (value) params.set(key, String(value).trim());
    params.set("page", page.value);
    if (scope.value === "mine") params.set("scope", "mine");
    try {
        const result = await api(`/games?${params}`);
        if (id !== requestId) return;
        games.value = result.data;
        Object.assign(meta, result.meta);
    } catch (failure) {
        if (id === requestId) error.value = failure.message;
    } finally {
        if (id === requestId) loading.value = false;
    }
}
function search() {
    page.value = 1;
    loadGames();
}
function reset() {
    Object.assign(filters, { city: "", date: null, format: "", intensity: "" });
    search();
}
function changePage(value) {
    page.value = value;
    loadGames();
    scrollToGames();
}
async function authenticated(account) {
    user.value = account;
    refreshInbox();
    refreshChat();
    const action = afterLogin;
    afterLogin = null;
    ElMessage.success(`欢迎，${account.name}`);
    await loadGames();
    if (action) action();
}
async function logout() {
    try {
        await api("/auth/logout", "POST", {});
        clearSession();
        ElMessage.success("已退出登录");
    } catch (failure) {
        ElMessage.error(failure.message);
    }
}
function clearSession() {
    user.value = null;
    unreadCount.value = 0;
    showInbox.value = false;
    showChat.value = false;
    showPublish.value = false;
    showAuth.value = false;
    afterLogin = null;
    chatTarget.value = null;
    chatUnreadCount.value = 0;
    detailRef.value?.close();
    setScope("all");
}
function sessionExpired(event) {
    if (!user.value) return;
    clearSession();
    ElMessage.warning(event.detail.message);
}
async function created(id) {
    ElMessage.success("球局发布成功，邀请球友来报名吧！");
    await loadGames();
    detailRef.value.open(id);
}
onMounted(async () => {
    window.addEventListener("ballmate:session-expired", sessionExpired);
    try {
        const { data } = await api("/me");
        user.value = data.user;
    } catch (failure) {
        ElMessage.error(failure.message);
    }
    await loadGames();
    refreshInbox();
    refreshChat();
    inboxTimer = setInterval(() => {
        if (!document.hidden) {
            refreshInbox();
            refreshChat();
        }
    }, 30000);
});
onUnmounted(() => {
    clearInterval(inboxTimer);
    window.removeEventListener("ballmate:session-expired", sessionExpired);
});
</script>
<template>
    <el-config-provider :locale="zhCn">
        <IconSprite />
        <aside class="sidebar">
            <a class="brand" href="/" aria-label="球友局首页"
                ><span class="brand-icon"><GameIcon name="ball" /></span
                ><span>球友局<small>BALLMATE</small></span></a
            >
            <p class="nav-label">你的篮球生活</p>
            <nav aria-label="主导航">
                <button
                    class="nav-item"
                    :class="{
                        active: activeView === 'games' && scope === 'all',
                    }"
                    @click="setScope('all')"
                >
                    <GameIcon name="search" />发现球局<span>↗</span></button
                ><button
                    class="nav-item"
                    :class="{
                        active: activeView === 'games' && scope === 'mine',
                    }"
                    @click="setScope('mine')"
                >
                    <GameIcon name="calendar" />我的球局
                </button>
                <button
                    class="nav-item community-link"
                    :class="{ active: activeView === 'community' }"
                    @click="openCommunity"
                >
                    <GameIcon name="community" />球友社区
                </button>
                <button class="nav-item" @click="openInbox">
                    <GameIcon name="bell" />消息中心<el-badge
                        v-if="unreadCount"
                        :value="unreadCount"
                        :max="99"
                    />
                </button>
                <button class="nav-item" @click="openChat()">
                    <GameIcon name="comment" />球友聊天<el-badge
                        v-if="chatUnreadCount"
                        :value="chatUnreadCount"
                        :max="99"
                    />
                </button>
                <button
                    class="nav-item"
                    :class="{ active: activeView === 'player' }"
                    @click="openPlayer"
                >
                    <GameIcon name="player" />球员中心
                </button>
            </nav>
            <div class="sidebar-bottom">
                <div class="court-mini" aria-hidden="true">
                    <span></span><i></i>
                </div>
                <p>球场上，总有你的位置。</p>
                <small>FIND YOUR COURT. FIND YOUR CREW.</small>
            </div>
        </aside>
        <div
            class="shell"
            :class="{ 'community-shell': activeView === 'community' }"
        >
            <header class="topbar">
                <span class="topbar-title">LET’S PLAY BASKETBALL</span
                ><span class="mobile-brand">球友局 / BALLMATE</span>
                <div class="account">
                    <button
                        v-if="!user"
                        class="text-button"
                        @click="openAuth()"
                    >
                        登录 / 注册</button
                    ><template v-else
                        ><span class="account-name">{{ user.name }}</span
                        ><button class="text-button muted" @click="logout">
                            退出
                        </button></template
                    ><el-badge
                        v-if="user"
                        :value="chatUnreadCount"
                        :hidden="!chatUnreadCount"
                        :max="99"
                        class="chat-header-badge"
                        ><el-button
                            text
                            circle
                            aria-label="球友聊天"
                            @click="openChat()"
                            ><GameIcon name="comment" /></el-button></el-badge
                    ><el-badge
                        v-if="user"
                        :value="unreadCount"
                        :hidden="!unreadCount"
                        :max="99"
                        class="header-inbox"
                        ><el-button
                            text
                            circle
                            aria-label="消息中心"
                            @click="openInbox"
                            ><GameIcon name="bell" /></el-button></el-badge
                    ><el-button
                        type="primary"
                        class="header-publish"
                        @click="
                            activeView === 'community'
                                ? communityRef?.publish()
                                : publish()
                        "
                        ><GameIcon name="plus" />{{
                            activeView === "community" ? "发布帖子" : "发布球局"
                        }}</el-button
                    >
                </div>
            </header>
            <main>
                <template v-if="activeView === 'games'">
                    <section class="hero">
                        <div class="hero-copy">
                            <span class="eyebrow"
                                ><i></i>少一点等待，多一场好球</span
                            >
                            <h1>好球局，<br />一起<span>上场。</span></h1>
                            <p>
                                找到合适的时间、球场和球友。<br />下一场，等你来打。
                            </p>
                            <button class="button dark" @click="scrollToGames">
                                发现附近球局<GameIcon name="arrow" />
                            </button>
                            <div class="hero-footnote">
                                <span class="dot"></span>热爱篮球，就有共同语言
                            </div>
                        </div>
                        <CourtArt />
                    </section>
                    <section class="principles" aria-label="平台功能">
                        <span
                            ><GameIcon name="pin" /><b>找到你的主场</b
                            >按地点与时间选局</span
                        ><span
                            ><GameIcon name="users" /><b>满员也有机会</b
                            >退出自动候补递补</span
                        ><span
                            ><GameIcon name="check" /><b>每一场都有记录</b
                            >到场签到 · 费用 AA</span
                        >
                    </section>
                    <section ref="gamesSection" class="games-section">
                        <div class="section-heading">
                            <div>
                                <span class="eyebrow muted"
                                    >FIND YOUR NEXT GAME</span
                                >
                                <h2>
                                    {{
                                        scope === "mine"
                                            ? "我的球局"
                                            : "发现球局"
                                    }}<span v-if="!loading && !error"
                                        >{{ meta.total }} 场</span
                                    >
                                </h2>
                            </div>
                            <el-segmented
                                :model-value="scope"
                                :options="[
                                    { label: '全部球局', value: 'all' },
                                    { label: '我的球局', value: 'mine' },
                                ]"
                                @change="setScope"
                            />
                        </div>
                        <form
                            class="filters vue-filters"
                            @submit.prevent="search"
                        >
                            <el-input
                                v-model="filters.city"
                                placeholder="输入城市"
                                maxlength="40"
                                aria-label="按城市筛选"
                                class="city-field"
                                clearable
                                ><template #prefix
                                    ><GameIcon
                                        name="pin" /></template></el-input
                            ><el-date-picker
                                v-model="filters.date"
                                type="date"
                                value-format="YYYY-MM-DD"
                                placeholder="选择日期"
                                aria-label="按日期筛选"
                                class="date-field"
                            /><el-select
                                v-model="filters.format"
                                placeholder="全部场地"
                                clearable
                                aria-label="场地类型"
                                ><el-option
                                    label="半场"
                                    value="half" /><el-option
                                    label="全场"
                                    value="full" /></el-select
                            ><el-select
                                v-model="filters.intensity"
                                placeholder="全部强度"
                                clearable
                                aria-label="活动强度"
                                ><el-option
                                    label="轻松投篮"
                                    value="casual" /><el-option
                                    label="日常对抗"
                                    value="regular" /><el-option
                                    label="认真竞技"
                                    value="competitive" /></el-select
                            ><el-button
                                native-type="submit"
                                class="search-button"
                                ><GameIcon name="search" />查找</el-button
                            ><el-button class="filter-reset" @click="reset"
                                >重置</el-button
                            >
                        </form>
                        <div v-if="loading" class="games-grid">
                            <el-skeleton
                                v-for="index in 3"
                                :key="index"
                                :rows="6"
                                animated
                                class="skeleton-card"
                            />
                        </div>
                        <div v-else-if="error" class="empty-state" role="alert">
                            <div class="empty-ball">
                                <GameIcon name="ball" />
                            </div>
                            <h3>球局暂时加载失败</h3>
                            <p>{{ error }}</p>
                            <el-button @click="loadGames">重新加载</el-button>
                        </div>
                        <div v-else-if="!games.length" class="empty-state">
                            <div class="empty-ball">
                                <GameIcon name="ball" />
                            </div>
                            <h3>
                                {{
                                    scope === "mine"
                                        ? "你的第一场球局，从这里开始"
                                        : "这一场，等你来发起"
                                }}
                            </h3>
                            <p>
                                {{
                                    scope === "mine"
                                        ? "报名感兴趣的球局，或邀请球友组一场。"
                                        : "暂时没有符合条件的球局。换个条件，或自己组一场。"
                                }}
                            </p>
                            <el-button type="primary" @click="publish"
                                >发起球局</el-button
                            >
                        </div>
                        <div v-else class="games-grid">
                            <GameCard
                                v-for="game in games"
                                :key="game.id"
                                :game="game"
                                :user="user"
                                @open="openGame"
                            />
                        </div>
                        <el-pagination
                            v-if="!loading && !error && meta.last_page > 1"
                            :current-page="page"
                            :page-size="15"
                            :total="meta.total"
                            layout="prev, pager, next"
                            class="vue-pagination"
                            @current-change="changePage"
                        />
                    </section>
                    <section class="bottom-callout">
                        <div>
                            <span class="eyebrow muted"
                                >YOUR GAME, YOUR CALL.</span
                            >
                            <h3>还没找到合适的局？自己组一场。</h3>
                            <p>定好时间地点，剩下的交给球友局。</p>
                        </div>
                        <button class="button dark" @click="publish">
                            发起我的球局<GameIcon name="arrow" />
                        </button>
                    </section>
                </template>
                <CommunityView
                    v-else-if="activeView === 'community'"
                    ref="communityRef"
                    :user="user"
                    @login="openAuth"
                    @chat="openChat"
                />
                <PlayerCenter v-else @updated="updatePlayer" @open="openGame" />
            </main>
            <footer>
                <span>球友局 <b>BALLMATE</b></span
                ><span>走出屏幕，球场见。</span>
            </footer>
        </div>
        <nav class="mobile-nav" aria-label="移动导航">
            <button
                :class="{ active: activeView === 'games' && scope === 'all' }"
                @click="setScope('all')"
            >
                <GameIcon name="search" />发现</button
            ><button
                :class="{ active: activeView === 'community' }"
                @click="openCommunity"
            >
                <GameIcon name="community" />社区</button
            ><button
                @click="
                    activeView === 'community'
                        ? communityRef?.publish()
                        : publish()
                "
            >
                <GameIcon name="plus" />{{
                    activeView === "community" ? "发帖" : "建局"
                }}</button
            ><button
                :class="{ active: activeView === 'games' && scope === 'mine' }"
                @click="setScope('mine')"
            >
                <GameIcon name="calendar" />我的球局
            </button>
            <button
                :class="{ active: activeView === 'player' }"
                @click="openPlayer"
            >
                <GameIcon name="player" />球员
            </button>
            <button @click="openChat()">
                <el-badge
                    :value="chatUnreadCount"
                    :hidden="!chatUnreadCount"
                    :max="99"
                    ><GameIcon name="comment" /></el-badge
                >聊天
            </button>
        </nav>
        <InboxDialog
            v-model="showInbox"
            @changed="refreshInbox"
            @open="openGame"
        />
        <AuthDialog v-model="showAuth" @authenticated="authenticated" />
        <ChatDialog
            v-if="user && showChat"
            v-model="showChat"
            :user="user"
            :target-player="chatTarget"
            @changed="refreshChat"
        />
        <PublishDialog v-model="showPublish" @created="created" />
        <GameDetail
            ref="detailRef"
            :user="user"
            @changed="
                () => {
                    loadGames();
                    refreshInbox();
                }
            "
            @login="openAuth"
            @chat="openChat"
        />
    </el-config-provider>
</template>
