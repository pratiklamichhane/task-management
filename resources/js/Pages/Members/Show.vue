<script setup>
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';
import Avatar from '../../Components/Avatar.vue';

const props = defineProps({ member: Object, issues: Array, activity: Array });
const page = usePage();
const form = useForm({ name: props.member.name, password: '', avatar: null });
const mine = page.props.auth.user.id === props.member.id;
function save() {
    form.post(`/members/${props.member.username}`, { forceFormData: true, method: 'patch' });
}
</script>

<template>
    <AppLayout>
        <Head :title="member.name" />
        <div class="page-body">
            <div class="mb-4 flex items-center gap-3">
                <Avatar :user="member" :size="40" />
                <div>
                    <h1 class="text-lg font-medium">{{ member.name }}</h1>
                    <div class="text-muted">{{ member.email }} · {{ member.role }}</div>
                </div>
            </div>
            <form v-if="mine || page.props.auth.user.is_admin" class="card mb-4 grid gap-2 p-3" @submit.prevent="save">
                <input v-model="form.name" class="field" :disabled="!mine && !page.props.auth.user.is_admin">
                <input v-model="form.password" class="field" type="password" placeholder="Set a new password">
                <input v-if="mine" type="file" accept="image/*" @change="form.avatar = $event.target.files[0]">
                <button class="btn">Save profile</button>
            </form>
            <h2 class="mb-2 font-medium">Assigned</h2>
            <div v-if="!issues.length" class="text-muted">No assigned issues.</div>
            <Link v-for="issue in issues" :key="issue.id" :href="`/issues/${issue.identifier}`" class="block py-1">
                <span class="id">{{ issue.identifier }}</span> {{ issue.title }}
            </Link>
            <h2 class="mt-4 mb-2 font-medium">Activity</h2>
            <div v-for="entry in activity" :key="entry.id" class="py-1 text-muted">{{ entry.body }} · {{ entry.created_human }}</div>
        </div>
    </AppLayout>
</template>
