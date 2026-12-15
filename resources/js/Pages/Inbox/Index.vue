<script setup>
import { computed, ref } from 'vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';
import IssueDetail from '../../Components/IssueDetail.vue';

const props = defineProps({
    notes: Array,
    issue: Object,
    options: Object,
    selected: String,
    opened: Boolean,
});

const page = usePage();
const tab = ref('unread');
const unread = computed(() => props.notes.filter((note) => !note.read));
const visible = computed(() => (tab.value === 'unread' ? unread.value : props.notes));
const focused = computed(() => props.opened || new URL(page.url, 'http://localhost').searchParams.has('note'));

function initials(body) {
    const name = (body || '').split(/\s+(assigned|commented|mentioned|changed|published|moved|added)\b/i)[0].trim();
    const parts = name.split(/\s+/).filter(Boolean).slice(0, 2);
    return parts.map((part) => part[0]?.toUpperCase() || '').join('') || '•';
}

function openNote(note) {
    if (note.issue) {
        router.get('/inbox', { issue: note.issue, note: note.id }, { preserveScroll: true });
        return;
    }
    router.post('/notifications/read', { id: note.id }, {
        preserveState: true,
        onSuccess: () => router.visit(note.url),
    });
}
</script>

<template>
    <AppLayout>
        <Head title="Inbox" />
        <div class="inbox-split" :class="{ 'has-issue': focused, 'is-empty': !focused && !visible.length }">
            <aside class="inbox-list">
                <div class="flex items-center gap-2 px-3 py-3">
                    <h1 class="text-[15px] font-medium">Inbox</h1>
                    <span v-if="unread.length" class="badge">{{ unread.length }}</span>
                    <div class="ml-auto flex gap-1">
                        <button class="btn" :class="{ 'btn-primary': tab === 'unread' }" type="button" @click="tab = 'unread'">Unread</button>
                        <button class="btn" :class="{ 'btn-primary': tab === 'all' }" type="button" @click="tab = 'all'">All</button>
                    </div>
                </div>
                <div v-if="!visible.length" class="empty-state">
                    <div class="font-medium">{{ tab === 'unread' ? "You're caught up" : 'No notifications yet' }}</div>
                    <p class="mt-1 text-muted">Assignments, comments, and published releases show up here.</p>
                    <button v-if="tab === 'unread' && notes.length" class="btn mt-3" type="button" @click="tab = 'all'">Show earlier</button>
                </div>
                <button
                    v-for="note in visible"
                    :key="note.id"
                    type="button"
                    class="note"
                    :class="{ unread: !note.read, on: selected === note.issue && note.issue }"
                    @click="openNote(note)"
                >
                    <span class="note-avatar">{{ initials(note.body) }}</span>
                    <span class="min-w-0 flex-1">
                        <span class="flex items-baseline gap-2">
                            <span class="truncate font-medium">{{ note.title }}</span>
                            <span class="ml-auto shrink-0 text-[11px] text-muted">{{ note.created_human }}</span>
                        </span>
                        <span class="mt-0.5 block truncate text-muted">{{ note.body }}</span>
                    </span>
                </button>
                <div v-if="notes.length" class="p-3">
                    <button class="btn w-full" type="button" @click="router.post('/notifications/read')">Mark all read</button>
                </div>
            </aside>
            <div class="inbox-detail">
                <IssueDetail v-if="issue && options" :issue="issue" :options="options" embedded />
                <div v-else class="empty-state">
                    <div class="font-medium">Nothing selected</div>
                    <p class="mt-1 text-muted">Choose a notification to open the issue beside it.</p>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
