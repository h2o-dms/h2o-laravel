<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { http, HttpError } from '../http';
const enabled = ref(true); const busy = ref(false); const error = ref(''); const saved = ref(false);
const fail = (caught: unknown): void => { error.value = caught instanceof HttpError ? Object.values(caught.data.errors ?? {}).flat().join(' ') || caught.message : caught instanceof Error ? caught.message : 'The Xero setting could not be saved.'; };
onMounted(async () => { try { enabled.value = (await http<{ enabled: boolean }>('/app/manage/xero/contact-settings')).enabled; } catch (caught) { fail(caught); } });
const save = async (): Promise<void> => { busy.value = true; error.value = ''; saved.value = false; try { await http('/app/manage/xero/contact-settings', { method: 'PUT', body: JSON.stringify({ enabled: enabled.value }) }); saved.value = true; } catch (caught) { fail(caught); } finally { busy.value = false; } };
</script>
<template><div class="mt-4 rounded border border-slate-200 p-4"><h3 class="font-bold">Xero contacts</h3><p class="mt-1 text-sm text-slate-500">Create or update the Xero contact when saving a contact here. Failed synchronisation keeps the local contact and records the attempt in export history.</p><label class="mt-3 flex gap-2"><input v-model="enabled" type="checkbox">Synchronise contacts on save</label><button type="button" class="h2o-button-secondary mt-3" :disabled="busy" @click="save">Save contact sync setting</button><p v-if="error" role="alert" class="mt-2 text-red-700">{{ error }}</p><p v-if="saved" role="status" class="mt-2 text-green-700">Setting saved.</p></div></template>
