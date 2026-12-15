<script setup>
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';
import Avatar from '../../Components/Avatar.vue';
import MenuSelect from '../../Components/MenuSelect.vue';

defineProps({ members: Array, can_invite: Boolean, can_manage: Boolean, invitations: Array });
const page = usePage();
const invite = useForm({ email: '', role: 'member' });
const roles = [
    { value: 'member', label: 'Member' },
    { value: 'manager', label: 'Manager' },
    { value: 'admin', label: 'Administrator' },
];
</script>

<template>
    <AppLayout>
        <Head title="Members" />
        <div>
            <div class="page-head">Members</div>
            <div v-for="member in members" :key="member.id" class="list-row">
                <Avatar :user="member" :size="28" />
                <div class="min-w-0 flex-1">
                    <Link :href="`/members/${member.username}`" class="font-medium">{{ member.name }}</Link>
                    <div class="truncate text-muted">{{ member.email }} <span v-if="member.needs_password">· needs a password</span></div>
                </div>
                <MenuSelect v-if="can_manage" class="w-40 shrink-0" :model-value="member.role" :options="roles" @update:model-value="router.patch(`/members/${member.username}`, { role: $event })" />
                <span v-else class="shrink-0 capitalize text-muted">{{ member.role }}</span>
            </div>
            <form v-if="can_invite" class="page-body flex gap-2" @submit.prevent="invite.post('/invitations')">
                <input v-model="invite.email" class="field" type="email" placeholder="Email" required>
                <MenuSelect v-model="invite.role" class="w-40 shrink-0" :options="page.props.auth.user.is_admin ? roles : roles.filter((role) => role.value !== 'admin')" />
                <button class="btn-primary btn">Invite</button>
            </form>
            <p v-if="page.props.flash?.success" class="px-4 text-muted">Invite link: {{ page.props.flash.success }}</p>
            <div v-for="invitation in invitations" :key="invitation.id" class="list-row text-muted">
                <span>{{ invitation.email }} · {{ invitation.role }}</span>
                <button class="btn" type="button" @click="navigator.clipboard.writeText(`${window.location.origin}/invite/${invitation.token}`)">Copy link</button>
                <button class="btn-ghost btn" type="button" @click="router.delete(`/invitations/${invitation.id}`)">Revoke</button>
            </div>
        </div>
    </AppLayout>
</template>
