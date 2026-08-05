<script setup lang="ts">
import { Head, usePage } from '@inertiajs/vue3';
import { CarFront, ReceiptText, UserRoundSearch, Wrench } from '@lucide/vue';
import { computed } from 'vue';
import DealerLayout from '../../Layouts/DealerLayout.vue';
import type { AppPageProps } from '../../types/page';

const page = usePage<AppPageProps>();
const user = computed(() => page.props.auth.user);
const dealer = computed(() => page.props.dealer);

const metrics = [
    { label: 'Current stock', value: '-', icon: CarFront },
    { label: 'Awaiting invoice', value: '-', icon: ReceiptText },
    { label: 'Active job cards', value: '-', icon: Wrench },
    { label: 'Open leads', value: '-', icon: UserRoundSearch },
];
</script>

<template>
    <Head title="Dealer Dashboard" />

    <DealerLayout>
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <div class="mb-1 text-xs font-bold uppercase text-h2o-700">Overview</div>
                <h1 class="text-2xl font-bold text-slate-950">Dashboard</h1>
                <p class="mt-1 text-sm text-slate-500">A quick view of {{ dealer?.name ?? 'the current dealer' }}.</p>
            </div>
            <div class="text-sm font-semibold text-slate-600">{{ dealer?.name ?? `Dealer #${user?.dealer_id}` }}</div>
        </div>

        <section class="mt-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4" aria-label="Dealer metrics">
            <div v-for="metric in metrics" :key="metric.label" class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <div class="text-sm font-semibold text-slate-500">{{ metric.label }}</div>
                        <div class="mt-3 text-3xl font-bold text-slate-950">{{ metric.value }}</div>
                    </div>
                    <div class="grid size-10 place-items-center rounded-md bg-h2o-50 text-h2o-800">
                        <component :is="metric.icon" :size="20" />
                    </div>
                </div>
            </div>
        </section>

        <section class="mt-6 overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
            <div class="border-b border-slate-200 px-5 py-4">
                <h2 class="font-bold text-slate-900">Current session</h2>
            </div>
            <dl class="grid gap-5 p-5 text-sm sm:grid-cols-2 xl:grid-cols-4">
                <div>
                    <dt class="text-xs font-semibold uppercase text-slate-500">User</dt>
                    <dd class="mt-1.5 font-semibold text-slate-900">{{ user?.name }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold uppercase text-slate-500">Email</dt>
                    <dd class="mt-1.5 break-all font-semibold text-slate-900">{{ user?.email }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold uppercase text-slate-500">Operational role</dt>
                    <dd class="mt-1.5 font-semibold text-slate-900">{{ user?.operational_role ?? 'None' }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold uppercase text-slate-500">Access level</dt>
                    <dd class="mt-1.5 font-semibold text-slate-900">{{ user?.access_level ?? 'None' }}</dd>
                </div>
            </dl>
        </section>
    </DealerLayout>
</template>
