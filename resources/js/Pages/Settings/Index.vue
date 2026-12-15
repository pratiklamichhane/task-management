<script setup>
import { computed, ref, watch } from 'vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';
import ColorPick from '../../Components/ColorPick.vue';
import MenuSelect from '../../Components/MenuSelect.vue';

const props = defineProps({
    workspace: Object, can_edit: Boolean, statuses: Array, categories: Array, labels: Array, status_categories: Array,
});
const page = usePage();
const workspace = useForm({ name: props.workspace.name });
const status = useForm({ name: '', category: 'unstarted', color: '#6e7781' });
const category = useForm({ name: '', color: '#6e7781' });
const label = useForm({ name: '', color: '#6e7781' });
const order = ref(props.statuses.map((item) => item.id));
const dragId = ref(null);

watch(() => props.statuses.map((item) => item.id).join(','), () => {
    order.value = props.statuses.map((item) => item.id);
});

const ordered = computed(() => order.value.map((id) => props.statuses.find((item) => item.id === id)).filter(Boolean));
const categoryOptions = computed(() => (props.status_categories || []).map((value) => ({
    value,
    label: value.charAt(0).toUpperCase() + value.slice(1),
})));

function onDragStart(event, id) {
    dragId.value = id;
    event.dataTransfer.effectAllowed = 'move';
    event.dataTransfer.setData('text/plain', String(id));
}

function onDragOver(event, id) {
    event.preventDefault();
    if (!dragId.value || dragId.value === id) return;
    const ids = [...order.value];
    const from = ids.indexOf(dragId.value);
    const to = ids.indexOf(id);
    if (from < 0 || to < 0) return;
    ids.splice(from, 1);
    ids.splice(to, 0, dragId.value);
    order.value = ids;
}

function finish(event) {
    event?.preventDefault();
    if (dragId.value === null) return;
    const changed = order.value.join(',') !== props.statuses.map((item) => item.id).join(',');
    dragId.value = null;
    if (changed) router.post('/settings/statuses/order', { ids: order.value }, { preserveScroll: true });
}
</script>

<template>
    <AppLayout>
        <Head title="Settings" />
        <div>
            <div class="page-head">Settings</div>
            <div class="page-body">
                <form class="settings-add" @submit.prevent="workspace.patch('/settings')">
                    <input v-model="workspace.name" class="field" :disabled="!can_edit" aria-label="Workspace name">
                    <button v-if="can_edit" class="btn">Rename</button>
                </form>

                <section class="settings-section">
                    <h2>Workflow</h2>
                    <p class="text-muted">Drag a status to change its place on the board.</p>
                    <div
                        v-for="item in ordered"
                        :key="item.id"
                        class="settings-row"
                        :class="{ dragging: dragId === item.id }"
                        :draggable="can_edit"
                        @dragstart="onDragStart($event, item.id)"
                        @dragover="onDragOver($event, item.id)"
                        @drop="finish"
                        @dragend="finish"
                    >
                        <span v-if="can_edit" class="grip" />
                        <span class="dot" :style="{ '--c': item.color }" />
                        <span class="font-medium">{{ item.name }}</span>
                        <span class="text-muted capitalize">{{ item.category }}</span>
                    </div>
                    <form v-if="can_edit" class="settings-add" @submit.prevent="status.post('/settings/statuses')">
                        <input v-model="status.name" class="field" placeholder="Status name" required>
                        <MenuSelect v-model="status.category" class="w-36 shrink-0" :options="categoryOptions" />
                        <ColorPick v-model="status.color" />
                        <button class="btn-primary btn">Add</button>
                    </form>
                </section>

                <section class="settings-section">
                    <h2>Categories</h2>
                    <div v-for="item in categories" :key="item.id" class="settings-row">
                        <span class="dot" :style="{ '--c': item.color }" />
                        <span>{{ item.name }}</span>
                    </div>
                    <form v-if="can_edit" class="settings-add" @submit.prevent="category.post('/settings/categories')">
                        <input v-model="category.name" class="field" placeholder="Category" required>
                        <ColorPick v-model="category.color" />
                        <button class="btn-primary btn">Add</button>
                    </form>
                </section>

                <section class="settings-section">
                    <h2>Labels</h2>
                    <div v-for="item in labels" :key="item.id" class="settings-row">
                        <span class="dot" :style="{ '--c': item.color }" />
                        <span class="min-w-0 flex-1 truncate">{{ item.name }}</span>
                        <button v-if="page.props.auth.user.is_admin" class="btn-ghost btn" type="button" @click="router.delete(`/settings/labels/${item.id}`)">Delete</button>
                    </div>
                    <form v-if="page.props.auth.user.is_manager" class="settings-add" @submit.prevent="label.post('/settings/labels')">
                        <input v-model="label.name" class="field" placeholder="Label" required>
                        <ColorPick v-model="label.color" />
                        <button class="btn-primary btn">Add</button>
                    </form>
                </section>
            </div>
        </div>
    </AppLayout>
</template>
