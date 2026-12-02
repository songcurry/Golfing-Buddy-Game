<script setup>
import { computed, ref, watch } from "vue";
import { ElMessage, ElMessageBox } from "element-plus";
import { api } from "../../api";
import GameIcon from "../GameIcon.vue";
import CourtMap from "./CourtMap.vue";
import ReportButton from "../ReportButton.vue";
import { categories, postDate, countText } from "./community";
const props = defineProps({ user: { type: Object, default: null } });
const emit = defineEmits(["login", "changed", "deleted", "chat"]);
const visible = ref(false),
    post = ref(null),
    loading = ref(false),
    error = ref(""),
    photo = ref(0),
    busy = ref(""),
    commentText = ref(""),
    comments = ref([]),
    commentsLoading = ref(false),
    commentsError = ref(""),
    commentsPage = ref(1),
    commentsTotal = ref(0);
let requestId = 0,
    commentsRequestId = 0;
const position = computed(() =>
    post.value?.latitude == null
        ? null
        : { latitude: post.value.latitude, longitude: post.value.longitude },
);
async function open(id) {
    const current = ++requestId;
    visible.value = true;
    loading.value = true;
    error.value = "";
    post.value = null;
    photo.value = 0;
    commentText.value = "";
    comments.value = [];
    commentsTotal.value = 0;
    try {
        const { data } = await api(`/community/posts/${id}`);
        if (current !== requestId) return;
        post.value = data;
        loadComments(1);
    } catch (failure) {
        if (current === requestId) error.value = failure.message;
    } finally {
        if (current === requestId) loading.value = false;
    }
}
async function loadComments(page = 1) {
    const id = post.value.id,
        current = ++commentsRequestId;
    commentsLoading.value = true;
    commentsError.value = "";
    try {
        const response = await api(
            `/community/posts/${id}/comments?page=${page}`,
        );
        if (current !== commentsRequestId || post.value?.id !== id) return;
        comments.value = response.data;
        commentsPage.value = page;
        commentsTotal.value = response.meta.total;
    } catch (failure) {
        if (current === commentsRequestId)
            commentsError.value = failure.message;
    } finally {
        if (current === commentsRequestId) commentsLoading.value = false;
    }
}
async function react(type) {
    if (!props.user) {
        emit("login", () => open(post.value.id));
        return;
    }
    if (busy.value) return;
    busy.value = type;
    try {
        const { data } = await api(
            `/community/posts/${post.value.id}/${type}`,
            "POST",
            {
                active: !(type === "likes"
                    ? post.value.is_liked
                    : post.value.is_saved),
            },
        );
        Object.assign(post.value, data);
        emit("changed", post.value);
    } catch (failure) {
        ElMessage.error(failure.message);
    } finally {
        busy.value = "";
    }
}
async function comment() {
    if (!props.user) {
        emit("login", () => open(post.value.id));
        return;
    }
    if (busy.value || !commentText.value.trim()) return;
    busy.value = "comment";
    try {
        await api(`/community/posts/${post.value.id}/comments`, "POST", {
            content: commentText.value.trim(),
        });
        commentText.value = "";
        post.value.comments_count++;
        emit("changed", post.value);
        await loadComments(1);
    } catch (failure) {
        ElMessage.error(failure.message);
    } finally {
        busy.value = "";
    }
}
async function removeComment(comment) {
    if (busy.value) return;
    try {
        await ElMessageBox.confirm("确定删除这条评论吗？", "删除评论", {
            type: "warning",
            confirmButtonText: "删除",
            cancelButtonText: "保留",
        });
    } catch {
        return;
    }
    busy.value = "delete-comment";
    try {
        await api(
            `/community/posts/${post.value.id}/comments/${comment.id}`,
            "DELETE",
        );
        post.value.comments_count = Math.max(0, post.value.comments_count - 1);
        emit("changed", post.value);
        await loadComments(
            comments.value.length === 1 && commentsPage.value > 1
                ? commentsPage.value - 1
                : commentsPage.value,
        );
    } catch (failure) {
        ElMessage.error(failure.message);
    } finally {
        busy.value = "";
    }
}
async function removePost() {
    if (busy.value) return;
    try {
        await ElMessageBox.confirm(
            "确定删除这篇帖子吗？删除后其他球友将无法浏览。",
            "删除帖子",
            {
                type: "warning",
                confirmButtonText: "删除",
                cancelButtonText: "保留",
            },
        );
    } catch {
        return;
    }
    busy.value = "delete";
    try {
        await api(`/community/posts/${post.value.id}`, "DELETE");
        visible.value = false;
        emit("deleted", post.value.id);
        ElMessage.success("帖子已删除");
    } catch (failure) {
        ElMessage.error(failure.message);
    } finally {
        busy.value = "";
    }
}
watch(
    () => props.user?.id,
    async () => {
        if (!visible.value || !post.value) return;
        const id = post.value.id;
        try {
            const { data } = await api(`/community/posts/${id}`);
            if (post.value?.id === id) {
                post.value = data;
                emit("changed", data);
            }
        } catch {}
    },
);
defineExpose({
    open,
    close: () => {
        visible.value = false;
        requestId++;
        commentsRequestId++;
    },
});
</script>
<template>
    <el-dialog
        v-model="visible"
        width="1080px"
        class="community-detail"
        :show-close="false"
        :close-on-click-modal="!busy"
        :close-on-press-escape="!busy"
        align-center
    >
        <template #header
            ><span class="sr-only">帖子详情</span
            ><button
                class="post-close"
                aria-label="关闭帖子详情"
                :disabled="!!busy"
                @click="visible = false"
            >
                <GameIcon name="close" /></button
        ></template>
        <el-skeleton v-if="loading" :rows="10" animated />
        <p v-else-if="error" class="community-error" role="alert">
            {{ error }}
        </p>
        <div v-else-if="post" class="post-detail-grid">
            <section class="post-gallery">
                <template v-if="post.images.length">
                    <img
                        class="post-main-photo"
                        :src="post.images[photo].url"
                        :alt="`${post.title}，照片 ${photo + 1}`"
                    />
                    <span class="photo-counter"
                        >{{ photo + 1 }} / {{ post.images.length }}</span
                    >
                    <button
                        v-if="photo > 0"
                        class="gallery-prev"
                        aria-label="上一张照片"
                        @click="photo--"
                    >
                        ‹
                    </button>
                    <button
                        v-if="photo < post.images.length - 1"
                        class="gallery-next"
                        aria-label="下一张照片"
                        @click="photo++"
                    >
                        ›
                    </button>
                    <div v-if="post.images.length > 1" class="photo-dots">
                        <button
                            v-for="(_, index) in post.images"
                            :key="index"
                            :class="{ active: photo === index }"
                            :aria-label="`查看照片 ${index + 1}`"
                            @click="photo = index"
                        ></button>
                    </div>
                </template>
                <div v-else class="post-text-cover">
                    <GameIcon name="ball" /><span>{{
                        categories[post.category]
                    }}</span
                    ><strong>{{ post.title }}</strong
                    ><small>球友局 · 记录你的篮球生活</small>
                </div>
            </section>
            <section class="post-discussion">
                <header class="post-author">
                    <span class="community-avatar">{{
                        post.author?.name?.slice(0, 1) || "球"
                    }}</span>
                    <div>
                        <strong>{{ post.author?.name || "球友" }}</strong><small
                            >{{ postDate(post.created_at) }} ·
                            {{ post.city || "篮球生活" }}</small
                        >
                    </div>
                    <button
                        v-if="post.author && !post.is_author"
                        class="community-text-button chat-author-button"
                        :disabled="!!busy"
                        @click="emit('chat', post.author)"
                    >
                        <GameIcon name="comment" />私聊
                    </button>
                    <button
                        v-if="post.is_author"
                        class="community-text-button"
                        :disabled="!!busy"
                        @click="removePost"
                    >
                        删除
                    </button>
                    <ReportButton
                        v-if="!post.is_author"
                        target-type="post"
                        :target-id="post.id"
                        :user="user"
                        :disabled="!!busy"
                        @login="emit('login')"
                    />
                </header>
                <div class="post-scroll">
                    <h2>{{ post.title }}</h2>
                    <p class="post-content">{{ post.content }}</p>
                    <span class="post-topic"
                        ># {{ categories[post.category] }}</span
                    >
                    <div v-if="post.court_name" class="post-location">
                        <GameIcon name="pin" />
                        <div>
                            <strong>{{ post.court_name }}</strong>
                            <p>{{ post.city }} · {{ post.address }}</p>
                        </div>
                    </div>
                    <CourtMap v-if="position" :model-value="position" />
                    <section class="post-comments">
                        <h3>
                            评论 <span>{{ post.comments_count }}</span>
                        </h3>
                        <p v-if="commentsError" class="community-error">
                            {{ commentsError }}
                            <button
                                class="community-text-button"
                                @click="loadComments(commentsPage)"
                            >
                                重试
                            </button>
                        </p>
                        <el-skeleton
                            v-else-if="commentsLoading"
                            :rows="3"
                            animated
                        /><template v-else
                            ><p v-if="!comments.length" class="comments-empty">
                                还没有评论，聊聊你的看法吧。
                            </p>
                            <article
                                v-for="item in comments"
                                :key="item.id"
                                class="post-comment"
                            >
                                <span class="community-avatar small">{{
                                    item.author?.name?.slice(0, 1) || "球"
                                }}</span>
                                <div>
                                    <strong
                                        >{{ item.author?.name || "球友"
                                        }}<span
                                            v-if="item.user_id === post.user_id"
                                            >作者</span
                                        ></strong
                                    >
                                    <p>{{ item.content }}</p>
                                    <small>{{
                                        postDate(item.created_at)
                                    }}</small>
                                </div>
                                <ReportButton
                                    v-if="!item.is_author"
                                    target-type="comment"
                                    :target-id="item.id"
                                    :user="user"
                                    :disabled="!!busy"
                                    @login="emit('login')"
                                />
                                <button
                                    v-if="item.is_author"
                                    class="community-text-button"
                                    :disabled="!!busy"
                                    @click="removeComment(item)"
                                >
                                    删除
                                </button>
                            </article>
                            <el-pagination
                                v-if="commentsTotal > 15"
                                :current-page="commentsPage"
                                :page-size="15"
                                :total="commentsTotal"
                                layout="prev, next"
                                small
                                @current-change="loadComments"
                        /></template>
                    </section>
                </div>
                <footer class="post-interactions">
                    <div class="post-action-row">
                        <button
                            :class="{ liked: post.is_liked }"
                            :aria-pressed="post.is_liked"
                            aria-label="点赞帖子"
                            :disabled="!!busy"
                            @click="react('likes')"
                        >
                            <GameIcon name="heart" />{{
                                countText(post.likes_count)
                            }}</button
                        ><button
                            :class="{ saved: post.is_saved }"
                            :aria-pressed="post.is_saved"
                            aria-label="收藏帖子"
                            :disabled="!!busy"
                            @click="react('favorites')"
                        >
                            <GameIcon name="star" />{{
                                countText(post.favorites_count)
                            }}</button
                        ><span
                            ><GameIcon name="comment" />{{
                                countText(post.comments_count)
                            }}</span
                        >
                    </div>
                    <form class="comment-form" @submit.prevent="comment">
                        <input
                            v-model="commentText"
                            maxlength="500"
                            aria-label="写评论"
                            :placeholder="
                                user
                                    ? '说点什么，和球友聊聊…'
                                    : '登录后，和球友聊聊…'
                            "
                            :readonly="!user || !!busy"
                            @click="!user && emit('login', () => open(post.id))"
                        /><button
                            type="submit"
                            class="community-primary"
                            :disabled="
                                !!busy || (!!user && !commentText.trim())
                            "
                        >
                            {{ busy === "comment" ? "发送中" : "发送" }}
                        </button>
                    </form>
                </footer>
            </section>
        </div>
    </el-dialog>
</template>
