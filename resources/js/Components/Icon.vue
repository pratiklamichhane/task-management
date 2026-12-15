<script setup>
defineProps({
    name: { type: String, required: true },
    size: { type: [Number, String], default: 16 },
});
</script>

<template>
    <svg :width="size" :height="size" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <template v-if="name === 'inbox'">
            <path d="M2 3.2h12v9.6H2z" />
            <path d="M2 9h3.1a2.9 2.9 0 0 0 5.8 0H14" />
        </template>
        <template v-else-if="name === 'issues'">
            <circle cx="8" cy="8" r="5.6" />
            <circle cx="8" cy="8" r="1.6" fill="currentColor" stroke="none" />
        </template>
        <template v-else-if="name === 'board'">
            <rect x="2" y="2.5" width="3.2" height="11" rx="0.8" />
            <rect x="6.4" y="2.5" width="3.2" height="7" rx="0.8" />
            <rect x="10.8" y="2.5" width="3.2" height="9" rx="0.8" />
        </template>
        <template v-else-if="name === 'project'">
            <path d="M3 6.2 8 3.2l5 3v6.2l-5 2.6-5-2.6z" />
            <path d="M3 6.2 8 9l5-2.8M8 9v6" />
        </template>
        <template v-else-if="name === 'release'">
            <path d="M2.5 8.2 8 3.2l5.5 5-5.5 5z" />
            <circle cx="8" cy="8.2" r="1" fill="currentColor" stroke="none" />
        </template>
        <template v-else-if="name === 'activity'">
            <path d="M1.8 8h2.4l1.6-3.4L8.6 12l1.8-4H14.2" />
        </template>
        <template v-else-if="name === 'members'">
            <circle cx="6" cy="5.5" r="2" />
            <path d="M2.4 12.2c.5-1.8 1.9-2.8 3.6-2.8s3.1 1 3.6 2.8" />
            <circle cx="11" cy="6" r="1.5" />
            <path d="M10.2 9.6c1.2.2 2.1 1 2.5 2.4" />
        </template>
        <template v-else-if="name === 'team'">
            <circle cx="5.2" cy="6" r="1.7" />
            <circle cx="10.8" cy="6" r="1.7" />
            <path d="M1.8 12.2c.4-1.7 1.6-2.6 3.4-2.6s3 .9 3.4 2.6M7.4 12.2c.4-1.7 1.6-2.6 3.4-2.6 1.7 0 3 .9 3.4 2.6" />
        </template>
        <template v-else-if="name === 'settings'">
            <circle cx="8" cy="8" r="2" />
            <path d="M8 2.2v1.6M8 12.2v1.6M2.2 8h1.6M12.2 8h1.6M3.8 3.8l1.1 1.1M11.1 11.1l1.1 1.1M12.2 3.8l-1.1 1.1M4.9 11.1l-1.1 1.1" />
        </template>
        <template v-else-if="name === 'search'">
            <circle cx="7" cy="7" r="3.6" />
            <path d="M10 10.2 13.2 13.4" />
        </template>
        <template v-else-if="name === 'plus'">
            <path d="M8 3v10M3 8h10" />
        </template>
        <template v-else-if="name === 'sun'">
            <circle cx="8" cy="8" r="2.4" />
            <path d="M8 2v1.4M8 12.6V14M2 8h1.4M12.6 8H14M3.7 3.7l1 1M11.3 11.3l1 1M12.3 3.7l-1 1M4.7 11.3l-1 1" />
        </template>
        <template v-else-if="name === 'filter'">
            <path d="M2.5 3.5h11l-4 5v3.2l-3 1.3V8.5z" />
        </template>
        <template v-else-if="name === 'close'">
            <path d="M4 4l8 8M12 4l-8 8" />
        </template>
        <template v-else-if="name === 'back'">
            <path d="M10 3.5 5 8l5 4.5" />
        </template>
        <template v-else-if="name === 'more'">
            <circle cx="3.2" cy="8" r="0.9" fill="currentColor" stroke="none" />
            <circle cx="8" cy="8" r="0.9" fill="currentColor" stroke="none" />
            <circle cx="12.8" cy="8" r="0.9" fill="currentColor" stroke="none" />
        </template>
        <template v-else-if="name === 'label'">
            <path d="M2.4 8.4 7.6 3.2H13v5.4l-5.2 5.2z" />
            <circle cx="10.2" cy="5.8" r="0.8" fill="currentColor" stroke="none" />
        </template>
        <template v-else-if="name === 'user'">
            <circle cx="8" cy="5.4" r="2.2" />
            <path d="M3.2 12.6c.6-2 2.4-3 4.8-3s4.2 1 4.8 3" />
        </template>
        <template v-else-if="name === 'status'">
            <circle cx="8" cy="8" r="5.2" />
            <path d="M8 4.8v3.4l2.2 1.4" />
        </template>
        <template v-else-if="name === 'priority'">
            <path d="M3.2 12.5V8.5M8 12.5V5.5M12.8 12.5V3.2" />
        </template>
        <template v-else-if="name === 'check'">
            <path d="M3.2 8.2 6.4 11.4 12.8 4.6" />
        </template>
        <template v-else-if="name === 'view'">
            <path d="M2 8s2.2-4 6-4 6 4 6 4-2.2 4-6 4-6-4-6-4z" />
            <circle cx="8" cy="8" r="1.6" />
        </template>
        <template v-else-if="name === 'calendar'">
            <rect x="2.4" y="3.2" width="11.2" height="10" rx="1.2" />
            <path d="M2.4 6.4h11.2M5.2 2.4v2M10.8 2.4v2" />
        </template>
        <template v-else>
            <circle cx="8" cy="8" r="5.5" />
        </template>
    </svg>
</template>
