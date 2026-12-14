<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { ArrowLeft, Save } from '@lucide/vue';
import { computed } from 'vue';
import CustomFieldsEditor from '../../../Components/CustomFieldsEditor.vue';
import DealerLayout from '../../../Layouts/DealerLayout.vue';
import { customFieldValues, type CustomFieldDefinition } from '../../../types/custom-fields';
import type { AppPageProps } from '../../../types/page';

interface PartFormData {
    id: number;
    code: string;
    name: string;
    status: string;
    replacement_code: string;
    bin_number: string;
    cost_price: string;
    price: string;
    retail_vat: string;
    service_vat: string;
    xero_purchase_code: string;
    xero_job_card_sales_code: string;
    xero_counter_sales_code: string;
}

const props = defineProps<{
    mode: 'create' | 'edit';
    part: PartFormData | null;
    initial_code?: string;
    action: string;
    vat_rates: {
        retail: string[];
        service: string[];
    };
    custom_fields: CustomFieldDefinition[];
}>();

const page = usePage<AppPageProps>();
const form = useForm({
    code: props.part?.code ?? props.initial_code ?? '',
    name: props.part?.name ?? '',
    replacement_code: props.part?.replacement_code ?? '',
    bin_number: props.part?.bin_number ?? '',
    cost_price: props.part?.cost_price ?? '0.00',
    price: props.part?.price ?? '0.00',
    retail_vat: props.part?.retail_vat ?? (props.vat_rates.retail[0] ?? '23.00'),
    service_vat: props.part?.service_vat ?? (props.vat_rates.service[0] ?? '13.50'),
    xero_purchase_code: props.part?.xero_purchase_code ?? '',
    xero_job_card_sales_code: props.part?.xero_job_card_sales_code ?? '',
    xero_counter_sales_code: props.part?.xero_counter_sales_code ?? '',
    custom_fields: customFieldValues(props.custom_fields),
});

const title = computed(() => props.mode === 'edit' ? 'Edit part' : 'New part');
const retailGross = computed(() => Number(form.price || 0) * (1 + Number(form.retail_vat || 0) / 100));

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
    <Head :title="title" />

    <DealerLayout>
        <Link :href="part ? `/app/parts/${part.id}` : '/app/parts'" class="inline-flex items-center gap-2 text-sm font-semibold text-h2o-800 hover:text-h2o-950">
            <ArrowLeft :size="17" />
            Back to {{ part ? part.code : 'parts' }}
        </Link>

        <div class="mt-4">
            <div class="mb-1 text-xs font-bold uppercase text-h2o-700">Service / Parts</div>
            <h1 class="text-2xl font-bold text-slate-950">{{ title }}</h1>
            <p class="mt-1 text-sm text-slate-500">Stock quantities change only through inventory movements.</p>
        </div>

        <form class="mt-6 max-w-5xl" @submit.prevent="submit">
            <section class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-200 px-5 py-4 sm:px-6"><h2 class="font-bold text-slate-900">Part details</h2></div>
                <div class="grid gap-5 p-5 sm:grid-cols-2 sm:p-6">
                    <div>
                        <label for="part-code" class="h2o-label">Part code</label>
                        <input id="part-code" v-model="form.code" type="text" maxlength="255" required class="h2o-field mt-1 w-full uppercase">
                        <span v-if="form.errors.code" class="h2o-error">{{ form.errors.code }}</span>
                    </div>
                    <div>
                        <label for="part-name" class="h2o-label">Description</label>
                        <input id="part-name" v-model="form.name" type="text" maxlength="255" required class="h2o-field mt-1 w-full">
                        <span v-if="form.errors.name" class="h2o-error">{{ form.errors.name }}</span>
                    </div>
                    <div>
                        <label for="part-bin" class="h2o-label">Bin number</label>
                        <input id="part-bin" v-model="form.bin_number" type="text" maxlength="255" class="h2o-field mt-1 w-full">
                        <span v-if="form.errors.bin_number" class="h2o-error">{{ form.errors.bin_number }}</span>
                    </div>
                    <div>
                        <label for="part-replacement" class="h2o-label">Replacement code</label>
                        <input id="part-replacement" v-model="form.replacement_code" type="text" maxlength="255" class="h2o-field mt-1 w-full uppercase">
                        <span v-if="form.errors.replacement_code" class="h2o-error">{{ form.errors.replacement_code }}</span>
                    </div>
                </div>
            </section>

            <section class="mt-5 overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-200 px-5 py-4 sm:px-6"><h2 class="font-bold text-slate-900">Pricing and VAT</h2></div>
                <div class="grid gap-5 p-5 sm:grid-cols-2 lg:grid-cols-4 sm:p-6">
                    <div>
                        <label for="part-cost-price" class="h2o-label">Cost price ex VAT</label>
                        <input id="part-cost-price" v-model="form.cost_price" type="number" min="0" step="0.01" required class="h2o-field mt-1 w-full">
                        <span v-if="form.errors.cost_price" class="h2o-error">{{ form.errors.cost_price }}</span>
                    </div>
                    <div>
                        <label for="part-retail-price" class="h2o-label">Retail price ex VAT</label>
                        <input id="part-retail-price" v-model="form.price" type="number" min="0" step="0.01" required class="h2o-field mt-1 w-full">
                        <span v-if="form.errors.price" class="h2o-error">{{ form.errors.price }}</span>
                    </div>
                    <div>
                        <label for="part-retail-vat" class="h2o-label">Retail VAT (%)</label>
                        <input id="part-retail-vat" v-model="form.retail_vat" type="number" min="0" max="100" step="0.01" required list="retail-vat-rates" class="h2o-field mt-1 w-full">
                        <datalist id="retail-vat-rates"><option v-for="rate in vat_rates.retail" :key="rate" :value="rate" /></datalist>
                        <span v-if="form.errors.retail_vat" class="h2o-error">{{ form.errors.retail_vat }}</span>
                    </div>
                    <div>
                        <label for="part-service-vat" class="h2o-label">Service VAT (%)</label>
                        <input id="part-service-vat" v-model="form.service_vat" type="number" min="0" max="100" step="0.01" required list="service-vat-rates" class="h2o-field mt-1 w-full">
                        <datalist id="service-vat-rates"><option v-for="rate in vat_rates.service" :key="rate" :value="rate" /></datalist>
                        <span v-if="form.errors.service_vat" class="h2o-error">{{ form.errors.service_vat }}</span>
                    </div>
                    <div class="rounded-md border border-h2o-100 bg-h2o-50 p-4 sm:col-span-2 lg:col-span-4">
                        <div class="text-xs font-bold uppercase text-h2o-700">Retail price including VAT</div>
                        <div class="mt-1 text-lg font-bold text-h2o-950">{{ formatMoney(retailGross) }}</div>
                    </div>
                </div>
            </section>

            <section class="mt-5 overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-200 px-5 py-4 sm:px-6"><h2 class="font-bold text-slate-900">Xero account codes</h2></div>
                <div class="grid gap-5 p-5 sm:grid-cols-3 sm:p-6">
                    <div>
                        <label for="part-xero-purchase" class="h2o-label">Purchases</label>
                        <input id="part-xero-purchase" v-model="form.xero_purchase_code" type="text" maxlength="255" class="h2o-field mt-1 w-full">
                        <span v-if="form.errors.xero_purchase_code" class="h2o-error">{{ form.errors.xero_purchase_code }}</span>
                    </div>
                    <div>
                        <label for="part-xero-job-card" class="h2o-label">Job card sales</label>
                        <input id="part-xero-job-card" v-model="form.xero_job_card_sales_code" type="text" maxlength="255" class="h2o-field mt-1 w-full">
                        <span v-if="form.errors.xero_job_card_sales_code" class="h2o-error">{{ form.errors.xero_job_card_sales_code }}</span>
                    </div>
                    <div>
                        <label for="part-xero-counter" class="h2o-label">Counter sales</label>
                        <input id="part-xero-counter" v-model="form.xero_counter_sales_code" type="text" maxlength="100" class="h2o-field mt-1 w-full">
                        <span v-if="form.errors.xero_counter_sales_code" class="h2o-error">{{ form.errors.xero_counter_sales_code }}</span>
                    </div>
                </div>
            </section>

            <div class="mt-5"><CustomFieldsEditor v-model="form.custom_fields" :fields="custom_fields" :errors="form.errors" /></div>

            <div class="mt-5 flex flex-wrap gap-3">
                <button type="submit" class="h2o-button-primary" :disabled="form.processing">
                    <Save :size="18" />
                    {{ form.processing ? 'Saving...' : 'Save part' }}
                </button>
                <Link :href="part ? `/app/parts/${part.id}` : '/app/parts'" class="h2o-button-secondary">Cancel</Link>
            </div>
        </form>
    </DealerLayout>
</template>
