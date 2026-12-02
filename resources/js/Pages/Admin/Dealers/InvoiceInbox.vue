<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import BackofficeLayout from '../../../Layouts/BackofficeLayout.vue';

const props = defineProps<{
    dealer: { id: number; name: string };
    inbox: { address: string; folder: string | null; enabled: boolean };
    action: string;
}>();
const form = useForm({ address: props.inbox.address, folder: props.inbox.folder || '', enabled: Boolean(props.inbox.enabled) });
</script>

<template>
    <Head title="Supplier invoice inbox" />
    <BackofficeLayout>
        <Link :href="'/admin/dealers/' + dealer.id + '/edit'" class="text-sm font-semibold text-h2o-800">Back to dealer</Link>
        <h1 class="mt-3 text-2xl font-bold">Supplier invoice inbox</h1>
        <p class="mt-1 text-slate-600">{{ dealer.name }}</p>
        <form class="mt-5 max-w-xl space-y-4 rounded-lg border bg-white p-5" @submit.prevent="form.put(action)">
            <label class="block text-sm font-semibold">Invoice email address<input v-model="form.address" class="h2o-field mt-1 w-full" type="email" required maxlength="254"></label>
            <label class="block text-sm font-semibold">IMAP folder
                <input v-model="form.folder" class="h2o-field mt-1 w-full" maxlength="191">
                <span class="mt-1 block font-normal text-slate-500">Enter the exact folder path. Leave blank for Google Workspace recipient routing.</span>
            </label>
            <label class="flex items-center gap-2 text-sm"><input v-model="form.enabled" type="checkbox"> Enable intake for this dealer</label>
            <p v-for="error in form.errors" :key="error" class="h2o-error" role="alert">{{ error }}</p>
            <button type="submit" class="h2o-button-primary" :disabled="form.processing">Save inbox</button>
        </form>
    </BackofficeLayout>
</template>
