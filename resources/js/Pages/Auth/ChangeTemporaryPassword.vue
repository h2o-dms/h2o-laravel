<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import AuthLayout from '../../Layouts/AuthLayout.vue';

const props = defineProps<{ action: string; logout_url: string }>();
const form = useForm({ current_password: '', password: '', password_confirmation: '' });
const submit = (): void => {
    form.put(props.action, { onFinish: () => form.reset() });
};
</script>

<template>
    <Head title="Change your temporary password" />
    <AuthLayout area="app">
        <h1 class="text-2xl font-bold text-slate-950">Change your temporary password</h1>
        <p class="mt-2 text-sm text-slate-600">Choose a new password to access the dealer app. Use at least 10 characters, including letters and numbers.</p>

        <form class="mt-6 space-y-5" @submit.prevent="submit">
            <div>
                <label for="current-password" class="h2o-label">Temporary password</label>
                <input id="current-password" v-model="form.current_password" type="password" autocomplete="current-password" required autofocus class="h2o-field mt-1 w-full">
                <p v-if="form.errors.current_password" class="h2o-error" role="alert">{{ form.errors.current_password }}</p>
            </div>
            <div>
                <label for="new-password" class="h2o-label">New password</label>
                <input id="new-password" v-model="form.password" type="password" autocomplete="new-password" minlength="10" required class="h2o-field mt-1 w-full">
                <p v-if="form.errors.password" class="h2o-error" role="alert">{{ form.errors.password }}</p>
            </div>
            <div>
                <label for="confirm-password" class="h2o-label">Confirm new password</label>
                <input id="confirm-password" v-model="form.password_confirmation" type="password" autocomplete="new-password" required class="h2o-field mt-1 w-full">
            </div>
            <button type="submit" class="h2o-button-primary w-full" :disabled="form.processing">
                {{ form.processing ? 'Updating…' : 'Change password and continue' }}
            </button>
        </form>

        <Link :href="logout_url" method="post" as="button" class="mt-5 text-sm font-semibold text-h2o-800 hover:text-h2o-950">Sign out</Link>
    </AuthLayout>
</template>
