<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import DealerLayout from '../../../Layouts/DealerLayout.vue';

interface Invoice { id: number; filename: string; received_at: string; type: string; status: string; issue: string | null }
const props = defineProps<{
    invoices: { data: Invoice[]; next_page_url: string | null; prev_page_url: string | null };
    types: Record<string, string>; filter: 'pending' | 'history'; address: string | null; upload_url: string | null;
}>();
const upload = useForm({ pdf: null as File | null });
const base = '/app/manage/invoices/inbox';
function choose(event: Event) {
    upload.pdf = (event.target as HTMLInputElement).files?.[0] ?? null;
}
function submit(event: Event) {
    const form = event.target as HTMLFormElement;
    if (props.upload_url) upload.post(props.upload_url, { onSuccess: () => { form.reset(); upload.reset(); } });
}
</script>

<template>
    <Head title="Supplier invoice inbox" />
    <DealerLayout>
        <Link href="/app/manage/invoices" class="text-sm font-semibold text-h2o-800">Back to invoices</Link>
        <h1 class="mt-3 text-2xl font-bold">Supplier invoice inbox</h1>
        <p v-if="address" class="mt-1 text-sm text-slate-600">Email supplier PDFs to <a :href="'mailto:' + address" class="font-semibold underline">{{ address }}</a>.</p>
        <form v-if="upload_url" class="mt-5 flex flex-wrap items-end gap-3 rounded-lg border bg-white p-4" @submit.prevent="submit">
            <label class="text-sm font-semibold">Upload a supplier PDF
                <input type="file" accept="application/pdf" class="mt-1 block text-sm" required @change="choose">
            </label>
            <button type="submit" class="h2o-button-secondary" :disabled="upload.processing || !upload.pdf">Queue for review</button>
            <p v-if="upload.errors.pdf" class="h2o-error" role="alert">{{ upload.errors.pdf }}</p>
        </form>
        <div class="mt-5 flex gap-2">
            <Link :href="base" :class="filter === 'pending' ? 'h2o-button-primary' : 'h2o-button-secondary'">Awaiting approval</Link>
            <Link :href="base + '?status=history'" :class="filter === 'history' ? 'h2o-button-primary' : 'h2o-button-secondary'">History</Link>
        </div>
        <div class="mt-4 overflow-x-auto rounded-lg border bg-white">
            <table class="w-full text-left text-sm">
                <thead class="bg-slate-50"><tr><th class="p-3">Document</th><th class="p-3">Received</th><th class="p-3">Document type</th><th class="p-3">Status</th></tr></thead>
                <tbody class="divide-y">
                    <tr v-for="invoice in invoices.data" :key="invoice.id">
                        <td class="p-3"><Link :href="base + '/' + invoice.id" class="font-semibold text-h2o-800 underline">{{ invoice.filename }}</Link></td>
                        <td class="whitespace-nowrap p-3">{{ invoice.received_at }}</td>
                        <td class="p-3">{{ types[invoice.type] || 'Unclassified' }}</td>
                        <td class="p-3"><span class="capitalize">{{ invoice.status }}</span><p v-if="invoice.issue" class="text-xs text-amber-800">{{ invoice.issue }}</p></td>
                    </tr>
                    <tr v-if="!invoices.data.length"><td colspan="4" class="p-6 text-center text-slate-500">No invoices in this list.</td></tr>
                </tbody>
            </table>
        </div>
        <nav class="mt-4 flex gap-2">
            <Link v-if="invoices.prev_page_url" :href="invoices.prev_page_url" class="h2o-button-secondary">Previous</Link>
            <Link v-if="invoices.next_page_url" :href="invoices.next_page_url" class="h2o-button-secondary">Next</Link>
        </nav>
    </DealerLayout>
</template>
