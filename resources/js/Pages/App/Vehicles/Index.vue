<script setup lang="ts">
import ColumnSortOption from '../../../Components/ColumnSortOption.vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { CalendarDays, CarFront, ChevronRight, CircleDollarSign, Clock3, Plus, RotateCcw, Search } from '@lucide/vue';
import { ref } from 'vue';
import ConfigurableListTable from '../../../Components/ConfigurableListTable.vue';
import ListViewSelector from '../../../Components/ListViewSelector.vue';
import DealerLayout from '../../../Layouts/DealerLayout.vue';
import type { ListViewConfig } from '../../../types/listViews';
import type { AppPageProps } from '../../../types/page';

interface SelectOption {
    id: number;
    name: string;
}

interface StatusOption {
    value: string;
    label: string;
}

interface VehicleSummary {
    id: number;
    stock_number: number;
    registration: string;
    display_name: string;
    make: string;
    model: string;
    trim: string;
    status: string;
    status_label: string;
    year: number | null;
    image: string | null;
    odometer: number | null;
    odometer_type: string | null;
    ready_for_sale: boolean;
    advertise: boolean;
    retail_price: number;
    date_bought: string | null;
    vehicle_category: string | null;
    stock_list: string | null;
    chassis: string;
    colour: string | null;
    fuel: string | null;
    purchase_price?: number;
    vat?: number;
    total_cost?: number;
    supplier?: string | null;
    supplier_reference?: string | null;
    days_in_stock: number | null;
    key_location: string | number | null;
    price_checker: string | null;
    price_checker_days: number | null;
    price_checker_url: string | null;
    custom_fields: Record<string, string | null>;
    url: string;
}

interface PaginationLink {
    url: string | null;
    label: string;
    active: boolean;
}

interface PaginatedVehicles {
    data: VehicleSummary[];
    current_page: number;
    from: number | null;
    last_page: number;
    links: PaginationLink[];
    per_page: number;
    to: number | null;
    total: number;
}

interface VehicleFilters {
    search: string | null;
    status: string | null;
    vehicle_type_id: number | null;
    category_id: number | null;
    ready_for_sale: boolean | null;
    sort: string;
    per_page: number;
}

const props = defineProps<{
    stock_list_counts: Record<string, number>;
    vehicles: PaginatedVehicles;
    filters: VehicleFilters;
    statuses: StatusOption[];
    vehicle_types: SelectOption[];
    stock_lists: SelectOption[];
    list_view: ListViewConfig;
    summary: {
        current_stock: number;
        in_stock: number;
        awaiting_invoice: number;
        awaiting_approval: number;
        average_days: number;
    };
}>();

const page = usePage<AppPageProps>();
const form = useForm<VehicleFilters>({ ...props.filters });
const checkingPriceFor = ref<number | null>(null);

const applyFilters = (): void => {
    form.get('/app/vehicles', {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
};

const clearFilters = (): void => {
    form.search = null;
    form.status = null;
    form.vehicle_type_id = null;
    form.category_id = null;
    form.ready_for_sale = null;
    form.sort = 'newest';
    form.per_page = 25;
    applyFilters();
};

const paginationLabel = (label: string): string => label
    .replace('&laquo; Previous', 'Previous')
    .replace('Next &raquo;', 'Next');

const formatCurrency = (value: number | undefined): string => value === undefined ? '—' : new Intl.NumberFormat('en-IE', {
    style: 'currency',
    currency: page.props.dealer?.currency || 'EUR',
    maximumFractionDigits: 0,
}).format(value);

const formatDate = (value: string | null): string => value
    ? new Intl.DateTimeFormat('en-IE', {
        dateStyle: 'medium',
        timeZone: page.props.locale.timezone,
    }).format(new Date(value))
    : '-';

const statusClass = (status: string): string => ({
    stock: 'border-emerald-200 bg-emerald-50 text-emerald-800',
    'awaiting invoice': 'border-amber-200 bg-amber-50 text-amber-800',
    'awaiting approval': 'border-sky-200 bg-sky-50 text-sky-800',
    archived: 'border-slate-200 bg-slate-100 text-slate-700',
}[status] ?? 'border-slate-200 bg-slate-50 text-slate-700');

const hideBrokenImage = (event: Event): void => {
    (event.currentTarget as HTMLImageElement).classList.add('hidden');
};

const priceCheckerClass = (status: string | null): string => ({
    green: 'bg-emerald-600 text-white ring-emerald-200',
    orange: 'bg-amber-500 text-white ring-amber-200',
    red: 'bg-red-600 text-white ring-red-200',
    x: 'bg-slate-300 text-slate-600 ring-slate-200',
}[status ?? ''] ?? 'bg-slate-300 text-slate-600 ring-slate-200');

const priceCheckerTitle = (vehicle: VehicleSummary): string => {
    if (vehicle.price_checker === 'x') {
        return 'Price checker is disabled';
    }

    const days = vehicle.price_checker_days === null ? 'No check date' : `${vehicle.price_checker_days} day(s)`;

    return vehicle.price_checker_url
        ? `${days}. Click to confirm the price check.`
        : days;
};

const confirmPriceCheck = (vehicle: VehicleSummary): void => {
    if (!vehicle.price_checker_url || checkingPriceFor.value !== null) {
        return;
    }

    checkingPriceFor.value = vehicle.id;
    router.patch(vehicle.price_checker_url, {}, {
        preserveScroll: true,
        onFinish: () => {
            checkingPriceFor.value = null;
        },
    });
};

const vehicleRow = (row: object): VehicleSummary => row as VehicleSummary;
</script>

<template>
    <Head title="Current Stock" />

    <DealerLayout>
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <div class="mb-1 text-xs font-bold uppercase text-h2o-700">Sales</div>
                <h1 class="text-2xl font-bold text-slate-950">Current Stock</h1>
                <p class="mt-1 text-sm text-slate-500">Live vehicle inventory for the current dealer.</p>
            </div>
            <Link v-if="page.props.auth.can.create_vehicles" href="/app/vehicles/create" class="h2o-button-primary">
                <Plus :size="18" />
                Add vehicle
            </Link>
        </div>

        <section class="mt-6 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
            <div class="rounded-lg border border-slate-200 bg-white p-4 shadow-sm">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-bold uppercase text-slate-500">Current stock</span>
                    <CarFront :size="18" class="text-h2o-700" />
                </div>
                <div class="mt-2 text-2xl font-bold text-slate-950">{{ summary.current_stock.toLocaleString('en-IE') }}</div>
                <div class="mt-1 text-xs text-slate-500">{{ summary.in_stock }} immediately available</div>
            </div>
            <div class="rounded-lg border border-slate-200 bg-white p-4 shadow-sm">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-bold uppercase text-slate-500">Awaiting invoice</span>
                    <CircleDollarSign :size="18" class="text-amber-600" />
                </div>
                <div class="mt-2 text-2xl font-bold text-slate-950">{{ summary.awaiting_invoice.toLocaleString('en-IE') }}</div>
                <div class="mt-1 text-xs text-slate-500">Booked vehicles</div>
            </div>
            <div class="rounded-lg border border-slate-200 bg-white p-4 shadow-sm">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-bold uppercase text-slate-500">Awaiting approval</span>
                    <CalendarDays :size="18" class="text-sky-600" />
                </div>
                <div class="mt-2 text-2xl font-bold text-slate-950">{{ summary.awaiting_approval.toLocaleString('en-IE') }}</div>
                <div class="mt-1 text-xs text-slate-500">Sales sheet review</div>
            </div>
            <div class="rounded-lg border border-slate-200 bg-white p-4 shadow-sm">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-bold uppercase text-slate-500">Average age</span>
                    <Clock3 :size="18" class="text-h2o-700" />
                </div>
                <div class="mt-2 text-2xl font-bold text-slate-950">{{ summary.average_days }} days</div>
                <div class="mt-1 text-xs text-slate-500">Across current stock</div>
            </div>
        </section>

        <section class="mt-5 overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
            <ListViewSelector :config="list_view" />

            <form
                class="grid gap-3 border-b border-slate-200 bg-slate-50/70 p-4 md:grid-cols-2 xl:grid-cols-4"
                @submit.prevent="applyFilters"
            >
                <div class="relative md:col-span-2">
                    <label for="vehicle-search" class="sr-only">Search vehicles</label>
                    <Search class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" :size="18" />
                    <input
                        id="vehicle-search"
                        v-model="form.search"
                        type="search"
                        placeholder="Reg, chassis, make, model or stock #"
                        class="h2o-field block w-full pl-10"
                    >
                </div>

                <select v-model="form.status" aria-label="Vehicle status" class="h2o-field w-full" @change="applyFilters">
                    <option :value="null">Current stock</option>
                    <option v-for="status in statuses" :key="status.value" :value="status.value">{{ status.label }}</option>
                </select>

                <select v-model="form.vehicle_type_id" aria-label="Vehicle category" class="h2o-field w-full" @change="applyFilters">
                    <option :value="null">All categories</option>
                    <option v-for="type in vehicle_types" :key="type.id" :value="type.id">{{ type.name }}</option>
                </select>

                <select v-model="form.category_id" aria-label="Stock list" class="h2o-field w-full" @change="applyFilters">
                    <option :value="null">All stock lists ({{ stock_list_counts.all ?? 0 }})</option>
                    <option v-for="stockList in stock_lists" :key="stockList.id" :value="stockList.id">{{ stockList.name }} ({{ stock_list_counts[stockList.id] ?? 0 }})</option>
                </select>

                <select v-model="form.sort" aria-label="Sort vehicles" class="h2o-field w-full" @change="applyFilters"><ColumnSortOption :sort="form.sort" />
                    <option value="newest">Newest purchase</option>
                    <option value="oldest">Oldest purchase</option>
                    <option value="stock_number">Stock number</option>
                    <option value="price_desc">Highest price</option>
                    <option value="price_asc">Lowest price</option>
                </select>

                <select v-model="form.per_page" aria-label="Rows per page" class="h2o-field w-full" @change="applyFilters">
                    <option :value="25">25 rows</option>
                    <option :value="50">50 rows</option>
                    <option :value="100">100 rows</option>
                    <option :value="200">200 rows</option>
                </select>

                <div class="flex gap-2">
                    <button type="submit" class="h2o-button-primary flex-1 xl:flex-none" title="Search">
                        <Search :size="17" />
                        <span class="xl:sr-only">Search</span>
                    </button>
                    <button type="button" class="h2o-button-secondary px-3" title="Clear filters" @click="clearFilters">
                        <RotateCcw :size="17" />
                        <span class="xl:sr-only">Clear</span>
                    </button>
                </div>
            </form>

            <ConfigurableListTable
                :columns="list_view.selected_columns"
                :rows="vehicles.data"
                :row-label="(row) => vehicleRow(row).registration"
                :row-url="(row) => vehicleRow(row).url"
            >
                <template #cell-vehicle="{ row }">
                    <div class="flex min-w-72 items-center gap-3">
                        <div class="relative grid size-12 shrink-0 place-items-center overflow-hidden rounded-md bg-slate-100 text-slate-400">
                            <CarFront :size="22" />
                            <img
                                v-if="vehicleRow(row).image"
                                :src="vehicleRow(row).image || undefined"
                                :alt="vehicleRow(row).display_name"
                                class="absolute inset-0 size-full object-cover"
                                @error="hideBrokenImage"
                            >
                        </div>
                        <div class="min-w-0">
                            <Link :href="vehicleRow(row).url" class="block truncate font-semibold text-slate-900 hover:text-h2o-800">
                                {{ vehicleRow(row).display_name }}
                            </Link>
                            <div class="mt-0.5 flex flex-wrap items-center gap-x-2 text-xs text-slate-500">
                                <span class="font-semibold text-slate-700">{{ vehicleRow(row).registration }}</span>
                                <span>Stock #{{ vehicleRow(row).stock_number }}</span>
                            </div>
                        </div>
                    </div>
                </template>
                <template #cell-stock_number="{ row }">#{{ vehicleRow(row).stock_number }}</template>
                <template #cell-registration="{ row }"><span class="whitespace-nowrap font-semibold">{{ vehicleRow(row).registration || '-' }}</span></template>
                <template #cell-chassis="{ row }"><span class="whitespace-nowrap">{{ vehicleRow(row).chassis || '-' }}</span></template>
                <template #cell-make="{ row }">{{ vehicleRow(row).make || '-' }}</template>
                <template #cell-model="{ row }">{{ vehicleRow(row).model || '-' }}</template>
                <template #cell-trim="{ row }">{{ vehicleRow(row).trim || '-' }}</template>
                <template #cell-year="{ row }">{{ vehicleRow(row).year || '-' }}</template>
                <template #cell-status="{ row }">
                    <span class="whitespace-nowrap rounded-full border px-2.5 py-1 text-xs font-semibold" :class="statusClass(vehicleRow(row).status)">
                        {{ vehicleRow(row).status_label }}
                    </span>
                </template>
                <template #cell-price_checker="{ row }">
                    <button
                        v-if="vehicleRow(row).price_checker_url"
                        type="button"
                        class="inline-flex items-center gap-2 rounded-md px-1 py-0.5 font-semibold text-slate-700 hover:bg-slate-100 disabled:cursor-wait disabled:opacity-60"
                        :title="priceCheckerTitle(vehicleRow(row))"
                        :disabled="checkingPriceFor === vehicleRow(row).id"
                        @click="confirmPriceCheck(vehicleRow(row))"
                    >
                        <span class="grid size-8 place-items-center rounded-full text-xs font-bold ring-2" :class="priceCheckerClass(vehicleRow(row).price_checker)">
                            {{ vehicleRow(row).price_checker_days ?? '' }}
                        </span>
                        <span class="sr-only">Confirm price check</span>
                    </button>
                    <span v-else class="inline-flex size-8 items-center justify-center rounded-full text-xs font-bold ring-2" :class="priceCheckerClass(vehicleRow(row).price_checker)" :title="priceCheckerTitle(vehicleRow(row))">
                        {{ vehicleRow(row).price_checker_days ?? '' }}
                    </span>
                </template>
                <template #cell-category="{ row }">{{ vehicleRow(row).vehicle_category || '-' }}</template>
                <template #cell-stock_list="{ row }">{{ vehicleRow(row).stock_list || '-' }}</template>
                <template #cell-colour="{ row }">{{ vehicleRow(row).colour || '-' }}</template>
                <template #cell-fuel="{ row }">{{ vehicleRow(row).fuel || '-' }}</template>
                <template #cell-mileage="{ row }">
                    <span class="whitespace-nowrap">
                        {{ vehicleRow(row).odometer?.toLocaleString('en-IE') ?? '-' }}
                        <span v-if="vehicleRow(row).odometer" class="text-xs uppercase text-slate-400">{{ vehicleRow(row).odometer_type }}</span>
                    </span>
                </template>
                <template #cell-ready_for_sale="{ row }">
                    <span :class="vehicleRow(row).ready_for_sale ? 'font-semibold text-emerald-700' : 'text-slate-400'">{{ vehicleRow(row).ready_for_sale ? 'Yes' : 'No' }}</span>
                </template>
                <template #cell-advertise="{ row }">{{ vehicleRow(row).advertise ? 'Yes' : 'No' }}</template>
                <template #cell-retail_price="{ row }"><span class="whitespace-nowrap font-semibold text-slate-900">{{ formatCurrency(vehicleRow(row).retail_price) }}</span></template>
                <template #cell-purchase_price="{ row }"><span class="whitespace-nowrap">{{ formatCurrency(vehicleRow(row).purchase_price) }}</span></template>
                <template #cell-vat="{ row }"><span class="whitespace-nowrap">{{ formatCurrency(vehicleRow(row).vat) }}</span></template>
                <template #cell-total_cost="{ row }"><span class="whitespace-nowrap">{{ formatCurrency(vehicleRow(row).total_cost) }}</span></template>
                <template #cell-supplier="{ row }">{{ vehicleRow(row).supplier || '-' }}</template>
                <template #cell-supplier_reference="{ row }">{{ vehicleRow(row).supplier_reference || '-' }}</template>
                <template #cell-purchased="{ row }"><span class="whitespace-nowrap">{{ formatDate(vehicleRow(row).date_bought) }}</span></template>
                <template #cell-days_in_stock="{ row }"><span class="whitespace-nowrap">{{ vehicleRow(row).days_in_stock ?? '-' }}</span></template>
                <template #cell-key_location="{ row }">{{ vehicleRow(row).key_location || '-' }}</template>
                <template #empty>
                    <CarFront class="mx-auto text-slate-300" :size="36" />
                    <div class="mt-3 font-semibold text-slate-700">No vehicles found</div>
                    <div class="mt-1 text-sm text-slate-500">Try changing or clearing the current filters.</div>
                </template>
            </ConfigurableListTable>

            <div class="divide-y divide-slate-100 md:hidden">
                <Link v-for="vehicle in vehicles.data" :key="vehicle.id" :href="vehicle.url" class="flex gap-3 p-4 hover:bg-h2o-50/50">
                    <div class="relative grid size-14 shrink-0 place-items-center overflow-hidden rounded-md bg-slate-100 text-slate-400">
                        <CarFront :size="24" />
                        <img
                            v-if="vehicle.image"
                            :src="vehicle.image"
                            :alt="vehicle.display_name"
                            class="absolute inset-0 size-full object-cover"
                            @error="hideBrokenImage"
                        >
                    </div>
                    <div class="min-w-0 flex-1">
                        <div class="truncate font-semibold text-slate-900">{{ vehicle.display_name }}</div>
                        <div class="mt-0.5 text-xs font-semibold text-slate-600">{{ vehicle.registration }} / Stock #{{ vehicle.stock_number }}</div>
                        <div class="mt-2 flex flex-wrap items-center gap-2">
                            <span class="rounded-full border px-2 py-0.5 text-[11px] font-semibold" :class="statusClass(vehicle.status)">
                                {{ vehicle.status_label }}
                            </span>
                            <span class="text-sm font-bold text-slate-900">{{ formatCurrency(vehicle.retail_price) }}</span>
                            <button
                                v-if="vehicle.price_checker_url"
                                type="button"
                                class="grid size-7 place-items-center rounded-full text-[10px] font-bold ring-2 disabled:cursor-wait disabled:opacity-60"
                                :class="priceCheckerClass(vehicle.price_checker)"
                                :title="priceCheckerTitle(vehicle)"
                                :disabled="checkingPriceFor === vehicle.id"
                                @click.prevent.stop="confirmPriceCheck(vehicle)"
                            >
                                {{ vehicle.price_checker_days ?? '' }}
                            </button>
                            <span v-else class="grid size-7 place-items-center rounded-full text-[10px] font-bold ring-2" :class="priceCheckerClass(vehicle.price_checker)" :title="priceCheckerTitle(vehicle)">
                                {{ vehicle.price_checker_days ?? '' }}
                            </span>
                        </div>
                    </div>
                    <ChevronRight :size="18" class="mt-1 shrink-0 text-slate-400" />
                </Link>

                <div v-if="vehicles.data.length === 0" class="px-4 py-14 text-center">
                    <CarFront class="mx-auto text-slate-300" :size="36" />
                    <div class="mt-3 font-semibold text-slate-700">No vehicles found</div>
                    <div class="mt-1 text-sm text-slate-500">Try changing or clearing the current filters.</div>
                </div>
            </div>

            <div v-if="vehicles.last_page > 1" class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 px-4 py-3 sm:px-5">
                <div class="text-sm text-slate-500">
                    Showing {{ vehicles.from }}-{{ vehicles.to }} of {{ vehicles.total.toLocaleString('en-IE') }}
                </div>
                <div class="flex flex-wrap gap-1">
                    <Link
                        v-for="link in vehicles.links"
                        :key="link.label"
                        :href="link.url || '#'"
                        preserve-scroll
                        class="grid min-h-9 min-w-9 place-items-center rounded-md border px-2.5 text-sm font-semibold"
                        :class="[
                            link.active ? 'border-h2o-700 bg-h2o-700 text-white' : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50',
                            !link.url ? 'pointer-events-none opacity-40' : '',
                        ]"
                        v-html="paginationLabel(link.label)"
                    />
                </div>
            </div>
        </section>
    </DealerLayout>
</template>
