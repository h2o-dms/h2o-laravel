<script setup lang="ts">
import { computed } from 'vue';

const props = defineProps<{ rows: Array<{ label: string; value: number }>; suffix?: string }>();
const maximum = computed(() => Math.max(1, ...props.rows.map((row) => row.value)));
</script>

<template>
    <div v-if="rows.length" class="space-y-3">
        <div v-for="row in rows" :key="row.label" class="grid grid-cols-[minmax(8rem,0.8fr)_2fr_auto] items-center gap-3 text-sm">
            <span class="truncate font-semibold text-slate-700" :title="row.label">{{ row.label }}</span>
            <div class="h-2.5 overflow-hidden rounded-sm bg-slate-100"><div class="h-full bg-h2o-600" :style="{ width: `${Math.max(2, (row.value / maximum) * 100)}%` }" /></div>
            <span class="min-w-12 text-right font-bold tabular-nums text-slate-900">{{ row.value }}{{ suffix }}</span>
        </div>
    </div>
    <p v-else class="py-6 text-center text-sm text-slate-500">No data for this period.</p>
</template>
