<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';
import MenuSelect from '../../Components/MenuSelect.vue';

defineProps({ releases: Array, projects: Array, can_create: Boolean, statuses: Array });
const form = useForm({ project_id: '', version: '', description: '', status: 'planned', target_date: '' });
function submit() {
    form.transform((data) => ({ ...data, target_date: data.target_date || null })).post('/releases');
}
</script>

<template>
    <AppLayout>
        <Head title="Releases" />
        <div>
            <div class="page-head">Releases</div>
            <div v-if="!releases.length" class="empty-state">
                <div class="font-medium">No releases yet</div>
                <p class="mt-1 text-muted">Publishing a release does not close its issues.</p>
            </div>
            <Link v-for="release in releases" :key="release.id" :href="`/releases/${release.id}`" class="list-row">
                <span class="font-medium">{{ release.version }}</span>
                <span class="text-muted">{{ release.project?.prefix }}</span>
                <span class="pill">{{ release.status_label }}</span>
                <span class="ml-auto text-muted">{{ release.issue_count }} issues</span>
            </Link>
            <form v-if="can_create" class="page-body grid gap-2 md:grid-cols-2" @submit.prevent="submit">
                <MenuSelect v-model="form.project_id" placeholder="Project" :options="projects.map((project) => ({ value: project.id, label: project.prefix + ' ' + project.name, color: project.color }))" />
                <input v-model="form.version" class="field" placeholder="v1.0.0" required>
                <textarea v-model="form.description" class="field md:col-span-2" rows="2" placeholder="Description" />
                <MenuSelect v-model="form.status" :options="statuses.map((status) => ({ value: status.value, label: status.label }))" />
                <input v-model="form.target_date" class="field" type="date">
                <button class="btn-primary btn md:col-span-2">Create release</button>
            </form>
        </div>
    </AppLayout>
</template>
