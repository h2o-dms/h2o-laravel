<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { Eye, Settings2 } from '@lucide/vue';
import { ref, watch } from 'vue';
import type { ListViewConfig } from '../types/listViews';

const props = defineProps<{
    config: ListViewConfig;
}>();

const selectedViewId = ref(props.config.selected_view_id);
const processing = ref(false);

watch(
    () => props.config.selected_view_id,
    (value) => {
        selectedViewId.value = value;
    },
);

const selectView = (): void => {
    processing.value = true;

    router.put(props.config.preference_url, {
        listing_key: props.config.listing_key,
        view_id: selectedViewId.value,
    }, {
        preserveScroll: true,
        preserveState: true,
        onError: () => {
            selectedViewId.value = props.config.selected_view_id;
        },
        onFinish: () => {
            processing.value = false;
        },
    });
};
</script>

<template>
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 bg-white px-4 py-3 sm:px-5">
        <div class="flex min-w-0 items-center gap-2">
            <Eye :size="17" class="shrink-0 text-h2o-700" />
            <label :for="`list-view-${config.listing_key}`" class="text-sm font-semibold text-slate-700">View</label>
            <select
                :id="`list-view-${config.listing_key}`"
                v-model="selectedViewId"
                class="h2o-field min-w-44 py-2 text-sm sm:min-w-56"
                :disabled="processing"
                @change="selectView"
            >
                <option v-for="view in config.views" :key="view.id" :value="view.id">
                    {{ view.title }}{{ view.is_owner ? ' (Mine)' : '' }}
                </option>
            </select>
        </div>

        <Link :href="config.manage_url" class="h2o-button-secondary py-2 text-sm">
            <Settings2 :size="17" />
            Manage views
        </Link>
    </div>
</template>
