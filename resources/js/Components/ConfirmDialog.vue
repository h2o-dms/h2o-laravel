<script setup lang="ts">
import { TriangleAlert, X } from '@lucide/vue';

withDefaults(defineProps<{
    open: boolean;
    title: string;
    description: string;
    confirmLabel: string;
    processing?: boolean;
    danger?: boolean;
}>(), {
    processing: false,
    danger: false,
});

defineEmits<{
    close: [];
    confirm: [];
}>();
</script>

<template>
    <Teleport to="body">
        <div
            v-if="open"
            class="fixed inset-0 z-[100] grid place-items-center bg-slate-950/45 p-4"
            role="presentation"
            @click.self="$emit('close')"
        >
            <section
                role="dialog"
                aria-modal="true"
                :aria-label="title"
                class="w-full max-w-md rounded-lg border border-slate-200 bg-white shadow-xl"
            >
                <div class="flex items-start justify-between gap-4 p-5">
                    <div class="flex items-start gap-3">
                        <div
                            class="grid size-10 shrink-0 place-items-center rounded-md"
                            :class="danger ? 'bg-red-50 text-red-700' : 'bg-h2o-50 text-h2o-800'"
                        >
                            <TriangleAlert :size="20" />
                        </div>
                        <div>
                            <h2 class="font-bold text-slate-950">{{ title }}</h2>
                            <p class="mt-1 text-sm leading-6 text-slate-500">{{ description }}</p>
                        </div>
                    </div>
                    <button
                        type="button"
                        class="grid size-8 shrink-0 place-items-center rounded-md text-slate-400 hover:bg-slate-100 hover:text-slate-700"
                        aria-label="Close dialog"
                        :disabled="processing"
                        @click="$emit('close')"
                    >
                        <X :size="18" />
                    </button>
                </div>
                <div v-if="$slots.default" class="border-t border-slate-200 px-5 py-4">
                    <slot />
                </div>
                <div class="flex justify-end gap-2 border-t border-slate-200 bg-slate-50 px-5 py-4">
                    <button type="button" class="h2o-button-secondary" :disabled="processing" @click="$emit('close')">
                        Cancel
                    </button>
                    <button
                        type="button"
                        class="inline-flex h-10 items-center justify-center rounded-md px-4 text-sm font-semibold text-white shadow-sm disabled:cursor-wait disabled:opacity-60"
                        :class="danger ? 'bg-red-700 hover:bg-red-800' : 'bg-h2o-800 hover:bg-h2o-900'"
                        :disabled="processing"
                        @click="$emit('confirm')"
                    >
                        {{ processing ? 'Working...' : confirmLabel }}
                    </button>
                </div>
            </section>
        </div>
    </Teleport>
</template>
