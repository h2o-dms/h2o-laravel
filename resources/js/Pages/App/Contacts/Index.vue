<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { ChevronRight, Plus, RotateCcw, Search, UsersRound } from '@lucide/vue';
import DealerLayout from '../../../Layouts/DealerLayout.vue';
import type { AppPageProps } from '../../../types/page';

interface ContactSummary {
    id: number;
    display_name: string;
    type: string;
    status: string;
    email: string;
    phone: string | null;
    location: string | null;
    created_at: string | null;
    url: string;
}

interface PaginationLink {
    url: string | null;
    label: string;
    active: boolean;
}

interface PaginatedContacts {
    data: ContactSummary[];
    current_page: number;
    from: number | null;
    last_page: number;
    links: PaginationLink[];
    per_page: number;
    to: number | null;
    total: number;
}

interface ContactFilters {
    search: string;
    type: string;
    sort: 'newest' | 'oldest' | 'name';
    per_page: number;
}

const props = defineProps<{
    contacts: PaginatedContacts;
    filters: ContactFilters;
}>();

const page = usePage<AppPageProps>();
const form = useForm<ContactFilters>({ ...props.filters });

const applyFilters = (): void => {
    form.get('/app/contacts', {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
};

const clearFilters = (): void => {
    form.search = '';
    form.type = '';
    form.sort = 'newest';
    form.per_page = 25;
    applyFilters();
};

const paginationLabel = (label: string): string => label
    .replace('&laquo; Previous', 'Previous')
    .replace('Next &raquo;', 'Next');

const formatDate = (value: string | null): string => {
    if (!value) {
        return '-';
    }

    return new Intl.DateTimeFormat('en-IE', {
        dateStyle: 'medium',
        timeZone: page.props.locale.timezone,
    }).format(new Date(value));
};

const contactInitials = (contact: ContactSummary): string => contact.display_name
    .split(/\s+/)
    .filter(Boolean)
    .slice(0, 2)
    .map((part) => part[0]?.toUpperCase())
    .join('') || 'C';

const roleLabel = (type: string): string => ({
    customer: 'Customer',
    supplier: 'Supplier',
    both: 'Customer & supplier',
}[type] ?? type);
</script>

<template>
    <Head title="Contacts" />

    <DealerLayout>
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <div class="mb-1 text-xs font-bold uppercase text-h2o-700">Manage</div>
                <h1 class="text-2xl font-bold text-slate-950">Contacts</h1>
                <p class="mt-1 text-sm text-slate-500">Customers and suppliers for the current dealer.</p>
            </div>
            <div class="flex items-center gap-3">
                <div class="rounded-md border border-h2o-100 bg-h2o-50 px-3 py-2 text-sm font-semibold text-h2o-900">
                    {{ contacts.total.toLocaleString('en-IE') }} contacts
                </div>
                <Link v-if="page.props.auth.can.create_contacts" href="/app/contacts/create" class="h2o-button-primary">
                    <Plus :size="18" />
                    New contact
                </Link>
            </div>
        </div>

        <section class="mt-6 overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
            <form
                class="grid gap-3 border-b border-slate-200 bg-slate-50/70 p-4 xl:grid-cols-[minmax(18rem,1fr)_13rem_11rem_8rem_auto]"
                @submit.prevent="applyFilters"
            >
                <div class="relative">
                    <label for="contact-search" class="sr-only">Search contacts</label>
                    <Search class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" :size="18" />
                    <input
                        id="contact-search"
                        v-model="form.search"
                        type="search"
                        placeholder="Search name, email or phone"
                        class="h2o-field block w-full pl-10"
                    >
                </div>

                <select v-model="form.type" aria-label="Contact role" class="h2o-field w-full" @change="applyFilters">
                    <option value="">All roles</option>
                    <option value="customer">Customers</option>
                    <option value="supplier">Suppliers</option>
                    <option value="both">Customer & supplier</option>
                </select>

                <select v-model="form.sort" aria-label="Sort contacts" class="h2o-field w-full" @change="applyFilters">
                    <option value="newest">Newest first</option>
                    <option value="oldest">Oldest first</option>
                    <option value="name">Name A-Z</option>
                </select>

                <select v-model="form.per_page" aria-label="Rows per page" class="h2o-field w-full" @change="applyFilters">
                    <option :value="25">25 rows</option>
                    <option :value="50">50 rows</option>
                    <option :value="100">100 rows</option>
                </select>

                <div class="flex gap-2">
                    <button type="submit" class="h2o-button-primary flex-1 xl:flex-none">
                        <Search :size="17" />
                        Search
                    </button>
                    <button type="button" class="h2o-button-secondary px-3" title="Clear filters" @click="clearFilters">
                        <RotateCcw :size="17" />
                        <span class="xl:sr-only">Clear</span>
                    </button>
                </div>
            </form>

            <div class="hidden overflow-x-auto sm:block">
                <table class="min-w-full text-left text-sm">
                    <thead class="border-b border-slate-200 bg-white text-xs font-bold uppercase text-slate-500">
                        <tr>
                            <th class="px-4 py-3.5 sm:px-5">Contact</th>
                            <th class="px-4 py-3.5">Role</th>
                            <th class="hidden px-4 py-3.5 md:table-cell">Email</th>
                            <th class="hidden px-4 py-3.5 sm:table-cell">Phone</th>
                            <th class="hidden px-4 py-3.5 xl:table-cell">Location</th>
                            <th class="hidden px-4 py-3.5 lg:table-cell">Created</th>
                            <th class="w-12 px-3 py-3.5"><span class="sr-only">Open contact</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="contact in contacts.data" :key="contact.id" class="group transition hover:bg-h2o-50/50">
                            <td class="min-w-56 px-4 py-3 sm:px-5">
                                <div class="flex items-center gap-3">
                                    <div class="grid size-9 shrink-0 place-items-center rounded-full bg-h2o-100 text-xs font-bold text-h2o-900">
                                        {{ contactInitials(contact) }}
                                    </div>
                                    <div class="min-w-0">
                                        <Link :href="contact.url" class="block truncate font-semibold text-slate-900 hover:text-h2o-800">
                                            {{ contact.display_name }}
                                        </Link>
                                        <div class="mt-0.5 flex items-center gap-2 text-xs text-slate-500">
                                            <span>#{{ contact.id }}</span>
                                            <span v-if="contact.status === 'archived'" class="rounded bg-slate-100 px-1.5 py-0.5 font-semibold text-slate-600">
                                                Archived
                                            </span>
                                        </div>
                                    </div>
                                </div>
                            </td>
                            <td class="whitespace-nowrap px-4 py-3">
                                <span class="rounded-full border border-h2o-100 bg-h2o-50 px-2.5 py-1 text-xs font-semibold text-h2o-800">
                                    {{ roleLabel(contact.type) }}
                                </span>
                            </td>
                            <td class="hidden max-w-64 truncate px-4 py-3 text-slate-600 md:table-cell">{{ contact.email || '-' }}</td>
                            <td class="hidden whitespace-nowrap px-4 py-3 text-slate-600 sm:table-cell">{{ contact.phone || '-' }}</td>
                            <td class="hidden max-w-56 truncate px-4 py-3 text-slate-600 xl:table-cell">{{ contact.location || '-' }}</td>
                            <td class="hidden whitespace-nowrap px-4 py-3 text-slate-500 lg:table-cell">{{ formatDate(contact.created_at) }}</td>
                            <td class="px-3 py-3">
                                <Link
                                    :href="contact.url"
                                    class="grid size-8 place-items-center rounded-md text-slate-400 transition group-hover:bg-white group-hover:text-h2o-800"
                                    :aria-label="`Open ${contact.display_name}`"
                                >
                                    <ChevronRight :size="18" />
                                </Link>
                            </td>
                        </tr>
                        <tr v-if="contacts.data.length === 0">
                            <td colspan="7" class="px-4 py-16 text-center">
                                <UsersRound class="mx-auto text-slate-300" :size="34" />
                                <div class="mt-3 font-semibold text-slate-700">No contacts found</div>
                                <div class="mt-1 text-sm text-slate-500">Try changing or clearing the current filters.</div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="divide-y divide-slate-100 sm:hidden">
                <Link
                    v-for="contact in contacts.data"
                    :key="contact.id"
                    :href="contact.url"
                    class="flex items-center gap-3 px-4 py-3.5 transition hover:bg-h2o-50/50"
                >
                    <div class="grid size-10 shrink-0 place-items-center rounded-full bg-h2o-100 text-xs font-bold text-h2o-900">
                        {{ contactInitials(contact) }}
                    </div>
                    <div class="min-w-0 flex-1">
                        <div class="truncate font-semibold text-slate-900">{{ contact.display_name }}</div>
                        <div class="mt-0.5 flex flex-wrap items-center gap-2 text-xs text-slate-500">
                            <span>#{{ contact.id }}</span>
                            <span v-if="contact.phone">{{ contact.phone }}</span>
                            <span v-if="contact.status === 'archived'" class="rounded bg-slate-100 px-1.5 py-0.5 font-semibold text-slate-600">
                                Archived
                            </span>
                        </div>
                    </div>
                    <div class="flex shrink-0 items-center gap-1.5">
                        <span class="max-w-28 truncate rounded-full border border-h2o-100 bg-h2o-50 px-2 py-1 text-xs font-semibold text-h2o-800">
                            {{ roleLabel(contact.type) }}
                        </span>
                        <ChevronRight :size="17" class="text-slate-400" />
                    </div>
                </Link>

                <div v-if="contacts.data.length === 0" class="px-4 py-14 text-center">
                    <UsersRound class="mx-auto text-slate-300" :size="34" />
                    <div class="mt-3 font-semibold text-slate-700">No contacts found</div>
                    <div class="mt-1 text-sm text-slate-500">Try changing or clearing the current filters.</div>
                </div>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 bg-slate-50/70 px-4 py-3 text-sm sm:px-5">
                <div class="text-slate-500">
                    <template v-if="contacts.total">Showing {{ contacts.from }}-{{ contacts.to }} of {{ contacts.total }}</template>
                    <template v-else>No records</template>
                </div>
                <nav v-if="contacts.last_page > 1" aria-label="Contacts pagination" class="flex flex-wrap gap-1">
                    <template v-for="link in contacts.links" :key="link.label">
                        <Link
                            v-if="link.url"
                            :href="link.url"
                            preserve-scroll
                            preserve-state
                            class="grid min-h-9 min-w-9 place-items-center rounded-md border px-3 text-sm font-semibold transition"
                            :class="link.active
                                ? 'border-h2o-800 bg-h2o-800 text-white'
                                : 'border-slate-300 bg-white text-slate-600 hover:border-h2o-300 hover:text-h2o-800'"
                        >
                            {{ paginationLabel(link.label) }}
                        </Link>
                        <span v-else class="grid min-h-9 min-w-9 place-items-center rounded-md border border-slate-200 bg-white px-3 text-slate-400">
                            {{ paginationLabel(link.label) }}
                        </span>
                    </template>
                </nav>
            </div>
        </section>
    </DealerLayout>
</template>
