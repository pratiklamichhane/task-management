<script setup>
import { useForm, Head } from '@inertiajs/vue3';

const form = useForm({ email: '', password: '', remember: false });
function submit() { form.post('/login'); }
</script>

<template>
    <div class="grid min-h-screen place-items-center bg-canvas px-4">
        <Head title="Sign in" />
        <form class="card w-full max-w-sm p-6" @submit.prevent="submit">
            <div class="mb-4 flex items-center gap-3">
                <span class="workspace-mark workspace-mark-lg"><img src="/brand/mark.png" alt=""></span>
                <div>
                    <div class="text-[11px] uppercase tracking-wide text-muted">Pixel Loop</div>
                    <h1 class="text-lg font-medium">Sign in</h1>
                </div>
            </div>
            <label class="mb-1 block text-muted">Email</label>
            <input v-model="form.email" class="field mb-3" type="email" autocomplete="username" required>
            <label class="mb-1 block text-muted">Password</label>
            <input v-model="form.password" class="field mb-3" type="password" autocomplete="current-password" required>
            <p v-if="form.errors.email" class="mb-3 text-red-600">{{ form.errors.email }}</p>
            <label class="mb-4 flex items-center gap-2 text-muted"><input v-model="form.remember" type="checkbox"> Remember me</label>
            <button class="btn-primary btn w-full" :disabled="form.processing">Continue</button>
        </form>
    </div>
</template>
