<script setup>
defineProps({
    area: {
        type: String,
        required: true,
    },
});
</script>

<template>
    <div class="grid min-h-screen place-items-center px-4 py-10">
        <main class="w-full max-w-md">
            <div class="mb-6 flex items-center justify-between">
                <div>
                    <div class="text-lg font-semibold text-zinc-950">H2O</div>
                    <div class="text-sm text-zinc-500">
                        {{ area === 'admin' ? 'Backoffice' : 'Dealer application' }}
                    </div>
                </div>
                <span
                    class="rounded-md border px-2.5 py-1 text-xs font-semibold uppercase"
                    :class="area === 'admin'
                        ? 'border-rose-200 bg-rose-50 text-rose-700'
                        : 'border-teal-200 bg-teal-50 text-teal-700'"
                >
                    {{ area }}
                </span>
            </div>

            <section class="rounded-lg border border-zinc-200 bg-white p-6 shadow-sm">
                <slot />
            </section>
        </main>
    </div>
</template>
