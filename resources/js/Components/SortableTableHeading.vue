<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { ArrowDown, ArrowUp, ArrowUpDown } from '@lucide/vue';
import { computed } from 'vue';

const props = withDefaults(defineProps<{ column: string; label: string; sort?: string | null; local?: boolean; disabled?: boolean }>(), { local: false, disabled: false });
const emit = defineEmits<{ sort: [value: string] }>();
const page = usePage();
const current = computed(() => props.local ? props.sort ?? '' : props.sort ?? new URL(page.url, 'http://localhost').searchParams.get('sort') ?? '');
const direction = computed(() => current.value === `${props.column}:asc` ? 'asc' : current.value === `${props.column}:desc` ? 'desc' : null);
const nextSort = computed(() => `${props.column}:${direction.value === 'asc' ? 'desc' : 'asc'}`);
const href = computed(() => {
    const url = new URL(page.url, 'http://localhost');
    url.searchParams.set('sort', nextSort.value);
    url.searchParams.delete('page');
    return `${url.pathname}${url.search}${url.hash}`;
});
const title = computed(() => `Sort ${props.label} ${direction.value === 'asc' ? 'descending' : 'ascending'}`);
</script>

<template>
    <th scope="col" :aria-sort="direction === 'asc' ? 'ascending' : direction === 'desc' ? 'descending' : 'none'">
        <span v-if="disabled">{{ label }}</span>
        <component :is="local ? 'button' : Link" v-else :href="local ? undefined : href" :type="local ? 'button' : undefined" preserve-scroll :title="title" :aria-label="title" class="inline-flex w-full items-center gap-2 rounded-sm text-inherit uppercase transition hover:text-h2o-800 focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-h2o-700" @click="local && emit('sort', nextSort)">
            <span class="flex-1">{{ label }}</span>
            <ArrowUp v-if="direction === 'asc'" :size="14" class="shrink-0 text-h2o-800" aria-hidden="true" />
            <ArrowDown v-else-if="direction === 'desc'" :size="14" class="shrink-0 text-h2o-800" aria-hidden="true" />
            <ArrowUpDown v-else :size="14" class="shrink-0 text-slate-400" aria-hidden="true" />
        </component>
    </th>
</template>
