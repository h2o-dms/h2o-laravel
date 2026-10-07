<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { onBeforeUnmount, watch } from 'vue';
import BackofficeLayout from '../../../Layouts/BackofficeLayout.vue';
interface ImportData { id: number; dealer_id: number; dealer_name: string; filename: string; status: string; preview: { counts: Record<string, number>; warnings: string[]; records: number }; result: { counts: Record<string, number> } | null; error: string | null; completed_at: string | null }
const props = defineProps<{ import: ImportData }>();
const form = useForm({ confirmed: false });
let poll: ReturnType<typeof setInterval> | null = null;
watch(() => props.import.status, (status) => {
    if (poll) clearInterval(poll);
    poll = ['queued', 'running'].includes(status) ? setInterval(() => router.reload({ only: ['import'] }), 5000) : null;
}, { immediate: true });
onBeforeUnmount(() => { if (poll) clearInterval(poll); });
</script>
<template><Head title="Review dealer import" /><BackofficeLayout>
    <Link href="/admin/dealer-imports" class="text-sm font-semibold text-h2o-700">← Dealer imports</Link><h1 class="mt-3 text-2xl font-bold text-slate-950">{{ $props.import.dealer_name }} — H2O V3 import</h1><p class="mt-2 text-sm text-slate-600">{{ $props.import.filename }} · {{ $props.import.status }}</p>
    <section class="mt-5 rounded-lg border border-slate-200 bg-white p-5"><h2 class="font-bold">2. Review package</h2><p class="mt-2 text-sm">{{ $props.import.preview.records }} source records. All records will belong to {{ $props.import.dealer_name }}.</p><dl class="mt-4 grid gap-3 sm:grid-cols-3"><div v-for="(count, module) in $props.import.preview.counts" :key="module" class="rounded bg-slate-50 p-3"><dt class="text-xs uppercase text-slate-500">{{ module }}</dt><dd class="mt-1 text-xl font-bold">{{ count }}</dd></div></dl><ul class="mt-4 list-disc space-y-2 pl-5 text-sm text-slate-600"><li v-for="message in $props.import.preview.warnings" :key="message">{{ message }}</li></ul></section>
    <form v-if="['preview', 'failed'].includes($props.import.status)" class="mt-5 space-y-4 rounded-lg border border-slate-200 bg-white p-5" @submit.prevent="form.post(`/admin/dealer-imports/${$props.import.id}/execute`)"><h2 class="font-bold">3. Import into selected dealer</h2><p v-if="$props.import.error" role="alert" class="text-sm text-red-700">{{ $props.import.error }}</p><label class="flex gap-3 text-sm"><input v-model="form.confirmed" type="checkbox" required /><span>I reviewed this package and confirm that {{ $props.import.dealer_name }} is the destination dealer. New records will be added; existing records will remain.</span></label><p v-for="(error, key) in form.errors" :key="key" role="alert" class="text-sm text-red-700">{{ error }}</p><div class="flex gap-3"><button :disabled="form.processing || !form.confirmed" class="h2o-button-primary">{{ $props.import.status === 'failed' ? 'Retry import' : 'Start import' }}</button><button type="button" class="h2o-button-secondary" :disabled="form.processing" @click="router.delete(`/admin/dealer-imports/${$props.import.id}`)">Cancel and remove package</button></div></form>
    <section v-else class="mt-5 rounded-lg border border-slate-200 bg-white p-5" aria-live="polite"><h2 class="font-bold">{{ $props.import.status === 'completed' ? 'Import completed' : $props.import.status === 'cancelled' ? 'Import cancelled' : 'Import in progress' }}</h2><p class="mt-2 text-sm text-slate-600">{{ ['queued', 'running'].includes($props.import.status) ? 'This page updates automatically. You may leave and return through import history.' : $props.import.completed_at ? new Date($props.import.completed_at).toLocaleString() : '' }}</p><Link v-if="$props.import.status === 'completed'" :href="`/admin/dealers/${$props.import.dealer_id}/edit`" class="h2o-button-primary mt-4">View dealer</Link></section>
</BackofficeLayout></template>
