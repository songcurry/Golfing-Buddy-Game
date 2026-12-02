<script setup>
import { computed, onMounted, onBeforeUnmount, ref, watch } from "vue";
import {
    addressPrefix,
    loadRegions,
    peekRegions,
    regionCity,
    virtualRegion,
} from "./regions";

const props = defineProps({
    address: { type: String, default: "" },
    city: { type: String, default: "" },
    disabled: Boolean,
    required: Boolean,
});
const emit = defineEmits(["update:address", "update:city"]);
const labels = ["省份", "城市/地区", "区/县", "镇/街道", "村/社区"];
const path = ref([]),
    options = ref([[], [], [], [], []]);
const detail = ref(props.address),
    loadingLevel = ref(-1),
    restoring = ref(false),
    error = ref("");
const busy = computed(() => loadingLevel.value >= 0);
const prefix = computed(() => addressPrefix(path.value));
const fullAddress = computed(() =>
    [prefix.value, detail.value.trim()].filter(Boolean).join(" "),
);
let generation = 0,
    emittedAddress = props.address;

function updateAddress() {
    emittedAddress = fullAddress.value;
    emit("update:address", emittedAddress);
}

async function choose(index, code) {
    const current = ++generation;
    loadingLevel.value = -1;
    restoring.value = false;
    path.value = path.value.slice(0, index);
    for (let next = index + 1; next < 5; next++) options.value[next] = [];
    const region = options.value[index].find((item) => item.code === code);
    if (region) path.value.push(region);
    emit("update:city", regionCity(path.value));
    updateAddress();
    error.value = "";
    if (!region || region.leaf || index === 4) return;
    const cached = peekRegions(region.code);
    if (cached !== undefined) {
        options.value[index + 1] = cached;
        return;
    }
    loadingLevel.value = index + 1;
    try {
        const rows = await loadRegions(region.code);
        if (current === generation) options.value[index + 1] = rows;
    } catch {
        if (current === generation)
            error.value = "下级地区暂时无法加载，可重试或直接填写地址。";
    } finally {
        if (current === generation) loadingLevel.value = -1;
    }
}

async function restore(address = props.address) {
    const current = ++generation;
    loadingLevel.value = 0;
    restoring.value = true;
    error.value = "";
    path.value = [];
    options.value = [[], [], [], [], []];
    detail.value = address || "";
    let remaining = (address || "").trim();
    try {
        let rows = await loadRegions();
        for (let index = 0; index < 5; index++) {
            if (current !== generation) return;
            options.value[index] = rows;
            let selected = [...rows]
                .sort((a, b) => b.name.length - a.name.length)
                .find((item) => remaining.startsWith(item.name));
            if (selected)
                remaining = remaining.slice(selected.name.length).trimStart();
            else if (path.value.length) {
                for (const item of rows.filter(
                    (item) =>
                        virtualRegion(item.name) ||
                        item.name === path.value.at(-1).name,
                )) {
                    const children = await loadRegions(item.code);
                    if (current !== generation) return;
                    if (
                        children.some((child) =>
                            remaining.startsWith(child.name),
                        )
                    ) {
                        selected = item;
                        break;
                    }
                }
            }
            if (!selected) break;
            path.value.push(selected);
            detail.value = remaining;
            if (selected.leaf || index === 4) break;
            loadingLevel.value = index + 1;
            rows = await loadRegions(selected.code);
        }
    } catch {
        if (current === generation)
            error.value = "地址库暂时无法加载，可重试或直接填写详细地址。";
    } finally {
        if (current === generation) {
            loadingLevel.value = -1;
            restoring.value = false;
        }
    }
}

watch(
    () => props.address,
    (value) => {
        if (value !== emittedAddress) {
            emittedAddress = value;
            restore(value);
        }
    },
);
onMounted(() => restore());
onBeforeUnmount(() => generation++);
</script>
<template>
    <div class="address-picker" :aria-busy="busy">
        <div class="address-region-grid">
            <label v-for="(label, index) in labels" :key="label">
                <span>{{ label }}</span>
                <select
                    :value="path[index]?.code || ''"
                    :aria-label="label"
                    :disabled="disabled || !options[index].length"
                    @change="choose(index, $event.target.value)"
                >
                    <option value="">
                        {{
                            loadingLevel === index
                                ? "正在加载…"
                                : `请选择${label}`
                        }}
                    </option>
                    <option
                        v-for="region in options[index]"
                        :key="region.code"
                        :value="region.code"
                    >
                        {{ region.name }}
                    </option>
                </select>
            </label>
        </div>
        <p v-if="error" class="address-load-error" role="alert">
            {{ error }}
            <button
                type="button"
                :disabled="disabled || busy"
                @click="restore()"
            >
                重试
            </button>
        </p>
        <p v-else class="address-hint">
            可选到镇街、村社区；未收录的地点可直接填写。
        </p>
        <label class="address-detail-label">
            <span>{{ prefix ? "补充门牌 / 球场入口" : "详细地址" }}</span>
            <input
                v-model="detail"
                :required="required && !prefix"
                :disabled="disabled || restoring"
                maxlength="160"
                :aria-label="prefix ? '补充门牌或球场入口' : '详细地址'"
                :placeholder="
                    prefix
                        ? '例如：村委会旁篮球场、南门集合（选填）'
                        : '也可直接填写完整地址、门牌和集合位置'
                "
                @input="updateAddress"
            />
        </label>
        <p v-if="prefix" class="address-preview">{{ fullAddress }}</p>
        <p
            v-if="fullAddress.length > 160"
            class="address-load-error"
            role="alert"
        >
            完整地址不能超过 160 字，请缩短补充说明。
        </p>
    </div>
</template>
<style scoped>
.address-picker {
    width: 100%;
    min-width: 0;
}
.address-region-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 10px;
}
.address-region-grid label:last-child {
    grid-column: 1 / -1;
}
.address-picker label {
    display: flex;
    flex-direction: column;
    gap: 6px;
    font-size: 12px;
    line-height: 1.5;
    color: #626c57;
    min-width: 0;
}
.address-picker select,
.address-picker input {
    width: 100%;
    min-width: 0;
    min-height: 40px;
    padding: 9px 11px;
    border: 1px solid var(--el-border-color);
    border-radius: 7px;
    background: #fff;
    color: var(--ink);
    font: inherit;
    font-size: 13px;
}
.address-picker select:disabled {
    background: #f6f7f2;
    color: #9a9f91;
    cursor: not-allowed;
}
.address-hint,
.address-preview,
.address-load-error {
    margin: 9px 0 12px;
    font-size: 11px;
    line-height: 1.7;
}
.address-hint {
    color: #929889;
}
.address-preview {
    margin-bottom: 0;
    color: #657d51;
    overflow-wrap: anywhere;
}
.address-load-error {
    color: #a04530;
}
.address-load-error button {
    border: 0;
    background: none;
    color: #a04530;
    padding: 0 4px;
    text-decoration: underline;
}
</style>
