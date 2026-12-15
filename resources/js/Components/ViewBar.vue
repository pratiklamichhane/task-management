<script setup>
import { computed, ref } from 'vue';
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import Icon from './Icon.vue';
import MenuSelect from './MenuSelect.vue';

const props = defineProps({
    title: String,
    total: { type: [Number, String], default: null },
    project: { type: Object, default: null },
    filters: { type: [Object, Array], default: () => ({}) },
    meta: { type: Object, default: () => ({}) },
    layout: { type: String, default: 'list' },
    preset: { type: String, default: '' },
});

const page = usePage();
const open = ref(false);
const save = useForm({ name: '', layout: props.layout, filters: {} });

function viewParams() {
    const current = new URL(page.url, window.location.origin);
    const params = new URLSearchParams(current.search);
    if (props.preset === 'mine' && !params.get('assignee')) params.set('assignee', 'me');
    return params;
}

function hrefWith(path, params) {
    const qs = params.toString();
    return qs ? `${path}?${qs}` : path;
}

const listHref = computed(() => {
    const params = viewParams();
    if (props.project) return hrefWith(`/projects/${props.project.prefix}`, params);
    if (params.get('assignee') === 'me') {
        params.delete('assignee');
        return hrefWith('/my-issues', params);
    }
    return hrefWith('/issues', params);
});
const boardHref = computed(() => hrefWith(props.project ? `/projects/${props.project.prefix}/board` : '/board', viewParams()));
const assigneeOptions = computed(() => [
    { value: '', label: 'Everyone' },
    { value: 'me', label: 'Assigned to me', person: true },
    ...(props.meta.members || []).map((member) => ({ value: member.id, label: member.name, person: true, initials: member.initials })),
]);

function apply(key, value) {
    const url = new URL(page.url, window.location.origin);
    if (value) url.searchParams.set(key, value);
    else url.searchParams.delete(key);
    url.searchParams.delete('page');
    router.get(url.pathname + url.search, {}, { preserveState: true, preserveScroll: true });
}

function saveView() {
    const url = new URL(page.url, window.location.origin);
    save.layout = props.layout;
    save.filters = Object.fromEntries(url.searchParams.entries());
    save.post('/saved-views');
}

const chips = computed(() => {
    const filters = props.filters || {};
    const rows = [];
    const status = (page.props.statuses || []).find((item) => String(item.id) === String(filters.status));
    if (status) rows.push(['status', status.name]);
    if (filters.priority) rows.push(['priority', filters.priority]);
    if (filters.assignee === 'me') rows.push(['assignee', 'Assigned to me']);
    else if (filters.assignee) {
        const member = (props.meta.members || []).find((item) => String(item.id) === String(filters.assignee));
        rows.push(['assignee', member?.name || 'Assignee']);
    }
    if (filters.q) rows.push(['q', filters.q]);
    if (filters.archived === '1') rows.push(['archived', 'Archived']);
    return rows;
});
</script>

<template>
    <div class="viewbar">
        <div class="flex min-w-0 items-center gap-2">
            <h1 class="truncate text-[15px] font-medium">{{ project?.name || title }}</h1>
            <span v-if="total !== null && total !== ''" class="text-muted">{{ total }}</span>
        </div>
        <div class="view-switch">
            <Link :href="listHref" :class="{ on: layout === 'list' }">List</Link>
            <Link :href="boardHref" :class="{ on: layout === 'board' }">Board</Link>
            <Link href="/issues/by-release" :class="{ on: layout === 'release' }">Releases</Link>
        </div>
        <button class="btn" type="button" @click="open = !open"><Icon name="filter" /> Filter</button>
        <MenuSelect v-if="layout === 'board'" class="w-52" :model-value="filters.assignee || ''" placeholder="Everyone" :options="assigneeOptions" @update:model-value="apply('assignee', $event)" />
        <form v-if="layout === 'list'" class="ml-auto hidden items-center gap-1 sm:flex" @submit.prevent="saveView">
            <input v-model="save.name" class="field w-28" placeholder="Save view" required>
            <button class="btn" type="submit">Save</button>
        </form>
    </div>
    <div v-if="chips.length" class="flex flex-wrap gap-1 border-b border-line px-3 py-2">
        <button v-for="[key, label] in chips" :key="key" class="pill" type="button" @click="apply(key, '')">
            {{ label }} <Icon name="close" :size="12" />
        </button>
    </div>
    <div v-if="open" class="filter-grid">
        <MenuSelect :model-value="filters.status || ''" placeholder="Status" :options="[{ value: '', label: 'Status' }, ...(page.props.statuses || []).map((status) => ({ value: status.id, label: status.name, color: status.color }))]" @update:model-value="apply('status', $event)" />
        <MenuSelect :model-value="filters.priority || ''" placeholder="Priority" :options="[{ value: '', label: 'Priority' }, ...(meta.priorities || page.props.priorities || []).map((priority) => ({ value: priority.value, label: priority.label }))]" @update:model-value="apply('priority', $event)" />
        <MenuSelect :model-value="filters.assignee || ''" placeholder="Assignee" :options="[{ value: '', label: 'Assignee' }, { value: 'me', label: 'Me', person: true }, ...(meta.members || []).map((member) => ({ value: member.id, label: member.name, person: true, initials: member.initials }))]" @update:model-value="apply('assignee', $event)" />
        <MenuSelect :model-value="filters.category || ''" placeholder="Category" :options="[{ value: '', label: 'Category' }, ...(meta.categories || []).map((category) => ({ value: category.id, label: category.name, color: category.color }))]" @update:model-value="apply('category', $event)" />
        <MenuSelect :model-value="filters.label || ''" placeholder="Label" :options="[{ value: '', label: 'Label' }, ...(meta.labels || []).map((label) => ({ value: label.id, label: label.name, color: label.color }))]" @update:model-value="apply('label', $event)" />
        <MenuSelect :model-value="filters.release || ''" placeholder="Release" :options="[{ value: '', label: 'Release' }, ...(meta.releases || []).map((release) => ({ value: release.id, label: release.version }))]" @update:model-value="apply('release', $event)" />
        <MenuSelect :model-value="filters.due || ''" placeholder="Due" :options="[{ value: '', label: 'Due' }, { value: 'overdue', label: 'Overdue' }, { value: 'week', label: 'This week' }, { value: 'none', label: 'No due date' }]" @update:model-value="apply('due', $event)" />
        <input class="field" placeholder="Search title" :value="filters.q || ''" @change="apply('q', $event.target.value)">
        <label class="flex items-center gap-2 text-muted">
            <input type="checkbox" :checked="filters.archived === '1'" @change="apply('archived', $event.target.checked ? '1' : '')">
            Archived
        </label>
    </div>
</template>
