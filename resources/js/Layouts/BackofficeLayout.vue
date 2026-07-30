<script setup>
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const page = usePage();
const auth = computed(() => page.props.auth);
</script>

<template>
    <div class="min-h-screen bg-zinc-100">
        <header class="border-b border-zinc-300 bg-zinc-950 text-white">
            <div class="mx-auto flex min-h-16 max-w-7xl items-center justify-between gap-4 px-4 sm:px-6">
                <div class="flex items-center gap-8">
                    <Link :href="auth.home_url" class="text-lg font-semibold">
                        H2O Backoffice
                    </Link>
                    <nav aria-label="Backoffice navigation" class="hidden sm:block">
                        <Link
                            :href="auth.home_url"
                            class="border-b-2 border-rose-400 px-1 py-5 text-sm font-semibold text-white"
                        >
                            Dashboard
                        </Link>
                    </nav>
                </div>

                <div class="flex items-center gap-4">
                    <div class="hidden text-right sm:block">
                        <div class="text-sm font-semibold">{{ auth.user?.name }}</div>
                        <div class="text-xs text-zinc-400">{{ auth.user?.email }}</div>
                    </div>
                    <Link
                        :href="auth.logout_url"
                        method="post"
                        as="button"
                        class="rounded-md border border-zinc-600 bg-zinc-900 px-3 py-2 text-sm font-semibold text-white hover:bg-zinc-800"
                    >
                        Sign out
                    </Link>
                </div>
            </div>
        </header>

        <main class="mx-auto max-w-7xl px-4 py-6 sm:px-6">
            <slot />
        </main>
    </div>
</template>
