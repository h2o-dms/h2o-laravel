<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import type { AppPageProps } from '../types/page';
import type { IncomingInvoicePrefill } from '../types/incoming-invoice';

defineProps<{ invoice: IncomingInvoicePrefill; error?: string }>();
const page = usePage<AppPageProps>();
</script>

<template>
    <div class="mt-4 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-sky-200 bg-sky-50 px-4 py-3 text-sm">
        <div>
            <p class="font-semibold">{{ invoice.filename }}</p>
            <p>Check the supplier, VAT and amounts against the PDF before posting.</p>
            <p v-if="invoice.draft.currency && invoice.draft.currency !== page.props.dealer?.currency" class="mt-1 text-amber-900">The PDF is in {{ invoice.draft.currency }}. Enter the amounts for this {{ page.props.dealer?.currency }} dealer before posting.</p>
            <p v-if="error" class="h2o-error" role="alert">{{ error }}</p>
        </div>
        <div class="flex flex-wrap gap-3">
            <a :href="invoice.pdf_url" target="_blank" rel="noopener" class="font-semibold text-h2o-800 underline">Open supplier PDF</a>
            <Link :href="invoice.review_url" class="font-semibold text-h2o-800 underline">Back to review</Link>
        </div>
    </div>
</template>
