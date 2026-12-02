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
import { api } from "../../api";
import GameIcon from "../GameIcon.vue";
import PostComposer from "./PostComposer.vue";
import PostDetail from "./PostDetail.vue";
import { categories, countText } from "./community";
import "./community.css";
const props = defineProps({ user: { type: Object, default: null } });
const emit = defineEmits(["login", "chat"]);
const columnCount = ref(2);
function resizeColumns() {
    columnCount.value =
        window.innerWidth > 1100
            ? 5
            : window.innerWidth > 900
              ? 4
              : window.innerWidth > 600
                ? 3
                : 2;
}
const posts = ref([]),
    loading = ref(true),
    error = ref(""),
    scope = ref("all"),
    category = ref(""),
    page = ref(1),
    total = ref(0),
    showComposer = ref(false),
    detail = ref(),
    busy = ref(0);
const filters = reactive({ q: "", city: "" });
const columns = computed(() => {
    const result = Array.from({ length: columnCount.value }, () => []);
    const heights = Array(columnCount.value).fill(0);
    for (const post of posts.value) {
        const index = heights.indexOf(Math.min(...heights));
        result[index].push(post);
        const image = post.images[0];
        heights[index] +=
            (image
                ? Math.min(1.65, Math.max(0.75, image.height / image.width))
                : post.category === "daily"
                  ? 1
                  : 1.25) + 0.35;
    }
    return result;
});
let requestId = 0;
function withAuth(action) {
    if (props.user) action();
    else emit("login", action);
}
function publish() {
    withAuth(() => (showComposer.value = true));
}
function setScope(value) {
    if (value !== "all" && !props.user) return withAuth(() => setScope(value));
    scope.value = value;
    page.value = 1;
    load();
}
function search() {
    page.value = 1;
    load();
}
function chooseCategory(value) {
    category.value = value;
    search();
}
async function load() {
    const current = ++requestId;
    loading.value = true;
    error.value = "";
    const params = new URLSearchParams({ page: page.value });
    if (scope.value !== "all") params.set("scope", scope.value);
    if (category.value) params.set("category", category.value);
    if (filters.q.trim()) params.set("q", filters.q.trim());
    if (filters.city.trim()) params.set("city", filters.city.trim());
    try {
        const response = await api(`/community/posts?${params}`);
        if (current !== requestId) return;
        if (page.value > response.meta.last_page) {
            page.value = response.meta.last_page;
            await load();
            return;
        }
        posts.value = response.data;
        total.value = response.meta.total;
    } catch (failure) {
        if (current === requestId) error.value = failure.message;
    } finally {
        if (current === requestId) loading.value = false;
    }
}
async function like(post) {
    if (!props.user) return withAuth(() => like(post));
    if (busy.value) return;
    busy.value = post.id;
    try {
        const { data } = await api(
            `/community/posts/${post.id}/likes`,
            "POST",
            { active: !post.is_liked },
        );
        Object.assign(post, data);
        const currentPost = posts.value.find((item) => item.id === post.id);
        if (currentPost) Object.assign(currentPost, data);
    } catch (failure) {
        ElMessage.error(failure.message);
    } finally {
        busy.value = 0;
    }
}
function changed(post) {
    const existing = posts.value.find((item) => item.id === post.id);
    if (existing) Object.assign(existing, post);
    if (scope.value === "saved" && !post.is_saved) load();
}
function published(id) {
    ElMessage.success("发布成功，让更多球友发现你的分享");
    scope.value = "all";
    category.value = "";
    filters.q = "";
    filters.city = "";
    page.value = 1;
    load();
    detail.value.open(id);
}
watch(() => props.user?.id, load);
onMounted(() => {
    resizeColumns();
    window.addEventListener("resize", resizeColumns);
    load();
});
onBeforeUnmount(() => window.removeEventListener("resize", resizeColumns));
defineExpose({ publish });
</script>
<template>
    <section class="community-view">
        <header class="community-heading">
            <div>
                <span class="community-kicker">ON & OFF THE COURT</span>
                <h1>球友社区<span class="community-dot"></span></h1>
                <p>发现好球场，也记录你的篮球生活。</p>
            </div>
            <button class="community-primary" @click="publish">
                <GameIcon name="plus" />发布帖子
            </button>
        </header>
        <div class="community-toolbar">
            <nav class="community-scopes" aria-label="帖子范围">
                <button
                    v-for="(label, value) in {
                        all: '发现',
                        saved: '我的收藏',
                        mine: '我的帖子',
                    }"
                    :key="value"
                    :class="{ active: scope === value }"
                    @click="setScope(value)"
                >
                    {{ label }}
                </button>
            </nav>
            <form class="community-search" @submit.prevent="search">
                <GameIcon name="search" /><input
                    v-model="filters.q"
                    maxlength="80"
                    aria-label="搜索帖子"
                    placeholder="搜球场、攻略、篮球生活"
                /><button type="submit" aria-label="搜索">搜索</button>
            </form>
        </div>
        <div class="community-filter-row">
            <nav class="community-categories" aria-label="帖子分类">
                <button
                    :class="{ active: !category }"
                    @click="chooseCategory('')"
                >
                    全部</button
                ><button
                    v-for="(label, value) in categories"
                    :key="value"
                    :class="{ active: category === value }"
                    @click="chooseCategory(value)"
                >
                    {{ label }}
                </button>
            </nav>
            <form class="community-city" @submit.prevent="search">
                <GameIcon name="pin" /><input
                    v-model="filters.city"
                    aria-label="社区城市"
                    maxlength="40"
                    placeholder="全部城市"
                /><button type="submit">筛选</button>
            </form>
        </div>
        <div v-if="error" class="community-state">
            <GameIcon name="comment" />
            <h2>暂时没能加载帖子</h2>
            <p>{{ error }}</p>
            <button class="community-primary" @click="load">重新加载</button>
        </div>
        <div v-else-if="loading" class="community-feed" aria-label="帖子加载中">
            <div v-for="n in 8" :key="n" class="post-card skeleton-card">
                <el-skeleton :rows="2" animated
                    ><template #template
                        ><el-skeleton-item
                            variant="image"
                            :style="{
                                height: n % 2 ? '280px' : '220px',
                                borderRadius: '16px',
                            }" /><el-skeleton-item
                            variant="h3"
                            style="
                                width: 75%;
                                margin-top: 12px;
                            " /><el-skeleton-item
                            variant="text"
                            style="width: 50%; margin-top: 10px" /></template
                ></el-skeleton>
            </div>
        </div>
        <template v-else
            ><div
                v-if="posts.length"
                class="community-feed masonry-feed"
                :style="{ '--feed-columns': columnCount }"
            >
                <div
                    v-for="(column, index) in columns"
                    :key="index"
                    class="community-column"
                >
                    <article
                        v-for="post in column"
                        :key="post.id"
                        class="post-card"
                    >
                        <button
                            class="post-cover-button"
                            :aria-label="`查看帖子：${post.title}`"
                            @click="detail.open(post.id)"
                        >
                            <div
                                v-if="post.images.length"
                                class="post-cover"
                                :style="{
                                    aspectRatio: `${post.images[0].width} / ${post.images[0].height}`,
                                }"
                            >
                                <img
                                    :src="post.images[0].url"
                                    :alt="post.title"
                                    loading="lazy"
                                /><span
                                    v-if="post.images.length > 1"
                                    class="post-image-count"
                                    >{{ post.images.length }} 张</span
                                ><span
                                    v-if="post.court_name"
                                    class="post-cover-location"
                                    ><GameIcon name="pin" />{{
                                        post.city || post.court_name
                                    }}</span
                                >
                            </div>
                            <div
                                v-else
                                class="post-no-photo"
                                :class="post.category"
                            >
                                <span>{{ categories[post.category] }}</span
                                ><GameIcon name="ball" /><strong>{{
                                    post.title
                                }}</strong
                                ><small>{{ post.content.slice(0, 55) }}</small>
                            </div></button
                        ><button
                            class="post-card-title"
                            @click="detail.open(post.id)"
                        >
                            {{ post.title }}
                        </button>
                        <div class="post-card-meta">
                            <span class="post-card-author"
                                ><span class="community-avatar small">{{
                                    post.author?.name?.slice(0, 1) || "球"
                                }}</span
                                ><span>{{
                                    post.author?.name || "球友"
                                }}</span></span
                            ><button
                                class="post-card-like"
                                :class="{ liked: post.is_liked }"
                                :aria-label="`点赞：${post.title}`"
                                :aria-pressed="post.is_liked"
                                :disabled="!!busy"
                                @click="like(post)"
                            >
                                <GameIcon name="heart" />{{
                                    countText(post.likes_count)
                                }}
                            </button>
                        </div>
                    </article>
                </div>
            </div>
            <div v-else class="community-state">
                <GameIcon :name="scope === 'saved' ? 'star' : 'comment'" />
                <h2>
                    {{
                        scope === "saved"
                            ? "把喜欢的球场收藏在这里"
                            : scope === "mine"
                              ? "第一篇分享，从这里开始"
                              : "还没有发现相关分享"
                    }}
                </h2>
                <p>
                    {{
                        scope === "saved"
                            ? "浏览帖子时点亮星星，下次找球场更方便。"
                            : "分享你常去的球场，或换个关键词看看。"
                    }}
                </p>
                <button class="community-primary" @click="publish">
                    发布一篇帖子
                </button>
            </div>
            <el-pagination
                v-if="total > 15"
                :current-page="page"
                :page-size="15"
                :total="total"
                layout="prev, pager, next"
                class="vue-pagination"
                @current-change="
                    (value) => {
                        page = value;
                        load();
                    }
                "
        /></template>
        <p
            v-if="!loading && !error && posts.length"
            class="community-feed-note"
        >
            每一份真实分享，都让下一场球更值得期待。
        </p>
    </section>
    <PostComposer v-model="showComposer" @published="published" />
    <PostDetail
        ref="detail"
        :user="user"
        @login="(action) => emit('login', action)"
        @changed="changed"
        @deleted="load"
        @chat="(player) => emit('chat', player)"
    />
</template>
