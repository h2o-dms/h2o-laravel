<script setup lang="ts">
import { ref } from 'vue';
import type { QuoteTradeIn } from '../types/quotes';

const model = defineModel<QuoteTradeIn | null>({ required: true });
const props = defineProps<{ motorcheck: { enabled: boolean; lookup_url: string }; errors: Record<string, string> }>();
const busy = ref(false);
const message = ref('');
const fields = [
    { key: 'reg', label: 'Registration', type: 'text' },
    { key: 'value', label: 'Trade-in allowance', type: 'number' },
    { key: 'make', label: 'Make', type: 'text' }, { key: 'model', label: 'Model', type: 'text' },
    { key: 'derivative', label: 'Trim / derivative', type: 'text' }, { key: 'chassis', label: 'VIN / chassis', type: 'text' },
    { key: 'colour', label: 'Colour', type: 'text' }, { key: 'engine', label: 'Engine cc', type: 'text' },
    { key: 'body', label: 'Body', type: 'text' }, { key: 'fuel', label: 'Fuel', type: 'text' },
    { key: 'year', label: 'Year', type: 'number' }, { key: 'mileage', label: 'Mileage', type: 'number' },
    { key: 'firstReg', label: 'First registration', type: 'date' }, { key: 'nctExpiry', label: 'NCT expiry', type: 'date' },
    { key: 'previousReg', label: 'Previous registration', type: 'text' }, { key: 'transmission', label: 'Transmission', type: 'text' },
    { key: 'doors', label: 'Doors', type: 'number' }, { key: 'seats', label: 'Seats', type: 'number' },
    { key: 'owners', label: 'Previous owners', type: 'number' }, { key: 'emissions', label: 'Emissions', type: 'number' },
    { key: 'bhp', label: 'BHP', type: 'number' }, { key: 'mpg', label: 'MPG', type: 'number' },
    { key: 'roadTax', label: 'Road tax', type: 'text' }, { key: 'taxClass', label: 'Tax class', type: 'text' },
];
const lookup = async (): Promise<void> => {
    if (!model.value?.reg) return;
    busy.value = true; message.value = '';
    try {
        const response = await fetch(`${props.motorcheck.lookup_url}?registration=${encodeURIComponent(model.value.reg)}`, { headers: { Accept: 'application/json' } });
        const result = await response.json();
        if (!response.ok) throw new Error(result.message || 'Vehicle lookup failed.');
        const map: Record<string, string> = { make_name: 'make', model_name: 'model', trim: 'derivative', first_reg: 'firstReg', nct_expiry: 'nctExpiry', original_registration: 'previousReg' };
        const allowed = ['chassis', 'colour', 'engine', 'body', 'fuel', 'year', 'emissions', 'doors', 'seats', 'transmission', 'bhp', 'mpg', 'owners'];
        for (const [key, value] of Object.entries(result.vehicle)) {
            if ((map[key] || allowed.includes(key)) && value !== null && value !== '') {
                model.value[map[key] || key] = value as string | number;
            }
        }
        message.value = 'Vehicle details filled from lookup.';
    } catch (error) {
        message.value = error instanceof Error ? error.message : 'Vehicle lookup failed.';
    } finally { busy.value = false; }
};
</script>

<template>
    <section class="mt-5 rounded-lg border border-slate-200 bg-white p-5 shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div><h2 class="font-bold text-slate-900">Trade-in</h2><p class="text-sm text-slate-500">Record the vehicle and allowance for this quotation.</p></div>
            <button v-if="!model" type="button" class="h2o-button-secondary" @click="model = { reg: '', value: '0.00', odometer_type: 'km' }">Add trade-in</button>
            <button v-else type="button" class="h2o-button-secondary" @click="model = null">Remove trade-in</button>
        </div>
        <div v-if="model" class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div v-for="field in fields" :key="field.key">
                <label :for="`trade-${field.key}`" class="h2o-label">{{ field.label }}</label>
                <input :id="`trade-${field.key}`" v-model="model[field.key]" :type="field.type" :required="field.key === 'reg'" :min="field.type === 'number' ? 0 : undefined" :step="['value', 'mpg', 'emissions'].includes(field.key) ? '0.01' : undefined" class="h2o-field mt-1 w-full">
                <span v-if="errors[`trade_in.${field.key}`]" class="h2o-error">{{ errors[`trade_in.${field.key}`] }}</span>
            </div>
            <div><label for="trade-mileage-unit" class="h2o-label">Mileage unit</label><select id="trade-mileage-unit" v-model="model.odometer_type" class="h2o-field mt-1 w-full"><option value="km">km</option><option value="miles">miles</option></select></div>
            <div v-if="motorcheck.enabled" class="flex items-end"><button type="button" class="h2o-button-secondary" :disabled="busy || !model.reg" @click="lookup">{{ busy ? 'Looking up...' : 'Look up registration' }}</button></div>
        </div>
        <p v-if="message" role="status" class="mt-3 text-sm text-slate-700">{{ message }}</p>
    </section>
</template>
