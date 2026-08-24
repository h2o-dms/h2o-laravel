<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Building2, CreditCard, TriangleAlert, Users } from '@lucide/vue';
import BackofficeLayout from '../../Layouts/BackofficeLayout.vue';

interface Metrics { active_dealers: number; operational_users: number; active_subscriptions: number; subscriptions_attention: number }
interface Activity { id: number; action: string; actor: string | null; dealer: string | null; created_at: string | null }
defineProps<{ metrics: Metrics; recent_activity: Activity[]; can_create_dealer: boolean }>();
const actionLabel = (action: string): string => action.replaceAll('.', ' ').replace(/\b\w/g, (letter) => letter.toUpperCase());
</script>

<template>
    <Head title="Backoffice Dashboard" />
    <BackofficeLayout>
        <div class="flex flex-wrap items-end justify-between gap-4"><div><p class="text-xs font-bold uppercase text-h2o-700">Global administration</p><h1 class="mt-1 text-2xl font-bold text-slate-950">Backoffice Dashboard</h1></div><Link v-if="can_create_dealer" href="/admin/dealers/create" class="h2o-button-primary">Add dealer</Link></div>
        <section class="mt-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4" aria-label="Backoffice metrics">
            <div class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm"><Building2 :size="20" class="text-h2o-700" /><div class="mt-4 text-sm text-slate-500">Active dealers</div><div class="mt-1 text-2xl font-bold text-slate-950">{{ metrics.active_dealers }}</div></div>
            <div class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm"><Users :size="20" class="text-h2o-700" /><div class="mt-4 text-sm text-slate-500">Operational users</div><div class="mt-1 text-2xl font-bold text-slate-950">{{ metrics.operational_users }}</div></div>
            <div class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm"><CreditCard :size="20" class="text-h2o-700" /><div class="mt-4 text-sm text-slate-500">Active subscriptions</div><div class="mt-1 text-2xl font-bold text-slate-950">{{ metrics.active_subscriptions }}</div></div>
            <div class="rounded-lg border border-amber-200 bg-white p-5 shadow-sm"><TriangleAlert :size="20" class="text-amber-700" /><div class="mt-4 text-sm text-slate-500">Subscriptions needing attention</div><div class="mt-1 text-2xl font-bold text-slate-950">{{ metrics.subscriptions_attention }}</div></div>
        </section>
        <section class="mt-6 overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm"><div class="border-b border-slate-200 px-5 py-4"><h2 class="font-bold text-slate-950">Recent administrative activity</h2></div><div v-if="recent_activity.length" class="divide-y divide-slate-100"><div v-for="activity in recent_activity" :key="activity.id" class="flex flex-wrap items-center justify-between gap-2 px-5 py-4 text-sm"><div><span class="font-semibold text-slate-900">{{ actionLabel(activity.action) }}</span><span v-if="activity.dealer" class="text-slate-500"> · {{ activity.dealer }}</span><div class="mt-1 text-xs text-slate-500">{{ activity.actor || 'System administrator' }}</div></div><time class="text-xs text-slate-500">{{ activity.created_at ? new Date(activity.created_at).toLocaleString('en-IE') : '-' }}</time></div></div><div v-else class="p-10 text-center text-sm text-slate-500">Administrative activity will appear here.</div></section>
    </BackofficeLayout>
</template>
