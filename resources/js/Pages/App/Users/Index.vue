<script setup lang="ts">
import ColumnSortOption from '../../../Components/ColumnSortOption.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ArrowUpDown, ChevronRight, Plus, RotateCcw, Search, ShieldCheck, UserCog, UsersRound, Wrench } from '@lucide/vue';
import ConfigurableListTable from '../../../Components/ConfigurableListTable.vue';
import ListViewSelector from '../../../Components/ListViewSelector.vue';
import DealerLayout from '../../../Layouts/DealerLayout.vue';
import type { ListViewConfig } from '../../../types/listViews';

interface RoleOption {
    value: string;
    label: string;
}

interface UserRow {
    id: number;
    user: string;
    name: string;
    email: string;
    operational_role: string | null;
    operational_role_label: string;
    access_level: string | null;
    access_level_label: string;
    status: 'active' | 'archived';
    status_label: string;
    pin: string;
    admin_access: boolean;
    display_order: number | null;
    created_at: string | null;
    custom_fields: Record<string, string | null>;
    edit_url: string | null;
}

interface PaginationLink {
    url: string | null;
    label: string;
    active: boolean;
}

interface PaginatedUsers {
    data: UserRow[];
    current_page: number;
    from: number | null;
    last_page: number;
    links: PaginationLink[];
    to: number | null;
    total: number;
}

interface UserFilters {
    search: string;
    role: string;
    access_level: string;
    status: 'active' | 'archived';
    sort: string;
    per_page: number;
}

const props = defineProps<{
    category_counts: Record<string, number>;
    users: PaginatedUsers;
    roles: RoleOption[];
    filters: UserFilters;
    summary: {
        active: number;
        technicians: number;
        administrators: number;
        archived: number;
    };
    list_view: ListViewConfig;
    technicians_url: string;
}>();

const form = useForm<UserFilters>({ ...props.filters });

const applyFilters = (): void => {
    form.get('/app/manage/users', {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
};

const clearFilters = (): void => {
    form.search = '';
    form.role = '';
    form.access_level = '';
    form.status = 'active';
    form.sort = 'name';
    form.per_page = 25;
    applyFilters();
};

const paginationLabel = (label: string): string => label
    .replace('&laquo; Previous', 'Previous')
    .replace('Next &raquo;', 'Next');

const userRow = (row: object): UserRow => row as UserRow;
</script>

<template>
    <Head title="Users" />

    <DealerLayout>
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <div class="mb-1 text-xs font-bold uppercase text-h2o-700">Manage</div>
                <h1 class="text-2xl font-bold text-slate-950">Users</h1>
                <p class="mt-1 text-sm text-slate-500">Company roles, access levels and technician setup for this dealer.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <Link :href="technicians_url" class="h2o-button-secondary">
                    <ArrowUpDown :size="18" />
                    Technician order
                </Link>
                <Link href="/app/manage/users/create" class="h2o-button-primary">
                    <Plus :size="18" />
                    New user
                </Link>
            </div>
        </div>

        <div class="mt-6 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
            <div class="rounded-lg border border-slate-200 bg-white px-4 py-3 shadow-sm">
                <div class="flex items-center gap-2 text-xs font-bold uppercase text-slate-500"><UsersRound :size="15" /> Active users</div>
                <div class="mt-1 text-xl font-bold text-slate-950">{{ summary.active }}</div>
            </div>
            <div class="rounded-lg border border-slate-200 bg-white px-4 py-3 shadow-sm">
                <div class="flex items-center gap-2 text-xs font-bold uppercase text-slate-500"><Wrench :size="15" /> Technicians</div>
                <div class="mt-1 text-xl font-bold text-slate-950">{{ summary.technicians }}</div>
            </div>
            <div class="rounded-lg border border-slate-200 bg-white px-4 py-3 shadow-sm">
                <div class="flex items-center gap-2 text-xs font-bold uppercase text-slate-500"><ShieldCheck :size="15" /> Administrators</div>
                <div class="mt-1 text-xl font-bold text-slate-950">{{ summary.administrators }}</div>
            </div>
            <div class="rounded-lg border border-slate-200 bg-white px-4 py-3 shadow-sm">
                <div class="text-xs font-bold uppercase text-slate-500">Archived</div>
                <div class="mt-1 text-xl font-bold text-slate-950">{{ summary.archived }}</div>
            </div>
        </div>

        <section class="mt-5 overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
            <ListViewSelector :config="list_view" />

            <form
                class="grid gap-3 border-b border-slate-200 bg-slate-50/70 p-4 xl:grid-cols-[minmax(16rem,1fr)_12rem_12rem_10rem_11rem_8rem_auto]"
                @submit.prevent="applyFilters"
            >
                <div class="relative">
                    <label for="user-search" class="sr-only">Search users</label>
                    <Search class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" :size="18" />
                    <input id="user-search" v-model="form.search" type="search" placeholder="Search name or email" class="h2o-field block w-full pl-10">
                </div>
                <select v-model="form.role" aria-label="Company role" class="h2o-field w-full" @change="applyFilters">
                    <option value="">All company roles ({{ category_counts.all ?? 0 }})</option>
                    <option v-for="role in roles" :key="role.value" :value="role.value">{{ role.label }} ({{ category_counts[role.value] ?? 0 }})</option>
                </select>
                <select v-model="form.access_level" aria-label="Access level" class="h2o-field w-full" @change="applyFilters">
                    <option value="">All access levels</option>
                    <option v-for="role in roles" :key="role.value" :value="role.value">{{ role.label }}</option>
                </select>
                <select v-model="form.status" aria-label="User status" class="h2o-field w-full" @change="applyFilters">
                    <option value="active">Active</option>
                    <option value="archived">Archived</option>
                </select>
                <select v-model="form.sort" aria-label="Sort users" class="h2o-field w-full" @change="applyFilters"><ColumnSortOption :sort="form.sort" />
                    <option value="name">Name A-Z</option>
                    <option value="newest">Newest first</option>
                    <option value="role">Company role</option>
                    <option value="access_level">Access level</option>
                </select>
                <select v-model="form.per_page" aria-label="Rows per page" class="h2o-field w-full" @change="applyFilters">
                    <option :value="25">25 rows</option>
                    <option :value="50">50 rows</option>
                    <option :value="100">100 rows</option>
                </select>
                <div class="flex gap-2">
                    <button type="submit" class="h2o-button-primary flex-1 xl:flex-none"><Search :size="17" /> Search</button>
                    <button type="button" class="h2o-button-secondary px-3" title="Clear filters" @click="clearFilters">
                        <RotateCcw :size="17" /><span class="xl:sr-only">Clear</span>
                    </button>
                </div>
            </form>

            <ConfigurableListTable
                :columns="list_view.selected_columns"
                :rows="users.data"
                :row-label="(row) => userRow(row).name"
                :row-url="(row) => userRow(row).edit_url"
            >
                <template #cell-user="{ row }">
                    <Link v-if="userRow(row).edit_url" :href="userRow(row).edit_url!" class="font-bold text-h2o-800 hover:text-h2o-950">{{ userRow(row).name }}</Link>
                    <span v-else class="font-bold text-slate-900">{{ userRow(row).name }}</span>
                </template>
                <template #cell-operational_role="{ row }">{{ userRow(row).operational_role_label }}</template>
                <template #cell-access_level="{ row }"><span class="font-semibold text-slate-800">{{ userRow(row).access_level_label }}</span></template>
                <template #cell-status="{ row }">
                    <span class="rounded-full border px-2.5 py-1 text-xs font-semibold" :class="userRow(row).status === 'active' ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : 'border-slate-200 bg-slate-100 text-slate-600'">
                        {{ userRow(row).status_label }}
                    </span>
                </template>
                <template #empty>
                    <UserCog class="mx-auto text-slate-300" :size="34" />
                    <div class="mt-3 font-semibold text-slate-700">No users found</div>
                    <div class="mt-1 text-sm text-slate-500">Try changing or clearing the current filters.</div>
                </template>
            </ConfigurableListTable>

            <div class="divide-y divide-slate-100 md:hidden">
                <Link v-for="user in users.data" :key="user.id" :href="user.edit_url ?? '/app/manage/users'" class="flex items-center gap-3 px-4 py-3.5 hover:bg-h2o-50/50">
                    <div class="grid size-10 shrink-0 place-items-center rounded-md text-white" :style="{ backgroundColor: user.status === 'active' ? '#086575' : '#64748b' }">
                        {{ user.name.split(/\s+/).slice(0, 2).map((part) => part[0]).join('').toUpperCase() }}
                    </div>
                    <div class="min-w-0 flex-1">
                        <div class="truncate font-bold text-slate-900">{{ user.name }}</div>
                        <div class="mt-0.5 truncate text-xs text-slate-500">{{ user.operational_role_label }} | {{ user.access_level_label }}</div>
                    </div>
                    <ChevronRight v-if="user.edit_url" :size="17" class="text-slate-400" />
                </Link>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 bg-slate-50/70 px-4 py-3 text-sm sm:px-5">
                <div class="text-slate-500"><template v-if="users.total">Showing {{ users.from }}-{{ users.to }} of {{ users.total }}</template><template v-else>No records</template></div>
                <nav v-if="users.last_page > 1" aria-label="Users pagination" class="flex flex-wrap gap-1">
                    <template v-for="link in users.links" :key="link.label">
                        <Link v-if="link.url" :href="link.url" preserve-scroll preserve-state class="grid min-h-9 min-w-9 place-items-center rounded-md border px-3 text-sm font-semibold transition" :class="link.active ? 'border-h2o-800 bg-h2o-800 text-white' : 'border-slate-300 bg-white text-slate-600 hover:border-h2o-300 hover:text-h2o-800'">{{ paginationLabel(link.label) }}</Link>
                        <span v-else class="grid min-h-9 min-w-9 place-items-center rounded-md border border-slate-200 bg-white px-3 text-slate-400">{{ paginationLabel(link.label) }}</span>
                    </template>
                </nav>
            </div>
        </section>
    </DealerLayout>
</template>
