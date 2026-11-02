<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { Eye, LockKeyhole, Pencil, Plus, Trash2, UserRound, UsersRound } from '@lucide/vue';
import { computed, ref } from 'vue';
import ConfirmDialog from '../../../Components/ConfirmDialog.vue';
import ViewEditorDialog from '../../../Components/ViewEditorDialog.vue';
import DealerLayout from '../../../Layouts/DealerLayout.vue';
import type { ManagedListing, ManagedListView } from '../../../types/listViews';

interface DealerUser {
    id: number;
    name: string;
}

const props = defineProps<{
    listings: ManagedListing[];
    users: DealerUser[];
    selected_listing: string;
    store_url: string;
}>();

const initialListing = props.listings.some((listing) => listing.key === props.selected_listing)
    ? props.selected_listing
    : props.listings[0]?.key ?? '';
const activeListingKey = ref(initialListing);
const editorOpen = ref(false);
const editingView = ref<ManagedListView | null>(null);
const deletingView = ref<ManagedListView | null>(null);
const deleting = ref(false);

const activeListing = computed(() => props.listings.find((listing) => listing.key === activeListingKey.value) ?? props.listings[0]);

const createView = (): void => {
    editingView.value = null;
    editorOpen.value = true;
};

const editView = (view: ManagedListView): void => {
    editingView.value = view;
    editorOpen.value = true;
};

const deleteView = (): void => {
    if (!deletingView.value) {
        return;
    }

    deleting.value = true;
    router.delete(deletingView.value.delete_url, {
        preserveScroll: true,
        onSuccess: () => {
            deletingView.value = null;
        },
        onFinish: () => {
            deleting.value = false;
        },
    });
};

const visibilityLabel = (view: ManagedListView): string => {
    if (view.is_system) {
        return 'System default';
    }

    return {
        private: 'Only me',
        dealer: 'Everyone at this dealer',
        selected: `${view.shared_user_ids.length} selected user${view.shared_user_ids.length === 1 ? '' : 's'}`,
    }[view.visibility];
};
</script>

<template>
    <Head title="Views" />

    <DealerLayout>
        <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <div class="mb-1 text-xs font-bold uppercase text-h2o-700">Manage</div>
                <h1 class="text-2xl font-bold text-slate-950">Views</h1>
                <p class="mt-1 text-sm text-slate-500">Choose and order the fields displayed in each listing.</p>
            </div>
            <button type="button" class="h2o-button-primary self-start sm:self-auto" :disabled="!activeListing" @click="createView">
                <Plus :size="18" />
                New view
            </button>
        </div>

        <div class="mt-6 overflow-x-auto border-b border-slate-200">
            <div class="flex min-w-max gap-1">
                <button
                    v-for="listing in listings"
                    :key="listing.key"
                    type="button"
                    class="border-b-2 px-4 py-3 text-sm font-semibold transition"
                    :class="listing.key === activeListingKey ? 'border-h2o-700 text-h2o-800' : 'border-transparent text-slate-500 hover:text-slate-800'"
                    @click="activeListingKey = listing.key"
                >
                    {{ listing.label }} ({{ listing.views.length }})
                </button>
            </div>
        </div>

        <section v-if="activeListing" class="mt-5 grid gap-3 lg:grid-cols-2 2xl:grid-cols-3">
            <article v-for="view in activeListing.views" :key="view.id" class="rounded-lg border border-slate-200 bg-white p-4 shadow-sm">
                <div class="flex items-start justify-between gap-3">
                    <div class="flex min-w-0 items-start gap-3">
                        <div class="grid size-10 shrink-0 place-items-center rounded-md" :class="view.is_system ? 'bg-h2o-50 text-h2o-800' : 'bg-slate-100 text-slate-600'">
                            <LockKeyhole v-if="view.is_system" :size="18" />
                            <Eye v-else :size="18" />
                        </div>
                        <div class="min-w-0">
                            <h2 class="truncate font-bold text-slate-900">{{ view.title }}</h2>
                            <div class="mt-1 flex items-center gap-1.5 text-xs text-slate-500">
                                <UsersRound v-if="view.visibility !== 'private' || view.is_system" :size="14" />
                                <UserRound v-else :size="14" />
                                <span>{{ visibilityLabel(view) }}</span>
                            </div>
                        </div>
                    </div>
                    <div v-if="view.can_edit || view.can_delete" class="flex shrink-0 gap-1">
                        <button v-if="view.can_edit" type="button" class="grid size-8 place-items-center rounded-md text-slate-400 hover:bg-slate-100 hover:text-h2o-800" title="Edit view" @click="editView(view)">
                            <Pencil :size="16" />
                        </button>
                        <button v-if="view.can_delete" type="button" class="grid size-8 place-items-center rounded-md text-slate-400 hover:bg-red-50 hover:text-red-700" title="Delete view" @click="deletingView = view">
                            <Trash2 :size="16" />
                        </button>
                    </div>
                </div>

                <div class="mt-4 flex flex-wrap gap-1.5">
                    <span v-for="column in view.columns" :key="column" class="rounded bg-slate-100 px-2 py-1 text-xs font-semibold text-slate-600">
                        {{ activeListing.columns.find((item) => item.key === column)?.label ?? column }}
                    </span>
                </div>
                <div v-if="view.owner_name && !view.is_owner" class="mt-3 text-xs text-slate-400">Created by {{ view.owner_name }}</div>
            </article>
        </section>

        <ViewEditorDialog
            v-if="activeListing"
            :open="editorOpen"
            :listing="activeListing"
            :view="editingView"
            :users="users"
            :store-url="store_url"
            @close="editorOpen = false"
        />

        <ConfirmDialog
            :open="deletingView !== null"
            title="Delete view"
            :description="`Delete '${deletingView?.title ?? ''}'? This will not delete any records from the listing.`"
            confirm-label="Delete view"
            :processing="deleting"
            danger
            @close="deletingView = null"
            @confirm="deleteView"
        />
    </DealerLayout>
</template>
