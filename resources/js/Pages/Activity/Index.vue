<script setup>
import { Head, Link } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';
import Avatar from '../../Components/Avatar.vue';

defineProps({ entries: Object });
</script>

<template>
    <AppLayout>
        <Head title="Activity" />
        <div v-if="!entries.data.length" class="empty-state">
            <div class="font-medium">No activity yet</div>
            <p class="mt-1 text-muted">Updates on issues show up here.</p>
        </div>
        <div v-for="entry in entries.data" :key="entry.id" class="flex gap-3 border-b border-line bg-panel px-4 py-3">
            <Avatar :user="entry.user" />
            <div>
                <div>{{ entry.body }}</div>
                <div class="text-[11px] text-muted">
                    {{ entry.created_human }}
                    <Link v-if="entry.issue" :href="`/issues/${entry.issue.identifier}`" class="id">{{ entry.issue.identifier }}</Link>
                </div>
            </div>
        </div>
        <div class="flex gap-2 px-4 py-3">
            <Link v-if="entries.prev" :href="entries.prev" class="btn">Previous</Link>
            <Link v-if="entries.next" :href="entries.next" class="btn">Next</Link>
        </div>
    </AppLayout>
</template>
