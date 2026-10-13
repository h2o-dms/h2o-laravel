<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import IconUploadCard from '../../../Components/IconUploadCard.vue';
import BackofficeLayout from '../../../Layouts/BackofficeLayout.vue';

defineProps<{ icon_url: string | null; store_url: string; delete_url: string }>();
</script>

<template>
    <Head title="System branding" />
    <BackofficeLayout>
        <h1 class="text-2xl font-bold text-slate-950">System branding</h1>
        <p class="mt-2 text-sm text-slate-600">Manage the system icon shown to every dealer.</p>
        <IconUploadCard class="mt-6 max-w-3xl" title="System icon" description="Appears beside H2O in the workspace navigation, back office and sign-in pages." :icon-url="icon_url" :store-url="store_url" :delete-url="delete_url" :display-size="40" />
    </BackofficeLayout>
</template>
