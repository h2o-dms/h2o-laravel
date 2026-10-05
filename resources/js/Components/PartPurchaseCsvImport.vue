<script setup lang="ts">
import { computed, ref } from 'vue';
import { http, HttpError } from '../http';
import type { PurchaseCsvLine } from '../types/partPurchaseCsv';

const props = defineProps<{ url: string; disabled: boolean; lineCount: number }>();
const emit = defineEmits<{ apply: [lines: PurchaseCsvLine[]] }>();
const file = ref<File | null>(null);
const lines = ref<PurchaseCsvLine[]>([]);
const errors = ref<Array<{ row: number; message: string }>>([]);
const message = ref('');
const busy = ref(false);
const validRate = (value: string): boolean => /^\d+(\.\d{1,2})?$/.test(String(value)) && Number(value) <= 100;
const canApply = computed(() => lines.value.length > 0 && errors.value.length === 0 && props.lineCount + lines.value.length <= 250
    && lines.value.every((line) => validRate(line.vat_rate) && (!line.new_part || (validRate(line.new_part.retail_vat) && validRate(line.new_part.service_vat)))));

const selectFile = (event: Event): void => {
    file.value = (event.target as HTMLInputElement).files?.[0] ?? null;
    lines.value = [];
    errors.value = [];
    message.value = '';
};
const preview = async (): Promise<void> => {
    if (!file.value) return;
    const body = new FormData();
    body.append('file', file.value);
    busy.value = true;
    message.value = '';
    lines.value = [];
    errors.value = [];
    try {
        const result = await http<{ lines: PurchaseCsvLine[]; errors: Array<{ row: number; message: string }> }>(props.url, { method: 'POST', body });
        lines.value = result.lines;
        errors.value = result.errors;
    } catch (error) {
        const details = error instanceof HttpError ? error.data.errors as Record<string, string[]> | undefined : undefined;
        message.value = details?.file?.[0] ?? (error instanceof Error ? error.message : 'The CSV could not be read.');
    } finally { busy.value = false; }
};
const apply = (): void => {
    if (!canApply.value) return;
    emit('apply', lines.value);
    lines.value = [];
    message.value = 'Imported lines added. Review the invoice before posting.';
};
</script>

<template>
    <section class="mt-5 rounded-lg border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
        <h2 class="font-bold text-slate-900">Import supplier CSV</h2>
        <p class="mt-1 text-sm text-slate-500">Required columns: Part number, Description, Quantity, Unit price, Extended price.</p>
        <p class="mt-1 text-sm text-slate-500">Unit price updates the catalogue retail price excluding VAT. Extended price is the purchase line total excluding VAT. New parts and price changes are saved when the invoice is posted.</p>
        <div class="mt-4 flex flex-wrap items-center gap-3">
            <label for="purchase-csv" class="h2o-label">CSV file (up to 2 MB)</label>
            <input id="purchase-csv" type="file" accept=".csv,text/csv" :disabled="busy || disabled" class="text-sm" @change="selectFile">
            <button type="button" class="h2o-button-secondary" :disabled="!file || busy || disabled" @click="preview">{{ busy ? 'Reading...' : 'Preview CSV' }}</button>
        </div>
        <p v-if="message" role="status" class="mt-3 text-sm text-slate-700">{{ message }}</p>
        <ul v-if="errors.length" role="alert" class="mt-3 list-disc space-y-1 pl-5 text-sm text-red-700"><li v-for="error in errors" :key="error.row">Row {{ error.row }}: {{ error.message }}</li></ul>
        <p v-if="errors.length" class="mt-2 text-sm text-red-700">Correct these rows and upload the CSV again before adding any lines.</p>
        <div v-if="lines.length" class="mt-4 overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="bg-slate-50"><tr><th class="p-2">Part</th><th class="p-2">Qty</th><th class="p-2">Unit cost</th><th class="p-2">Retail price</th><th class="p-2">Purchase VAT %</th><th class="p-2">New part VAT %</th><th class="p-2">Net total</th></tr></thead>
                <tbody><tr v-for="line in lines" :key="line.row" class="border-b border-slate-100">
                    <td class="p-2"><div class="font-semibold">{{ line.part_code }} <span v-if="line.new_part" class="text-xs text-h2o-700">New part</span></div><div>{{ line.additional_description }}</div></td>
                    <td class="p-2">{{ line.qty }}</td><td class="p-2">{{ line.unit_cost_net }}</td><td class="p-2">{{ line.retail_price }}</td>
                    <td class="p-2"><input v-model="line.vat_rate" type="number" min="0" max="100" step="0.01" required :aria-label="`Purchase VAT for row ${line.row}`" class="h2o-field w-24"></td>
                    <td class="p-2"><div v-if="line.new_part" class="space-y-1"><label class="flex items-center gap-2">Retail <input v-model="line.new_part.retail_vat" type="number" min="0" max="100" step="0.01" required :aria-label="`Retail VAT for row ${line.row}`" class="h2o-field w-24"></label><label class="flex items-center gap-2">Service <input v-model="line.new_part.service_vat" type="number" min="0" max="100" step="0.01" required :aria-label="`Service VAT for row ${line.row}`" class="h2o-field w-24"></label></div><span v-else>Unchanged</span></td>
                    <td class="p-2">{{ line.calculated_net }}<div v-if="Number(line.rounding_difference) !== 0" class="text-xs text-amber-700">CSV: {{ line.source_net }}. Rounding: {{ line.rounding_difference }}.</div></td>
                </tr></tbody>
            </table>
            <p v-if="lineCount + lines.length > 250" class="mt-3 text-sm text-red-700">The purchase cannot contain more than 250 lines.</p>
            <button type="button" class="h2o-button-secondary mt-4" :disabled="!canApply || disabled" @click="apply">Add {{ lines.length }} imported lines</button>
        </div>
    </section>
</template>
