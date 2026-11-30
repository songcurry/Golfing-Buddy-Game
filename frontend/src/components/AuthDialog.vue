<script setup>
import { computed, reactive, ref, watch } from "vue";
import { api } from "../api";
const props = defineProps({ modelValue: Boolean });
const emit = defineEmits(["update:modelValue", "authenticated"]);
const mode = ref("login"),
    loading = ref(false),
    error = ref(""),
    formRef = ref();
const form = reactive({
    name: "",
    email: "",
    password: "",
    password_confirmation: "",
    position: "不限",
});
const isRegister = computed(() => mode.value === "register");
const rules = computed(() => ({
    email: [
        { required: true, message: "请输入邮箱", trigger: "blur" },
        { type: "email", message: "邮箱格式不正确", trigger: "blur" },
    ],
    password: [
        { required: true, message: "请输入密码", trigger: "blur" },
        { min: 8, max: 72, message: "密码长度为 8–72 位", trigger: "blur" },
    ],
    ...(isRegister.value
        ? {
              name: [
                  {
                      required: true,
                      message: "请输入球场昵称",
                      trigger: "blur",
                  },
              ],
              password_confirmation: [
                  {
                      validator: (_rule, value, callback) =>
                          callback(
                              value === form.password
                                  ? undefined
                                  : new Error("两次密码不一致"),
                          ),
                      trigger: "blur",
                  },
              ],
          }
        : {}),
}));
watch(mode, () => {
    error.value = "";
    formRef.value?.clearValidate();
});
async function submit() {
    try {
        await formRef.value.validate();
    } catch {
        return;
    }
    loading.value = true;
    error.value = "";
    try {
        const payload = isRegister.value
            ? { ...form }
            : { email: form.email, password: form.password };
        const { data } = await api(`/auth/${mode.value}`, "POST", payload);
        emit("authenticated", data.user);
        emit("update:modelValue", false);
    } catch (failure) {
        error.value = failure.message;
    } finally {
        loading.value = false;
    }
}
function closed() {
    form.password = "";
    form.password_confirmation = "";
    error.value = "";
    formRef.value?.clearValidate();
}
</script>
<template>
    <el-dialog
        :model-value="props.modelValue"
        :title="isRegister ? '认识下一场的球友' : '欢迎回到球场'"
        width="420px"
        class="ballmate-dialog"
        @update:model-value="emit('update:modelValue', $event)"
        @closed="closed"
    >
        <p class="modal-subtitle">
            {{
                isRegister
                    ? "创建账号，找到一起打球的人。"
                    : "登录后，报名下一场好球。"
            }}
        </p>
        <el-segmented
            v-model="mode"
            :options="[
                { label: '登录', value: 'login' },
                { label: '注册', value: 'register' },
            ]"
            block
            class="auth-segment"
        />
        <el-form
            ref="formRef"
            :model="form"
            :rules="rules"
            :validate-on-rule-change="false"
            label-position="top"
            @submit.prevent="submit"
        >
            <el-form-item v-if="isRegister" label="球场昵称" prop="name"
                ><el-input
                    v-model="form.name"
                    maxlength="24"
                    autocomplete="nickname"
            /></el-form-item>
            <el-form-item label="邮箱" prop="email"
                ><el-input
                    v-model="form.email"
                    type="email"
                    maxlength="120"
                    autocomplete="email"
            /></el-form-item>
            <el-form-item label="密码" prop="password"
                ><el-input
                    v-model="form.password"
                    type="password"
                    show-password
                    maxlength="72"
                    :autocomplete="
                        isRegister ? 'new-password' : 'current-password'
                    "
            /></el-form-item>
            <el-form-item
                v-if="isRegister"
                label="确认密码"
                prop="password_confirmation"
                ><el-input
                    v-model="form.password_confirmation"
                    type="password"
                    show-password
                    maxlength="72"
                    autocomplete="new-password"
            /></el-form-item>
            <el-form-item v-if="isRegister" label="擅长位置"
                ><el-select v-model="form.position"
                    ><el-option
                        v-for="position in [
                            '不限',
                            '控球后卫',
                            '得分后卫',
                            '小前锋',
                            '大前锋',
                            '中锋',
                        ]"
                        :key="position"
                        :label="position"
                        :value="position" /></el-select
            ></el-form-item>
            <el-alert
                v-if="error"
                :title="error"
                type="error"
                :closable="false"
                class="form-alert"
            />
            <el-button
                native-type="submit"
                type="primary"
                size="large"
                :loading="loading"
                class="wide"
                >{{
                    isRegister ? "注册，加入球友局" : "登录，一起上场"
                }}</el-button
            >
        </el-form>
    </el-dialog>
</template>
