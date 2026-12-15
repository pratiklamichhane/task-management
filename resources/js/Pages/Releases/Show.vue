<script setup>
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';
import MenuSelect from '../../Components/MenuSelect.vue';

const props = defineProps({
    release: Object, progress: Number, completed: Array, remaining: Array, by_category: Array, can_update: Boolean, statuses: Array,
});
const form = useForm({
    version: props.release.version,
    description: props.release.description || '',
    notes: props.release.notes || '',
    status: props.release.status,
    start_date: props.release.start_date || '',
    target_date: props.release.target_date || '',
});
function save() {
    form.transform((data) => ({
        ...data,
        start_date: data.start_date || null,
        target_date: data.target_date || null,
    })).patch(`/releases/${props.release.id}`);
}
</script>

<template>
    <AppLayout>
        <Head :title="release.version" />
        <div class="page-body">
            <div class="text-muted">{{ release.project?.prefix }} {{ release.project?.name }}</div>
            <h1 class="text-xl font-medium">{{ release.version }}</h1>
            <p class="mt-1 text-muted">{{ release.description }}</p>
            <div class="my-3 h-1.5 overflow-hidden rounded bg-line">
                <div class="h-full bg-accent" :style="{ width: progress + '%' }" />
            </div>
            <div class="mb-4 text-muted">{{ progress }}% of open work is done. {{ remaining.length }} remaining, {{ completed.length }} completed.</div>
            <div v-if="can_update" class="mb-4 flex gap-2">
                <button class="btn" type="button" @click="router.post(`/releases/${release.id}/notes`)">Generate notes</button>
                <button class="btn-primary btn" type="button" @click="router.post(`/releases/${release.id}/publish`)">Publish</button>
            </div>
            <form v-if="can_update" class="card mb-4 grid gap-2 p-3" @submit.prevent="save">
                <input v-model="form.version" class="field" required>
                <textarea v-model="form.description" class="field" rows="2" />
                <textarea v-model="form.notes" class="field font-mono" rows="8" placeholder="Release notes" />
                <div class="grid grid-cols-3 gap-2">
                    <MenuSelect v-model="form.status" :options="statuses.map((status) => ({ value: status.value, label: status.label }))" />
                    <input v-model="form.start_date" class="field" type="date">
                    <input v-model="form.target_date" class="field" type="date">
                </div>
                <button class="btn">Save</button>
            </form>
            <pre v-else class="card mb-4 whitespace-pre-wrap p-3">{{ release.notes || 'No notes yet.' }}</pre>
            <section v-for="group in by_category" :key="group.name" class="mb-4">
                <h2 class="font-medium">{{ group.name }}</h2>
                <Link v-for="issue in group.issues" :key="issue.id" :href="`/issues/${issue.identifier}`" class="block py-1">
                    <span class="id">{{ issue.identifier }}</span> {{ issue.title }}
                </Link>
            </section>
            <h2 class="mt-4 font-medium">Remaining</h2>
            <div v-if="!remaining.length" class="text-muted">Nothing outstanding.</div>
            <Link v-for="issue in remaining" :key="issue.id" :href="`/issues/${issue.identifier}`" class="block py-1">
                <span class="id">{{ issue.identifier }}</span> {{ issue.title }} <span class="text-muted">{{ issue.status?.name }}</span>
            </Link>
        </div>
    </AppLayout>
</template>
