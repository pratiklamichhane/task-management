<script setup>
import { useForm, Head } from '@inertiajs/vue3';

const props = defineProps({ email: String, workspace: String, token: String });
const form = useForm({ name: '', password: '' });
function submit() { form.post(`/invite/${props.token}`); }
</script>

<template>
    <div class="grid min-h-screen place-items-center bg-canvas px-4">
        <Head title="Join workspace" />
        <form class="card w-full max-w-sm p-6" @submit.prevent="submit">
            <div class="text-[11px] uppercase tracking-wide text-muted">{{ workspace }}</div>
            <h1 class="mb-1 text-lg font-medium">Create your account</h1>
            <p class="mb-4 text-muted">{{ email }}</p>
            <input v-model="form.name" class="field mb-2" placeholder="Your name" required>
            <input v-model="form.password" class="field mb-3" type="password" placeholder="Password" required>
            <p v-if="form.errors.email" class="mb-2 text-red-600">{{ form.errors.email }}</p>
            <button class="btn-primary btn w-full">Join</button>
        </form>
    </div>
</template>
