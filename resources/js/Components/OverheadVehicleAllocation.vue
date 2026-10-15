<script setup lang="ts">
import { ref, watch } from 'vue';
import { Search, Trash2 } from '@lucide/vue';
export interface VehicleAllocation { key: number; vehicle_id: number | null; vehicle_label: string; cost_id: number | null; vat_type_id: number | null; net_amount: string }
const props = defineProps<{ searchUrl: string; costs: { id: number; name: string; category: string }[]; rates: { id: number; name: string; rate: string }[] }>();
const row = defineModel<VehicleAllocation>({ required: true });
defineEmits<{ remove: [] }>();
const query = ref(row.value.vehicle_label);
const matches = ref<{ id: number; label: string }[]>([]);
const error = ref('');
const open = ref(false);
watch(query, (value, _old, cleanup) => {
    if (value === row.value.vehicle_label && row.value.vehicle_id) return;
    row.value.vehicle_id = null;
    row.value.vehicle_label = '';
    matches.value = []; error.value = ''; open.value = false;
    if (value.trim().length < 2) return;
    const controller = new AbortController();
    const timer = window.setTimeout(async () => {
        try {
            const response = await fetch(`${props.searchUrl}?search=${encodeURIComponent(value.trim())}`, { headers: { Accept: 'application/json' }, signal: controller.signal });
            if (!response.ok) throw new Error();
            const data = await response.json();
            if (!controller.signal.aborted) { matches.value = data.vehicles; open.value = true; }
        } catch { if (!controller.signal.aborted) error.value = 'Vehicle search could not be completed.'; }
    }, 250);
    cleanup(() => { clearTimeout(timer); controller.abort(); });
});
const choose = (vehicle: { id: number; label: string }): void => { row.value.vehicle_id = vehicle.id; row.value.vehicle_label = vehicle.label; query.value = vehicle.label; open.value = false; };
const gross = (): string => {
    const net = Math.round(Number(row.value.net_amount || 0) * 100);
    const rate = Math.round(Number(props.rates.find(rate => rate.id === row.value.vat_type_id)?.rate || 0) * 100);
    return ((net + Math.round(net * rate / 10000)) / 100).toFixed(2);
};
</script>
<template>
    <div class="grid items-end gap-3 rounded-md border border-slate-200 bg-slate-50 p-4 md:grid-cols-2 xl:grid-cols-[2fr_2fr_1fr_1.5fr_1fr_auto]">
        <div class="relative"><label class="h2o-label">Vehicle *</label><div class="relative mt-1"><Search :size="16" class="pointer-events-none absolute left-3 top-3 text-slate-400" /><input v-model="query" required maxlength="100" autocomplete="off" placeholder="Registration, make or model" class="h2o-field w-full pl-9"></div><div v-if="open" class="absolute z-40 mt-1 max-h-64 w-full overflow-auto rounded border bg-white p-1 shadow-lg"><button v-for="vehicle in matches" :key="vehicle.id" type="button" class="block w-full rounded px-3 py-2 text-left text-sm hover:bg-h2o-50" @mousedown.prevent="choose(vehicle)">{{ vehicle.label }}</button><p v-if="!matches.length" class="p-3 text-sm text-slate-500">No vehicles found.</p></div><span v-if="error" class="h2o-error">{{ error }}</span></div>
        <label><span class="h2o-label">Vehicle cost *</span><select v-model="row.cost_id" required class="h2o-field mt-1 w-full"><option :value="null">Choose cost</option><option v-for="cost in costs" :key="cost.id" :value="cost.id">{{ cost.category }} · {{ cost.name }}</option></select></label>
        <label><span class="h2o-label">Amount ex VAT *</span><input v-model="row.net_amount" type="number" min="0.01" max="99999999.99" step="0.01" required class="h2o-field mt-1 w-full"></label>
        <label><span class="h2o-label">VAT *</span><select v-model="row.vat_type_id" required class="h2o-field mt-1 w-full"><option :value="null">Choose VAT</option><option v-for="rate in rates" :key="rate.id" :value="rate.id">{{ rate.name }} · {{ rate.rate }}%</option></select></label>
        <div><div class="h2o-label">Including VAT</div><div class="py-2.5 font-semibold">{{ gross() }}</div></div>
        <button type="button" class="grid size-10 place-items-center text-red-700" aria-label="Remove vehicle allocation" @click="$emit('remove')"><Trash2 :size="18" /></button>
    </div>
</template>
