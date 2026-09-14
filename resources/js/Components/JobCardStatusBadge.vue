<script setup lang="ts">
import { computed } from 'vue';

const props = withDefaults(defineProps<{
    status: string | null | undefined;
    compact?: boolean;
}>(), {
    compact: false,
});

const normalizedStatus = computed(() => (props.status || 'unknown')
    .trim()
    .toLowerCase()
    .replaceAll('_', ' '));

const appearance = computed(() => ({
    active: {
        label: 'Active',
        badge: 'border-emerald-200 bg-emerald-50 text-emerald-800',
        dot: 'bg-emerald-500',
    },
    'awaiting approval': {
        label: 'Awaiting approval',
        badge: 'border-amber-200 bg-amber-50 text-amber-800',
        dot: 'bg-amber-500',
    },
    closed: {
        label: 'Closed',
        badge: 'border-slate-300 bg-slate-100 text-slate-700',
        dot: 'bg-slate-500',
    },
    archived: {
        label: 'Archived',
        badge: 'border-slate-300 bg-slate-100 text-slate-600',
        dot: 'bg-slate-400',
    },
}[normalizedStatus.value] || {
    label: normalizedStatus.value.replace(/\b\w/g, (letter) => letter.toUpperCase()),
    badge: 'border-slate-300 bg-slate-100 text-slate-700',
    dot: 'bg-slate-400',
}));
</script>

<template>
    <span
        class="inline-flex shrink-0 items-center rounded-full border font-semibold"
        :class="[appearance.badge, compact ? 'gap-1 px-1.5 py-0.5 text-[10px]' : 'gap-1.5 px-2.5 py-1 text-xs']"
        :title="`Job card status: ${appearance.label}`"
    >
        <span class="size-2 shrink-0 rounded-full" :class="appearance.dot" aria-hidden="true"></span>
        {{ appearance.label }}
    </span>
</template>
