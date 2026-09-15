<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { CarFront, ClipboardList, FileText, LoaderCircle, PackageSearch, ReceiptText, Search, ShoppingCart, UserCog, UserSearch, UsersRound, X } from '@lucide/vue';
import type { Component } from 'vue';
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';

interface SearchItem {
    id: string;
    type: string;
    title: string;
    subtitle: string;
    meta: string | null;
    url: string;
}

interface SearchGroup {
    type: string;
    label: string;
    items: SearchItem[];
}

interface SearchResponse {
    query: string;
    groups: SearchGroup[];
    total: number;
}

const open = ref(false);
const query = ref('');
const groups = ref<SearchGroup[]>([]);
const loading = ref(false);
const failed = ref(false);
const selectedIndex = ref(0);
const input = ref<HTMLInputElement | null>(null);
let debounceTimer: number | undefined;
let requestController: AbortController | null = null;

const results = computed(() => groups.value.flatMap((group) => group.items));
const hasQuery = computed(() => query.value.trim().length >= 2);

const iconFor = (type: string): Component => ({
    contact: UsersRound,
    financial_document: FileText,
    job_card: ClipboardList,
    lead: UserSearch,
    part: PackageSearch,
    part_purchase: ShoppingCart,
    part_sale: ReceiptText,
    quote: FileText,
    user: UserCog,
    vehicle: CarFront,
    vehicle_sale: CarFront,
}[type] ?? Search);

const openSearch = (): void => {
    open.value = true;
    document.body.style.overflow = 'hidden';
    nextTick(() => input.value?.focus());
};

const closeSearch = (): void => {
    open.value = false;
    document.body.style.overflow = '';
};

const resetResults = (): void => {
    requestController?.abort();
    groups.value = [];
    loading.value = false;
    failed.value = false;
    selectedIndex.value = 0;
};

const runSearch = async (term: string): Promise<void> => {
    requestController?.abort();
    const controller = new AbortController();
    requestController = controller;
    loading.value = true;
    failed.value = false;

    try {
        const response = await fetch(`/app/search?q=${encodeURIComponent(term)}`, {
            headers: { Accept: 'application/json' },
            signal: controller.signal,
        });

        if (!response.ok) {
            throw new Error(`Search failed with status ${response.status}`);
        }

        const payload = await response.json() as SearchResponse;
        groups.value = payload.groups;
        selectedIndex.value = 0;
    } catch (error) {
        if (error instanceof DOMException && error.name === 'AbortError') {
            return;
        }

        failed.value = true;
        groups.value = [];
    } finally {
        if (requestController === controller) {
            loading.value = false;
        }
    }
};

const visit = (item: SearchItem): void => {
    closeSearch();
    router.visit(item.url);
};

const handlePaletteKeydown = (event: KeyboardEvent): void => {
    if (event.key === 'Escape') {
        closeSearch();
        return;
    }

    if (results.value.length === 0) {
        return;
    }

    if (event.key === 'ArrowDown') {
        event.preventDefault();
        selectedIndex.value = (selectedIndex.value + 1) % results.value.length;
    } else if (event.key === 'ArrowUp') {
        event.preventDefault();
        selectedIndex.value = (selectedIndex.value - 1 + results.value.length) % results.value.length;
    } else if (event.key === 'Enter') {
        event.preventDefault();
        visit(results.value[selectedIndex.value]);
    }
};

const handleGlobalKeydown = (event: KeyboardEvent): void => {
    if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') {
        event.preventDefault();
        open.value ? closeSearch() : openSearch();
    }
};

watch(query, (value) => {
    window.clearTimeout(debounceTimer);
    const term = value.trim();

    if (term.length < 2) {
        resetResults();
        return;
    }

    debounceTimer = window.setTimeout(() => void runSearch(term), 250);
});

onMounted(() => window.addEventListener('keydown', handleGlobalKeydown));
onBeforeUnmount(() => {
    window.removeEventListener('keydown', handleGlobalKeydown);
    window.clearTimeout(debounceTimer);
    requestController?.abort();
    document.body.style.overflow = '';
});
</script>

<template>
    <div class="shrink-0">
        <button
            type="button"
            class="flex size-10 items-center justify-center gap-2 rounded-md border border-slate-200 bg-white text-slate-500 transition hover:border-h2o-300 hover:text-h2o-800 lg:h-10 lg:w-64 lg:justify-start lg:px-3 xl:w-80"
            aria-label="Open global search"
            aria-haspopup="dialog"
            @click="openSearch"
        >
            <Search :size="18" class="shrink-0" />
            <span class="hidden truncate text-sm lg:block">Search anything...</span>
            <kbd class="ml-auto hidden rounded border border-slate-200 bg-slate-50 px-1.5 py-0.5 text-[10px] font-semibold text-slate-400 xl:block">Ctrl K</kbd>
        </button>

        <Teleport to="body">
            <div
                v-if="open"
                class="fixed inset-0 z-[100] flex items-start justify-center bg-slate-950/45 px-3 pt-[8vh] sm:px-6 sm:pt-[12vh]"
                role="presentation"
                @mousedown.self="closeSearch"
            >
                <section
                    class="flex max-h-[78vh] w-full max-w-2xl flex-col overflow-hidden rounded-lg border border-slate-200 bg-white shadow-2xl"
                    role="dialog"
                    aria-modal="true"
                    aria-label="Global search"
                    @keydown="handlePaletteKeydown"
                >
                    <div class="flex items-center gap-3 border-b border-slate-200 px-4">
                        <Search :size="20" class="shrink-0 text-h2o-700" />
                        <input
                            ref="input"
                            v-model="query"
                            type="search"
                            class="h-14 min-w-0 flex-1 border-0 bg-transparent text-base text-slate-900 outline-none placeholder:text-slate-400"
                            placeholder="Search registrations, customers, job cards, parts..."
                            autocomplete="off"
                            aria-label="Search the dealer system"
                        >
                        <LoaderCircle v-if="loading" :size="19" class="shrink-0 animate-spin text-h2o-700" />
                        <button v-else type="button" class="grid size-9 shrink-0 place-items-center rounded-md text-slate-400 hover:bg-slate-100 hover:text-slate-700" aria-label="Close search" @click="closeSearch">
                            <X :size="19" />
                        </button>
                    </div>

                    <div class="min-h-40 overflow-y-auto overscroll-contain p-2">
                        <div v-if="!hasQuery" class="grid min-h-36 place-items-center px-5 text-center text-sm text-slate-500">
                            Enter at least two characters to search across the dealer system.
                        </div>
                        <div v-else-if="failed" class="grid min-h-36 place-items-center px-5 text-center text-sm text-red-700">
                            Search could not be completed. Please try again.
                        </div>
                        <div v-else-if="!loading && results.length === 0" class="grid min-h-36 place-items-center px-5 text-center text-sm text-slate-500">
                            No results found for “{{ query.trim() }}”.
                        </div>

                        <div v-for="group in groups" :key="group.type" class="mb-2 last:mb-0">
                            <div class="px-3 pb-1 pt-2 text-[11px] font-bold uppercase text-slate-500">{{ group.label }}</div>
                            <button
                                v-for="item in group.items"
                                :key="item.id"
                                type="button"
                                class="flex w-full items-center gap-3 rounded-md px-3 py-2.5 text-left transition"
                                :class="results[selectedIndex]?.id === item.id ? 'bg-h2o-50 text-h2o-950' : 'text-slate-700 hover:bg-slate-50'"
                                @mouseenter="selectedIndex = results.findIndex((result) => result.id === item.id)"
                                @click="visit(item)"
                            >
                                <span class="grid size-9 shrink-0 place-items-center rounded-md bg-h2o-100 text-h2o-800">
                                    <component :is="iconFor(item.type)" :size="18" />
                                </span>
                                <span class="min-w-0 flex-1">
                                    <span class="block truncate text-sm font-semibold">{{ item.title }}</span>
                                    <span v-if="item.subtitle" class="block truncate text-xs text-slate-500">{{ item.subtitle }}</span>
                                </span>
                                <span v-if="item.meta" class="hidden shrink-0 rounded bg-slate-100 px-2 py-1 text-[10px] font-semibold uppercase text-slate-500 sm:block">{{ item.meta }}</span>
                            </button>
                        </div>
                    </div>

                    <footer class="hidden items-center gap-4 border-t border-slate-200 bg-slate-50 px-4 py-2 text-[11px] text-slate-500 sm:flex">
                        <span><kbd class="font-semibold">↑ ↓</kbd> navigate</span>
                        <span><kbd class="font-semibold">Enter</kbd> open</span>
                        <span><kbd class="font-semibold">Esc</kbd> close</span>
                    </footer>
                </section>
            </div>
        </Teleport>
    </div>
</template>
