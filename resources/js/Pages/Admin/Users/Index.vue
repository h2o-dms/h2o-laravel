<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import BackofficeLayout from '../../../Layouts/BackofficeLayout.vue';
interface User { id: number; name: string; email: string; dealer: string | null; dealer_id: number; permissions: string | null; role: string | null; status: string; last_vehicle_created: string | null; last_job_card_created: string | null; last_login: string | null; login_age: string }
const props = defineProps<{ users: { data: User[]; current_page: number; last_page: number; next_page_url: string | null; prev_page_url: string | null }; filters: { dealer_id?: number; search?: string }; dealers: { id: number; name: string }[] }>();
const form = useForm({ dealer_id: props.filters.dealer_id ?? '', search: props.filters.search ?? '' });
const filter = (): void => form.get('/admin/users', { preserveState: true, preserveScroll: true });
const date = (value: string | null): string => value ? new Date(value).toLocaleString('en-IE', { timeZone: 'Europe/Dublin', dateStyle: 'short', timeStyle: 'short' }) : '-';
</script>
<template>
    <Head title="Dealer users" />
    <BackofficeLayout>
        <h1 class="text-2xl font-bold">Dealer users</h1>
        <form class="mt-5 flex flex-wrap items-end gap-3" @submit.prevent="filter"><label class="grid gap-1 text-sm">Dealer<select v-model="form.dealer_id" class="h2o-field" @change="filter"><option value="">All Dealers</option><option v-for="dealer in dealers" :key="dealer.id" :value="dealer.id">{{ dealer.name }}</option></select></label><label class="grid gap-1 text-sm">Search<input v-model="form.search" class="h2o-field" maxlength="100"></label><button class="h2o-button-primary">Search</button></form>
        <div class="mt-5 overflow-x-auto rounded-lg border bg-white"><table class="w-full whitespace-nowrap text-left text-sm"><thead class="bg-slate-50"><tr><th v-for="label in ['Name', 'Dealer', 'Email', 'Permissions', 'Company role', 'Last login', 'Last vehicle created', 'Last job card created', 'Status']" :key="label" class="px-4 py-3">{{ label }}</th></tr></thead><tbody><tr v-for="user in users.data" :key="user.id" class="border-t"><td class="px-4 py-3 font-semibold">{{ user.name }}</td><td class="px-4 py-3"><Link :href="`/admin/dealers/${user.dealer_id}/edit`" class="text-h2o-800">{{ user.dealer || '-' }}</Link></td><td class="px-4 py-3">{{ user.email }}</td><td class="px-4 py-3 capitalize">{{ user.permissions || '-' }}</td><td class="px-4 py-3 capitalize">{{ user.role || '-' }}</td><td class="px-4 py-3" :class="user.login_age === 'month' ? 'text-red-700' : user.login_age === 'week' ? 'text-blue-700' : ''">{{ date(user.last_login) }}</td><td class="px-4 py-3">{{ date(user.last_vehicle_created) }}</td><td class="px-4 py-3">{{ date(user.last_job_card_created) }}</td><td class="px-4 py-3 capitalize">{{ user.status }}</td></tr><tr v-if="!users.data.length"><td colspan="9" class="p-8 text-center text-slate-500">No users match these filters.</td></tr></tbody></table></div>
        <nav class="mt-4 flex items-center justify-end gap-3" aria-label="User pages"><Link v-if="users.prev_page_url" :href="users.prev_page_url" class="h2o-button-secondary">Previous</Link><span class="text-sm">{{ users.current_page }} / {{ users.last_page }}</span><Link v-if="users.next_page_url" :href="users.next_page_url" class="h2o-button-secondary">Next</Link></nav>
    </BackofficeLayout>
</template>
