<script setup lang="ts">
import SortableTableHeading from '../../../Components/SortableTableHeading.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { Building2, Plus, Search } from '@lucide/vue';
import { reactive } from 'vue';
import BackofficeLayout from '../../../Layouts/BackofficeLayout.vue';

interface DealerRow { id: number; name: string; email: string; status: string; users_count: number; plan: string | null; subscription_status: string | null; edit_url: string }
interface PaginationLink { url: string | null; label: string; active: boolean }
interface PaginatedDealers { data: DealerRow[]; links: PaginationLink[]; from: number | null; to: number | null; total: number }
const props = defineProps<{ dealers: PaginatedDealers; filters: { search: string; status: string; sort: string | null }; can_manage: boolean; can_impersonate: boolean }>();
const filters = reactive({ ...props.filters });
const search = (): void => router.get('/admin/dealers', filters, { preserveState: true, replace: true });
</script>

<template>
    <Head title="Dealers" />
    <BackofficeLayout>
        <div class="flex flex-wrap items-end justify-between gap-4"><div><p class="text-xs font-bold uppercase text-h2o-700">Backoffice</p><h1 class="mt-1 text-2xl font-bold text-slate-950">Dealers</h1></div><Link v-if="can_manage" href="/admin/dealers/create" class="h2o-button-primary"><Plus :size="17" /> Add dealer</Link></div>
        <form class="mt-6 flex flex-wrap gap-3 rounded-lg border border-slate-200 bg-white p-4 shadow-sm" @submit.prevent="search"><div class="relative min-w-64 flex-1"><Search :size="17" class="absolute left-3 top-3 text-slate-400" /><input v-model="filters.search" class="h2o-field w-full pl-9" placeholder="Search dealer or email"></div><select v-model="filters.status" class="h2o-field min-w-40"><option value="active">Active</option><option value="inactive">Inactive</option><option value="archived">Archived</option><option value="all">All statuses</option></select><button class="h2o-button-secondary">Filter</button></form>
        <section class="mt-5 overflow-x-auto rounded-lg border border-slate-200 bg-white shadow-sm">
            <table class="w-full min-w-[850px] text-left text-sm"><thead class="border-b border-slate-200 bg-slate-50 text-xs font-bold uppercase text-slate-500"><tr><SortableTableHeading class="px-5 py-3" column="dealer" label="Dealer" /><SortableTableHeading class="px-4 py-3" column="plan" label="Plan" /><SortableTableHeading class="px-4 py-3" column="subscription" label="Subscription" /><SortableTableHeading class="px-4 py-3" column="users" label="Users" /><SortableTableHeading class="px-4 py-3" column="status" label="Status" /></tr></thead><tbody class="divide-y divide-slate-100"><tr v-for="dealer in dealers.data" :key="dealer.id" class="hover:bg-h2o-50/40"><td class="px-5 py-4"><Link :href="dealer.edit_url" class="font-bold text-h2o-900">{{ dealer.name }}</Link><div class="mt-1 text-xs text-slate-500">{{ dealer.email }}</div><Link :href="`/admin/dealers/${dealer.id}/activity`" class="mt-2 inline-block text-xs font-semibold text-h2o-800">User activity</Link></td><td class="px-4 py-4 text-slate-700">{{ dealer.plan || 'No plan' }}</td><td class="px-4 py-4 capitalize text-slate-700">{{ dealer.subscription_status || 'Not linked' }}</td><td class="px-4 py-4 text-slate-700">{{ dealer.users_count }}</td><td class="px-4 py-4"><span class="rounded-full border px-2 py-1 text-xs font-semibold capitalize" :class="dealer.status === 'active' ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : 'border-slate-200 bg-slate-100 text-slate-600'">{{ dealer.status }}</span></td></tr></tbody></table>
            <div v-if="dealers.data.length === 0" class="p-10 text-center"><Building2 class="mx-auto text-slate-300" :size="36" /><div class="mt-3 font-semibold text-slate-700">No dealers found</div></div>
            <div v-if="dealers.total > 0" class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 px-5 py-4 text-sm text-slate-500"><span>Showing {{ dealers.from }}-{{ dealers.to }} of {{ dealers.total }}</span><div class="flex gap-1"><Link v-for="link in dealers.links" :key="link.label" :href="link.url || '#'" class="rounded border px-3 py-1.5" :class="[link.active ? 'border-h2o-700 bg-h2o-700 text-white' : 'border-slate-200 bg-white text-slate-600', !link.url ? 'pointer-events-none opacity-40' : '']"><span v-html="link.label" /></Link></div></div>
        </section>
    </BackofficeLayout>
</template>
