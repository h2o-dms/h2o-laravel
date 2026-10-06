<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
defineProps<{ type: string; id: number; available?: boolean }>();
</script>
<template><div v-if="available !== false" class="mt-4 flex flex-wrap gap-2"><a :href="`/app/invoice-pdf/${type}/${id}`" target="_blank" rel="noopener" class="h2o-button-secondary">Invoice PDF</a><Link :href="`/app/correspondence/${type}/${id}`" class="h2o-button-secondary">Email invoice / history</Link></div></template>
