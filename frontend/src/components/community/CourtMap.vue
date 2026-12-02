<script setup>
import { onMounted, onBeforeUnmount, ref, watch } from "vue";
import L from "leaflet";
import "leaflet/dist/leaflet.css";
const props = defineProps({
    modelValue: { type: Object, default: null },
    editable: Boolean,
});
const emit = defineEmits(["update:modelValue"]);
const host = ref(),
    error = ref(""),
    locating = ref(false),
    latitude = ref(""),
    longitude = ref("");
let map,
    marker,
    observer,
    alive = true;
function select(lat, lng) {
    if (
        !Number.isFinite(lat) ||
        !Number.isFinite(lng) ||
        Math.abs(lat) > 85 ||
        Math.abs(lng) > 180
    ) {
        error.value = "请输入有效的位置坐标";
        return;
    }
    error.value = "";
    emit("update:modelValue", {
        latitude: Number(lat.toFixed(7)),
        longitude: Number(lng.toFixed(7)),
    });
}
function draw() {
    const position = props.modelValue;
    latitude.value = position?.latitude ?? "";
    longitude.value = position?.longitude ?? "";
    if (!map) return;
    if (!position) {
        marker?.remove();
        marker = null;
        return;
    }
    const point = [position.latitude, position.longitude];
    if (!marker)
        marker = L.circleMarker(point, {
            radius: 10,
            color: "#fff",
            weight: 3,
            fillColor: "#ff2442",
            fillOpacity: 1,
        }).addTo(map);
    else marker.setLatLng(point);
    map.setView(point, Math.max(map.getZoom(), 14));
}
function locate() {
    if (!navigator.geolocation) {
        error.value = "当前浏览器不支持定位，请在地图上选点";
        return;
    }
    locating.value = true;
    navigator.geolocation.getCurrentPosition(
        (position) => {
            if (!alive) return;
            locating.value = false;
            select(position.coords.latitude, position.coords.longitude);
        },
        () => {
            if (!alive) return;
            locating.value = false;
            error.value = "未能获取当前位置，请在地图上选点或输入已知坐标";
        },
        { enableHighAccuracy: true, timeout: 12000, maximumAge: 60000 },
    );
}
onMounted(() => {
    map = L.map(host.value, {
        scrollWheelZoom: false,
        center: [31.2304, 121.4737],
        zoom: 11,
        maxBounds: [
            [-85, -180],
            [85, 180],
        ],
        maxBoundsViscosity: 1,
    });
    const layer = L.tileLayer(
        import.meta.env.VITE_MAP_TILE_URL ||
            "https://tile.openstreetmap.org/{z}/{x}/{y}.png",
        {
            maxZoom: 19,
            attribution:
                import.meta.env.VITE_MAP_ATTRIBUTION ||
                '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener noreferrer">OpenStreetMap</a> contributors',
        },
    ).addTo(map);
    layer.on("tileerror", () => {
        error.value =
            "地图底图暂时无法加载，已选位置仍会保留，也可输入已知坐标";
    });
    if (props.editable)
        map.on("click", (event) =>
            select(event.latlng.lat, event.latlng.wrap().lng),
        );
    observer = new ResizeObserver(() => map?.invalidateSize());
    observer.observe(host.value);
    draw();
});
watch(() => props.modelValue, draw, { deep: true });
onBeforeUnmount(() => {
    alive = false;
    observer?.disconnect();
    map?.remove();
    map = null;
});
</script>
<template>
    <div class="court-map-block">
        <div
            ref="host"
            class="court-map"
            role="region"
            :aria-label="editable ? '选择球场位置的地图' : '球场位置地图'"
        ></div>
        <template v-if="editable">
            <div class="map-tools">
                <button
                    type="button"
                    class="community-text-button"
                    :disabled="locating"
                    @click="locate"
                >
                    {{ locating ? "正在定位…" : "定位到我" }}
                </button>
                <button
                    type="button"
                    class="community-text-button"
                    @click="
                        select(map.getCenter().lat, map.getCenter().wrap().lng)
                    "
                >
                    标记地图中心
                </button>
                <button
                    v-if="modelValue"
                    type="button"
                    class="community-text-button"
                    @click="emit('update:modelValue', null)"
                >
                    清除标记
                </button>
            </div>
            <p class="community-hint">
                在地图上点选球场，或移动地图后标记中心。只有你确认的位置会随帖子发布。
            </p>
            <details class="coordinate-inputs">
                <summary>输入已知坐标</summary>
                <div>
                    <label
                        >纬度<input
                            v-model="latitude"
                            type="number"
                            step="any"
                            min="-85"
                            max="85"
                            aria-label="球场纬度"
                    /></label>
                    <label
                        >经度<input
                            v-model="longitude"
                            type="number"
                            step="any"
                            min="-180"
                            max="180"
                            aria-label="球场经度"
                    /></label>
                    <button
                        type="button"
                        class="community-text-button"
                        @click="
                            latitude !== '' &&
                            longitude !== '' &&
                            select(Number(latitude), Number(longitude))
                        "
                    >
                        应用坐标
                    </button>
                </div>
            </details>
        </template>
        <p v-if="error" class="map-error" role="status">{{ error }}</p>
    </div>
</template>
