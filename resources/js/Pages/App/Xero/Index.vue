<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import DealerLayout from '../../../Layouts/DealerLayout.vue';
import XeroSyncPanel, { type XeroRecord } from '../../../Components/XeroSyncPanel.vue';
defineProps<{ syncs: { data: Array<XeroRecord & { entity_type: 'document' | 'deposit' | 'contact'; entity_id: number }>; prev_page_url: string | null; next_page_url: string | null } }>();
</script>
<template><Head title="Xero exports" /><DealerLayout><h1 class="text-2xl font-bold">Xero exports</h1><p class="mt-1 text-sm text-slate-500">Saved exports, verification and Xero payment status. Invoices and deposit receipts are sent from their detail screens.</p><div class="mt-5 space-y-4"><div v-for="sync in syncs.data" :key="sync.id"><h2 class="mb-2 font-semibold">{{ sync.entity_type }} #{{ sync.entity_id }}</h2><XeroSyncPanel :type="sync.entity_type" :entity-id="sync.entity_id" :initial="sync" :status="sync.status" /></div><p v-if="!syncs.data.length">No exports recorded.</p></div><div class="mt-4 flex gap-3"><Link v-if="syncs.prev_page_url" :href="syncs.prev_page_url" class="h2o-button-secondary">Previous</Link><Link v-if="syncs.next_page_url" :href="syncs.next_page_url" class="h2o-button-secondary">Next</Link></div></DealerLayout></template>
