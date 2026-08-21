<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ListOrdered, Plus } from '@lucide/vue';
import DealerLayout from '../../../Layouts/DealerLayout.vue';
interface Row { id: number; name: string; order: number; status: 'active' | 'inactive'; vehicles_count: number; current_vehicles_count: number; url: string }
defineProps<{ stock_lists: Row[]; create_url: string }>();
</script>
<template>
    <Head title="Stock Lists" />
    <DealerLayout>
        <div class="flex flex-wrap items-end justify-between gap-4"><div><div class="mb-1 text-xs font-bold uppercase text-h2o-700">Manage</div><h1 class="text-2xl font-bold text-slate-950">Stock Lists</h1><p class="mt-1 text-sm text-slate-500">Organise vehicles into dealer-specific stock groupings.</p></div><Link :href="create_url" class="h2o-button-primary"><Plus :size="18" /> New stock list</Link></div>
        <section class="mt-6 overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
            <div class="hidden grid-cols-[5rem_minmax(14rem,1fr)_9rem_9rem_8rem] border-b border-slate-200 bg-slate-50 px-5 py-3 text-xs font-bold uppercase text-slate-500 md:grid"><div>Order</div><div>Name</div><div>Current stock</div><div>All vehicles</div><div>Status</div></div>
            <Link v-for="stockList in stock_lists" :key="stockList.id" :href="stockList.url" class="grid gap-2 border-b border-slate-100 px-5 py-4 last:border-0 hover:bg-h2o-50/40 md:grid-cols-[5rem_minmax(14rem,1fr)_9rem_9rem_8rem] md:items-center">
                <div class="text-sm font-bold text-slate-500">{{ stockList.order }}</div><div class="font-bold text-h2o-900">{{ stockList.name }}</div><div class="text-sm text-slate-700">{{ stockList.current_vehicles_count }}</div><div class="text-sm text-slate-700">{{ stockList.vehicles_count }}</div><div><span class="rounded-full border px-2.5 py-1 text-xs font-semibold" :class="stockList.status === 'active' ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : 'border-slate-200 bg-slate-100 text-slate-600'">{{ stockList.status }}</span></div>
            </Link>
            <div v-if="stock_lists.length === 0" class="p-10 text-center"><ListOrdered class="mx-auto text-slate-300" :size="36" /><div class="mt-3 font-semibold text-slate-700">No stock lists configured</div></div>
        </section>
    </DealerLayout>
</template>
