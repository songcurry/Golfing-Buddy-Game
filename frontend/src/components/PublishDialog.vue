<script setup>
import { computed, nextTick, reactive, ref, watch } from "vue";
import { api } from "../api";
import { tomorrow, toMilliseconds, toDateTimeInput } from "../utils";
import AddressPicker from "./address/AddressPicker.vue";
const props = defineProps({
    modelValue: Boolean,
    game: { type: Object, default: null },
});
const emit = defineEmits(["update:modelValue", "created", "saved", "reload"]);
const editing = computed(() => !!props.game);
const conflicted = ref(false);
const timeFields = ["starts_at", "ends_at", "signup_deadline"];
const initial = () => ({
    title: "",
    city: "",
    court_name: "",
    address: "",
    starts_at: `${tomorrow()} 19:00`,
    ends_at: `${tomorrow()} 21:00`,
    signup_deadline: `${tomorrow()} 18:00`,
    format: "full",
    intensity: "regular",
    capacity: 10,
    estimated_fee: 0,
    description: "",
});
const form = reactive(initial()),
    formRef = ref(),
    loading = ref(false),
    error = ref("");
const rules = Object.fromEntries(
    [
        "title",
        "city",
        "court_name",
        "address",
        "starts_at",
        "ends_at",
        "signup_deadline",
    ].map((key) => [
        key,
        [{ required: true, message: "请填写此项", trigger: "blur" }],
    ]),
);
watch(
    () => props.modelValue,
    async (value) => {
        if (!value) return;
        error.value = "";
        conflicted.value = false;
        if (props.game) {
            for (const key of Object.keys(initial())) {
                form[key] =
                    key === "estimated_fee"
                        ? props.game.estimated_fee_cents / 100
                        : timeFields.includes(key)
                          ? toDateTimeInput(props.game[key])
                          : props.game[key];
            }
        }
        await nextTick();
        formRef.value?.clearValidate();
    },
);
async function submit() {
    if (loading.value || conflicted.value) return;
    try {
        await formRef.value.validate();
    } catch {
        return;
    }
    loading.value = true;
    error.value = "";
    try {
        const payload = {
            ...form,
            estimated_fee_cents: Math.round(Number(form.estimated_fee) * 100),
        };
        delete payload.estimated_fee;
        for (const key of timeFields)
            payload[key] =
                props.game && payload[key] === toDateTimeInput(props.game[key])
                    ? props.game[key]
                    : toMilliseconds(payload[key]);
        if (props.game) payload.updated_at = props.game.updated_at;
        const { data } = await api(
            props.game ? `/games/${props.game.id}` : "/games",
            "POST",
            payload,
        );
        emit("update:modelValue", false);
        emit(props.game ? "saved" : "created", data.id);
        if (!props.game) Object.assign(form, initial());
    } catch (failure) {
        error.value = failure.message;
        conflicted.value = failure.status === 409;
    } finally {
        loading.value = false;
    }
}
</script>
<template>
    <el-dialog
        :model-value="props.modelValue"
        :title="editing ? '编辑球局与改期' : '组一场好球'"
        width="600px"
        class="ballmate-dialog"
        :close-on-click-modal="!loading"
        :close-on-press-escape="!loading"
        :show-close="!loading"
        @update:model-value="emit('update:modelValue', $event)"
    >
        <p class="modal-subtitle">
            {{
                editing
                    ? "调整安排后，正式与候补球友将收到站内通知。时间均为北京时间。"
                    : "你来定时间地点，球友一起上场。时间均为北京时间。"
            }}
        </p>
        <el-form
            ref="formRef"
            :model="form"
            :rules="rules"
            label-position="top"
            @submit.prevent="submit"
        >
            <el-form-item label="球局名称" prop="title"
                ><el-input
                    v-model="form.title"
                    maxlength="60"
                    placeholder="周末晚场，来一场痛快的 5v5"
            /></el-form-item>
            <div class="form-row">
                <el-form-item label="城市" prop="city"
                    ><el-input
                        v-model="form.city"
                        maxlength="40"
                        placeholder="上海" /></el-form-item
                ><el-form-item label="球场名称" prop="court_name"
                    ><el-input v-model="form.court_name" maxlength="80"
                /></el-form-item>
            </div>
            <el-form-item label="球场地址" prop="address"
                ><AddressPicker
                    v-model:address="form.address"
                    v-model:city="form.city"
                    :disabled="loading"
                    required
            /></el-form-item>
            <div class="form-row">
                <el-form-item label="开打时间" prop="starts_at"
                    ><el-date-picker
                        v-model="form.starts_at"
                        type="datetime"
                        value-format="YYYY-MM-DD HH:mm"
                        format="MM-DD HH:mm"
                        placeholder="选择时间" /></el-form-item
                ><el-form-item label="结束时间" prop="ends_at"
                    ><el-date-picker
                        v-model="form.ends_at"
                        type="datetime"
                        value-format="YYYY-MM-DD HH:mm"
                        format="MM-DD HH:mm"
                        placeholder="选择时间"
                /></el-form-item>
            </div>
            <el-form-item label="报名截止" prop="signup_deadline"
                ><el-date-picker
                    v-model="form.signup_deadline"
                    type="datetime"
                    value-format="YYYY-MM-DD HH:mm"
                    format="YYYY-MM-DD HH:mm"
            /></el-form-item>
            <div class="form-row">
                <el-form-item label="场地类型"
                    ><el-select v-model="form.format"
                        ><el-option label="全场" value="full" /><el-option
                            label="半场"
                            value="half" /></el-select></el-form-item
                ><el-form-item label="活动强度"
                    ><el-select v-model="form.intensity"
                        ><el-option
                            label="日常对抗"
                            value="regular" /><el-option
                            label="轻松投篮"
                            value="casual" /><el-option
                            label="认真竞技"
                            value="competitive" /></el-select
                ></el-form-item>
            </div>
            <div class="form-row">
                <el-form-item label="正式名额"
                    ><el-input-number
                        v-model="form.capacity"
                        :min="2"
                        :max="100"
                        controls-position="right" /></el-form-item
                ><el-form-item label="预计人均费用（元）"
                    ><el-input-number
                        v-model="form.estimated_fee"
                        :min="0"
                        :max="10000"
                        :precision="2"
                        controls-position="right"
                /></el-form-item>
            </div>
            <el-form-item label="球局说明"
                ><el-input
                    v-model="form.description"
                    type="textarea"
                    :rows="3"
                    maxlength="2000"
                    placeholder="集合位置、球衣颜色、带球安排…"
            /></el-form-item>
            <p class="form-note">
                {{
                    editing
                        ? "保留现有报名。增加名额会按顺序递补候补；减少名额不能少于正式人数。开打后或已有签到时不可编辑。"
                        : "发布后，组织者也需报名才会占用名额。满员后，球友可加入候补。"
                }}
            </p>
            <el-alert
                v-if="error"
                :title="error"
                type="error"
                :closable="false"
                class="form-alert"
            />
            <el-button
                v-if="conflicted"
                class="wide"
                @click="
                    emit('update:modelValue', false);
                    emit('reload');
                "
                >放弃草稿，载入最新信息</el-button
            >
            <el-button
                native-type="submit"
                type="primary"
                size="large"
                :loading="loading"
                :disabled="conflicted"
                class="wide publish-submit"
                >{{ editing ? "保存修改并通知球友" : "发布球局" }}</el-button
            >
        </el-form>
    </el-dialog>
</template>
