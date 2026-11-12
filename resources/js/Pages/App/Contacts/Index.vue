<script setup lang="ts">
import ColumnSortOption from '../../../Components/ColumnSortOption.vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { ChevronRight, Plus, RotateCcw, Search, UsersRound } from '@lucide/vue';
import ConfigurableListTable from '../../../Components/ConfigurableListTable.vue';
import ListViewSelector from '../../../Components/ListViewSelector.vue';
import DealerLayout from '../../../Layouts/DealerLayout.vue';
import type { ListViewConfig } from '../../../types/listViews';
import type { AppPageProps } from '../../../types/page';

interface ContactSummary {
    id: number;
    display_name: string;
    kind: string;
    first_name: string;
    last_name: string;
    type: string;
    status: string;
    email: string;
    alt_email: string | null;
    phone: string | null;
    phone_number: string;
    mobile: string | null;
    address_text: string;
    location: string | null;
    county: string | null;
    created_at: string | null;
    custom_fields: Record<string, string | null>;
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
    inactivity: string;
    sort: string;
    per_page: number;
}

const props = defineProps<{
    category_counts: Record<string, number>;
    contacts: PaginatedContacts;
    filters: ContactFilters;
    list_view: ListViewConfig;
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
    form.inactivity = '';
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

const contactRow = (row: object): ContactSummary => row as ContactSummary;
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
            <ListViewSelector :config="list_view" />

            <form
                class="grid gap-3 border-b border-slate-200 bg-slate-50/70 p-4 sm:grid-cols-2 xl:grid-cols-[minmax(12rem,1fr)_minmax(0,13rem)_minmax(0,13rem)_minmax(0,10rem)_7rem_auto]"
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
                    <option value="">All roles ({{ category_counts.all ?? 0 }})</option>
                    <option value="customer">Customers ({{ category_counts['customer'] ?? 0 }})</option>
                    <option value="supplier">Suppliers ({{ category_counts['supplier'] ?? 0 }})</option>
                    <option value="both">Customer & supplier ({{ category_counts.both ?? 0 }})</option>
                </select>

                <select v-model="form.inactivity" aria-label="Contact activity" class="h2o-field min-w-0 w-full" @change="applyFilters">
                    <option value="">All activity</option>
                    <option value="review">Contact review required</option>
                </select>

                <select v-model="form.sort" aria-label="Sort contacts" class="h2o-field w-full" @change="applyFilters"><ColumnSortOption :sort="form.sort" />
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

            <ConfigurableListTable
                :columns="list_view.selected_columns"
                :rows="contacts.data"
                :row-label="(row) => contactRow(row).display_name"
                :row-url="(row) => contactRow(row).url"
            >
                <template #cell-contact="{ row }">
                    <div class="flex min-w-56 items-center gap-3">
                        <div class="grid size-9 shrink-0 place-items-center rounded-full bg-h2o-100 text-xs font-bold text-h2o-900">
                            {{ contactInitials(contactRow(row)) }}
                        </div>
                        <div class="min-w-0">
                            <Link :href="contactRow(row).url" class="block truncate font-semibold text-slate-900 hover:text-h2o-800">
                                {{ contactRow(row).display_name }}
                            </Link>
                            <div class="mt-0.5 text-xs text-slate-500">#{{ contactRow(row).id }}</div>
                        </div>
                    </div>
                </template>
                <template #cell-kind="{ row }">{{ contactRow(row).kind === 'company' ? 'Company' : 'Person' }}</template>
                <template #cell-role="{ row }">
                    <span class="whitespace-nowrap rounded-full border border-h2o-100 bg-h2o-50 px-2.5 py-1 text-xs font-semibold text-h2o-800">
                        {{ roleLabel(contactRow(row).type) }}
                    </span>
                </template>
                <template #cell-status="{ row }">
                    <span class="capitalize">{{ contactRow(row).status }}</span>
                </template>
                <template #cell-first_name="{ row }">{{ contactRow(row).first_name || '-' }}</template>
                <template #cell-last_name="{ row }">{{ contactRow(row).last_name || '-' }}</template>
                <template #cell-email="{ row }"><span class="whitespace-nowrap">{{ contactRow(row).email || '-' }}</span></template>
                <template #cell-alt_email="{ row }"><span class="whitespace-nowrap">{{ contactRow(row).alt_email || '-' }}</span></template>
                <template #cell-phone="{ row }"><span class="whitespace-nowrap">{{ contactRow(row).phone || '-' }}</span></template>
                <template #cell-mobile="{ row }"><span class="whitespace-nowrap">{{ contactRow(row).mobile || '-' }}</span></template>
                <template #cell-address="{ row }"><span class="block min-w-52">{{ contactRow(row).address_text || '-' }}</span></template>
                <template #cell-location="{ row }"><span class="whitespace-nowrap">{{ contactRow(row).location || '-' }}</span></template>
                <template #cell-county="{ row }">{{ contactRow(row).county || '-' }}</template>
                <template #cell-created_at="{ row }"><span class="whitespace-nowrap">{{ formatDate(contactRow(row).created_at) }}</span></template>
                <template #empty>
                    <UsersRound class="mx-auto text-slate-300" :size="34" />
                    <div class="mt-3 font-semibold text-slate-700">No contacts found</div>
                    <div class="mt-1 text-sm text-slate-500">Try changing or clearing the current filters.</div>
                </template>
            </ConfigurableListTable>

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
