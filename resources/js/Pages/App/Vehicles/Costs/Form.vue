<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { ArrowLeft, Save } from '@lucide/vue';
import { computed, watch } from 'vue';
import DealerLayout from '../../../../Layouts/DealerLayout.vue';
import type { AppPageProps } from '../../../../types/page';

interface VehicleSummary {
    id: number;
    registration: string;
    display_name: string;
}

interface CostOption {
    id: number;
    name: string;
    category: string;
    default_amount: string;
    is_internal_warranty: boolean;
    vat_rate: string;
}

interface AppliedCostForm {
    id: number;
    cost_id: number | null;
    description: string;
    net_amount: string;
    date_applied: string;
}

const props = defineProps<{
    mode: 'create' | 'edit';
    vehicle: VehicleSummary;
    applied_cost: AppliedCostForm | null;
    costs: CostOption[];
    action: string;
}>();

const page = usePage<AppPageProps>();
const form = useForm({
    cost_id: props.applied_cost?.cost_id ?? (props.costs[0]?.id ?? null),
    description: props.applied_cost?.description ?? '',
    net_amount: props.applied_cost?.net_amount ?? (props.costs[0]?.default_amount ?? '0.00'),
    date_applied: props.applied_cost?.date_applied ?? new Intl.DateTimeFormat('en-CA', {
        timeZone: page.props.locale.timezone,
    }).format(new Date()),
});

const selectedCost = computed(() => props.costs.find((cost) => cost.id === Number(form.cost_id)) ?? null);
const vatAmount = computed(() => Number(form.net_amount || 0) * Number(selectedCost.value?.vat_rate || 0) / 100);
const grossAmount = computed(() => Number(form.net_amount || 0) + vatAmount.value);

watch(() => form.cost_id, (costId, previousCostId) => {
    const previousCost = props.costs.find((cost) => cost.id === Number(previousCostId));
    const nextCost = props.costs.find((cost) => cost.id === Number(costId));

    if (!nextCost) {
        return;
    }

    if (previousCost === undefined || Number(form.net_amount) === Number(previousCost.default_amount)) {
        form.net_amount = nextCost.default_amount;
    }
});

const formatMoney = (amount: number): string => new Intl.NumberFormat('en-IE', {
    style: 'currency',
    currency: page.props.dealer?.currency || 'EUR',
}).format(amount);

const submit = (): void => {
    if (props.mode === 'edit') {
        form.put(props.action);
        return;
    }

    form.post(props.action);
};
</script>

<template>
    <Head :title="mode === 'edit' ? 'Edit applied cost' : 'Apply vehicle cost'" />

    <DealerLayout>
        <Link :href="`/app/vehicles/${vehicle.id}`" class="inline-flex items-center gap-2 text-sm font-semibold text-h2o-800 hover:text-h2o-950">
            <ArrowLeft :size="17" />
            Back to {{ vehicle.registration }}
        </Link>

        <div class="mt-4">
            <div class="mb-1 text-xs font-bold uppercase text-h2o-700">Sales / Vehicle costs</div>
            <h1 class="text-2xl font-bold text-slate-950">{{ mode === 'edit' ? 'Edit applied cost' : 'Apply cost to vehicle' }}</h1>
            <p class="mt-1 text-sm text-slate-500">{{ vehicle.display_name }} | {{ vehicle.registration }}</p>
        </div>

        <form class="mt-6 max-w-4xl" @submit.prevent="submit">
            <section class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-200 px-5 py-4 sm:px-6">
                    <h2 class="font-bold text-slate-900">Applied cost details</h2>
                </div>

                <div v-if="costs.length" class="grid gap-5 p-5 sm:grid-cols-2 sm:p-6">
                    <div class="sm:col-span-2">
                        <label for="applied-cost-item" class="mb-1.5 block text-sm font-semibold text-slate-700">Cost item</label>
                        <select id="applied-cost-item" v-model="form.cost_id" required class="h2o-field w-full">
                            <option v-for="cost in costs" :key="cost.id" :value="cost.id">
                                {{ cost.category }} / {{ cost.name }}{{ cost.is_internal_warranty ? ' (Internal warranty)' : '' }}
                            </option>
                        </select>
                        <div v-if="form.errors.cost_id" class="mt-1 text-sm text-red-600">{{ form.errors.cost_id }}</div>
                    </div>

                    <div>
                        <label for="applied-cost-net" class="mb-1.5 block text-sm font-semibold text-slate-700">Net amount</label>
                        <input id="applied-cost-net" v-model="form.net_amount" type="number" min="0.01" step="0.01" required class="h2o-field w-full">
                        <div v-if="form.errors.net_amount" class="mt-1 text-sm text-red-600">{{ form.errors.net_amount }}</div>
                    </div>

                    <div>
                        <label for="applied-cost-date" class="mb-1.5 block text-sm font-semibold text-slate-700">Date applied</label>
                        <input id="applied-cost-date" v-model="form.date_applied" type="date" required class="h2o-field w-full">
                        <div v-if="form.errors.date_applied" class="mt-1 text-sm text-red-600">{{ form.errors.date_applied }}</div>
                    </div>

                    <div class="sm:col-span-2">
                        <label for="applied-cost-description" class="mb-1.5 block text-sm font-semibold text-slate-700">Line description</label>
                        <input id="applied-cost-description" v-model="form.description" type="text" maxlength="255" class="h2o-field w-full">
                        <div v-if="form.errors.description" class="mt-1 text-sm text-red-600">{{ form.errors.description }}</div>
                    </div>

                    <div class="sm:col-span-2 grid gap-px overflow-hidden rounded-md border border-slate-200 bg-slate-200 sm:grid-cols-3">
                        <div class="bg-slate-50 p-4">
                            <div class="text-xs font-bold uppercase text-slate-500">Net</div>
                            <div class="mt-1 font-bold text-slate-900">{{ formatMoney(Number(form.net_amount || 0)) }}</div>
                        </div>
                        <div class="bg-slate-50 p-4">
                            <div class="text-xs font-bold uppercase text-slate-500">VAT {{ selectedCost?.vat_rate ?? '0.00' }}%</div>
                            <div class="mt-1 font-bold text-slate-900">{{ formatMoney(vatAmount) }}</div>
                        </div>
                        <div class="bg-slate-50 p-4">
                            <div class="text-xs font-bold uppercase text-slate-500">Gross</div>
                            <div class="mt-1 font-bold text-slate-950">{{ formatMoney(grossAmount) }}</div>
                        </div>
                    </div>
                </div>

                <div v-else class="p-6">
                    <div class="rounded-md border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                        No active cost items are available. Create one in Manage / Costs first.
                    </div>
                </div>
            </section>

            <div class="mt-5 flex flex-wrap items-center gap-3">
                <button v-if="costs.length" type="submit" class="h2o-button-primary" :disabled="form.processing">
                    <Save :size="18" />
                    {{ form.processing ? 'Saving...' : 'Save applied cost' }}
                </button>
                <Link :href="`/app/vehicles/${vehicle.id}`" class="h2o-button-secondary">Cancel</Link>
            </div>
        </form>
    </DealerLayout>
</template>
