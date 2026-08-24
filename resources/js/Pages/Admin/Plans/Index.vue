<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { CreditCard, Plus } from '@lucide/vue';
import BackofficeLayout from '../../../Layouts/BackofficeLayout.vue';
interface PlanRow { id: number; name: string; product: string; amount: string; currency: string; interval: string; status: string; subscriptions_count: number; edit_url: string }
defineProps<{ plans: PlanRow[] }>();
</script>
<template>
    <Head title="Subscription Plans" /><BackofficeLayout>
        <div class="flex flex-wrap items-end justify-between gap-4"><div><p class="text-xs font-bold uppercase text-h2o-700">Backoffice</p><h1 class="mt-1 text-2xl font-bold text-slate-950">Subscription Plans</h1></div><Link href="/admin/plans/create" class="h2o-button-primary"><Plus :size="17" /> Add plan</Link></div>
        <section class="mt-6 overflow-x-auto rounded-lg border border-slate-200 bg-white shadow-sm"><table class="w-full min-w-[720px] text-left text-sm"><thead class="border-b border-slate-200 bg-slate-50 text-xs font-bold uppercase text-slate-500"><tr><th class="px-5 py-3">Plan</th><th class="px-4 py-3">Price</th><th class="px-4 py-3">Subscriptions</th><th class="px-4 py-3">Status</th></tr></thead><tbody class="divide-y divide-slate-100"><tr v-for="plan in plans" :key="plan.id" class="hover:bg-h2o-50/40"><td class="px-5 py-4"><Link :href="plan.edit_url" class="font-bold text-h2o-900">{{ plan.name }}</Link><div class="mt-1 text-xs text-slate-500">{{ plan.product }}</div></td><td class="px-4 py-4">{{ plan.currency }} {{ plan.amount }} / {{ plan.interval }}</td><td class="px-4 py-4">{{ plan.subscriptions_count }}</td><td class="px-4 py-4 capitalize">{{ plan.status }}</td></tr></tbody></table><div v-if="plans.length === 0" class="p-10 text-center"><CreditCard class="mx-auto text-slate-300" :size="36" /><div class="mt-3 font-semibold text-slate-700">No plans configured</div></div></section>
    </BackofficeLayout>
</template>
