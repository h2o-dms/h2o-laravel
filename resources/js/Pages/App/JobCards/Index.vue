<script setup lang="ts">
import { computed } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ClipboardList, Pencil, Plus, RotateCcw, Search } from '@lucide/vue';
import JobCardStatusBadge from '../../../Components/JobCardStatusBadge.vue';
import DealerLayout from '../../../Layouts/DealerLayout.vue';

interface SelectOption {
    id: number;
    name: string;
}

interface StatusOption {
    value: 'active' | 'awaiting_approval' | 'closed';
    label: string;
}

interface JobCardRow {
    id: number;
    number: number | null;
    status: string;
    date: string | null;
    pipeline: string | null;
    work_category: string | null;
    contact: string | null;
    registration: string | null;
    vehicle: string | null;
    technicians: string[];
    detail_url: string;
    edit_url: string | null;
}

interface PaginationLink {
    url: string | null;
    label: string;
    active: boolean;
}

interface PaginatedJobCards {
    data: JobCardRow[];
    current_page: number;
    from: number | null;
    last_page: number;
    links: PaginationLink[];
    per_page: number;
    to: number | null;
    total: number;
}

interface JobCardFilters {
    search: string;
    job_status: 'active' | 'awaiting_approval' | 'closed' | null;
    pipeline_id: number | null;
    work_category_id: number | null;
    technician_id: number | null;
    date_from: string;
    date_to: string;
    per_page: number;
}

const props = defineProps<{ archived: boolean; management: { templates: boolean; categories: boolean };
    job_cards: PaginatedJobCards;
    filters: JobCardFilters;
    filter_options: {
        job_statuses: StatusOption[];
        pipelines: SelectOption[];
        work_categories: SelectOption[];
        technicians: SelectOption[];
    };
    actions: { create_url: string | null };
}>();

const form = useForm<JobCardFilters & { archived: number }>({ ...props.filters, archived: props.archived ? 1 : 0 });

const hasActiveFilters = computed(() => Boolean(
    form.search
    || form.job_status
    || form.pipeline_id
    || form.work_category_id
    || form.technician_id
    || form.date_from
    || form.date_to,
));

const applyFilters = (): void => {
    form.get('/app/service/job-cards', {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
};

const clearFilters = (): void => {
    Object.assign(form, {
        search: '',
        job_status: null,
        pipeline_id: null,
        work_category_id: null,
        technician_id: null,
        date_from: '',
        date_to: '',
        per_page: 25,
    });
    applyFilters();
};

const formatDate = (value: string | null): string => {
    if (!value) return '—';

    const [year, month, day] = value.slice(0, 10).split('-').map(Number);
    return new Intl.DateTimeFormat('en-IE', { dateStyle: 'medium' }).format(new Date(year, month - 1, day));
};

const paginationLabel = (label: string): string => label
    .replace('&laquo; Previous', 'Previous')
    .replace('Next &raquo;', 'Next');

const techniciansLabel = (technicians: string[]): string => technicians.length ? technicians.join(', ') : 'Unassigned';
</script>

<template>
    <Head title="Job Cards" />

    <DealerLayout><div class="mb-4 flex flex-wrap gap-3"><Link href="/app/service/job-cards" class="h2o-button-secondary">Current job cards</Link><Link href="/app/service/job-cards?archived=1" class="h2o-button-secondary">Archived job cards</Link><Link v-if="management.templates" href="/app/manage/job-card-templates" class="h2o-button-secondary">Templates</Link><Link v-if="management.categories" href="/app/manage/work-categories" class="h2o-button-secondary">Work categories</Link></div>
        <header class="flex flex-wrap items-end justify-between gap-4">
            <div><div class="mb-1 text-xs font-bold uppercase text-h2o-700">Service</div><h1 class="text-2xl font-bold text-slate-950">Job Cards</h1><p class="mt-1 text-sm text-slate-500">Workshop jobs, estimates and technician assignments.</p></div>
            <Link v-if="actions.create_url" :href="actions.create_url" class="h2o-button-primary"><Plus :size="18" /> New job card</Link>
        </header>

        <section class="mt-6 overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm" aria-labelledby="job-cards-heading">
            <h2 id="job-cards-heading" class="sr-only">Job card list</h2>

            <form class="grid gap-3 border-b border-slate-200 bg-slate-50/70 p-4 md:grid-cols-2 xl:grid-cols-4" @submit.prevent="applyFilters">
                <div class="relative md:col-span-2">
                    <label for="job-card-search" class="sr-only">Search job cards</label>
                    <Search class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" :size="18" />
                    <input id="job-card-search" v-model="form.search" type="search" placeholder="Job number, contact, registration or vehicle" class="h2o-field block w-full pl-10">
                </div>

                <div>
                    <label for="job-card-status" class="sr-only">Job status</label>
                    <select id="job-card-status" v-model="form.job_status" class="h2o-field w-full" @change="applyFilters">
                        <option :value="null">All job statuses</option>
                        <option v-for="status in filter_options.job_statuses" :key="status.value" :value="status.value">{{ status.label }}</option>
                    </select>
                </div>

                <div>
                    <label for="job-card-pipeline" class="sr-only">Pipeline</label>
                    <select id="job-card-pipeline" v-model="form.pipeline_id" class="h2o-field w-full" @change="applyFilters">
                        <option :value="null">All pipelines</option>
                        <option v-for="pipeline in filter_options.pipelines" :key="pipeline.id" :value="pipeline.id">{{ pipeline.name }}</option>
                    </select>
                </div>

                <div>
                    <label for="job-card-work-category" class="sr-only">Work category</label>
                    <select id="job-card-work-category" v-model="form.work_category_id" class="h2o-field w-full" @change="applyFilters">
                        <option :value="null">All work categories</option>
                        <option v-for="category in filter_options.work_categories" :key="category.id" :value="category.id">{{ category.name }}</option>
                    </select>
                </div>

                <div>
                    <label for="job-card-technician" class="sr-only">Technician</label>
                    <select id="job-card-technician" v-model="form.technician_id" class="h2o-field w-full" @change="applyFilters">
                        <option :value="null">All technicians</option>
                        <option v-for="technician in filter_options.technicians" :key="technician.id" :value="technician.id">{{ technician.name }}</option>
                    </select>
                </div>

                <div>
                    <label for="job-card-date-from" class="sr-only">Job date from</label>
                    <input id="job-card-date-from" v-model="form.date_from" type="date" class="h2o-field w-full" @change="applyFilters">
                </div>

                <div>
                    <label for="job-card-date-to" class="sr-only">Job date to</label>
                    <input id="job-card-date-to" v-model="form.date_to" type="date" class="h2o-field w-full" @change="applyFilters">
                </div>

                <div>
                    <label for="job-card-per-page" class="sr-only">Rows per page</label>
                    <select id="job-card-per-page" v-model="form.per_page" class="h2o-field w-full" @change="applyFilters">
                        <option :value="25">25 rows</option>
                        <option :value="50">50 rows</option>
                        <option :value="100">100 rows</option>
                    </select>
                </div>

                <div class="flex gap-2">
                    <button type="submit" class="h2o-button-primary flex-1 xl:flex-none">
                        <Search :size="17" />
                        Search
                    </button>
                    <button v-if="hasActiveFilters" type="button" class="h2o-button-secondary px-3" @click="clearFilters">
                        <RotateCcw :size="17" />
                        Reset filters
                    </button>
                </div>
            </form>

            <div v-if="job_cards.data.length" class="hidden overflow-x-auto md:block">
                <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                    <thead class="bg-slate-50 text-xs font-bold uppercase tracking-wide text-slate-500">
                        <tr>
                            <th scope="col" class="px-5 py-3">Job</th>
                            <th scope="col" class="px-5 py-3">Date</th>
                            <th scope="col" class="px-5 py-3">Status</th>
                            <th scope="col" class="px-5 py-3">Pipeline</th>
                            <th scope="col" class="px-5 py-3">Work category</th>
                            <th scope="col" class="px-5 py-3">Customer / vehicle</th>
                            <th scope="col" class="px-5 py-3">Technicians</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        <tr v-for="jobCard in job_cards.data" :key="jobCard.id">
                            <td class="whitespace-nowrap px-5 py-4"><Link :href="jobCard.detail_url" class="font-bold text-h2o-800 hover:text-h2o-950">{{ jobCard.number === null ? 'Unnumbered' : `#${jobCard.number}` }}</Link></td>
                            <td class="whitespace-nowrap px-5 py-4 text-slate-600">{{ formatDate(jobCard.date) }}</td>
                            <td class="whitespace-nowrap px-5 py-4">
                                <JobCardStatusBadge :status="jobCard.status" />
                            </td>
                            <td class="px-5 py-4 text-slate-700">{{ jobCard.pipeline || '—' }}</td>
                            <td class="px-5 py-4 text-slate-700">{{ jobCard.work_category || '—' }}</td>
                            <td class="px-5 py-4">
                                <div class="font-semibold text-slate-800">{{ jobCard.contact || 'No contact' }}</div>
                                <div class="mt-0.5 text-xs text-slate-500">{{ jobCard.registration || 'No registration' }}<template v-if="jobCard.vehicle"> · {{ jobCard.vehicle }}</template></div>
                            </td>
                            <td class="px-5 py-4"><div class="flex items-center justify-between gap-3"><span class="text-slate-600">{{ techniciansLabel(jobCard.technicians) }}</span><Link v-if="jobCard.edit_url" :href="jobCard.edit_url" class="grid size-9 shrink-0 place-items-center rounded-md text-slate-500 hover:bg-slate-100 hover:text-h2o-800" title="Edit job card"><Pencil :size="16" /></Link></div></td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div v-if="job_cards.data.length" class="divide-y divide-slate-100 md:hidden">
                <article v-for="jobCard in job_cards.data" :key="jobCard.id" class="px-4 py-4">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <Link :href="jobCard.detail_url" class="font-bold text-h2o-800">{{ jobCard.number === null ? 'Unnumbered job' : `Job #${jobCard.number}` }}</Link>
                            <div class="mt-0.5 text-xs text-slate-500">{{ formatDate(jobCard.date) }}</div>
                        </div>
                        <JobCardStatusBadge :status="jobCard.status" />
                    </div>
                    <div class="mt-3 font-semibold text-slate-800">{{ jobCard.contact || 'No contact' }}</div>
                    <div class="mt-0.5 text-sm text-slate-600">{{ jobCard.registration || 'No registration' }}<template v-if="jobCard.vehicle"> · {{ jobCard.vehicle }}</template></div>
                    <dl class="mt-3 grid grid-cols-2 gap-x-3 gap-y-2 text-xs">
                        <div><dt class="font-semibold text-slate-500">Pipeline</dt><dd class="mt-0.5 text-slate-700">{{ jobCard.pipeline || '—' }}</dd></div>
                        <div><dt class="font-semibold text-slate-500">Work category</dt><dd class="mt-0.5 text-slate-700">{{ jobCard.work_category || '—' }}</dd></div>
                        <div class="col-span-2"><dt class="font-semibold text-slate-500">Technicians</dt><dd class="mt-0.5 text-slate-700">{{ techniciansLabel(jobCard.technicians) }}</dd></div>
                    </dl>
                </article>
            </div>

            <div v-else class="px-6 py-14 text-center">
                <ClipboardList class="mx-auto text-slate-300" :size="38" />
                <div class="mt-3 font-semibold text-slate-700">No job cards found</div>
                <p class="mt-1 text-sm text-slate-500">{{ hasActiveFilters ? 'Try changing or resetting the current filters.' : 'Imported job cards will appear here.' }}</p>
                <button v-if="hasActiveFilters" type="button" class="h2o-button-secondary mt-4" @click="clearFilters">
                    <RotateCcw :size="17" />
                    Reset filters
                </button>
            </div>

            <footer class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 bg-slate-50/70 px-4 py-3 text-sm sm:px-5">
                <div class="text-slate-500">
                    <template v-if="job_cards.total">Showing {{ job_cards.from }}-{{ job_cards.to }} of {{ job_cards.total }}</template>
                    <template v-else>No records</template>
                </div>
                <nav v-if="job_cards.last_page > 1" aria-label="Job cards pagination" class="flex flex-wrap gap-1">
                    <template v-for="link in job_cards.links" :key="link.label">
                        <Link v-if="link.url" :href="link.url" preserve-scroll preserve-state class="grid min-h-9 min-w-9 place-items-center rounded-md border px-3 text-sm font-semibold" :class="link.active ? 'border-h2o-800 bg-h2o-800 text-white' : 'border-slate-300 bg-white text-slate-600 hover:border-h2o-300 hover:text-h2o-800'">{{ paginationLabel(link.label) }}</Link>
                        <span v-else class="grid min-h-9 min-w-9 place-items-center rounded-md border border-slate-200 bg-white px-3 text-slate-400">{{ paginationLabel(link.label) }}</span>
                    </template>
                </nav>
            </footer>
        </section>
    </DealerLayout>
</template>
