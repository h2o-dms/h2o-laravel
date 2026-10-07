<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { http, HttpError } from '../http';
const props = defineProps<{ vehicleId: number }>();
const documentUrl = ref<string | null>(null); const legacyId = ref<string | null>(null); const busy = ref(false); const error = ref('');
const fail = (caught: unknown): void => { error.value = caught instanceof HttpError ? Object.values(caught.data.errors ?? {}).flat().join(' ') || caught.message : caught instanceof Error ? caught.message : 'The purchase bill could not be prepared.'; };
onMounted(async () => { try { const state = await http<{ document_url: string | null; legacy_xero_id: string | null }>(`/app/vehicles/${props.vehicleId}/purchase-bill`); documentUrl.value = state.document_url; legacyId.value = state.legacy_xero_id; } catch (caught) { fail(caught); } });
const prepare = async (): Promise<void> => { busy.value = true; error.value = ''; try { documentUrl.value = (await http<{ document_url: string }>(`/app/vehicles/${props.vehicleId}/purchase-bill`, { method: 'POST' })).document_url; } catch (caught) { fail(caught); } finally { busy.value = false; } };
</script>
<template><section class="rounded border border-slate-200 bg-white p-4"><h3 class="font-bold">Xero vehicle purchase</h3><p class="mt-1 text-sm text-slate-500">Prepare a purchase bill from the supplier, purchase date and stored amounts. The bill keeps this snapshot; review accounts, tax and tracking on the bill before sending it to Xero.</p><p v-if="error" role="alert" class="mt-2 text-red-700">{{ error }}</p><a v-if="documentUrl" :href="documentUrl" class="h2o-button-primary mt-3">Open purchase bill</a><p v-else-if="legacyId" class="mt-3 text-sm">Existing Xero purchase: {{ legacyId }}</p><button v-else type="button" class="h2o-button-secondary mt-3" :disabled="busy" @click="prepare">{{ busy ? 'Preparing...' : 'Prepare purchase bill' }}</button></section></template>
