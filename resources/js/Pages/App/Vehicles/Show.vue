<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { Archive, ArrowLeft, BriefcaseBusiness, CarFront, FileText, NotebookPen, Pencil, Plus, ReceiptText, UserSearch } from '@lucide/vue';
import { computed, ref } from 'vue';
import ConfirmDialog from '../../../Components/ConfirmDialog.vue';
import DealerLayout from '../../../Layouts/DealerLayout.vue';
import type { AppPageProps } from '../../../types/page';

interface VehicleDetail {
    id: number;
    stock_number: number;
    registration: string;
    display_name: string;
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
    reg_book: string;
    colour: string | null;
    engine: string | null;
    emissions: string | null;
    body: string | null;
    fuel: string | null;
    first_reg: string | null;
    nct_expiry: string | null;
    owners: string | null;
    doors: string | null;
    bhp: string | null;
    mpg: string | null;
    seats: string | null;
    transmission: string | null;
    key_location_text: string | null;
    imported: boolean;
    import_data: Record<string, string | number | null>;
    archive: {
        reason: string | null;
        by: string | null;
    };
    purchase: {
        price_including_vat: number;
        vat: number;
        total_cost: number;
        total_cost_including_vat: number;
        supplier: { id: number | null; name: string; url: string | null } | null;
        vat_type: string | null;
    };
    applied_costs: AppliedCost[];
    counts: {
        job_cards: number;
        costs: number;
        documents: number;
        leads: number;
        notes: number;
    };
}

interface AppliedCost {
    id: number;
    name: string;
    category: string;
    category_label: string;
    description: string | null;
    net_amount: string;
    vat_rate: string;
    vat_amount: string;
    gross_amount: string;
    date_applied: string | null;
    applied_by: string;
    status: string;
}

const props = defineProps<{
    vehicle: VehicleDetail;
    actions: {
        edit_url: string | null;
        archive_url: string | null;
        cost_create_url: string | null;
    };
}>();

const page = usePage<AppPageProps>();
const archiveDialogOpen = ref(false);
const archiveForm = useForm({ reason: '' });
const selectedAppliedCost = ref<AppliedCost | null>(null);
const reverseCostForm = useForm({ reason: '' });

const appliedCostTotals = computed(() => props.vehicle.applied_costs.reduce((totals, cost) => ({
    net: totals.net + Number(cost.net_amount),
    vat: totals.vat + Number(cost.vat_amount),
    gross: totals.gross + Number(cost.gross_amount),
}), { net: 0, vat: 0, gross: 0 }));

const openArchiveDialog = (): void => {
    archiveForm.reset();
    archiveForm.clearErrors();
    archiveDialogOpen.value = true;
};

const closeArchiveDialog = (): void => {
    if (!archiveForm.processing) {
        archiveDialogOpen.value = false;
    }
};

const archiveVehicle = (): void => {
    if (!props.actions.archive_url) {
        return;
    }

    archiveForm.patch(props.actions.archive_url, {
        preserveScroll: true,
        onSuccess: () => {
            archiveDialogOpen.value = false;
            archiveForm.reset();
        },
    });
};

const openReverseCostDialog = (cost: AppliedCost): void => {
    reverseCostForm.reset();
    reverseCostForm.clearErrors();
    selectedAppliedCost.value = cost;
};

const closeReverseCostDialog = (): void => {
    if (!reverseCostForm.processing) {
        selectedAppliedCost.value = null;
    }
};

const reverseAppliedCost = (): void => {
    if (!selectedAppliedCost.value) {
        return;
    }

    reverseCostForm.patch(`/app/vehicles/${props.vehicle.id}/costs/${selectedAppliedCost.value.id}/reverse`, {
        preserveScroll: true,
        onSuccess: () => {
            selectedAppliedCost.value = null;
            reverseCostForm.reset();
        },
    });
};

const formatCurrency = (value: number): string => new Intl.NumberFormat('en-IE', {
    style: 'currency',
    currency: page.props.dealer?.currency || 'EUR',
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
    sold: 'border-violet-200 bg-violet-50 text-violet-800',
    archived: 'border-slate-200 bg-slate-100 text-slate-700',
}[status] ?? 'border-slate-200 bg-slate-50 text-slate-700');

const hideBrokenImage = (event: Event): void => {
    (event.currentTarget as HTMLImageElement).classList.add('hidden');
};
</script>

<template>
    <Head :title="vehicle.registration" />

    <DealerLayout>
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <Link href="/app/vehicles" class="mb-2 inline-flex items-center gap-1.5 text-sm font-semibold text-h2o-800 hover:text-h2o-950">
                    <ArrowLeft :size="17" />
                    Current stock
                </Link>
                <div class="flex flex-wrap items-center gap-2">
                    <h1 class="text-2xl font-bold text-slate-950">{{ vehicle.display_name }}</h1>
                    <span class="rounded-full border px-2.5 py-1 text-xs font-semibold" :class="statusClass(vehicle.status)">
                        {{ vehicle.status_label }}
                    </span>
                </div>
                <div class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-slate-500">
                    <span class="font-bold text-slate-700">{{ vehicle.registration }}</span>
                    <span>Stock #{{ vehicle.stock_number }}</span>
                    <span v-if="vehicle.vehicle_category">{{ vehicle.vehicle_category }}</span>
                    <span v-if="vehicle.stock_list">{{ vehicle.stock_list }}</span>
                </div>
            </div>
            <div class="flex flex-wrap gap-2">
                <button v-if="actions.archive_url" type="button" class="h2o-button-secondary" @click="openArchiveDialog">
                    <Archive :size="17" />
                    Archive
                </button>
                <Link v-if="actions.edit_url" :href="actions.edit_url" class="h2o-button-primary">
                    <Pencil :size="17" />
                    Edit vehicle
                </Link>
            </div>
        </div>

        <div v-if="vehicle.status === 'archived'" class="mt-5 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-950">
            <div class="font-bold">This vehicle is archived.</div>
            <div v-if="vehicle.archive.reason" class="mt-1">{{ vehicle.archive.reason }}</div>
            <div v-if="vehicle.archive.by" class="mt-1 text-xs text-amber-800">Archived by {{ vehicle.archive.by }}</div>
        </div>

        <div class="mt-6 grid gap-5 xl:grid-cols-[minmax(0,1fr)_22rem]">
            <div class="space-y-5">
                <section class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                    <div class="grid md:grid-cols-[20rem_minmax(0,1fr)]">
                        <div class="relative grid min-h-64 place-items-center overflow-hidden bg-slate-100 text-slate-300 md:min-h-full">
                            <CarFront :size="64" :stroke-width="1.4" />
                            <img
                                v-if="vehicle.image"
                                :src="vehicle.image"
                                :alt="vehicle.display_name"
                                class="absolute inset-0 size-full object-cover"
                                @error="hideBrokenImage"
                            >
                        </div>
                        <div class="grid gap-px bg-slate-200 sm:grid-cols-2">
                            <div class="bg-white p-4">
                                <div class="text-xs font-bold uppercase text-slate-500">Retail price</div>
                                <div class="mt-2 whitespace-nowrap text-lg font-bold text-slate-950">{{ formatCurrency(vehicle.retail_price) }}</div>
                            </div>
                            <div class="bg-white p-4">
                                <div class="text-xs font-bold uppercase text-slate-500">Mileage</div>
                                <div class="mt-2 text-lg font-bold text-slate-950">
                                    {{ vehicle.odometer?.toLocaleString('en-IE') ?? '-' }}
                                    <span v-if="vehicle.odometer" class="text-sm font-semibold uppercase text-slate-500">{{ vehicle.odometer_type }}</span>
                                </div>
                            </div>
                            <div class="bg-white p-4">
                                <div class="text-xs font-bold uppercase text-slate-500">Purchased</div>
                                <div class="mt-2 text-lg font-bold text-slate-900">{{ formatDate(vehicle.date_bought) }}</div>
                            </div>
                            <div class="bg-white p-4">
                                <div class="text-xs font-bold uppercase text-slate-500">Readiness</div>
                                <div class="mt-2 flex flex-wrap gap-2">
                                    <span class="rounded-full border px-2.5 py-1 text-xs font-semibold" :class="vehicle.ready_for_sale ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : 'border-slate-200 bg-slate-50 text-slate-600'">
                                        {{ vehicle.ready_for_sale ? 'Ready for sale' : 'Not ready' }}
                                    </span>
                                    <span class="rounded-full border px-2.5 py-1 text-xs font-semibold" :class="vehicle.advertise ? 'border-h2o-200 bg-h2o-50 text-h2o-900' : 'border-slate-200 bg-slate-50 text-slate-600'">
                                        {{ vehicle.advertise ? 'Advertised' : 'Not advertised' }}
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>
                </section>

                <section class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                    <div class="border-b border-slate-200 px-5 py-4">
                        <h2 class="font-bold text-slate-900">Vehicle details</h2>
                    </div>
                    <dl class="grid gap-px bg-slate-200 sm:grid-cols-2 lg:grid-cols-3">
                        <div v-for="item in [
                            ['Chassis / VIN', vehicle.chassis],
                            ['Registration year', vehicle.year],
                            ['Colour', vehicle.colour],
                            ['Engine', vehicle.engine],
                            ['Fuel', vehicle.fuel],
                            ['Body', vehicle.body],
                            ['Transmission', vehicle.transmission],
                            ['CO2 emissions', vehicle.emissions],
                            ['First registration', formatDate(vehicle.first_reg)],
                            ['NCT expiry', formatDate(vehicle.nct_expiry)],
                            ['Reg book number', vehicle.reg_book],
                            ['Key location', vehicle.key_location_text],
                            ['Owners', vehicle.owners],
                            ['Doors', vehicle.doors],
                            ['Seats', vehicle.seats],
                            ['BHP', vehicle.bhp],
                            ['MPG', vehicle.mpg],
                            ['Imported', vehicle.imported ? 'Yes' : 'No'],
                        ]" :key="String(item[0])" class="bg-white px-5 py-4">
                            <dt class="text-xs font-bold uppercase text-slate-500">{{ item[0] }}</dt>
                            <dd class="mt-1 break-words text-sm font-semibold text-slate-800">{{ item[1] || '-' }}</dd>
                        </div>
                    </dl>
                </section>

                <section class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                    <div class="border-b border-slate-200 px-5 py-4">
                        <h2 class="font-bold text-slate-900">Purchase</h2>
                    </div>
                    <div class="grid gap-px bg-slate-200 sm:grid-cols-2 lg:grid-cols-4">
                        <div class="bg-white p-5">
                            <div class="text-xs font-bold uppercase text-slate-500">Price including VAT</div>
                            <div class="mt-2 text-lg font-bold text-slate-950">{{ formatCurrency(vehicle.purchase.price_including_vat) }}</div>
                        </div>
                        <div class="bg-white p-5">
                            <div class="text-xs font-bold uppercase text-slate-500">Purchase VAT</div>
                            <div class="mt-2 text-lg font-bold text-slate-950">{{ formatCurrency(vehicle.purchase.vat) }}</div>
                            <div class="mt-1 text-xs text-slate-500">{{ vehicle.purchase.vat_type || '-' }}</div>
                        </div>
                        <div class="bg-white p-5 sm:col-span-2">
                            <div class="text-xs font-bold uppercase text-slate-500">Supplier</div>
                            <Link v-if="vehicle.purchase.supplier?.url" :href="vehicle.purchase.supplier.url" class="mt-2 inline-block font-bold text-h2o-800 hover:text-h2o-950">
                                {{ vehicle.purchase.supplier.name }}
                            </Link>
                            <div v-else class="mt-2 font-bold text-slate-900">{{ vehicle.purchase.supplier?.name || '-' }}</div>
                        </div>
                    </div>
                </section>

                <section class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-5 py-4">
                        <div>
                            <h2 class="font-bold text-slate-900">Vehicle costs</h2>
                            <div class="mt-1 text-xs text-slate-500">Values are snapshotted when applied.</div>
                        </div>
                        <Link v-if="actions.cost_create_url" :href="actions.cost_create_url" class="h2o-button-primary">
                            <Plus :size="17" />
                            Add cost
                        </Link>
                    </div>

                    <div v-if="vehicle.applied_costs.length" class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                            <thead class="bg-slate-50 text-xs font-bold uppercase text-slate-500">
                                <tr>
                                    <th class="px-5 py-3">Cost</th>
                                    <th class="px-5 py-3">Applied</th>
                                    <th class="px-5 py-3 text-right">Net</th>
                                    <th class="px-5 py-3 text-right">VAT</th>
                                    <th class="px-5 py-3 text-right">Gross</th>
                                    <th v-if="actions.cost_create_url" class="px-5 py-3 text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <tr v-for="cost in vehicle.applied_costs" :key="cost.id">
                                    <td class="px-5 py-4">
                                        <div class="font-semibold text-slate-900">{{ cost.name }}</div>
                                        <div class="mt-0.5 text-xs text-h2o-800">{{ cost.category_label }}</div>
                                        <div v-if="cost.description" class="mt-1 max-w-sm text-xs text-slate-500">{{ cost.description }}</div>
                                    </td>
                                    <td class="whitespace-nowrap px-5 py-4 text-slate-600">
                                        <div>{{ formatDate(cost.date_applied) }}</div>
                                        <div class="mt-0.5 text-xs text-slate-400">{{ cost.applied_by }}</div>
                                    </td>
                                    <td class="whitespace-nowrap px-5 py-4 text-right font-semibold text-slate-800">{{ formatCurrency(Number(cost.net_amount)) }}</td>
                                    <td class="whitespace-nowrap px-5 py-4 text-right text-slate-600">
                                        {{ formatCurrency(Number(cost.vat_amount)) }}
                                        <div class="text-xs text-slate-400">{{ cost.vat_rate }}%</div>
                                    </td>
                                    <td class="whitespace-nowrap px-5 py-4 text-right font-bold text-slate-950">{{ formatCurrency(Number(cost.gross_amount)) }}</td>
                                    <td v-if="actions.cost_create_url" class="px-5 py-4">
                                        <div class="flex justify-end gap-2">
                                            <Link
                                                :href="`/app/vehicles/${vehicle.id}/costs/${cost.id}/edit`"
                                                class="grid size-9 place-items-center rounded-md border border-slate-200 text-slate-600 hover:border-h2o-300 hover:text-h2o-800"
                                                title="Edit applied cost"
                                            >
                                                <Pencil :size="16" />
                                            </Link>
                                            <button
                                                type="button"
                                                class="grid size-9 place-items-center rounded-md border border-slate-200 text-slate-600 hover:border-red-300 hover:text-red-700"
                                                title="Reverse applied cost"
                                                @click="openReverseCostDialog(cost)"
                                            >
                                                <Archive :size="16" />
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                            <tfoot class="border-t border-slate-200 bg-slate-50 font-bold text-slate-900">
                                <tr>
                                    <td colspan="2" class="px-5 py-3">Total applied costs</td>
                                    <td class="whitespace-nowrap px-5 py-3 text-right">{{ formatCurrency(appliedCostTotals.net) }}</td>
                                    <td class="whitespace-nowrap px-5 py-3 text-right">{{ formatCurrency(appliedCostTotals.vat) }}</td>
                                    <td class="whitespace-nowrap px-5 py-3 text-right">{{ formatCurrency(appliedCostTotals.gross) }}</td>
                                    <td v-if="actions.cost_create_url" />
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                    <div v-else class="px-5 py-10 text-center text-sm text-slate-500">
                        No costs have been applied to this vehicle.
                    </div>
                </section>
            </div>

            <aside class="space-y-5">
                <section class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                    <div class="border-b border-slate-200 px-5 py-4">
                        <h2 class="font-bold text-slate-900">Activity</h2>
                    </div>
                    <div class="divide-y divide-slate-100">
                        <div v-for="item in [
                            { label: 'Job cards', value: vehicle.counts.job_cards, icon: BriefcaseBusiness },
                            { label: 'Applied costs', value: vehicle.counts.costs, icon: ReceiptText },
                            { label: 'Documents', value: vehicle.counts.documents, icon: FileText },
                            { label: 'Viewed by leads', value: vehicle.counts.leads, icon: UserSearch },
                            { label: 'Notes', value: vehicle.counts.notes, icon: NotebookPen },
                        ]" :key="item.label" class="flex items-center gap-3 px-5 py-4">
                            <div class="grid size-9 place-items-center rounded-md bg-h2o-50 text-h2o-800">
                                <component :is="item.icon" :size="18" />
                            </div>
                            <span class="flex-1 text-sm font-semibold text-slate-700">{{ item.label }}</span>
                            <span class="text-sm font-bold text-slate-950">{{ item.value }}</span>
                        </div>
                    </div>
                </section>

            </aside>
        </div>

        <ConfirmDialog
            :open="archiveDialogOpen"
            title="Archive vehicle"
            description="This removes the vehicle from current stock and stops it from being advertised."
            confirm-label="Archive vehicle"
            :processing="archiveForm.processing"
            danger
            @close="closeArchiveDialog"
            @confirm="archiveVehicle"
        >
            <label for="vehicle-archive-reason" class="h2o-label">Reason *</label>
            <textarea
                id="vehicle-archive-reason"
                v-model="archiveForm.reason"
                rows="3"
                maxlength="100"
                class="h2o-field mt-1 w-full resize-y"
            />
            <span v-if="archiveForm.errors.reason" class="h2o-error">{{ archiveForm.errors.reason }}</span>
        </ConfirmDialog>

        <ConfirmDialog
            :open="selectedAppliedCost !== null"
            title="Reverse applied cost"
            description="The original entry will be preserved for audit and excluded from active vehicle costs."
            confirm-label="Reverse cost"
            :processing="reverseCostForm.processing"
            danger
            @close="closeReverseCostDialog"
            @confirm="reverseAppliedCost"
        >
            <label for="applied-cost-reversal-reason" class="h2o-label">Reason *</label>
            <textarea
                id="applied-cost-reversal-reason"
                v-model="reverseCostForm.reason"
                rows="3"
                maxlength="500"
                class="h2o-field mt-1 w-full resize-y"
            />
            <span v-if="reverseCostForm.errors.reason" class="h2o-error">{{ reverseCostForm.errors.reason }}</span>
        </ConfirmDialog>
    </DealerLayout>
</template>
