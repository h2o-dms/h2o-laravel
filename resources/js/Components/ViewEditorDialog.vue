<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { ArrowDown, ArrowUp, Plus, X } from '@lucide/vue';
import { computed, watch } from 'vue';
import type { ManagedListing, ManagedListView } from '../types/listViews';

interface DealerUser {
    id: number;
    name: string;
}

const props = defineProps<{
    open: boolean;
    listing: ManagedListing;
    view: ManagedListView | null;
    users: DealerUser[];
    storeUrl: string;
}>();

const emit = defineEmits<{
    close: [];
}>();

const form = useForm({
    title: '',
    listing_key: props.listing.key,
    columns: [] as string[],
    visibility: 'private' as 'private' | 'dealer' | 'selected',
    shared_user_ids: [] as number[],
});

watch(
    () => [props.open, props.listing.key, props.view?.id] as const,
    () => {
        if (!props.open) {
            return;
        }

        form.clearErrors();
        form.title = props.view?.title ?? '';
        form.listing_key = props.listing.key;
        form.columns = [...(
            props.view?.columns
            ?? props.listing.views.find((view) => view.is_default)?.columns
            ?? props.listing.columns.slice(0, 6).map((column) => column.key)
        )];
        form.visibility = props.view?.visibility ?? 'private';
        form.shared_user_ids = [...(props.view?.shared_user_ids ?? [])];
    },
    { immediate: true },
);

const selectedColumns = computed(() => form.columns
    .map((key) => props.listing.columns.find((column) => column.key === key))
    .filter((column) => column !== undefined));

const availableGroups = computed(() => Object.entries(
    props.listing.columns
        .filter((column) => !form.columns.includes(column.key))
        .reduce<Record<string, typeof props.listing.columns>>((groups, column) => {
            groups[column.group] = [...(groups[column.group] ?? []), column];
            return groups;
        }, {}),
));

const addColumn = (key: string): void => {
    form.columns.push(key);
};

const removeColumn = (index: number): void => {
    form.columns.splice(index, 1);
};

const moveColumn = (index: number, direction: -1 | 1): void => {
    const target = index + direction;

    if (target < 0 || target >= form.columns.length) {
        return;
    }

    [form.columns[index], form.columns[target]] = [form.columns[target], form.columns[index]];
};

const close = (): void => {
    if (!form.processing) {
        emit('close');
    }
};

const submit = (): void => {
    const options = {
        preserveScroll: true,
        onSuccess: () => emit('close'),
    };

    if (props.view) {
        form.put(props.view.update_url, options);
        return;
    }

    form.post(props.storeUrl, options);
};
</script>

<template>
    <Teleport to="body">
        <div v-if="open" class="fixed inset-0 z-[100] flex items-center justify-center bg-slate-950/45 p-4" @click.self="close">
            <form class="flex max-h-[92vh] w-full max-w-5xl flex-col overflow-hidden rounded-lg bg-white shadow-xl" @submit.prevent="submit">
                <header class="flex items-start justify-between gap-4 border-b border-slate-200 px-5 py-4 sm:px-6">
                    <div>
                        <div class="text-xs font-bold uppercase text-h2o-700">{{ listing.label }}</div>
                        <h2 class="mt-1 text-xl font-bold text-slate-950">{{ view ? 'Edit view' : 'New view' }}</h2>
                    </div>
                    <button type="button" class="grid size-9 place-items-center rounded-md text-slate-400 hover:bg-slate-100 hover:text-slate-700" aria-label="Close" @click="close">
                        <X :size="20" />
                    </button>
                </header>

                <div class="overflow-y-auto p-5 sm:p-6">
                    <div class="grid gap-5 lg:grid-cols-[minmax(0,1fr)_minmax(18rem,0.8fr)]">
                        <div>
                            <label for="view-title" class="mb-1.5 block text-sm font-semibold text-slate-700">Name</label>
                            <input id="view-title" v-model="form.title" class="h2o-field w-full" maxlength="80" required>
                            <p v-if="form.errors.title" class="mt-1.5 text-sm text-red-700">{{ form.errors.title }}</p>

                            <div class="mt-5">
                                <div class="mb-2 flex items-center justify-between gap-3">
                                    <h3 class="text-sm font-bold text-slate-800">Selected columns</h3>
                                    <span class="text-xs text-slate-500">Displayed from top to bottom</span>
                                </div>
                                <div class="divide-y divide-slate-100 overflow-hidden rounded-md border border-slate-200">
                                    <div v-for="(column, index) in selectedColumns" :key="column.key" class="flex items-center gap-3 bg-white px-3 py-2.5">
                                        <span class="min-w-0 flex-1 truncate text-sm font-semibold text-slate-700">{{ column.label }}</span>
                                        <span class="hidden text-xs text-slate-400 sm:inline">{{ column.group }}</span>
                                        <button type="button" class="grid size-8 place-items-center rounded text-slate-400 hover:bg-slate-100 hover:text-slate-700" :disabled="index === 0" title="Move up" @click="moveColumn(index, -1)">
                                            <ArrowUp :size="16" />
                                        </button>
                                        <button type="button" class="grid size-8 place-items-center rounded text-slate-400 hover:bg-slate-100 hover:text-slate-700" :disabled="index === selectedColumns.length - 1" title="Move down" @click="moveColumn(index, 1)">
                                            <ArrowDown :size="16" />
                                        </button>
                                        <button type="button" class="grid size-8 place-items-center rounded text-slate-400 hover:bg-red-50 hover:text-red-700" title="Remove column" @click="removeColumn(index)">
                                            <X :size="16" />
                                        </button>
                                    </div>
                                    <div v-if="selectedColumns.length === 0" class="px-4 py-8 text-center text-sm text-slate-500">Select at least one column.</div>
                                </div>
                                <p v-if="form.errors.columns" class="mt-1.5 text-sm text-red-700">{{ form.errors.columns }}</p>
                            </div>
                        </div>

                        <div class="space-y-5">
                            <section>
                                <h3 class="mb-2 text-sm font-bold text-slate-800">Available columns</h3>
                                <div class="max-h-72 space-y-4 overflow-y-auto rounded-md border border-slate-200 bg-slate-50 p-3">
                                    <div v-for="([group, columns]) in availableGroups" :key="group">
                                        <div class="mb-1.5 text-xs font-bold uppercase text-slate-500">{{ group }}</div>
                                        <div class="flex flex-wrap gap-1.5">
                                            <button v-for="column in columns" :key="column.key" type="button" class="inline-flex items-center gap-1 rounded-md border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-semibold text-slate-700 hover:border-h2o-300 hover:text-h2o-800" @click="addColumn(column.key)">
                                                <Plus :size="14" /> {{ column.label }}
                                            </button>
                                        </div>
                                    </div>
                                    <div v-if="availableGroups.length === 0" class="py-4 text-center text-sm text-slate-500">All columns are selected.</div>
                                </div>
                            </section>

                            <section>
                                <label for="view-visibility" class="mb-1.5 block text-sm font-bold text-slate-800">Visibility</label>
                                <select id="view-visibility" v-model="form.visibility" class="h2o-field w-full">
                                    <option value="private">Only me</option>
                                    <option value="dealer">Everyone at this dealer</option>
                                    <option value="selected">Selected users</option>
                                </select>
                            </section>

                            <section v-if="form.visibility === 'selected'">
                                <div class="mb-2 text-sm font-bold text-slate-800">Share with</div>
                                <div class="max-h-44 space-y-1 overflow-y-auto rounded-md border border-slate-200 p-2">
                                    <label v-for="user in users" :key="user.id" class="flex items-center gap-2 rounded px-2 py-1.5 text-sm text-slate-700 hover:bg-slate-50">
                                        <input v-model="form.shared_user_ids" type="checkbox" :value="user.id" class="size-4 rounded border-slate-300 text-h2o-700 focus:ring-h2o-500">
                                        <span>{{ user.name }}</span>
                                    </label>
                                </div>
                                <p v-if="form.errors.shared_user_ids" class="mt-1.5 text-sm text-red-700">{{ form.errors.shared_user_ids }}</p>
                            </section>
                        </div>
                    </div>
                </div>

                <footer class="flex justify-end gap-2 border-t border-slate-200 bg-slate-50 px-5 py-4 sm:px-6">
                    <button type="button" class="h2o-button-secondary" :disabled="form.processing" @click="close">Cancel</button>
                    <button type="submit" class="h2o-button-primary" :disabled="form.processing || form.columns.length === 0">
                        {{ form.processing ? 'Saving...' : 'Save view' }}
                    </button>
                </footer>
            </form>
        </div>
    </Teleport>
</template>
