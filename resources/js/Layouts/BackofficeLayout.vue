<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { LayoutDashboard, LogOut, ShieldCheck } from '@lucide/vue';
import { computed } from 'vue';
import BrandMark from '../Components/BrandMark.vue';
import type { AppPageProps } from '../types/page';

const page = usePage<AppPageProps>();
const auth = computed(() => page.props.auth);
</script>

<template>
    <div class="min-h-screen bg-[#f4f7f8]">
        <header class="border-b border-slate-800 bg-slate-950 text-white">
            <div class="mx-auto flex min-h-18 max-w-[1600px] items-center justify-between gap-4 px-4 sm:px-6 lg:px-8">
                <div class="flex items-center gap-8">
                    <Link :href="auth.home_url"><BrandMark inverse /></Link>
                    <nav aria-label="Backoffice navigation" class="hidden sm:block">
                        <Link :href="auth.home_url" class="flex items-center gap-2 border-b-2 border-h2o-400 py-6 text-sm font-semibold text-white">
                            <LayoutDashboard :size="18" />
                            Dashboard
                        </Link>
                    </nav>
                </div>

                <div class="flex items-center gap-3">
                    <div class="hidden text-right sm:block">
                        <div class="text-sm font-semibold">{{ auth.user?.name }}</div>
                        <div class="text-xs text-slate-400">Global administration</div>
                    </div>
                    <div class="grid size-9 place-items-center rounded-full bg-slate-800 text-h2o-300">
                        <ShieldCheck :size="18" />
                    </div>
                    <Link
                        :href="auth.logout_url"
                        method="post"
                        as="button"
                        class="grid size-9 place-items-center rounded-md text-slate-300 hover:bg-slate-800 hover:text-white"
                        aria-label="Sign out"
                    >
                        <LogOut :size="18" />
                    </Link>
                </div>
            </div>
        </header>

        <main class="mx-auto max-w-[1600px] px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
            <slot />
        </main>
    </div>
</template>
