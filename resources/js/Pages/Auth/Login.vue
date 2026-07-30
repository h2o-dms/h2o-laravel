<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import AuthLayout from '../../Layouts/AuthLayout.vue';

const props = defineProps({
    title: {
        type: String,
        required: true,
    },
    heading: {
        type: String,
        required: true,
    },
    action: {
        type: String,
        required: true,
    },
    emailHint: {
        type: String,
        required: true,
    },
    alternateUrl: {
        type: String,
        required: true,
    },
    alternateLabel: {
        type: String,
        required: true,
    },
    area: {
        type: String,
        required: true,
    },
});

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
        <h1 class="text-2xl font-semibold text-zinc-950">{{ heading }}</h1>
        <p class="mt-2 text-sm leading-6 text-zinc-600">{{ emailHint }}</p>

        <form class="mt-6 space-y-5" @submit.prevent="submit">
            <div>
                <label for="email" class="block text-sm font-semibold text-zinc-800">Email</label>
                <input
                    id="email"
                    v-model="form.email"
                    type="email"
                    autocomplete="username"
                    required
                    autofocus
                    class="mt-2 block w-full rounded-md border border-zinc-300 bg-white px-3 py-2.5 text-zinc-950 outline-none focus:border-teal-600 focus:ring-2 focus:ring-teal-100"
                >
                <p v-if="form.errors.email" class="mt-2 text-sm text-red-700">
                    {{ form.errors.email }}
                </p>
            </div>

            <div>
                <label for="password" class="block text-sm font-semibold text-zinc-800">Password</label>
                <input
                    id="password"
                    v-model="form.password"
                    type="password"
                    autocomplete="current-password"
                    required
                    class="mt-2 block w-full rounded-md border border-zinc-300 bg-white px-3 py-2.5 text-zinc-950 outline-none focus:border-teal-600 focus:ring-2 focus:ring-teal-100"
                >
                <p v-if="form.errors.password" class="mt-2 text-sm text-red-700">
                    {{ form.errors.password }}
                </p>
            </div>

            <button
                type="submit"
                :disabled="form.processing"
                class="w-full rounded-md bg-teal-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-teal-800 disabled:cursor-wait disabled:opacity-60"
            >
                {{ form.processing ? 'Signing in...' : 'Sign in' }}
            </button>
        </form>

        <div class="mt-5 border-t border-zinc-200 pt-5 text-sm">
            <Link :href="alternateUrl" class="font-semibold text-teal-700 hover:text-teal-900">
                {{ alternateLabel }}
            </Link>
        </div>
    </AuthLayout>
</template>
