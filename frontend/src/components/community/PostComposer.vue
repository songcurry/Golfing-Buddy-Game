<script setup>
import { reactive, ref, onBeforeUnmount } from "vue";
import { api } from "../../api";
import GameIcon from "../GameIcon.vue";
import CourtMap from "./CourtMap.vue";
import { categories } from "./community";
import AddressPicker from "../address/AddressPicker.vue";
const props = defineProps({ modelValue: Boolean });
const emit = defineEmits(["update:modelValue", "published"]);
const form = reactive({
    category: "court",
    title: "",
    content: "",
    city: "",
    court_name: "",
    address: "",
});
const location = ref(null),
    photos = ref([]),
    input = ref(),
    loading = ref(false),
    error = ref(""),
    includeLocation = ref(true);
function addFiles(files) {
    error.value = "";
    for (const file of files) {
        if (photos.value.length >= 6) {
            error.value = "每篇帖子最多上传 6 张照片";
            break;
        }
        if (
            !["image/jpeg", "image/png", "image/webp"].includes(file.type) ||
            file.size > 5 * 1024 * 1024
        ) {
            error.value = "请上传 5 MB 以内的 JPG、PNG 或 WebP 照片";
            continue;
        }
        photos.value.push({ file, url: URL.createObjectURL(file) });
    }
    if (input.value) input.value.value = "";
}
function remove(index) {
    URL.revokeObjectURL(photos.value[index].url);
    photos.value.splice(index, 1);
}
function reset() {
    photos.value.forEach((photo) => URL.revokeObjectURL(photo.url));
    photos.value = [];
    Object.assign(form, {
        category: "court",
        title: "",
        content: "",
        city: "",
        court_name: "",
        address: "",
    });
    location.value = null;
    includeLocation.value = true;
    error.value = "";
}
async function submit() {
    if (loading.value) return;
    error.value = "";
    const attachLocation = form.category === "court" || includeLocation.value;
    if (
        attachLocation &&
        (!location.value || !form.court_name.trim() || !form.address.trim())
    ) {
        error.value = "请填写球场名称、地址，并在地图上标记球场位置";
        return;
    }
    const payload = new FormData();
    for (const [key, value] of Object.entries(form)) {
        if (attachLocation || !["court_name", "address"].includes(key))
            payload.append(key, value.trim());
    }
    if (attachLocation) {
        payload.append("latitude", location.value.latitude);
        payload.append("longitude", location.value.longitude);
    }
    photos.value.forEach((photo, index) =>
        payload.append(`images[${index}]`, photo.file),
    );
    loading.value = true;
    try {
        const { data } = await api("/community/posts", "POST", payload);
        emit("update:modelValue", false);
        emit("published", data.id);
        reset();
    } catch (failure) {
        error.value = failure.message;
    } finally {
        loading.value = false;
    }
}
onBeforeUnmount(() =>
    photos.value.forEach((photo) => URL.revokeObjectURL(photo.url)),
);
</script>
<template>
    <el-dialog
        :model-value="props.modelValue"
        title="分享你的篮球生活"
        width="900px"
        class="community-composer ballmate-dialog"
        :close-on-click-modal="!loading"
        :close-on-press-escape="!loading"
        :show-close="!loading"
        @update:model-value="emit('update:modelValue', $event)"
    >
        <form @submit.prevent="submit">
            <fieldset :disabled="loading" class="community-fieldset">
                <div class="composer-grid">
                    <section>
                        <div
                            class="photo-upload"
                            @dragover.prevent
                            @drop.prevent="addFiles($event.dataTransfer.files)"
                        >
                            <div class="upload-heading">
                                <strong>分享照片</strong
                                ><span>{{ photos.length }} / 6</span>
                            </div>
                            <div class="photo-previews">
                                <div
                                    v-for="(photo, index) in photos"
                                    :key="photo.url"
                                    class="photo-preview"
                                >
                                    <img
                                        :src="photo.url"
                                        :alt="`待发布照片 ${index + 1}`"
                                    />
                                    <span v-if="index === 0" class="cover-tag"
                                        >封面</span
                                    >
                                    <button
                                        type="button"
                                        :aria-label="`移除照片 ${index + 1}`"
                                        @click="remove(index)"
                                    >
                                        <GameIcon name="close" />
                                    </button>
                                </div>
                                <button
                                    v-if="photos.length < 6"
                                    type="button"
                                    class="add-photo"
                                    @click="input.click()"
                                >
                                    <GameIcon name="plus" /><span
                                        >添加照片</span
                                    >
                                </button>
                            </div>
                            <input
                                ref="input"
                                type="file"
                                accept="image/jpeg,image/png,image/webp"
                                multiple
                                class="sr-only"
                                aria-label="上传球场照片"
                                @change="addFiles($event.target.files)"
                            />
                            <p class="community-hint">
                                第一张作为封面。最多 6 张，每张不超过 5 MB。
                            </p>
                        </div>
                        <div class="composer-note">
                            <GameIcon name="ball" /><strong
                                >好球场，值得被看见。</strong
                            >
                            <p>
                                分享场地、收费、开放时间，或一次难忘的球场日常。
                            </p>
                        </div>
                    </section>
                    <section class="post-fields">
                        <div class="category-options">
                            <button
                                v-for="(label, value) in categories"
                                :key="value"
                                type="button"
                                :class="{ selected: form.category === value }"
                                @click="form.category = value"
                            >
                                {{ label }}
                            </button>
                        </div>
                        <label
                            >标题<input
                                v-model="form.title"
                                required
                                minlength="2"
                                maxlength="80"
                                placeholder="给这次分享起个标题吧"
                        /></label>
                        <label
                            >正文<textarea
                                v-model="form.content"
                                required
                                maxlength="5000"
                                rows="7"
                                placeholder="球场好不好找？地板、灯光和氛围怎么样？把你的真实体验分享给球友。"
                            ></textarea
                            ><small
                                >{{ form.content.length }} / 5000</small
                            ></label
                        >
                        <label
                            >城市<input
                                v-model="form.city"
                                :required="form.category === 'court'"
                                maxlength="40"
                                placeholder="例如：上海"
                        /></label>
                        <label
                            v-if="form.category !== 'court'"
                            class="location-toggle"
                            ><input
                                v-model="includeLocation"
                                type="checkbox"
                            />添加球场位置</label
                        >
                        <template
                            v-if="form.category === 'court' || includeLocation"
                        >
                            <label
                                >球场名称<input
                                    v-model="form.court_name"
                                    required
                                    maxlength="80"
                                    placeholder="这片球场叫什么？"
                            /></label>
                            <AddressPicker
                                v-model:address="form.address"
                                v-model:city="form.city"
                                :disabled="loading"
                                required
                            />
                            <CourtMap v-model="location" editable />
                            <span v-if="location" class="location-selected"
                                ><GameIcon name="pin" />已标记球场位置</span
                            >
                        </template>
                    </section>
                </div>
                <p v-if="error" class="community-error" role="alert">
                    {{ error }}
                </p>
                <div class="composer-footer">
                    <span>发布你的真实体验，让球友少走弯路。</span
                    ><button
                        type="submit"
                        class="community-primary"
                        :disabled="loading"
                    >
                        {{ loading ? "正在发布…" : "发布帖子" }}
                    </button>
                </div>
            </fieldset>
        </form>
    </el-dialog>
</template>
