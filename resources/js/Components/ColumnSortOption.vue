<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import type { ListViewConfig } from '../types/listViews';
const props = defineProps<{ sort: string | null | undefined }>();
const page = usePage<{ list_view?: ListViewConfig }>();
const label = computed(() => {
    const [key, direction] = (props.sort ?? '').split(':');
    const name = page.props.list_view?.selected_columns.find(column => column.key === key)?.label ?? key?.replaceAll('_', ' ');
    return `${name} · ${direction === 'desc' ? 'descending' : 'ascending'}`;
});
</script>
<template><option v-if="sort?.includes(':')" :value="sort">{{ label }}</option></template>
