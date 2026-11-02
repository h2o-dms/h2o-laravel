<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Archive, ArrowLeft, CopyPlus, LockKeyhole, Percent, RotateCcw, Save } from '@lucide/vue';
import { computed, watch } from 'vue';
import DealerLayout from '../../../Layouts/DealerLayout.vue';

interface SelectOption {
    value: string;
    label: string;
}

interface VatRate {
    id: number;
    name: string;
    type: string;
    scheme: string;
    rate: string;
    parts: boolean;
    parts_type: string | null;
    cost_categories: string[];
    applies_to_vehicles: boolean;
    include_in_tax_report: boolean;
    status: 'active' | 'archived';
    usage_count: number;
    locked: boolean;
}

interface VatRateFormData {
    name: string;
    type: string;
    scheme: string;
    rate: string;
    parts: boolean;
    parts_type: string;
    cost_categories: string[];
    applies_to_vehicles: boolean;
    include_in_tax_report: boolean;
    replacement_of_id: number | null;
}

const props = defineProps<{
    mode: 'create' | 'edit';
    vat_rate: VatRate | null;
    replacement_source: { id: number; name: string } | null;
    types: SelectOption[];
    schemes: SelectOption[];
    cost_categories: SelectOption[];
    action: string;
    actions: {
        can_update?: boolean;
        archive_url?: string | null;
        restore_url?: string | null;
        replacement_url?: string | null;
    };
}>();

const form = useForm<VatRateFormData>({
    name: props.vat_rate?.name ?? '',
    type: props.vat_rate?.type ?? 'purchases',
    scheme: props.vat_rate?.scheme ?? 'qualifying',
    rate: props.vat_rate?.rate ?? '23.00',
    parts: props.vat_rate?.parts ?? false,
    parts_type: props.vat_rate?.parts_type ?? '',
    cost_categories: props.vat_rate?.cost_categories ?? [],
    applies_to_vehicles: props.vat_rate?.applies_to_vehicles ?? false,
    include_in_tax_report: props.vat_rate?.include_in_tax_report ?? true,
    replacement_of_id: props.replacement_source?.id ?? null,
});

const title = computed(() => props.replacement_source
    ? `Replace ${props.replacement_source.name}`
    : props.mode === 'edit' ? `Edit ${props.vat_rate?.name}` : 'New VAT rate');
const canSave = computed(() => props.mode === 'create' || props.actions.can_update);
const coreLocked = computed(() => props.mode === 'edit' && Boolean(props.vat_rate?.locked));
const isMargin = computed(() => form.scheme === 'margin');
const isVehicleMargin = computed(() => isMargin.value && form.applies_to_vehicles);
const isOverhead = computed(() => ['overheads', 'transactions'].includes(form.type));
const partsAvailable = computed(() => !isMargin.value && !isOverhead.value);

watch(isMargin, (margin) => {
    if (margin) {
        form.parts = false;
        form.parts_type = '';
    }
});

watch(isVehicleMargin, (vehicleMargin) => {
    if (vehicleMargin) form.rate = '0.00';
});

watch(isOverhead, (overhead) => {
    if (overhead) {
        form.scheme = 'qualifying';
        form.parts = false;
        form.parts_type = '';
    }
});

watch(() => form.parts, (parts) => {
    if (!parts) {
        form.parts_type = '';
    } else if (!form.parts_type) {
        form.parts_type = 'retail';
    }
});

const submit = (): void => {
    if (!canSave.value) {
        return;
    }

    if (props.mode === 'edit') {
        form.put(props.action);
        return;
    }

    form.post(props.action);
};

const archiveVatRate = (): void => {
    if (!props.actions.archive_url || !window.confirm('Archive this VAT rate? Historical references will remain unchanged.')) {
        return;
    }

    router.patch(props.actions.archive_url);
};

const restoreVatRate = (): void => {
    if (props.actions.restore_url) {
        router.patch(props.actions.restore_url);
    }
};
</script>

<template>
    <Head :title="title" />

    <DealerLayout>
        <Link href="/app/manage/vat-rates" class="inline-flex items-center gap-2 text-sm font-semibold text-h2o-800 hover:text-h2o-950"><ArrowLeft :size="17" /> Back to VAT rates</Link>

        <div class="mt-4 flex flex-wrap items-end justify-between gap-4">
            <div>
                <div class="mb-1 text-xs font-bold uppercase text-h2o-700">Manage / VAT Rates</div>
                <h1 class="text-2xl font-bold text-slate-950">{{ title }}</h1>
            <p class="mt-1 text-sm text-slate-500">Used rates keep their fiscal core and existing scopes, while additional scopes may still be enabled.</p>
            </div>
            <span v-if="vat_rate && mode === 'edit'" class="rounded-full border px-3 py-1.5 text-xs font-bold uppercase" :class="vat_rate.status === 'active' ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : 'border-slate-200 bg-slate-100 text-slate-600'">{{ vat_rate.status }}</span>
        </div>

        <div v-if="replacement_source" class="mt-5 max-w-4xl rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
            Saving this replacement will archive <strong>{{ replacement_source.name }}</strong>. Existing records will keep referencing the archived rate.
        </div>

        <div v-else-if="vat_rate?.locked" class="mt-5 flex max-w-4xl items-start gap-3 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
            <LockKeyhole :size="19" class="mt-0.5 shrink-0" />
            <div><strong>The fiscal core is locked.</strong> It has {{ vat_rate.usage_count }} historical or operational references. You may add scopes, but cannot change the rate, type or scheme, or remove an existing scope.</div>
        </div>

        <form class="mt-6 max-w-4xl" @submit.prevent="submit">
            <section class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                <div class="flex items-center gap-3 border-b border-slate-200 px-5 py-4 sm:px-6">
                    <div class="grid size-9 place-items-center rounded-md bg-h2o-50 text-h2o-800"><Percent :size="19" /></div>
                    <div><h2 class="font-bold text-slate-900">VAT configuration</h2><p class="text-xs text-slate-500">Scheme, transaction context and reporting treatment.</p></div>
                </div>

                <div class="grid gap-5 p-5 sm:grid-cols-2 sm:p-6">
                    <div class="sm:col-span-2">
                        <label for="vat-name" class="mb-1.5 block text-sm font-semibold text-slate-700">Name</label>
                        <input id="vat-name" v-model="form.name" type="text" maxlength="255" required :disabled="!canSave" class="h2o-field w-full disabled:bg-slate-100">
                        <div v-if="form.errors.name" class="mt-1 text-sm text-red-600">{{ form.errors.name }}</div>
                    </div>

                    <div>
                        <label for="vat-type" class="mb-1.5 block text-sm font-semibold text-slate-700">Type</label>
                        <select id="vat-type" v-model="form.type" required :disabled="!canSave || coreLocked" class="h2o-field w-full disabled:bg-slate-100">
                            <option v-for="type in types" :key="type.value" :value="type.value">{{ type.label }}</option>
                        </select>
                        <div v-if="form.errors.type" class="mt-1 text-sm text-red-600">{{ form.errors.type }}</div>
                    </div>

                    <div>
                        <label for="vat-scheme" class="mb-1.5 block text-sm font-semibold text-slate-700">Scheme</label>
                        <select id="vat-scheme" v-model="form.scheme" required :disabled="!canSave || coreLocked || isOverhead" class="h2o-field w-full disabled:bg-slate-100">
                            <option v-for="scheme in schemes" :key="scheme.value" :value="scheme.value">{{ scheme.label }}</option>
                        </select>
                        <div v-if="form.errors.scheme" class="mt-1 text-sm text-red-600">{{ form.errors.scheme }}</div>
                    </div>

                    <div>
                        <label for="vat-rate" class="mb-1.5 block text-sm font-semibold text-slate-700">VAT rate (%)</label>
                        <input id="vat-rate" v-model="form.rate" type="number" min="0" max="100" step="0.01" required :disabled="!canSave || coreLocked || isVehicleMargin" class="h2o-field w-full disabled:bg-slate-100">
                        <div v-if="isVehicleMargin" class="mt-1 text-xs text-slate-500">The applicable margin VAT rate will be snapshotted from the fiscal date when the sale closes.</div>
                        <div v-if="form.errors.rate" class="mt-1 text-sm text-red-600">{{ form.errors.rate }}</div>
                    </div>

                    <div class="rounded-md border border-slate-200 bg-slate-50 p-4">
                        <label class="flex items-start gap-3" :class="partsAvailable && canSave ? 'cursor-pointer' : 'opacity-60'">
                            <input v-model="form.parts" type="checkbox" :disabled="!canSave || !partsAvailable || (coreLocked && Boolean(vat_rate?.parts))" class="mt-0.5 size-4 rounded border-slate-300 text-h2o-800 focus:ring-h2o-500">
                            <span><span class="block text-sm font-bold text-slate-800">Used for parts</span><span class="mt-0.5 block text-xs text-slate-500">Makes this rate available to parts transactions.</span></span>
                        </label>
                        <div v-if="form.errors.parts" class="mt-1 text-sm text-red-600">{{ form.errors.parts }}</div>
                    </div>

                    <div v-if="form.parts" class="sm:col-span-2">
                        <span class="mb-2 block text-sm font-semibold text-slate-700">Parts context</span>
                        <div class="flex flex-wrap gap-3">
                            <label class="flex cursor-pointer items-center gap-2 rounded-md border border-slate-200 px-4 py-3 text-sm font-semibold text-slate-700 has-[:checked]:border-h2o-500 has-[:checked]:bg-h2o-50 has-[:checked]:text-h2o-900">
                                <input v-model="form.parts_type" type="radio" value="retail" :disabled="!canSave || (coreLocked && Boolean(vat_rate?.parts))" class="text-h2o-800 focus:ring-h2o-500"> Retail / counter sales
                            </label>
                            <label class="flex cursor-pointer items-center gap-2 rounded-md border border-slate-200 px-4 py-3 text-sm font-semibold text-slate-700 has-[:checked]:border-h2o-500 has-[:checked]:bg-h2o-50 has-[:checked]:text-h2o-900">
                                <input v-model="form.parts_type" type="radio" value="service" :disabled="!canSave || (coreLocked && Boolean(vat_rate?.parts))" class="text-h2o-800 focus:ring-h2o-500"> Job cards
                            </label>
                        </div>
                        <div v-if="form.errors.parts_type" class="mt-1 text-sm text-red-600">{{ form.errors.parts_type }}</div>
                    </div>

                    <div class="rounded-md border border-slate-200 bg-slate-50 p-4 sm:col-span-2">
                        <label class="flex items-start gap-3" :class="canSave ? 'cursor-pointer' : 'opacity-60'">
                            <input v-model="form.applies_to_vehicles" type="checkbox" :disabled="!canSave || (coreLocked && Boolean(vat_rate?.applies_to_vehicles))" class="mt-0.5 size-4 rounded border-slate-300 text-h2o-800 focus:ring-h2o-500">
                            <span><span class="block text-sm font-bold text-slate-800">Available for vehicles</span><span class="mt-0.5 block text-xs text-slate-500">Makes this VAT configuration selectable for vehicle purchases and sales.</span></span>
                        </label>
                        <div v-if="form.errors.applies_to_vehicles" class="mt-1 text-sm text-red-600">{{ form.errors.applies_to_vehicles }}</div>
                    </div>

                    <div class="sm:col-span-2">
                        <span class="mb-2 block text-sm font-semibold text-slate-700">Available cost categories</span>
                        <div class="grid gap-2 sm:grid-cols-2">
                            <label v-for="category in cost_categories" :key="category.value" class="flex items-center gap-2 rounded-md border border-slate-200 px-3 py-2.5 text-sm font-semibold text-slate-700 has-[:checked]:border-h2o-500 has-[:checked]:bg-h2o-50 has-[:checked]:text-h2o-900" :class="canSave ? 'cursor-pointer' : 'opacity-60'">
                                <input v-model="form.cost_categories" type="checkbox" :value="category.value" :disabled="!canSave || (coreLocked && vat_rate?.cost_categories.includes(category.value))" class="size-4 rounded border-slate-300 text-h2o-800 focus:ring-h2o-500">
                                {{ category.label }}
                            </label>
                        </div>
                        <div v-if="form.errors.cost_categories" class="mt-1 text-sm text-red-600">{{ form.errors.cost_categories }}</div>
                    </div>

                    <div class="sm:col-span-2 rounded-md border border-slate-200 bg-slate-50 p-4">
                        <label class="flex items-start gap-3" :class="canSave ? 'cursor-pointer' : 'opacity-60'">
                            <input v-model="form.include_in_tax_report" type="checkbox" :disabled="!canSave" class="mt-0.5 size-4 rounded border-slate-300 text-h2o-800 focus:ring-h2o-500">
                            <span><span class="block text-sm font-bold text-slate-800">Include VAT content in Tax Report</span><span class="mt-0.5 block text-xs text-slate-500">Controls whether transactions using this rate contribute VAT content to dealer tax reporting.</span></span>
                        </label>
                        <div v-if="form.errors.include_in_tax_report" class="mt-1 text-sm text-red-600">{{ form.errors.include_in_tax_report }}</div>
                    </div>
                </div>
            </section>

            <div v-if="canSave" class="mt-5 flex flex-wrap items-center gap-3">
                <button type="submit" class="h2o-button-primary" :disabled="form.processing"><Save :size="18" /> {{ form.processing ? 'Saving...' : replacement_source ? 'Create replacement' : 'Save VAT rate' }}</button>
                <Link href="/app/manage/vat-rates" class="h2o-button-secondary">Cancel</Link>
            </div>
        </form>

        <section v-if="mode === 'edit' && (actions.replacement_url || actions.archive_url || actions.restore_url)" class="mt-8 max-w-4xl border-t border-slate-300 pt-5">
            <h2 class="text-sm font-bold uppercase text-slate-500">Administrative actions</h2>
            <div class="mt-3 flex flex-wrap gap-2">
                <Link v-if="actions.replacement_url" :href="actions.replacement_url" class="h2o-button-secondary"><CopyPlus :size="17" /> Create replacement</Link>
                <button v-if="actions.archive_url" type="button" class="inline-flex items-center gap-2 rounded-md border border-red-200 bg-white px-4 py-2.5 text-sm font-bold text-red-700 hover:bg-red-50" @click="archiveVatRate"><Archive :size="17" /> Archive VAT rate</button>
                <button v-if="actions.restore_url" type="button" class="h2o-button-primary" @click="restoreVatRate"><RotateCcw :size="17" /> Restore VAT rate</button>
            </div>
        </section>
    </DealerLayout>
</template>
