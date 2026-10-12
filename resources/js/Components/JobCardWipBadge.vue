<script setup lang="ts">
import { Check } from '@lucide/vue';
defineProps<{ wip: { state: string; label: string } }>();
const colours: Record<string, string> = { running: 'bg-green-600', completed: 'bg-orange-500', sent: 'bg-blue-600', alert: 'bg-red-600' };
</script>

<template>
    <span class="inline-flex min-h-6 min-w-6 items-center justify-center" :title="wip.label" role="img" :aria-label="wip.label">
        <Check v-if="wip.state === 'closed'" :size="18" class="text-slate-500" aria-hidden="true" />
        <span v-else-if="colours[wip.state]" class="size-3 rounded-full" :class="colours[wip.state]" aria-hidden="true" />
        <span v-else class="text-slate-400" aria-hidden="true">—</span>
    </span>
</template>
