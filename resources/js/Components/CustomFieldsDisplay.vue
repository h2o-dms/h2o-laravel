<script setup lang="ts">
import { computed } from 'vue';

const props = defineProps<{
    values: Record<string, unknown>;
}>();

const entries = computed(() => Object.entries(props.values ?? {})
    .filter(([, value]) => value !== null && value !== undefined && value !== '')
    .map(([label, value]) => ({
        label,
        value: formatValue(value),
    })));

function formatValue(value: unknown): string {
    if (typeof value === 'boolean') {
        return value ? 'Yes' : 'No';
    }

    if (Array.isArray(value)) {
        return value.map((item) => String(item)).join(', ');
    }

    if (typeof value === 'object' && value !== null) {
        return JSON.stringify(value);
    }

    return String(value);
}
</script>

<template>
    <section v-if="entries.length" class="mt-5 overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
        <div class="border-b border-slate-200 px-5 py-4">
            <h2 class="font-bold text-slate-900">Custom fields</h2>
        </div>
        <dl class="grid gap-px bg-slate-200 sm:grid-cols-2 lg:grid-cols-3">
            <div v-for="entry in entries" :key="entry.label" class="min-w-0 bg-white px-5 py-4">
                <dt class="text-xs font-bold uppercase text-slate-500">{{ entry.label }}</dt>
                <dd class="mt-1 break-words text-sm font-semibold text-slate-800">{{ entry.value }}</dd>
            </div>
        </dl>
    </section>
</template>
