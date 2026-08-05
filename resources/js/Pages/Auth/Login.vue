<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import AuthLayout from '../../Layouts/AuthLayout.vue';

const props = defineProps<{
    title: string;
    heading: string;
    action: string;
    emailHint: string;
    alternateUrl: string;
    alternateLabel: string;
    area: 'app' | 'admin';
}>();

const form = useForm({
    email: '',
    password: '',
});

const submit = () => {
    form.post(props.action, {
        onFinish: () => form.reset('password'),
    });
};
</script>

<template>
    <Head :title="title" />

    <AuthLayout :area="area">
        <div class="text-xs font-bold uppercase text-h2o-700">{{ area === 'admin' ? 'Backoffice' : 'Dealer application' }}</div>
        <h1 class="mt-2 text-2xl font-bold text-slate-950">{{ heading }}</h1>
        <p class="mt-2 text-sm leading-6 text-slate-500">{{ emailHint }}</p>

        <form class="mt-6 space-y-5" @submit.prevent="submit">
            <div>
                <label for="email" class="block text-sm font-semibold text-slate-700">Email address</label>
                <input
                    id="email"
                    v-model="form.email"
                    type="email"
                    autocomplete="username"
                    required
                    autofocus
                    class="h2o-field mt-2 block w-full"
                >
                <p v-if="form.errors.email" class="mt-2 text-sm text-red-700">
                    {{ form.errors.email }}
                </p>
            </div>

            <div>
                <label for="password" class="block text-sm font-semibold text-slate-700">Password</label>
                <input
                    id="password"
                    v-model="form.password"
                    type="password"
                    autocomplete="current-password"
                    required
                    class="h2o-field mt-2 block w-full"
                >
                <p v-if="form.errors.password" class="mt-2 text-sm text-red-700">
                    {{ form.errors.password }}
                </p>
            </div>

            <button
                type="submit"
                :disabled="form.processing"
                class="h2o-button-primary w-full"
            >
                {{ form.processing ? 'Signing in...' : 'Sign in' }}
            </button>
        </form>

        <div class="mt-6 border-t border-slate-200 pt-5 text-sm">
            <Link :href="alternateUrl" class="font-semibold text-h2o-800 hover:text-h2o-950">
                {{ alternateLabel }}
            </Link>
        </div>
    </AuthLayout>
</template>
