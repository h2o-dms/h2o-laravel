<script setup lang="ts">
import { ChevronDown, Clock3, History, UserRound } from '@lucide/vue';
import { computed, ref } from 'vue';

export interface JobCardActivityChange {
    field: string;
    before: unknown;
    after: unknown;
}

export interface JobCardActivity {
    id: string;
    action: string;
    category: string;
    summary: string;
    actor: string;
    occurred_at: string | null;
    changes: JobCardActivityChange[];
    metadata: Record<string, unknown>;
    is_legacy: boolean;
}

const props = defineProps<{
    activity: { items: JobCardActivity[]; total: number };
}>();

const filter = ref('all');
const categories = computed(() => {
    const labels: Record<string, string> = {
        changes: 'Changes',
        workflow: 'Workflow',
        workshop: 'Workshop',
        scheduler: 'Scheduler',
        documents: 'Documents',
        communication: 'Communication',
        financial: 'Financial',
        general: 'General',
    };

    return [...new Set(props.activity.items.map((item) => item.category))]
        .map((value) => ({ value, label: labels[value] || value.replaceAll('_', ' ') }));
});
const filteredItems = computed(() => filter.value === 'all'
    ? props.activity.items
    : props.activity.items.filter((item) => item.category === filter.value));

const formatDateTime = (value: string | null): string => value
    ? new Intl.DateTimeFormat('en-IE', { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(value))
    : 'Date unavailable';
const valueLines = (value: unknown): string[] => {
    if (value === null || value === undefined || value === '') return ['Not set'];
    if (Array.isArray(value)) return value.length ? value.map((item) => String(item)) : ['None'];
    if (typeof value === 'boolean') return [value ? 'Yes' : 'No'];
    if (typeof value === 'object') return [JSON.stringify(value)];

    return [String(value)];
};
const dotClass = (category: string): string => ({
    changes: 'bg-sky-500',
    workflow: 'bg-amber-500',
    workshop: 'bg-violet-500',
    scheduler: 'bg-cyan-500',
    documents: 'bg-indigo-500',
    communication: 'bg-emerald-500',
    financial: 'bg-rose-500',
    general: 'bg-slate-500',
}[category] || 'bg-slate-400');
</script>

<template>
    <section class="rounded-lg border border-slate-200 bg-white shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-5 py-4">
            <div class="flex items-center gap-3">
                <div class="grid size-10 place-items-center rounded-md bg-h2o-50 text-h2o-800"><History :size="20" /></div>
                <div><h2 class="font-bold text-slate-950">Activity history</h2><p class="text-xs text-slate-500">Who changed the job card, when, and what changed.</p></div>
            </div>
            <span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-600">{{ activity.total }} events</span>
        </div>

        <div v-if="categories.length > 1" class="flex gap-2 overflow-x-auto border-b border-slate-100 px-5 py-3">
            <button type="button" class="shrink-0 rounded-full border px-3 py-1.5 text-xs font-semibold" :class="filter === 'all' ? 'border-h2o-700 bg-h2o-700 text-white' : 'border-slate-200 text-slate-600 hover:bg-slate-50'" @click="filter = 'all'">All</button>
            <button v-for="category in categories" :key="category.value" type="button" class="shrink-0 rounded-full border px-3 py-1.5 text-xs font-semibold capitalize" :class="filter === category.value ? 'border-h2o-700 bg-h2o-700 text-white' : 'border-slate-200 text-slate-600 hover:bg-slate-50'" @click="filter = category.value">{{ category.label }}</button>
        </div>

        <div v-if="filteredItems.length" class="divide-y divide-slate-100">
            <article v-for="item in filteredItems" :key="item.id" class="relative px-5 py-4 pl-10 sm:pl-12">
                <span class="absolute left-5 top-6 size-2.5 rounded-full ring-4 ring-white sm:left-6" :class="dotClass(item.category)"></span>
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div>
                        <div class="flex flex-wrap items-center gap-2"><h3 class="text-sm font-bold text-slate-900">{{ item.summary }}</h3><span v-if="item.is_legacy" class="rounded bg-slate-100 px-1.5 py-0.5 text-[10px] font-bold uppercase text-slate-500">Legacy</span></div>
                        <div class="mt-1 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-slate-500"><span class="inline-flex items-center gap-1"><UserRound :size="13" /> {{ item.actor }}</span><span class="inline-flex items-center gap-1"><Clock3 :size="13" /> {{ formatDateTime(item.occurred_at) }}</span></div>
                    </div>
                </div>

                <details v-if="item.changes.length" class="group mt-3 rounded-md border border-slate-200 bg-slate-50/70">
                    <summary class="flex cursor-pointer list-none items-center justify-between gap-2 px-3 py-2 text-xs font-bold text-slate-700"><span>{{ item.changes.length }} {{ item.changes.length === 1 ? 'change' : 'changes' }}</span><ChevronDown :size="15" class="transition group-open:rotate-180" /></summary>
                    <div class="divide-y divide-slate-200 border-t border-slate-200">
                        <div v-for="(change, index) in item.changes" :key="`${item.id}-${index}`" class="grid gap-2 px-3 py-3 text-xs sm:grid-cols-[10rem_minmax(0,1fr)_minmax(0,1fr)]">
                            <div class="font-bold text-slate-700">{{ change.field }}</div>
                            <div><div class="mb-1 text-[10px] font-bold uppercase text-slate-400">Before</div><div v-for="(line, lineIndex) in valueLines(change.before)" :key="lineIndex" class="break-words text-slate-600">{{ line }}</div></div>
                            <div><div class="mb-1 text-[10px] font-bold uppercase text-slate-400">After</div><div v-for="(line, lineIndex) in valueLines(change.after)" :key="lineIndex" class="break-words font-semibold text-slate-900">{{ line }}</div></div>
                        </div>
                    </div>
                </details>
            </article>
        </div>
        <div v-else class="p-8 text-center text-sm text-slate-500">No activity in this category.</div>
        <p v-if="activity.total > activity.items.length" class="border-t border-slate-100 px-5 py-3 text-xs text-slate-500">Showing the latest {{ activity.items.length }} events.</p>
    </section>
</template>
