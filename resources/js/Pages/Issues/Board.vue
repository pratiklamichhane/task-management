<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';
import Avatar from '../../Components/Avatar.vue';
import ViewBar from '../../Components/ViewBar.vue';

const props = defineProps({ issues: Array, statuses: Array, project: Object, filters: Object, meta: Object });
const dragging = ref(null);
const overId = ref(null);
const placed = ref(null);
let suppressClick = false;

const columns = computed(() => props.statuses.map((status) => ({
    ...status,
    issues: props.issues
        .map((issue) => (placed.value?.identifier === issue.identifier ? { ...issue, status: { ...issue.status, id: placed.value.statusId } } : issue))
        .filter((issue) => issue.status?.id === status.id),
})));

function onDragStart(event, issue) {
    dragging.value = { identifier: issue.identifier, statusId: issue.status?.id };
    suppressClick = true;
    event.dataTransfer.effectAllowed = 'move';
    event.dataTransfer.setData('text/plain', issue.identifier);
}

function onDragOver(event, status) {
    event.preventDefault();
    if (event.dataTransfer) event.dataTransfer.dropEffect = 'move';
    overId.value = status.id;
}

function onBoardLeave(event) {
    if (!event.currentTarget.contains(event.relatedTarget)) overId.value = null;
}

function clearDrag() {
    dragging.value = null;
    overId.value = null;
    setTimeout(() => { suppressClick = false; }, 0);
}

function onDrop(event, status) {
    event.preventDefault();
    const raw = event.dataTransfer.getData('text/plain') || '';
    const identifier = (raw.match(/([A-Za-z][A-Za-z0-9]*-\d+)\s*$/) || [])[1];
    const from = dragging.value?.statusId;
    clearDrag();
    if (!identifier || from === status.id) return;
    placed.value = { identifier, statusId: status.id };
    router.patch(`/issues/${identifier}`, { status_id: status.id }, {
        preserveScroll: true,
        preserveState: true,
        onFinish: () => { placed.value = null; },
    });
}

function onCardClick(event) {
    if (suppressClick) event.preventDefault();
}

function priorityColor(value) {
    return { urgent: '#e5484d', high: '#f76b15', medium: '#f5a524', low: '#4ea7fc' }[value] || '';
}
</script>

<template>
    <AppLayout>
        <Head title="Board" />
        <div class="flex min-h-0 flex-1 flex-col">
            <ViewBar :title="filters?.assignee === 'me' ? 'My issues' : 'Board'" :total="issues.length" :project="project" :filters="filters || {}" :meta="meta || {}" layout="board" />
            <div class="board" :class="{ 'is-dragging': dragging }" @dragleave="onBoardLeave">
                <section
                    v-for="column in columns"
                    :key="column.id"
                    class="board-col"
                    :class="{ over: overId === column.id }"
                    @dragover="onDragOver($event, column)"
                    @drop="onDrop($event, column)"
                >
                    <header>
                        <span class="dot" :style="{ '--c': column.color }" />
                        <span class="font-medium text-ink">{{ column.name }}</span>
                        <span class="text-muted">{{ column.issues.length }}</span>
                    </header>
                    <div class="board-col-body">
                        <div v-if="overId === column.id && dragging && dragging.statusId !== column.id" class="board-slot">Drop here</div>
                        <div v-else-if="!column.issues.length" class="board-empty">No issues</div>
                        <Link
                            v-for="issue in column.issues"
                            :key="issue.id"
                            :href="`/issues/${issue.identifier}`"
                            class="board-card"
                            :class="{ dragging: dragging?.identifier === issue.identifier }"
                            draggable="true"
                            @dragstart="onDragStart($event, issue)"
                            @dragend="clearDrag"
                            @click="onCardClick"
                        >
                            <div class="flex items-center gap-2">
                                <span class="id">{{ issue.identifier }}</span>
                                <span v-if="priorityColor(issue.priority)" class="priority-bars" :style="{ color: priorityColor(issue.priority) }"><i /><i /><i /></span>
                            </div>
                            <div class="mt-1 leading-snug">{{ issue.title }}</div>
                            <div v-if="issue.project" class="mt-2 flex items-center gap-1 text-[12px] text-muted">
                                <span class="dot" :style="{ '--c': issue.project.color }" />
                                <span class="truncate">{{ issue.project.name }}</span>
                            </div>
                            <div class="mt-2 flex items-center gap-2">
                                <span v-if="issue.category" class="pill"><span class="dot" :style="{ '--c': issue.category.color }" />{{ issue.category.name }}</span>
                                <span v-else-if="issue.labels?.[0]" class="pill"><span class="dot" :style="{ '--c': issue.labels[0].color }" />{{ issue.labels[0].name }}</span>
                                <span v-if="issue.created_label" class="text-[11px] text-muted">{{ issue.created_label }}</span>
                                <Avatar class="ml-auto" :user="issue.assignee" />
                            </div>
                        </Link>
                    </div>
                </section>
            </div>
        </div>
    </AppLayout>
</template>
