<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';
import MenuSelect from '../../Components/MenuSelect.vue';

defineProps({ projects: Array, can_create: Boolean, members: Array });
const form = useForm({
    name: '', prefix: '', description: '', icon: '•', color: '#5e6ad2', status: 'active', lead_id: '', member_ids: [],
});
function submit() {
    form.transform((data) => ({ ...data, lead_id: data.lead_id || null })).post('/projects');
}
</script>

<template>
    <AppLayout>
        <Head title="Projects" />
        <div>
            <div class="page-head">Projects</div>
            <div v-if="!projects.length" class="empty-state">
                <div class="font-medium">No projects yet</div>
                <p class="mt-1 text-muted">A project gets its own issue prefix, such as BT-1.</p>
            </div>
            <Link v-for="project in projects" :key="project.id" :href="`/projects/${project.prefix}`" class="list-row">
                <span>{{ project.icon }}</span>
                <span class="font-medium">{{ project.name }}</span>
                <span class="id">{{ project.prefix }}</span>
                <span class="pill">{{ project.status }}</span>
                <span class="ml-auto text-muted">{{ project.issue_count }} issues</span>
            </Link>
            <form v-if="can_create" class="page-body grid gap-2 md:grid-cols-2" @submit.prevent="submit">
                <input v-model="form.name" class="field" placeholder="Name" required>
                <input v-model="form.prefix" class="field uppercase" placeholder="Prefix" required>
                <textarea v-model="form.description" class="field md:col-span-2" rows="2" placeholder="Description" />
                <input v-model="form.icon" class="field" placeholder="Icon">
                <input v-model="form.color" class="field" placeholder="#5e6ad2">
                <MenuSelect v-model="form.status" :options="[{ value: 'planned', label: 'Planned' }, { value: 'active', label: 'Active' }, { value: 'paused', label: 'Paused' }, { value: 'completed', label: 'Completed' }]" />
                <MenuSelect v-model="form.lead_id" placeholder="Lead" :options="[{ value: '', label: 'Lead' }, ...members.map((member) => ({ value: member.id, label: member.name, person: true, initials: member.initials }))]" />
                <button class="btn-primary btn md:col-span-2">Create project</button>
            </form>
        </div>
    </AppLayout>
</template>
