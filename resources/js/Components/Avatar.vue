<script setup>
import { computed } from 'vue';

const props = defineProps({
    user: { type: Object, default: null },
    size: { type: Number, default: 20 },
});

const color = computed(() => {
    const name = props.user?.name || '?';
    let hash = 0;
    for (const char of name) hash = (hash * 31 + char.charCodeAt(0)) % 360;
    return `hsl(${hash} 42% 42%)`;
});
</script>

<template>
    <img
        v-if="user?.avatar"
        :src="user.avatar"
        :alt="user.name"
        class="rounded-full object-cover"
        :style="{ width: size + 'px', height: size + 'px' }"
    >
    <span
        v-else
        class="inline-flex items-center justify-center rounded-full font-medium text-white"
        :style="{ width: size + 'px', height: size + 'px', background: color, fontSize: Math.max(9, size * 0.42) + 'px' }"
        :title="user?.name || 'Unassigned'"
    >{{ user?.initials || '–' }}</span>
</template>
