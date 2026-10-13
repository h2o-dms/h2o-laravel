<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import type { AppPageProps } from '../types/page';

const page = usePage<AppPageProps>();
const failedUrl = ref<string | null>(null);
const iconUrl = computed(() => page.props.branding?.system_icon_url ?? null);
withDefaults(defineProps<{
    compact?: boolean;
    inverse?: boolean;
}>(), {
    compact: false,
    inverse: false,
});
</script>

<template>
    <div class="flex items-center gap-3">
        <div
            class="grid size-10 shrink-0 place-items-center rounded-lg border text-base font-bold"
            :class="inverse
                ? 'border-white/20 bg-white/10 text-white'
                : 'border-h2o-100 bg-h2o-50 text-h2o-800'"
        >
            <img v-if="iconUrl && failedUrl !== iconUrl" :src="iconUrl" alt="System icon" class="size-full rounded-lg object-contain" @error="failedUrl = iconUrl">
            <span v-else>H2O</span>
        </div>
        <div v-if="!compact" class="leading-tight">
            <div class="text-lg font-bold" :class="inverse ? 'text-white' : 'text-h2o-900'">H2O</div>
            <div class="text-[11px] font-semibold uppercase" :class="inverse ? 'text-h2o-200' : 'text-slate-500'">
                H2O Dealer Management
            </div>
        </div>
    </div>
</template>
