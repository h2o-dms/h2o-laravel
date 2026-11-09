<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import DealerLayout from '../../../Layouts/DealerLayout.vue';
const props = defineProps<{ vehicle: { id: number; label: string; price: string; type_id: number | null }; categories: { id: number; name: string }[]; vat_rates: { id: number; name: string; rate: string; scheme: string }[] }>();
const form = useForm({ sale_date: new Date().toLocaleDateString('en-CA', { timeZone: 'Europe/Dublin' }), sale_price: props.vehicle.price, vehicle_type_id: props.vehicle.type_id, vat_type_id: null as number | null, advertise: false });
</script>
<template>
    <Head title="Make demo" /><DealerLayout>
        <Link :href="`/app/vehicles/${vehicle.id}`" class="text-sm font-semibold text-h2o-800">Back to vehicle</Link>
        <h1 class="mt-4 text-2xl font-bold">Make demo · {{ vehicle.label }}</h1>
        <p class="mt-3 max-w-3xl text-sm text-slate-600">Records a sale to your dealership and creates a new vehicle in stock at the agreed price. Vehicle details and available photos are copied. The original costs and invoice stay with the sold vehicle.</p>
        <form class="mt-6 max-w-3xl space-y-5 rounded-lg border bg-white p-5" @submit.prevent="form.post(`/app/vehicles/${vehicle.id}/demo`)">
            <div class="grid gap-5 sm:grid-cols-2"><label class="grid gap-2 text-sm font-semibold">Sale date<input v-model="form.sale_date" type="date" required class="h2o-field"></label><label class="grid gap-2 text-sm font-semibold">Sale price including VAT<input v-model="form.sale_price" type="number" min="0.01" step="0.01" required class="h2o-field"></label><label class="grid gap-2 text-sm font-semibold">New stock category<select v-model="form.vehicle_type_id" required class="h2o-field"><option :value="null">Please choose</option><option v-for="category in categories" :key="category.id" :value="category.id">{{ category.name }}</option></select></label><label class="grid gap-2 text-sm font-semibold">Purchase VAT rate<select v-model="form.vat_type_id" required class="h2o-field"><option :value="null">Please choose</option><option v-for="rate in vat_rates" :key="rate.id" :value="rate.id">{{ rate.name }} · {{ rate.rate }}% · {{ rate.scheme }}</option></select></label></div>
            <label class="flex items-center gap-2 text-sm"><input v-model="form.advertise" type="checkbox"> Advertise the new demo vehicle</label>
            <div v-if="form.hasErrors" role="alert" class="space-y-2 text-sm text-red-700"><p v-for="(message, field) in form.errors" :key="field">{{ message }}</p></div>
            <button class="h2o-button-primary" :disabled="form.processing">{{ form.processing ? 'Creating demo...' : 'Create demo vehicle' }}</button>
        </form>
    </DealerLayout>
</template>
