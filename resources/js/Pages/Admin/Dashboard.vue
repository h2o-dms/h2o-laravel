<script setup>
import { Head, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import BackofficeLayout from '../../Layouts/BackofficeLayout.vue';

const page = usePage();
const user = computed(() => page.props.auth.user);
</script>

<template>
    <Head title="Backoffice Dashboard" />

    <BackofficeLayout>
        <div>
            <p class="text-sm font-semibold text-rose-700">Global administration</p>
            <h1 class="mt-1 text-2xl font-semibold text-zinc-950">Backoffice Dashboard</h1>
        </div>

        <section class="mt-6 grid gap-4 sm:grid-cols-3" aria-label="Backoffice metrics">
            <div class="rounded-lg border border-zinc-200 bg-white p-4">
                <div class="text-sm text-zinc-500">Active dealers</div>
                <div class="mt-2 text-2xl font-semibold text-zinc-950">-</div>
            </div>
            <div class="rounded-lg border border-zinc-200 bg-white p-4">
                <div class="text-sm text-zinc-500">Operational users</div>
                <div class="mt-2 text-2xl font-semibold text-zinc-950">-</div>
            </div>
            <div class="rounded-lg border border-zinc-200 bg-white p-4">
                <div class="text-sm text-zinc-500">Integration alerts</div>
                <div class="mt-2 text-2xl font-semibold text-zinc-950">-</div>
            </div>
        </section>

        <section class="mt-6 rounded-lg border border-zinc-200 bg-white p-5">
            <h2 class="text-base font-semibold text-zinc-950">Current administrator</h2>
            <dl class="mt-4 grid gap-4 text-sm sm:grid-cols-3">
                <div>
                    <dt class="text-zinc-500">Name</dt>
                    <dd class="mt-1 font-semibold text-zinc-900">{{ user?.name }}</dd>
                </div>
                <div>
                    <dt class="text-zinc-500">Email</dt>
                    <dd class="mt-1 font-semibold text-zinc-900">{{ user?.email }}</dd>
                </div>
                <div>
                    <dt class="text-zinc-500">Dealer context</dt>
                    <dd class="mt-1 font-semibold text-zinc-900">{{ user?.dealer_id ?? 'None' }}</dd>
                </div>
            </dl>
        </section>
    </BackofficeLayout>
</template>
