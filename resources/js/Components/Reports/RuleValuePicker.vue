<script setup lang="ts">
import { computed, ref } from 'vue';

const props = defineProps<{ options: Array<{ value: string; label: string }>; label: string }>();
const selected = defineModel<string[]>({ required: true });
const search = ref('');
const visibleOptions = computed(() => props.options.filter((option) => option.label.toLocaleLowerCase().includes(search.value.toLocaleLowerCase())));
const selectedLabels = computed(() => selected.value.map((value) => props.options.find((option) => option.value === value)?.label || `Unavailable option (${value})`));
const summary = computed(() => selectedLabels.value.length ? selectedLabels.value.slice(0, 2).join(', ') + (selectedLabels.value.length > 2 ? ` +${selectedLabels.value.length - 2} more` : '') : 'Choose values');
const unavailable = computed(() => selected.value.filter((value) => !props.options.some((option) => option.value === value)));
</script>

<template>
    <details class="rounded-md border border-slate-300 bg-white">
        <summary class="cursor-pointer px-3 py-2 text-sm font-normal text-slate-900" :aria-label="`${label}: ${summary}`">{{ summary }}</summary>
        <div class="border-t border-slate-200 p-3">
            <input v-if="options.length > 6" v-model="search" type="search" class="h2o-field mb-2" placeholder="Search values…" :aria-label="`Search ${label}`" />
            <div class="mb-2 flex gap-4 text-xs font-semibold">
                <button type="button" class="text-h2o-800 hover:underline" @click="selected = [...new Set([...selected, ...visibleOptions.map((option) => option.value)])]">{{ search ? 'Select shown values' : 'Select all' }}</button>
                <button type="button" class="text-slate-600 hover:underline" @click="selected = []">Clear selection</button>
            </div>
            <div class="max-h-48 space-y-1 overflow-y-auto">
                <label v-for="option in visibleOptions" :key="option.value" class="flex cursor-pointer items-start gap-2 rounded p-1 text-sm font-normal hover:bg-slate-50">
                    <input v-model="selected" type="checkbox" :value="option.value" class="mt-1 shrink-0 accent-h2o-800" />
                    <span>{{ option.label }}</span>
                </label>
                <label v-for="value in unavailable" :key="value" class="flex items-start gap-2 p-1 text-sm font-normal text-amber-800"><input v-model="selected" type="checkbox" :value="value" class="mt-1" /><span>Unavailable option ({{ value }})</span></label>
                <p v-if="!visibleOptions.length" class="py-2 text-sm font-normal text-slate-500">No matching values.</p>
            </div>
        </div>
    </details>
</template>
