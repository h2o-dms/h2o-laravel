<script setup lang="ts">
import BrandMark from '../Components/BrandMark.vue';

defineProps<{
    area: 'app' | 'admin';
}>();
</script>

<template>
    <div class="grid min-h-screen bg-white lg:grid-cols-[minmax(20rem,42%)_1fr]">
        <aside class="hidden bg-h2o-800 px-12 py-10 text-white lg:flex lg:flex-col">
            <BrandMark inverse />
            <div class="my-auto max-w-md">
                <div class="text-xs font-bold uppercase text-h2o-200">
                    {{ area === 'admin' ? 'H2O backoffice' : 'Dealer operations' }}
                </div>
                <h2 class="mt-4 text-3xl font-bold leading-tight text-white">
                    One workspace for every part of the dealership.
                </h2>
                <div class="mt-8 h-1 w-16 rounded-full bg-h2o-500" />
            </div>
            <div class="text-xs text-h2o-200">H2O dealer management</div>
        </aside>

        <main class="flex min-h-screen items-center justify-center bg-[#f4f7f8] px-4 py-10 sm:px-8">
            <div class="w-full max-w-md">
                <div class="mb-6 flex items-center justify-between lg:hidden">
                    <BrandMark />
                    <span class="rounded-md border border-h2o-100 bg-h2o-50 px-2.5 py-1 text-xs font-bold uppercase text-h2o-800">
                        {{ area }}
                    </span>
                </div>

                <section class="rounded-lg border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
                    <slot />
                </section>
            </div>
        </main>
    </div>
</template>
