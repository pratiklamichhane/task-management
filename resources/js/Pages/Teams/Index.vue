<script setup>
import { ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';
import Avatar from '../../Components/Avatar.vue';

const props = defineProps({ teams: Array, people: Array, can_manage: Boolean });
const creating = ref(false);
const openId = ref(null);
const removeId = ref(null);
const form = useForm({ name: '', description: '', member_ids: [] });
const edit = useForm({ name: '', description: '', member_ids: [] });

function peopleLabel(count) {
    if (!count) return 'No members';
    return count === 1 ? '1 person' : `${count} people`;
}

function toggle(target, id) {
    const ids = target.member_ids;
    target.member_ids = ids.includes(id) ? ids.filter((item) => item !== id) : [...ids, id];
}

function startCreate() {
    creating.value = !creating.value;
    openId.value = null;
    removeId.value = null;
    if (creating.value) form.reset();
}

function openTeam(team) {
    if (openId.value === team.id) {
        openId.value = null;
        return;
    }
    creating.value = false;
    removeId.value = null;
    openId.value = team.id;
    edit.name = team.name;
    edit.description = team.description || '';
    edit.member_ids = team.members.map((member) => member.id);
}

function saveTeam(team) {
    edit.patch(`/teams/${team.id}`, { preserveScroll: true });
}

function deleteTeam(team) {
    router.delete(`/teams/${team.id}`, {
        preserveScroll: true,
        onSuccess: () => {
            openId.value = null;
            removeId.value = null;
        },
    });
}
</script>

<template>
    <AppLayout>
        <Head title="Teams" />
        <div>
            <div class="page-head">
                Teams
                <button v-if="can_manage" class="btn-primary btn ml-auto" type="button" @click="startCreate">
                    {{ creating ? 'Cancel' : 'New team' }}
                </button>
            </div>

            <form v-if="creating" class="team-edit" @submit.prevent="form.post('/teams', { preserveScroll: true, onSuccess: () => { form.reset(); creating = false; } })">
                <input v-model="form.name" class="field" placeholder="Team name" required>
                <input v-model="form.description" class="field" placeholder="What this team owns">
                <div class="person-pick">
                    <button
                        v-for="person in people"
                        :key="person.id"
                        type="button"
                        class="person-chip"
                        :class="{ on: form.member_ids.includes(person.id) }"
                        @click="toggle(form, person.id)"
                    >
                        <Avatar :user="person" :size="20" />
                        {{ person.name }}
                    </button>
                </div>
                <div>
                    <button class="btn-primary btn" :disabled="form.processing">Create team</button>
                </div>
            </form>

            <div v-if="!teams.length && !creating" class="empty-state">
                <div class="font-medium">No teams yet</div>
                <p class="mt-1 text-muted">Group people who work on the same thing.</p>
            </div>

            <div v-for="team in teams" :key="team.id">
                <button class="list-row" :class="{ on: openId === team.id }" type="button" @click="openTeam(team)">
                    <span class="faces">
                        <Avatar v-for="member in team.members.slice(0, 4)" :key="member.id" :user="member" :size="22" />
                        <span v-if="team.members.length > 4" class="face-more">+{{ team.members.length - 4 }}</span>
                    </span>
                    <span class="min-w-0 flex-1">
                        <span class="block font-medium">{{ team.name }}</span>
                        <span v-if="team.description" class="block truncate text-muted">{{ team.description }}</span>
                    </span>
                    <span class="shrink-0 text-muted">{{ peopleLabel(team.members.length) }}</span>
                </button>

                <div v-if="openId === team.id" class="team-edit">
                    <template v-if="can_manage">
                        <input v-model="edit.name" class="field" aria-label="Team name" required>
                        <input v-model="edit.description" class="field" placeholder="What this team owns" aria-label="Description">
                        <div class="person-pick">
                            <button
                                v-for="person in people"
                                :key="person.id"
                                type="button"
                                class="person-chip"
                                :class="{ on: edit.member_ids.includes(person.id) }"
                                @click="toggle(edit, person.id)"
                            >
                                <Avatar :user="person" :size="20" />
                                {{ person.name }}
                            </button>
                        </div>
                        <div class="flex items-center gap-2">
                            <button class="btn-primary btn" type="button" :disabled="edit.processing" @click="saveTeam(team)">Save</button>
                            <button v-if="removeId !== team.id" class="btn-ghost btn" type="button" @click="removeId = team.id">Delete</button>
                            <template v-else>
                                <span class="text-muted">Delete this team?</span>
                                <button class="btn" type="button" @click="removeId = null">Cancel</button>
                                <button class="btn-primary btn" type="button" @click="deleteTeam(team)">Delete</button>
                            </template>
                        </div>
                    </template>
                    <div v-else class="person-pick">
                        <Link v-for="member in team.members" :key="member.id" :href="`/members/${member.username}`" class="person-chip">
                            <Avatar :user="member" :size="20" />
                            {{ member.name }}
                        </Link>
                        <span v-if="!team.members.length" class="text-muted">No members</span>
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
