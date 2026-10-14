<script setup lang="ts">
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { ChevronRight } from '@lucide/vue';
import type { ListViewColumn } from '../types/listViews';
import SortableTableHeading from './SortableTableHeading.vue';

defineProps<{
    columns: ListViewColumn[];
    rows: object[];
    rowLabel: (row: object) => string;
    rowUrl: (row: object) => string | null;
}>();

const page = usePage<{ list_view?: {listing_key:string}; errors?: Record<string,string> }>();
const excelUrl = computed(() => {
    const paths: Record<string,string> = {vehicles:'/app/vehicles',sold_vehicles:'/app/sold-stock',contacts:'/app/contacts',parts:'/app/parts',job_cards:'/app/service/job-cards'};
    const path = paths[page.props.list_view?.listing_key ?? ''];
    if (!path) return null;
    const params = new URLSearchParams(page.url.split('?')[1] ?? '');
    params.delete('page'); params.delete('per_page');
    return `${path}/export.xlsx?${params}`;
});

const displayValue = (row: object, key: string): string => {
    const values = row as Record<string, unknown> & {
        custom_fields?: Record<string, string | null>;
    };
    const value = values.custom_fields?.[key] ?? values[key];

    if (value === null || value === undefined || value === '') {
        return '-';
    }

    if (typeof value === 'boolean') {
        return value ? 'Yes' : 'No';
    }

    return String(value);
};

const priceCheckerClass = (value: string): string => {
    if (value === 'green') {
        return 'bg-emerald-500 ring-emerald-200';
    }

    if (value === 'orange') {
        return 'bg-orange-500 ring-orange-200';
    }

    if (value === 'red') {
        return 'bg-red-500 ring-red-200';
    }

    return 'bg-slate-300 ring-slate-200';
};
</script>

<template>
    <div v-if="excelUrl" class="flex flex-wrap items-center justify-end gap-3 border-b border-slate-100 p-3">
        <p v-if="page.props.errors?.export" role="alert" class="text-sm text-red-700">{{ page.props.errors.export }}</p>
        <a :href="excelUrl" class="h2o-button-secondary">Download Excel</a>
    </div>
    <div class="hidden w-full max-w-full overflow-x-auto overscroll-x-contain md:block">
        <table class="min-w-full text-left text-sm">
            <thead class="border-b border-slate-200 bg-white text-xs font-bold uppercase text-slate-500">
                <tr>
                    <SortableTableHeading v-for="column in columns" :key="column.key" :column="column.key" :label="column.label" class="whitespace-nowrap px-4 py-3.5 first:pl-5" />
                    <th class="w-12 px-3 py-3.5"><span class="sr-only">Open record</span></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <tr v-for="row in rows" :key="rowUrl(row) ?? rowLabel(row)" class="group transition hover:bg-h2o-50/50">
                    <td
                        v-for="column in columns"
                        :key="column.key"
                        class="px-4 py-3 text-slate-600 first:pl-5"
                    >
                        <slot :name="`cell-${column.key}`" :row="row" :column="column">
                            <span
                                v-if="column.key === 'price_checker'"
                                class="inline-block size-4 rounded-full ring-2"
                                :class="priceCheckerClass(displayValue(row, column.key))"
                                :title="`Price checker: ${displayValue(row, column.key)}`"
                            >
                                <span class="sr-only">{{ displayValue(row, column.key) }}</span>
                            </span>
                            <template v-else>{{ displayValue(row, column.key) }}</template>
                        </slot>
                    </td>
                    <td class="px-3 py-3">
                        <Link
                            v-if="rowUrl(row)"
                            :href="rowUrl(row) ?? undefined"
                            class="grid size-8 place-items-center rounded-md text-slate-400 transition group-hover:bg-white group-hover:text-h2o-800"
                            :aria-label="`Open ${rowLabel(row)}`"
                        >
                            <ChevronRight :size="18" />
                        </Link>
                    </td>
                </tr>
                <tr v-if="rows.length === 0">
                    <td :colspan="columns.length + 1" class="px-4 py-16 text-center">
                        <slot name="empty" />
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</template>
