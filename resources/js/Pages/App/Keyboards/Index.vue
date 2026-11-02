<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import { ChevronRight, KeyRound, Plus } from '@lucide/vue';
import DealerLayout from '../../../Layouts/DealerLayout.vue';

interface KeyboardRow {
    id: number;
    name: string;
    positions: number;
    occupied_positions: number[];
    occupied_count: number;
    available_count: number;
    status: 'active' | 'inactive';
    url: string;
}

const props = defineProps<{ keyboards: KeyboardRow[]; can_create: boolean; create_url: string }>();
const category = ref('');
const tabs = computed(() => [{ value: '', label: 'All', count: props.keyboards.length }, { value: 'in_use', label: 'In use', count: props.keyboards.filter(board => board.occupied_count > 0).length }, { value: 'empty', label: 'Empty', count: props.keyboards.filter(board => board.occupied_count === 0).length }]);
const filtered = computed(() => props.keyboards.filter(board => !category.value || (category.value === 'in_use' ? board.occupied_count > 0 : board.occupied_count === 0)));
</script>

<template>
    <Head title="Keyboards" />
    <DealerLayout>
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <div class="mb-1 text-xs font-bold uppercase text-h2o-700">Manage</div>
                <h1 class="text-2xl font-bold text-slate-950">Keyboards</h1>
                <p class="mt-1 text-sm text-slate-500">Track the physical location of keys for current-stock vehicles.</p>
            </div>
            <Link v-if="can_create" :href="create_url" class="h2o-button-primary"><Plus :size="18" /> New key board</Link>
        </div>

        <div class="mt-5 flex flex-wrap gap-2"><button v-for="tab in tabs" :key="tab.value" type="button" class="h2o-button-secondary" :aria-pressed="category === tab.value" :class="category === tab.value ? 'border-h2o-700 bg-h2o-50 text-h2o-900' : ''" @click="category = tab.value">{{ tab.label }} ({{ tab.count }})</button></div>
        <div class="mt-6 grid gap-4 xl:grid-cols-2">
            <Link v-for="keyboard in filtered" :key="keyboard.id" :href="keyboard.url" class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm transition hover:border-h2o-300 hover:shadow-md">
                <div class="flex items-start gap-4">
                    <div class="grid size-11 shrink-0 place-items-center rounded-md bg-h2o-50 text-h2o-900"><KeyRound :size="21" /></div>
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <h2 class="font-bold text-slate-950">{{ keyboard.name }}</h2>
                            <span class="rounded-full border px-2 py-0.5 text-xs font-semibold" :class="keyboard.status === 'active' ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : 'border-slate-200 bg-slate-100 text-slate-600'">{{ keyboard.status }}</span>
                        </div>
                        <div class="mt-1 text-sm text-slate-500">{{ keyboard.occupied_count }} occupied, {{ keyboard.available_count }} available</div>
                    </div>
                    <ChevronRight :size="18" class="mt-2 text-slate-400" />
                </div>
                <div class="mt-4 flex flex-wrap gap-1.5">
                    <span v-for="position in keyboard.positions" :key="position" class="grid size-8 place-items-center rounded border text-xs font-bold" :class="keyboard.occupied_positions.includes(position) ? 'border-amber-300 bg-amber-100 text-amber-900' : 'border-slate-200 bg-slate-50 text-slate-500'">{{ position }}</span>
                </div>
            </Link>
            <div v-if="keyboards.length === 0" class="rounded-lg border border-dashed border-slate-300 bg-white p-10 text-center xl:col-span-2">
                <KeyRound class="mx-auto text-slate-300" :size="36" />
                <div class="mt-3 font-semibold text-slate-700">No key boards configured</div>
            </div>
        </div>
    </DealerLayout>
</template>
