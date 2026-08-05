<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { CarFront, ChevronRight, MessageSquareText, Plus, RotateCcw, Search, UserSearch } from '@lucide/vue';
import DealerLayout from '../../../Layouts/DealerLayout.vue';
import type { AppPageProps } from '../../../types/page';

interface Option {
    value: string;
    label: string;
}

interface Salesperson {
    id: number;
    name: string;
}

interface LeadSummary {
    id: number;
    display_name: string;
    email: string;
    mobile: string | null;
    status: string;
    status_label: string;
    source: string | null;
    source_label: string | null;
    salesperson: Salesperson | null;
    contact_id: number | null;
    viewed_vehicles_count: number;
    notes_count: number;
    created_at: string | null;
    url: string;
}

interface PaginationLink {
    url: string | null;
    label: string;
    active: boolean;
}

interface PaginatedLeads {
    data: LeadSummary[];
    current_page: number;
    from: number | null;
    last_page: number;
    links: PaginationLink[];
    per_page: number;
    to: number | null;
    total: number;
}

interface LeadFilters {
    search: string | null;
    status: string;
    source: string | null;
    salesperson_id: number | null;
    contact_id: number | null;
    sort: 'newest' | 'oldest' | 'name';
    per_page: number;
}

const props = defineProps<{
    leads: PaginatedLeads;
    filters: LeadFilters;
    statuses: Option[];
    sources: Option[];
    salespeople: Salesperson[];
}>();

const page = usePage<AppPageProps>();
const form = useForm<LeadFilters>({ ...props.filters });

const applyFilters = (): void => {
    form.get('/app/leads', {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
};

const clearFilters = (): void => {
    form.search = null;
    form.status = 'open';
    form.source = null;
    form.salesperson_id = null;
    form.contact_id = null;
    form.sort = 'newest';
    form.per_page = 25;
    applyFilters();
};

const paginationLabel = (label: string): string => label
    .replace('&laquo; Previous', 'Previous')
    .replace('Next &raquo;', 'Next');

const formatDate = (value: string | null): string => value
    ? new Intl.DateTimeFormat('en-IE', {
        dateStyle: 'medium',
        timeZone: page.props.locale.timezone,
    }).format(new Date(value))
    : '-';

const statusClasses = (status: string): string => ({
    open: 'border-sky-200 bg-sky-50 text-sky-800',
    closed: 'border-slate-200 bg-slate-100 text-slate-700',
    converted: 'border-emerald-200 bg-emerald-50 text-emerald-800',
}[status] ?? 'border-slate-200 bg-white text-slate-700');
</script>

<template>
    <Head title="Lead Manager" />

    <DealerLayout>
        <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <div class="text-xs font-bold uppercase text-h2o-700">Sales</div>
                <h1 class="mt-1 text-2xl font-bold text-slate-950">Lead Manager</h1>
                <p class="mt-1 text-sm text-slate-500">Track enquiries from first interest through conversion.</p>
            </div>
            <Link v-if="page.props.auth.can.create_leads" href="/app/leads/create" class="h2o-button-primary">
                <Plus :size="18" />
                New lead
            </Link>
        </div>

        <form class="mt-6 rounded-lg border border-slate-200 bg-white p-4 shadow-sm" @submit.prevent="applyFilters">
            <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-[minmax(13rem,1.3fr)_repeat(4,minmax(7rem,0.7fr))_auto]">
                <label class="relative block">
                    <span class="sr-only">Search leads</span>
                    <Search class="pointer-events-none absolute left-3 top-3 text-slate-400" :size="18" />
                    <input v-model="form.search" type="search" class="h2o-field w-full pl-10" placeholder="Name, email or phone">
                </label>
                <select v-model="form.status" class="h2o-field w-full" aria-label="Status">
                    <option value="all">All statuses</option>
                    <option v-for="status in statuses" :key="status.value" :value="status.value">{{ status.label }}</option>
                </select>
                <select v-model="form.source" class="h2o-field w-full" aria-label="Source">
                    <option :value="null">All sources</option>
                    <option v-for="source in sources" :key="source.value" :value="source.value">{{ source.label }}</option>
                </select>
                <select v-model="form.salesperson_id" class="h2o-field w-full" aria-label="Salesperson">
                    <option :value="null">All salespeople</option>
                    <option v-for="salesperson in salespeople" :key="salesperson.id" :value="salesperson.id">{{ salesperson.name }}</option>
                </select>
                <select v-model="form.sort" class="h2o-field w-full" aria-label="Sort order">
                    <option value="newest">Newest first</option>
                    <option value="oldest">Oldest first</option>
                    <option value="name">Name</option>
                </select>
                <div class="flex gap-2">
                    <button type="submit" class="h2o-button-primary" :disabled="form.processing">Apply</button>
                    <button type="button" class="h2o-button-secondary px-3" aria-label="Clear filters" title="Clear filters" @click="clearFilters">
                        <RotateCcw :size="18" />
                    </button>
                </div>
            </div>
        </form>

        <section class="mt-5 overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
            <div class="hidden overflow-x-auto sm:block">
                <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                    <thead class="bg-slate-50 text-xs font-bold uppercase text-slate-500">
                        <tr>
                            <th class="px-4 py-3">Lead</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="hidden px-4 py-3 md:table-cell">Source</th>
                            <th class="hidden px-4 py-3 lg:table-cell">Salesperson</th>
                            <th class="hidden px-4 py-3 xl:table-cell">Activity</th>
                            <th class="hidden px-4 py-3 lg:table-cell">Created</th>
                            <th class="w-12 px-3 py-3"><span class="sr-only">Open</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="lead in leads.data" :key="lead.id" class="group hover:bg-h2o-50/40">
                            <td class="px-4 py-3">
                                <Link :href="lead.url" class="font-semibold text-slate-900 hover:text-h2o-800">{{ lead.display_name }}</Link>
                                <div class="mt-0.5 flex flex-wrap gap-x-2 text-xs text-slate-500">
                                    <span>#{{ lead.id }}</span>
                                    <span>{{ lead.email || lead.mobile || 'No contact details' }}</span>
                                    <span v-if="lead.contact_id" class="font-semibold text-emerald-700">Contact linked</span>
                                </div>
                            </td>
                            <td class="px-4 py-3">
                                <span class="rounded-full border px-2.5 py-1 text-xs font-semibold" :class="statusClasses(lead.status)">{{ lead.status_label }}</span>
                            </td>
                            <td class="hidden px-4 py-3 text-slate-600 md:table-cell">{{ lead.source_label || '-' }}</td>
                            <td class="hidden px-4 py-3 text-slate-600 lg:table-cell">{{ lead.salesperson?.name || '-' }}</td>
                            <td class="hidden px-4 py-3 xl:table-cell">
                                <div class="flex items-center gap-3 text-xs font-semibold text-slate-600">
                                    <span class="flex items-center gap-1"><CarFront :size="15" /> {{ lead.viewed_vehicles_count }}</span>
                                    <span class="flex items-center gap-1"><MessageSquareText :size="15" /> {{ lead.notes_count }}</span>
                                </div>
                            </td>
                            <td class="hidden whitespace-nowrap px-4 py-3 text-slate-500 lg:table-cell">{{ formatDate(lead.created_at) }}</td>
                            <td class="px-3 py-3">
                                <Link :href="lead.url" class="grid size-8 place-items-center rounded-md text-slate-400 group-hover:bg-white group-hover:text-h2o-800" :aria-label="`Open ${lead.display_name}`">
                                    <ChevronRight :size="18" />
                                </Link>
                            </td>
                        </tr>
                        <tr v-if="leads.data.length === 0">
                            <td colspan="7" class="px-4 py-16 text-center">
                                <UserSearch class="mx-auto text-slate-300" :size="36" />
                                <div class="mt-3 font-semibold text-slate-700">No leads found</div>
                                <div class="mt-1 text-sm text-slate-500">Try changing or clearing the current filters.</div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="divide-y divide-slate-100 sm:hidden">
                <Link v-for="lead in leads.data" :key="lead.id" :href="lead.url" class="flex items-center gap-3 px-4 py-4 hover:bg-h2o-50/40">
                    <div class="grid size-10 shrink-0 place-items-center rounded-full bg-h2o-100 font-bold text-h2o-900">{{ lead.display_name.charAt(0).toUpperCase() }}</div>
                    <div class="min-w-0 flex-1">
                        <div class="truncate font-semibold text-slate-900">{{ lead.display_name }}</div>
                        <div class="mt-1 flex flex-wrap items-center gap-2 text-xs text-slate-500">
                            <span class="rounded-full border px-2 py-0.5 font-semibold" :class="statusClasses(lead.status)">{{ lead.status_label }}</span>
                            <span>{{ lead.source_label || 'No source' }}</span>
                        </div>
                    </div>
                    <ChevronRight :size="18" class="text-slate-400" />
                </Link>
                <div v-if="leads.data.length === 0" class="px-4 py-14 text-center text-sm text-slate-500">No leads found.</div>
            </div>

            <div class="flex flex-col gap-3 border-t border-slate-200 px-4 py-3 text-sm sm:flex-row sm:items-center sm:justify-between">
                <div class="text-slate-500">Showing {{ leads.from ?? 0 }} to {{ leads.to ?? 0 }} of {{ leads.total }}</div>
                <div class="flex flex-wrap gap-1">
                    <Link
                        v-for="link in leads.links"
                        :key="link.label"
                        :href="link.url ?? '#'"
                        preserve-state
                        preserve-scroll
                        class="rounded-md border px-3 py-1.5 font-semibold"
                        :class="[
                            link.active ? 'border-h2o-700 bg-h2o-800 text-white' : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50',
                            !link.url ? 'pointer-events-none opacity-40' : '',
                        ]"
                    >
                        {{ paginationLabel(link.label) }}
                    </Link>
                </div>
            </div>
        </section>
    </DealerLayout>
</template>
