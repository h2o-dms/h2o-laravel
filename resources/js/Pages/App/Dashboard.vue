<script setup>
import { Head, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import DealerLayout from '../../Layouts/DealerLayout.vue';

const page = usePage();
const user = computed(() => page.props.auth.user);
</script>

<template>
    <Head title="Dealer Dashboard" />

    <DealerLayout>
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <p class="text-sm font-semibold text-teal-700">Dealer application</p>
                <h1 class="mt-1 text-2xl font-semibold text-zinc-950">Dashboard</h1>
            </div>
            <div class="text-sm text-zinc-500">Dealer #{{ user?.dealer_id }}</div>
        </div>

        <section class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4" aria-label="Dealer metrics">
            <div class="rounded-lg border border-zinc-200 bg-white p-4">
                <div class="text-sm text-zinc-500">Current stock</div>
                <div class="mt-2 text-2xl font-semibold text-zinc-950">-</div>
            </div>
            <div class="rounded-lg border border-zinc-200 bg-white p-4">
                <div class="text-sm text-zinc-500">Awaiting invoice</div>
                <div class="mt-2 text-2xl font-semibold text-zinc-950">-</div>
            </div>
            <div class="rounded-lg border border-zinc-200 bg-white p-4">
                <div class="text-sm text-zinc-500">Active job cards</div>
                <div class="mt-2 text-2xl font-semibold text-zinc-950">-</div>
            </div>
            <div class="rounded-lg border border-zinc-200 bg-white p-4">
                <div class="text-sm text-zinc-500">Open leads</div>
                <div class="mt-2 text-2xl font-semibold text-zinc-950">-</div>
            </div>
        </section>

        <section class="mt-6 rounded-lg border border-zinc-200 bg-white p-5">
            <h2 class="text-base font-semibold text-zinc-950">Current session</h2>
            <dl class="mt-4 grid gap-4 text-sm sm:grid-cols-2 lg:grid-cols-4">
                <div>
                    <dt class="text-zinc-500">User</dt>
                    <dd class="mt-1 font-semibold text-zinc-900">{{ user?.name }}</dd>
                </div>
                <div>
                    <dt class="text-zinc-500">Email</dt>
                    <dd class="mt-1 font-semibold text-zinc-900">{{ user?.email }}</dd>
                </div>
                <div>
                    <dt class="text-zinc-500">Operational role</dt>
                    <dd class="mt-1 font-semibold text-zinc-900">{{ user?.operational_role ?? 'None' }}</dd>
                </div>
                <div>
                    <dt class="text-zinc-500">Access level</dt>
                    <dd class="mt-1 font-semibold text-zinc-900">{{ user?.access_level ?? 'None' }}</dd>
                </div>
            </dl>
        </section>
    </DealerLayout>
</template>
