<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { CalendarRange, RotateCcw } from '@lucide/vue';
import { reactive } from 'vue';

const props = defineProps<{
    action: string;
    from: string;
    to: string;
    extra?: Record<string, string | number | null | undefined>;
}>();
const dates = reactive({ from: props.from, to: props.to });
const apply = (): void => router.get(props.action, { ...props.extra, ...dates }, { preserveState: true, preserveScroll: true });
const reset = (): void => router.get(props.action);
</script>

<template>
    <form class="flex flex-wrap items-end gap-3" @submit.prevent="apply">
        <label class="grid gap-1 text-xs font-bold uppercase text-slate-500">From<input v-model="dates.from" class="h2o-field w-40" type="date" required /></label>
        <label class="grid gap-1 text-xs font-bold uppercase text-slate-500">To<input v-model="dates.to" class="h2o-field w-40" type="date" required /></label>
        <button type="submit" class="h2o-button-primary"><CalendarRange :size="17" /> Apply</button>
        <button type="button" class="h2o-button-secondary px-3" title="Reset to year to date" @click="reset"><RotateCcw :size="17" /></button>
    </form>
</template>
