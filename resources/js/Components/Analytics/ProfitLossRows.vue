<script setup lang="ts">
import { computed } from 'vue';
import type { ProfitLossDepartment, ProfitLossRow } from './profitLoss';

const props = withDefaults(defineProps<{
    rows: ProfitLossRow[];
    currency: string;
    department: ProfitLossDepartment;
    depth?: number;
}>(), { depth: 0 });

const visible = (row: ProfitLossRow): boolean => ((props.department === 'all' || props.department === 'compare')
    ? row.total !== 0 || row.sales !== 0 || row.service !== 0 : row[props.department] !== 0)
    || (row.children?.some(visible) ?? false);
const rows = computed(() => props.rows.filter(visible));
const money = (amount: number): string => new Intl.NumberFormat('en-IE', { style: 'currency', currency: props.currency }).format(amount || 0);
const columns = computed<Array<'total' | 'sales' | 'service'>>(() => props.department === 'compare'
    ? ['total', 'sales', 'service'] : [props.department === 'all' ? 'total' : props.department]);
</script>

<template>
    <template v-for="row in rows" :key="row.label">
        <tr class="border-t border-slate-100" :class="row.children?.length ? 'bg-slate-50/60 font-semibold' : ''">
            <th scope="row" class="py-2.5 pr-4 text-left text-slate-700" :class="row.children?.length ? 'font-semibold' : 'font-normal'" :style="{ paddingLeft: `${2 + depth * 1.25}rem` }">{{ row.label }}</th>
            <td v-for="column in columns" :key="column" class="px-5 py-2.5 text-right tabular-nums" :class="row[column] < 0 ? 'text-red-700' : ''">{{ money(row[column]) }}</td>
        </tr>
        <ProfitLossRows v-if="row.children?.length" :rows="row.children" :currency="currency" :department="department" :depth="depth + 1" />
    </template>
</template>
