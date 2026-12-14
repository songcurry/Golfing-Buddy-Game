<script setup>
defineProps({ nodes: Array, active: String, level: { type: Number, default: 0 } });
const emit = defineEmits(["navigate"]);
</script>
<template>
    <template v-for="node in nodes" :key="node.id || node.key">
        <section v-if="node.kind === 'column'" class="admin-nav-column" :style="{ '--nav-level': level }">
            <h2>{{ node.label }}</h2>
            <AdminNavTree :nodes="node.children" :active="active" :level="level + 1" @navigate="(key) => emit('navigate', key)" />
        </section>
        <a v-else-if="node.url" class="admin-nav-external" :href="node.url" target="_blank" rel="noopener noreferrer"><span class="admin-nav-icon">{{ node.icon || '↗' }}</span>{{ node.label }} ↗</a>
        <button v-else :class="{ active: active === node.key }" @click="emit('navigate', node.key)"><span class="admin-nav-icon">{{ node.icon || '◇' }}</span>{{ node.label }}</button>
    </template>
</template>
