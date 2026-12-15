<script setup>
import { Head, Link } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';
import Avatar from '../../Components/Avatar.vue';
import ViewBar from '../../Components/ViewBar.vue';

defineProps({
    title: String,
    issues: Object,
    filters: Object,
    meta: Object,
    project: Object,
    preset: String,
});

function priorityColor(value) {
    return { urgent: '#e5484d', high: '#f76b15', medium: '#f5a524', low: '#4ea7fc', none: '#8b8d94' }[value] || '#8b8d94';
}
</script>

<template>
    <AppLayout>
        <Head :title="title" />
        <ViewBar :title="title" :total="issues.total" :project="project" :filters="filters" :meta="meta" :preset="preset" layout="list" />
        <div v-if="project?.description" class="border-b border-line px-4 py-3 text-muted">{{ project.description }}</div>
        <div v-if="!issues.data.length" class="empty-state">
            <div class="font-medium">No issues in this view</div>
            <p class="mt-1 text-muted">Create one with <kbd>C</kbd>, or clear a filter.</p>
        </div>
        <Link v-for="issue in issues.data" :key="issue.id" :href="`/issues/${issue.identifier}`" class="issue-row">
            <span class="dot mt-1" :style="{ '--c': issue.status?.color || priorityColor(issue.priority) }" />
            <span class="min-w-0 flex-1">
                <span class="block truncate font-medium">{{ issue.title }}</span>
                <span class="mt-0.5 flex min-w-0 items-center gap-2 text-[12px] text-muted">
                    <span class="id">{{ issue.identifier }}</span>
                    <span v-if="issue.category" class="pill"><span class="dot" :style="{ '--c': issue.category.color }" />{{ issue.category.name }}</span>
                    <span class="hide-sm truncate">{{ issue.project?.name }}</span>
                    <span v-if="issue.created_label">{{ issue.created_label }}</span>
                </span>
            </span>
            <span class="pill hide-sm"><span class="dot" :style="{ '--c': issue.status?.color }" />{{ issue.status?.name }}</span>
            <Avatar :user="issue.assignee" />
        </Link>
        <div v-if="issues.data.length" class="flex items-center justify-between px-4 py-3 text-muted">
            <span>{{ issues.total }} issues</span>
            <span class="flex gap-2">
                <Link v-if="issues.prev" :href="issues.prev" class="btn">Previous</Link>
                <Link v-if="issues.next" :href="issues.next" class="btn">Next</Link>
            </span>
        </div>
    </AppLayout>
</template>
