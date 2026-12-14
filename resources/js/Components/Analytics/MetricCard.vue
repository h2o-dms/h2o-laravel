<script setup lang="ts">
import type { Component } from 'vue';

defineProps<{
    label: string;
    value: string | number;
    detail?: string;
    calculation?: string;
    icon?: Component;
    tone?: 'default' | 'positive' | 'warning' | 'negative';
}>();
</script>

<template>
    <article class="rounded-lg border border-slate-200 bg-white p-4 shadow-sm">
        <div class="flex items-start justify-between gap-3">
            <div class="min-w-0">
                <p class="text-xs font-bold uppercase text-slate-500" :title="calculation">{{ label }}</p>
                <p class="mt-2 text-2xl font-bold tabular-nums" :class="{
                    'text-slate-950': !tone || tone === 'default',
                    'text-emerald-700': tone === 'positive',
                    'text-amber-700': tone === 'warning',
                    'text-red-700': tone === 'negative',
                }">{{ value }}</p>
                <p v-if="detail" class="mt-1 text-xs text-slate-500">{{ detail }}</p>
            </div>
            <div v-if="icon" class="grid size-9 shrink-0 place-items-center rounded-md bg-h2o-50 text-h2o-800">
                <component :is="icon" :size="18" />
            </div>
        </div>
    </article>
</template>
