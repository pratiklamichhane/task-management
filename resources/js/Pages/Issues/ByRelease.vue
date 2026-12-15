<script setup>
import { Head, Link } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';

defineProps({ groups: Array });
</script>

<template>
    <AppLayout>
        <Head title="By release" />
        <div v-if="!groups.length" class="empty-state">
            <div class="font-medium">No issues in this view</div>
            <p class="mt-1 text-muted">Nothing is grouped by release yet.</p>
        </div>
        <section v-for="group in groups" :key="group.name" class="border-b border-line">
            <h2 class="bg-panel px-4 py-2 font-medium">{{ group.name }} <span class="text-muted">{{ group.issues.length }}</span></h2>
            <Link v-for="issue in group.issues" :key="issue.id" :href="`/issues/${issue.identifier}`" class="issue-row">
                <span class="dot mt-1" :style="{ '--c': issue.status?.color }" />
                <span class="min-w-0 flex-1">
                    <span class="block truncate font-medium">{{ issue.title }}</span>
                    <span class="id">{{ issue.identifier }}</span>
                </span>
                <span class="pill hide-sm">{{ issue.status?.name }}</span>
            </Link>
        </section>
    </AppLayout>
</template>
