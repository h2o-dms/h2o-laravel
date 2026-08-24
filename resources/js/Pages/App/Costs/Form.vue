<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ArrowLeft, Save } from '@lucide/vue';
import { computed, watch } from 'vue';
import DealerLayout from '../../../Layouts/DealerLayout.vue';

interface CostCategoryOption {
    value: string;
    label: string;
}

interface CostFormData {
    name: string;
    description: string;
    category: string;
    default_amount: string;
    is_internal_warranty: boolean;
    vat_rate: string;
    xero_code: string;
}

interface ExistingCost extends CostFormData {
    id: number;
    status: string;
}

const props = defineProps<{
    mode: 'create' | 'edit';
    cost: ExistingCost | null;
    categories: CostCategoryOption[];
    action: string;
}>();

const form = useForm<CostFormData>({
    name: props.cost?.name ?? '',
    description: props.cost?.description ?? '',
    category: props.cost?.category ?? 'reconditioning',
    default_amount: props.cost?.default_amount ?? '0.00',
    is_internal_warranty: props.cost?.is_internal_warranty ?? false,
    vat_rate: props.cost?.vat_rate ?? '0.00',
    xero_code: props.cost?.xero_code ?? '',
});

const title = computed(() => props.mode === 'edit' ? 'Edit cost' : 'New cost');
const accountMappingDisabled = computed(() => ['administration', 'quote_add_on'].includes(form.category));
const vatDisabled = computed(() => form.category === 'taxes_and_charges');

watch(() => form.category, () => {
    if (vatDisabled.value) {
        form.vat_rate = '0.00';
    }

    if (accountMappingDisabled.value) {
        form.xero_code = '';
    }
});

const submit = (): void => {
    if (props.mode === 'edit') {
        form.put(props.action);
        return;
    }

    form.post(props.action);
};
</script>

<template>
    <Head :title="title" />

    <DealerLayout>
        <Link href="/app/manage/costs" class="inline-flex items-center gap-2 text-sm font-semibold text-h2o-800 hover:text-h2o-950">
            <ArrowLeft :size="17" />
            Back to costs
        </Link>

        <div class="mt-4">
            <div class="mb-1 text-xs font-bold uppercase text-h2o-700">Manage / Costs</div>
            <h1 class="text-2xl font-bold text-slate-950">{{ title }}</h1>
            <p class="mt-1 text-sm text-slate-500">Amounts are stored net of VAT and snapshotted when applied to a transaction.</p>
        </div>

        <form class="mt-6 max-w-4xl" @submit.prevent="submit">
            <section class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-200 px-5 py-4 sm:px-6">
                    <h2 class="font-bold text-slate-900">Cost details</h2>
                </div>

                <div class="grid gap-5 p-5 sm:grid-cols-2 sm:p-6">
                    <div class="sm:col-span-2">
                        <label for="cost-name" class="mb-1.5 block text-sm font-semibold text-slate-700">Name</label>
                        <input id="cost-name" v-model="form.name" type="text" maxlength="255" required class="h2o-field w-full">
                        <div v-if="form.errors.name" class="mt-1 text-sm text-red-600">{{ form.errors.name }}</div>
                    </div>

                    <div>
                        <label for="cost-category" class="mb-1.5 block text-sm font-semibold text-slate-700">Category</label>
                        <select id="cost-category" v-model="form.category" required class="h2o-field w-full">
                            <option v-for="category in categories" :key="category.value" :value="category.value">
                                {{ category.label }}
                            </option>
                        </select>
                        <div v-if="form.errors.category" class="mt-1 text-sm text-red-600">{{ form.errors.category }}</div>
                    </div>

                    <div>
                        <label for="cost-default-amount" class="mb-1.5 block text-sm font-semibold text-slate-700">Default amount excluding VAT</label>
                        <input id="cost-default-amount" v-model="form.default_amount" type="number" min="0" step="0.01" required class="h2o-field w-full">
                        <div v-if="form.errors.default_amount" class="mt-1 text-sm text-red-600">{{ form.errors.default_amount }}</div>
                    </div>

                    <div>
                        <label for="cost-vat-rate" class="mb-1.5 block text-sm font-semibold text-slate-700">VAT rate (%)</label>
                        <input
                            id="cost-vat-rate"
                            v-model="form.vat_rate"
                            type="number"
                            min="0"
                            max="100"
                            step="0.01"
                            required
                            :disabled="vatDisabled"
                            class="h2o-field w-full disabled:bg-slate-100 disabled:text-slate-500"
                        >
                        <div v-if="form.errors.vat_rate" class="mt-1 text-sm text-red-600">{{ form.errors.vat_rate }}</div>
                    </div>

                    <div>
                        <label for="cost-xero-code" class="mb-1.5 block text-sm font-semibold text-slate-700">Xero account code</label>
                        <input
                            id="cost-xero-code"
                            v-model="form.xero_code"
                            type="text"
                            maxlength="255"
                            :disabled="accountMappingDisabled"
                            class="h2o-field w-full disabled:bg-slate-100 disabled:text-slate-500"
                        >
                        <div v-if="form.errors.xero_code" class="mt-1 text-sm text-red-600">{{ form.errors.xero_code }}</div>
                    </div>

                    <label class="flex items-start gap-3 rounded-md border border-slate-200 bg-slate-50 p-4">
                        <input v-model="form.is_internal_warranty" type="checkbox" class="mt-0.5 size-4 rounded border-slate-300 text-h2o-800 focus:ring-h2o-700">
                        <span>
                            <span class="block text-sm font-semibold text-slate-800">Internal warranty cost</span>
                            <span class="mt-0.5 block text-xs text-slate-500">Classify this item for internal warranty reporting and future profitability calculations.</span>
                        </span>
                    </label>

                    <div class="sm:col-span-2">
                        <label for="cost-description" class="mb-1.5 block text-sm font-semibold text-slate-700">Description</label>
                        <textarea id="cost-description" v-model="form.description" rows="5" maxlength="2000" class="h2o-field w-full" />
                        <div v-if="form.errors.description" class="mt-1 text-sm text-red-600">{{ form.errors.description }}</div>
                    </div>
                </div>
            </section>

            <div class="mt-5 flex flex-wrap items-center gap-3">
                <button type="submit" class="h2o-button-primary" :disabled="form.processing">
                    <Save :size="18" />
                    {{ form.processing ? 'Saving...' : 'Save cost' }}
                </button>
                <Link href="/app/manage/costs" class="h2o-button-secondary">Cancel</Link>
            </div>
        </form>
    </DealerLayout>
</template>
