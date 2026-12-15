<script setup>
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';

const props = defineProps({
    modelValue: { type: String, default: '' },
    label: { type: String, default: '' },
    placeholder: { type: String, default: 'Search issues' },
    except: { type: String, default: '' },
});

const emit = defineEmits(['update:modelValue', 'pick']);
const open = ref(false);
const q = ref('');
const hits = ref([]);
const root = ref(null);
const place = ref({});
let timer;

function load(term) {
    const params = new URLSearchParams({ q: term });
    if (props.except) params.set('except', props.except);
    const token = decodeURIComponent((document.cookie.match(/XSRF-TOKEN=([^;]+)/) || [])[1] || '');
    fetch(`/search?${params}`, {
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': token },
    })
        .then((response) => (response.ok ? response.json() : null))
        .then((data) => { hits.value = data?.issues || []; })
        .catch(() => { hits.value = []; });
}

function toggle() {
    if (open.value) {
        open.value = false;
        return;
    }
    const rect = root.value.getBoundingClientRect();
    const below = window.innerHeight - rect.bottom;
    const upward = below < 240 && rect.top > below;
    const width = Math.min(Math.max(rect.width, 220), window.innerWidth - 16);
    place.value = {
        top: upward ? 'auto' : `${rect.bottom + 4}px`,
        bottom: upward ? `${window.innerHeight - rect.top + 4}px` : 'auto',
        left: `${Math.max(8, Math.min(rect.left, window.innerWidth - width - 8))}px`,
        width: `${width}px`,
    };
    q.value = '';
    hits.value = [];
    open.value = true;
    load('');
}

function choose(issue) {
    emit('update:modelValue', issue.identifier);
    emit('pick', issue);
    open.value = false;
}

function onPointer(event) {
    if (!root.value?.contains(event.target)) open.value = false;
}

function onScroll(event) {
    if (!root.value?.contains(event.target)) open.value = false;
}

watch(q, (value) => {
    clearTimeout(timer);
    if (!open.value) return;
    timer = setTimeout(() => load(value.trim()), 120);
});

watch(() => props.except, () => { open.value = false; });

onMounted(() => {
    document.addEventListener('pointerdown', onPointer);
    document.addEventListener('scroll', onScroll, true);
});
onBeforeUnmount(() => {
    document.removeEventListener('pointerdown', onPointer);
    document.removeEventListener('scroll', onScroll, true);
    clearTimeout(timer);
});
</script>

<template>
    <div ref="root" class="menu-select" :class="{ open }">
        <button type="button" class="menu-trigger" @click="toggle">
            <span v-if="modelValue" class="id">{{ modelValue }}</span>
            <span class="min-w-0 truncate">{{ modelValue ? label : placeholder }}</span>
            <span class="menu-caret" />
        </button>
        <div v-if="open" class="menu-pop" :style="place">
            <input v-model="q" class="field" placeholder="Type a title or ID" autofocus @keydown.enter.prevent="hits[0] && choose(hits[0])">
            <button v-for="issue in hits" :key="issue.identifier" type="button" class="menu-option" @click="choose(issue)">
                <span class="id">{{ issue.identifier }}</span>
                <span class="min-w-0 truncate">{{ issue.title }}</span>
            </button>
            <div v-if="!hits.length" class="px-2 py-2 text-muted">No issues</div>
        </div>
    </div>
</template>
