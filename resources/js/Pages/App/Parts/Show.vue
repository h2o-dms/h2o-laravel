<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { Archive, ArrowLeft, Boxes, History, Pencil, RotateCcw, ShoppingCart, SlidersHorizontal, Undo2 } from '@lucide/vue';
import CustomFieldsDisplay from '../../../Components/CustomFieldsDisplay.vue';
import DealerLayout from '../../../Layouts/DealerLayout.vue';
import type { AppPageProps } from '../../../types/page';

interface Movement {
    id: number;
    type: string;
    type_label: string;
    quantity: string;
    balance_after: string;
    unit_cost_net: string | null;
    source_type: string | null;
    source_id: number | null;
    occurred_at: string | null;
    posted_by: string | null;
    notes: string | null;
}

interface PaginationLink {
    url: string | null;
    label: string;
    active: boolean;
}

interface MovementPagination {
    data: Movement[];
    last_page: number;
    links: PaginationLink[];
    total: number;
}

interface PartDetail {
    id: number;
    custom_fields: Record<string, unknown>;
    code: string;
    description: string;
    status: string;
    stock: string;
    booked_stock: string;
    bin: string | null;
    cost_price: string;
    retail_price: string;
    retail_price_gross: string;
    retail_vat: string;
    service_vat: string;
    last_supplier: { id: number; name: string; url: string } | null;
    last_order: string | null;
    last_sale: string | null;
    rep_code: string | null;
    stock_value: string;
    form: {
        xero_purchase_code: string;
        xero_job_card_sales_code: string;
        xero_counter_sales_code: string;
    };
    counts: {
        purchases: number;
        counter_sales: number;
        movements: number;
    };
}

const props = defineProps<{
    part: PartDetail;
    movements: MovementPagination;
    actions: {
        edit_url: string | null;
        archive_url: string | null;
        restore_url: string | null;
        adjust_inventory_url: string | null;
        purchase_url: string | null;
        sale_url: string | null;
    };
    inventory_adjustment_token: string;
}>();

const page = usePage<AppPageProps>();
const adjustmentForm = useForm({
    quantity: '',
    reason: '',
    idempotency_token: props.inventory_adjustment_token,
});

const formatMoney = (amount: string | null): string => amount === null
    ? '-'
    : new Intl.NumberFormat('en-IE', {
        style: 'currency',
        currency: page.props.dealer?.currency || 'EUR',
    }).format(Number(amount));

const formatDate = (value: string | null): string => value
    ? new Intl.DateTimeFormat('en-IE', {
        dateStyle: 'medium',
        timeStyle: 'short',
        timeZone: page.props.locale.timezone,
    }).format(new Date(value))
    : '-';

const paginationLabel = (label: string): string => label
    .replace('&laquo; Previous', 'Previous')
    .replace('Next &raquo;', 'Next');

const archivePart = (): void => {
    if (!props.actions.archive_url || !window.confirm(`Archive ${props.part.code}? Its inventory history will be preserved.`)) {
        return;
    }

    router.patch(props.actions.archive_url);
};

const restorePart = (): void => {
    if (props.actions.restore_url) {
        router.patch(props.actions.restore_url);
    }
};

const postAdjustment = (): void => {
    if (!props.actions.adjust_inventory_url) {
        return;
    }

    adjustmentForm.post(props.actions.adjust_inventory_url, {
        preserveScroll: true,
        onSuccess: () => {
            adjustmentForm.reset('quantity', 'reason');
            adjustmentForm.idempotency_token = crypto.randomUUID();
        },
    });
};
</script>

<template>
    <Head :title="part.code" />

    <DealerLayout>
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <Link href="/app/parts" class="mb-2 inline-flex items-center gap-1.5 text-sm font-semibold text-h2o-800 hover:text-h2o-950">
                    <ArrowLeft :size="17" />
                    Parts
                </Link>
                <div class="flex flex-wrap items-center gap-2">
                    <h1 class="text-2xl font-bold text-slate-950">{{ part.code }}</h1>
                    <span class="rounded-full border px-2.5 py-1 text-xs font-semibold capitalize" :class="part.status === 'active' ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : 'border-slate-200 bg-slate-100 text-slate-700'">
                        {{ part.status }}
                    </span>
                </div>
                <p class="mt-1 text-sm text-slate-600">{{ part.description }}</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <Link v-if="actions.sale_url" :href="actions.sale_url" class="h2o-button-secondary">
                    <Boxes :size="17" />
                    Sell part
                </Link>
                <Link v-if="actions.purchase_url" :href="actions.purchase_url" class="h2o-button-secondary">
                    <ShoppingCart :size="17" />
                    Buy stock
                </Link>
                <button v-if="actions.restore_url" type="button" class="h2o-button-secondary" @click="restorePart">
                    <Undo2 :size="17" />
                    Restore
                </button>
                <button v-if="actions.archive_url" type="button" class="h2o-button-secondary" @click="archivePart">
                    <Archive :size="17" />
                    Archive
                </button>
                <Link v-if="actions.edit_url" :href="actions.edit_url" class="h2o-button-primary">
                    <Pencil :size="17" />
                    Edit part
                </Link>
            </div>
        </div>

        <div class="mt-6 grid gap-5 xl:grid-cols-[minmax(0,1fr)_21rem]">
            <div class="space-y-5">
                <section class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                    <div class="grid gap-px bg-slate-200 sm:grid-cols-2 lg:grid-cols-4">
                        <div class="bg-white p-5">
                            <div class="text-xs font-bold uppercase text-slate-500">Current stock</div>
                            <div class="mt-2 text-2xl font-bold" :class="Number(part.stock) < 0 ? 'text-red-700' : 'text-slate-950'">{{ part.stock }}</div>
                        </div>
                        <div class="bg-white p-5">
                            <div class="text-xs font-bold uppercase text-slate-500">On open job cards</div>
                            <div class="mt-2 text-2xl font-bold text-amber-800">{{ part.booked_stock }}</div>
                            <div class="mt-1 text-xs text-slate-500">Informational only, not reserved</div>
                        </div>
                        <div class="bg-white p-5">
                            <div class="text-xs font-bold uppercase text-slate-500">Unit cost</div>
                            <div class="mt-2 text-2xl font-bold text-slate-950">{{ formatMoney(part.cost_price) }}</div>
                            <div class="mt-1 text-xs text-slate-500">Ex VAT</div>
                        </div>
                        <div class="bg-white p-5">
                            <div class="text-xs font-bold uppercase text-slate-500">Stock value</div>
                            <div class="mt-2 text-2xl font-bold text-slate-950">{{ formatMoney(part.stock_value) }}</div>
                            <div class="mt-1 text-xs text-slate-500">At current catalog cost</div>
                        </div>
                    </div>
                </section>

                <section class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                    <div class="border-b border-slate-200 px-5 py-4"><h2 class="font-bold text-slate-900">Part and pricing details</h2></div>
                    <dl class="grid gap-px bg-slate-200 sm:grid-cols-2 lg:grid-cols-3">
                        <div v-for="item in [
                            ['Bin number', part.bin],
                            ['Replacement code', part.rep_code],
                            ['Retail ex VAT', formatMoney(part.retail_price)],
                            ['Retail inc VAT', formatMoney(part.retail_price_gross)],
                            ['Retail VAT', `${part.retail_vat}%`],
                            ['Service VAT', `${part.service_vat}%`],
                            ['Last order', formatDate(part.last_order)],
                            ['Last sale', formatDate(part.last_sale)],
                            ['Xero purchase code', part.form.xero_purchase_code],
                            ['Xero job card sales', part.form.xero_job_card_sales_code],
                            ['Xero counter sales', part.form.xero_counter_sales_code],
                        ]" :key="String(item[0])" class="bg-white px-5 py-4">
                            <dt class="text-xs font-bold uppercase text-slate-500">{{ item[0] }}</dt>
                            <dd class="mt-1 break-words text-sm font-semibold text-slate-800">{{ item[1] || '-' }}</dd>
                        </div>
                        <div class="bg-white px-5 py-4">
                            <dt class="text-xs font-bold uppercase text-slate-500">Last supplier</dt>
                            <dd class="mt-1 text-sm font-semibold">
                                <Link v-if="part.last_supplier" :href="part.last_supplier.url" class="text-h2o-800 hover:text-h2o-950">{{ part.last_supplier.name }}</Link>
                                <span v-else class="text-slate-800">-</span>
                            </dd>
                        </div>
                    </dl>
                </section>

                <section class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                    <div class="border-b border-slate-200 px-5 py-4">
                        <h2 class="font-bold text-slate-900">Inventory movements</h2>
                        <p class="mt-1 text-xs text-slate-500">The current stock balance is projected from this ledger.</p>
                    </div>
                    <div v-if="movements.data.length" class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                            <thead class="bg-slate-50 text-xs font-bold uppercase text-slate-500">
                                <tr>
                                    <th class="px-5 py-3">Date</th>
                                    <th class="px-5 py-3">Movement</th>
                                    <th class="px-5 py-3">Source</th>
                                    <th class="px-5 py-3 text-right">Quantity</th>
                                    <th class="px-5 py-3 text-right">Balance</th>
                                    <th class="px-5 py-3 text-right">Unit cost</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <tr v-for="movement in movements.data" :key="movement.id">
                                    <td class="whitespace-nowrap px-5 py-4 text-slate-600">{{ formatDate(movement.occurred_at) }}</td>
                                    <td class="px-5 py-4">
                                        <div class="font-semibold text-slate-900">{{ movement.type_label }}</div>
                                        <div v-if="movement.notes" class="mt-0.5 max-w-sm text-xs text-slate-500">{{ movement.notes }}</div>
                                    </td>
                                    <td class="px-5 py-4 text-slate-600">
                                        <span v-if="movement.source_type">{{ movement.source_type }}<template v-if="movement.source_id"> #{{ movement.source_id }}</template></span>
                                        <span v-else>-</span>
                                    </td>
                                    <td class="whitespace-nowrap px-5 py-4 text-right font-bold" :class="Number(movement.quantity) < 0 ? 'text-red-700' : 'text-emerald-700'">
                                        {{ Number(movement.quantity) > 0 ? '+' : '' }}{{ movement.quantity }}
                                    </td>
                                    <td class="whitespace-nowrap px-5 py-4 text-right font-semibold text-slate-900">{{ movement.balance_after }}</td>
                                    <td class="whitespace-nowrap px-5 py-4 text-right text-slate-600">{{ formatMoney(movement.unit_cost_net) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div v-else class="px-5 py-12 text-center text-sm text-slate-500">
                        <History class="mx-auto mb-3 text-slate-300" :size="34" />
                        No inventory movements recorded.
                    </div>
                    <nav v-if="movements.last_page > 1" aria-label="Movement pagination" class="flex flex-wrap justify-end gap-1 border-t border-slate-200 bg-slate-50 px-5 py-3">
                        <template v-for="link in movements.links" :key="link.label">
                            <Link v-if="link.url" :href="link.url" preserve-scroll class="rounded-md border px-3 py-2 text-sm font-semibold" :class="link.active ? 'border-h2o-800 bg-h2o-800 text-white' : 'border-slate-300 bg-white text-slate-600'">
                                {{ paginationLabel(link.label) }}
                            </Link>
                        </template>
                    </nav>
                </section>
            </div>

            <aside class="space-y-5">
                <section v-if="actions.adjust_inventory_url" class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                    <div class="border-b border-slate-200 px-5 py-4">
                        <div class="flex items-center gap-2">
                            <SlidersHorizontal :size="18" class="text-h2o-800" />
                            <h2 class="font-bold text-slate-900">Adjust inventory</h2>
                        </div>
                    </div>
                    <form class="space-y-4 p-5" @submit.prevent="postAdjustment">
                        <div>
                            <label for="adjustment-quantity" class="block text-sm font-semibold text-slate-700">Quantity change</label>
                            <input id="adjustment-quantity" v-model="adjustmentForm.quantity" type="number" step="0.001" required class="h2o-field mt-1 w-full" placeholder="e.g. 2 or -1" />
                            <p class="mt-1 text-xs text-slate-500">Use a positive number to add stock and a negative number to remove it.</p>
                            <p v-if="adjustmentForm.errors.quantity" class="mt-1 text-xs font-semibold text-red-700">{{ adjustmentForm.errors.quantity }}</p>
                        </div>
                        <div>
                            <label for="adjustment-reason" class="block text-sm font-semibold text-slate-700">Reason</label>
                            <textarea id="adjustment-reason" v-model="adjustmentForm.reason" required maxlength="500" rows="3" class="h2o-field mt-1 w-full resize-y" />
                            <p v-if="adjustmentForm.errors.reason" class="mt-1 text-xs font-semibold text-red-700">{{ adjustmentForm.errors.reason }}</p>
                        </div>
                        <button type="submit" class="h2o-button-primary w-full justify-center" :disabled="adjustmentForm.processing">
                            <SlidersHorizontal :size="17" />
                            {{ adjustmentForm.processing ? 'Posting...' : 'Post adjustment' }}
                        </button>
                    </form>
                </section>

                <section class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                    <div class="border-b border-slate-200 px-5 py-4"><h2 class="font-bold text-slate-900">Activity</h2></div>
                    <div class="divide-y divide-slate-100">
                        <div v-for="item in [
                            { label: 'Purchase lines', value: part.counts.purchases, icon: ShoppingCart },
                            { label: 'Counter sale lines', value: part.counts.counter_sales, icon: Boxes },
                            { label: 'Inventory movements', value: part.counts.movements, icon: RotateCcw },
                        ]" :key="item.label" class="flex items-center gap-3 px-5 py-4">
                            <div class="grid size-9 place-items-center rounded-md bg-h2o-50 text-h2o-800"><component :is="item.icon" :size="18" /></div>
                            <span class="flex-1 text-sm font-semibold text-slate-700">{{ item.label }}</span>
                            <span class="text-sm font-bold text-slate-950">{{ item.value }}</span>
                        </div>
                    </div>
                </section>
            </aside>
        </div>

        <CustomFieldsDisplay :values="part.custom_fields" />
    </DealerLayout>
</template>
