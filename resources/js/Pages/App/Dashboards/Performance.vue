<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { CarFront, Clock3, Gauge, ReceiptText, TrendingUp, Wrench } from '@lucide/vue';
import { computed, reactive, ref } from 'vue';
import HorizontalBars from '../../../Components/Analytics/HorizontalBars.vue';
import MetricCard from '../../../Components/Analytics/MetricCard.vue';
import DealerLayout from '../../../Layouts/DealerLayout.vue';
import type { AppPageProps } from '../../../types/page';

type Option = { id: number; label: string };
type Target = { actual: number; target: number; progress: number | null; unit: string };
interface PerformanceProps extends AppPageProps {
    filters: Record<string, string | number>;
    comparison: { range: { from: string; to: string; label: string }; actuals: Record<string, number> } | null;
    options: { salespeople: Option[]; technicians: Option[]; vehicle_types: Option[]; fuel_types: string[]; work_categories: Option[]; closed_pipelines: Option[] };
    metrics: {
        range: { from: string; to: string; label: string };
        dealership: { total_revenue: number; average_retail_profit: number; total_units_sold: number };
        sales: Record<string, any>;
        service: Record<string, any>;
        stock: Record<string, any>;
        targets: Record<string, Target>;
    };
}

const page = usePage<PerformanceProps>();
const tabs = ['dealership', 'sales', 'service', 'stock'] as const;
const activeTab = ref<(typeof tabs)[number]>('dealership');
const filters = reactive({
    from: page.props.metrics.range.from,
    to: page.props.metrics.range.to,
    compare: page.props.filters.compare || 'target',
    salesperson_id: page.props.filters.salesperson_id || '',
    technician_id: page.props.filters.technician_id || '',
    vehicle_type_id: page.props.filters.vehicle_type_id || '',
    work_category_id: page.props.filters.work_category_id || '',
    closed_pipeline_id: page.props.filters.closed_pipeline_id || '',
    fuel: page.props.filters.fuel || '',
});
const currency = computed(() => page.props.dealer?.currency || 'EUR');
const money = (value: number): string => new Intl.NumberFormat('en-IE', { style: 'currency', currency: currency.value, maximumFractionDigits: 0 }).format(value || 0);
const decimal = (value: number): string => new Intl.NumberFormat('en-IE', { maximumFractionDigits: 1 }).format(value || 0);
const targetDetail = (key: string): string => {
    const target = page.props.metrics.targets[key];
    if (page.props.filters.compare && page.props.filters.compare !== 'target') {
        if (['stock_value', 'average_days_in_stock'].includes(key)) return 'Period comparison unavailable';
        const previous = page.props.comparison?.actuals[key];
        if (previous === undefined || previous <= 0 || !target) return 'No comparable previous activity';
        const change = ((target.actual - previous) / previous) * 100;
        return `${change >= 0 ? '+' : ''}${change.toFixed(1)}% vs ${page.props.comparison?.range.label}`;
    }
    if (!target || target.target <= 0) return 'No target configured';
    const targetValue = target.unit === 'currency'
        ? money(target.target)
        : target.unit === 'percentage'
            ? `${decimal(target.target)}%`
            : target.unit === 'hours'
                ? `${decimal(target.target)} hrs`
                : target.unit === 'days'
                    ? `${decimal(target.target)} days`
                    : decimal(target.target);
    return `${target.progress ?? 0}% of ${targetValue} target`;
};
const applyFilters = (): void => router.get('/app/dashboard-2', filters, { preserveState: true, preserveScroll: true });
</script>

<template>
    <Head title="Dashboard 2.0" />
    <DealerLayout>
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div><p class="text-xs font-bold uppercase text-h2o-700">Performance analytics</p><h1 class="mt-1 text-2xl font-bold text-slate-950">Dashboard 2.0</h1><p class="mt-1 text-sm text-slate-500">{{ page.props.metrics.range.label }}</p></div>
            <div class="flex flex-wrap gap-2"><Link href="/app/dashboard-2/settings" class="h2o-button-secondary">Dashboard settings</Link><Link href="/app" class="h2o-button-secondary">Classic dashboard</Link></div>
        </div>

        <form class="mt-5 min-w-0 rounded-lg border border-slate-200 bg-white p-4 shadow-sm sm:p-5" aria-label="Dashboard filters" @submit.prevent="applyFilters">
            <fieldset class="min-w-0">
                <legend class="mb-3 text-sm font-bold text-slate-900">Period and comparison</legend>
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <label class="flex min-w-0 flex-col gap-1.5 text-xs font-bold uppercase text-slate-500">From<input v-model="filters.from" class="h2o-field min-w-0 w-full" type="date" /></label>
                    <label class="flex min-w-0 flex-col gap-1.5 text-xs font-bold uppercase text-slate-500">To<input v-model="filters.to" class="h2o-field min-w-0 w-full" type="date" /></label>
                    <label class="flex min-w-0 flex-col gap-1.5 text-xs font-bold uppercase text-slate-500 sm:col-span-2 lg:col-span-1">Compare to<select v-model="filters.compare" class="h2o-field min-w-0 w-full"><option value="target">Targets</option><option value="previous_period">Previous period</option><option value="previous_year">Previous year</option></select></label>
                </div>
            </fieldset>
            <fieldset class="mt-5 min-w-0 border-t border-slate-200 pt-4">
                <legend class="sr-only">Sales and workshop</legend>
                <div class="grid gap-5 lg:grid-cols-2 lg:gap-6">
                    <div class="min-w-0">
                        <h2 class="mb-3 text-sm font-bold text-slate-900">Sales</h2>
                        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-1 2xl:grid-cols-3">
                            <label class="flex min-w-0 flex-col gap-1.5 text-xs font-bold uppercase text-slate-500">Salesperson<select v-model="filters.salesperson_id" class="h2o-field min-w-0 w-full"><option value="">All</option><option v-for="option in page.props.options.salespeople" :key="option.id" :value="option.id">{{ option.label }}</option></select></label>
                            <label class="flex min-w-0 flex-col gap-1.5 text-xs font-bold uppercase text-slate-500">Vehicle category<select v-model="filters.vehicle_type_id" class="h2o-field min-w-0 w-full"><option value="">All</option><option v-for="option in page.props.options.vehicle_types" :key="option.id" :value="option.id">{{ option.label }}</option></select></label>
                            <label class="flex min-w-0 flex-col gap-1.5 text-xs font-bold uppercase text-slate-500 sm:col-span-2 lg:col-span-1">Fuel<select v-model="filters.fuel" class="h2o-field min-w-0 w-full"><option value="">All</option><option v-for="option in page.props.options.fuel_types" :key="option" :value="option">{{ option }}</option></select></label>
                        </div>
                    </div>
                    <div class="min-w-0">
                        <h2 class="mb-3 text-sm font-bold text-slate-900">Workshop</h2>
                        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-1 2xl:grid-cols-3">
                            <label class="flex min-w-0 flex-col gap-1.5 text-xs font-bold uppercase text-slate-500">Technician<select v-model="filters.technician_id" class="h2o-field min-w-0 w-full"><option value="">All</option><option v-for="option in page.props.options.technicians" :key="option.id" :value="option.id">{{ option.label }}</option></select></label>
                            <label class="flex min-w-0 flex-col gap-1.5 text-xs font-bold uppercase text-slate-500">Work category<select v-model="filters.work_category_id" class="h2o-field min-w-0 w-full"><option value="">All</option><option v-for="option in page.props.options.work_categories" :key="option.id" :value="option.id">{{ option.label }}</option></select></label>
                            <label class="flex min-w-0 flex-col gap-1.5 text-xs font-bold uppercase text-slate-500 sm:col-span-2 lg:col-span-1">Closed pipeline<select v-model="filters.closed_pipeline_id" class="h2o-field min-w-0 w-full"><option value="">All</option><option v-for="option in page.props.options.closed_pipelines" :key="option.id" :value="option.id">{{ option.label }}</option></select></label>
                        </div>
                    </div>
                </div>
            </fieldset>
            <div class="mt-5 flex justify-end border-t border-slate-200 pt-4">
                <button class="h2o-button-primary w-full whitespace-nowrap sm:w-auto" type="submit">Apply filters</button>
            </div>
        </form>

        <div class="mt-5 flex gap-1 overflow-x-auto border-b border-slate-300" role="tablist">
            <button v-for="tab in tabs" :key="tab" type="button" class="whitespace-nowrap border-b-2 px-4 py-3 text-sm font-bold capitalize" :class="activeTab === tab ? 'border-h2o-700 text-h2o-800' : 'border-transparent text-slate-500 hover:text-slate-800'" @click="activeTab = tab">{{ tab === 'dealership' ? 'Dealership performance' : tab }}</button>
        </div>

        <div v-if="activeTab === 'dealership'" class="mt-5 space-y-6">
            <section class="grid gap-4 sm:grid-cols-3"><MetricCard label="Total revenue" :value="money(page.props.metrics.dealership.total_revenue)" :icon="ReceiptText" /><MetricCard label="Average retail net profit" :value="money(page.props.metrics.dealership.average_retail_profit)" :detail="targetDetail('average_retail_profit')" :icon="TrendingUp" /><MetricCard label="Total units sold" :value="page.props.metrics.dealership.total_units_sold" :detail="targetDetail('units_sold')" :icon="CarFront" /></section>
            <section><h2 class="mb-3 text-lg font-bold text-slate-950">Sales</h2><div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4"><MetricCard label="Sales revenue" :value="money(page.props.metrics.sales.revenue_net)" :detail="targetDetail('sales_revenue')" /><MetricCard label="Avg actual net profit" :value="money(page.props.metrics.sales.average_actual_profit)" /><MetricCard label="Retail units sold" :value="page.props.metrics.sales.retail_units" /><MetricCard label="Profit incl. subsidy" :value="money(page.props.metrics.sales.profit_including_subsidy)" /></div></section>
            <section><h2 class="mb-3 text-lg font-bold text-slate-950">Service</h2><div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4"><MetricCard label="Labour sales" :value="money(page.props.metrics.service.labour_sales)" /><MetricCard label="Job card parts" :value="money(page.props.metrics.service.job_card_part_sales)" /><MetricCard label="Counter parts" :value="money(page.props.metrics.service.counter_part_sales)" :detail="targetDetail('counter_part_sales')" /><MetricCard label="Hours sold" :value="decimal(page.props.metrics.service.hours_sold)" :detail="targetDetail('hours_sold')" /></div></section>
            <section><h2 class="mb-3 text-lg font-bold text-slate-950">Current stock</h2><div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4"><MetricCard label="Total stock cost" :value="money(page.props.metrics.stock.total_cost_net)" :detail="targetDetail('stock_value')" /><MetricCard label="Units in stock" :value="page.props.metrics.stock.units" /><MetricCard label="Awaiting invoice" :value="page.props.metrics.stock.awaiting_invoice" tone="warning" /><MetricCard label="Stock equity" :value="money(page.props.metrics.stock.equity)" :detail="`${page.props.metrics.stock.equity_percent}% equity`" /></div></section>
        </div>

        <div v-else-if="activeTab === 'sales'" class="mt-5 space-y-6">
            <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4"><MetricCard label="Sales revenue" :value="money(page.props.metrics.sales.revenue_net)" :detail="targetDetail('sales_revenue')" :icon="ReceiptText" /><MetricCard label="Units sold" :value="page.props.metrics.sales.total_units" :detail="targetDetail('units_sold')" :icon="CarFront" /><MetricCard label="Avg actual net profit" :value="money(page.props.metrics.sales.average_actual_profit)" :detail="targetDetail('avg_profit')" :icon="TrendingUp" /><MetricCard label="Avg days in stock" calculation="Average stock days recorded for vehicles sold in the selected period." :value="decimal(page.props.metrics.sales.average_days_in_stock)" :detail="targetDetail('average_days_in_stock')" :icon="Clock3" /><MetricCard label="Retail units" :value="page.props.metrics.sales.retail_units" /><MetricCard label="Avg retail profit" calculation="Average net profit of selected retail categories, adjusted for configured cost exclusions and finance subsidy." :value="money(page.props.metrics.sales.average_retail_profit)" :detail="targetDetail('average_retail_profit')" /><MetricCard label="Finance subsidy per deal" :value="money(page.props.metrics.sales.finance_subsidy_per_deal)" :detail="targetDetail('finance_subsidy_per_unit')" /><MetricCard label="Finance penetration" :value="`${decimal(page.props.metrics.sales.finance_penetration)}%`" :detail="targetDetail('finance_penetration')" /><MetricCard label="Internal warranty income" :value="money(page.props.metrics.sales.internal_warranty_income)" /><MetricCard label="Internal warranty cost" :value="money(page.props.metrics.sales.internal_warranty_cost)" /><MetricCard label="Internal warranty burn rate" :value="`${decimal(page.props.metrics.sales.internal_warranty_burn_rate)}%`" /><MetricCard label="Avg reconditioning" calculation="Average pre-sale reconditioning, aftersales and parts cost for the selected retail categories." :value="money(page.props.metrics.sales.average_reconditioning_cost)" /></section>
            <section><h2 class="mb-3 text-lg font-bold text-slate-950">Warranty exposure</h2><div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4"><MetricCard label="Estimated exposure" :value="money(page.props.metrics.sales.warranty_exposure.total)" :detail="`${page.props.metrics.sales.warranty_exposure.live_count} live · ${page.props.metrics.sales.warranty_exposure.expired_count} expired warranties in cost history`" /><MetricCard label="Expires in 0–3 months" :value="money(page.props.metrics.sales.warranty_exposure.within_three_months)" /><MetricCard label="Expires in 3–6 months" :value="money(page.props.metrics.sales.warranty_exposure.three_to_six_months)" /><MetricCard label="Expires after 6 months" :value="money(page.props.metrics.sales.warranty_exposure.after_six_months)" /></div></section>
            <div class="grid gap-5 lg:grid-cols-2"><section class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm"><h2 class="mb-5 font-bold">Units by vehicle category</h2><HorizontalBars :rows="page.props.metrics.sales.categories" /></section><section class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm"><h2 class="mb-5 font-bold">Units by fuel type</h2><HorizontalBars :rows="page.props.metrics.sales.fuel_types" /></section></div>
            <section class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm"><h2 class="border-b border-slate-200 px-5 py-4 font-bold">Salespeople ranked by units</h2><div class="overflow-x-auto"><table class="w-full text-sm"><thead class="bg-slate-50 text-left text-xs uppercase text-slate-500"><tr><th class="px-5 py-3">Salesperson</th><th class="px-3 py-3 text-right">Units</th><th class="px-3 py-3 text-right">Revenue</th><th class="px-5 py-3 text-right">Avg profit</th></tr></thead><tbody class="divide-y divide-slate-100"><tr v-for="row in page.props.metrics.sales.salespeople" :key="row.id"><td class="px-5 py-3 font-semibold">{{ row.name }}</td><td class="px-3 py-3 text-right">{{ row.units }}</td><td class="px-3 py-3 text-right">{{ money(row.revenue) }}</td><td class="px-5 py-3 text-right">{{ money(row.average_profit) }}</td></tr></tbody></table></div></section>
            <div class="grid gap-5 xl:grid-cols-2"><section v-for="ranking in [{ title: 'Best sales by actual net profit', rows: page.props.metrics.sales.best_sales }, { title: 'Lowest sales by actual net profit', rows: page.props.metrics.sales.worst_sales }]" :key="ranking.title" class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm"><h2 class="border-b border-slate-200 px-5 py-4 font-bold">{{ ranking.title }}</h2><div class="divide-y divide-slate-100"><Link v-for="sale in ranking.rows" :key="sale.id" :href="sale.url" class="flex justify-between gap-3 px-5 py-3 hover:bg-slate-50"><span><b>{{ sale.registration }}</b><small class="block text-slate-500">{{ sale.vehicle }} · {{ sale.salesperson }}</small></span><b class="tabular-nums" :class="sale.actual_net_profit < 0 ? 'text-red-700' : 'text-slate-900'">{{ money(sale.actual_net_profit) }}</b></Link></div></section></div>
        </div>

        <div v-else-if="activeTab === 'service'" class="mt-5 space-y-6">
            <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-5"><MetricCard label="Service revenue" :value="money(page.props.metrics.service.total_revenue)" :icon="Wrench" /><MetricCard label="Labour sales" :value="money(page.props.metrics.service.labour_sales)" /><MetricCard label="Job card parts" :value="money(page.props.metrics.service.job_card_part_sales)" /><MetricCard label="Counter parts" :value="money(page.props.metrics.service.counter_part_sales)" :detail="targetDetail('counter_part_sales')" /><MetricCard label="Counter parts margin" :value="`${decimal(page.props.metrics.service.counter_part_margin)}%`" /><MetricCard label="Future earnings" :value="money(page.props.metrics.service.future_earnings)" :detail="`${page.props.metrics.service.active_job_cards} active job cards`" /></section>
            <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4"><MetricCard label="Hours sold" :value="decimal(page.props.metrics.service.hours_sold)" :detail="targetDetail('hours_sold')" /><MetricCard label="Parts per hour" :value="money(page.props.metrics.service.parts_per_hour)" :detail="targetDetail('parts_per_hour')" /><MetricCard label="Recovery rate" :value="money(page.props.metrics.service.recovery_rate)" :detail="targetDetail('labour_rate')" /><MetricCard label="Hours per job card" :value="decimal(page.props.metrics.service.hours_per_job)" /><MetricCard label="Efficiency" :value="`${decimal(page.props.metrics.service.efficiency)}%`" :detail="targetDetail('efficiency')" /><MetricCard label="Productivity" :value="`${decimal(page.props.metrics.service.productivity)}%`" :detail="targetDetail('productivity')" /><MetricCard label="Utilisation" :value="`${decimal(page.props.metrics.service.utilisation)}%`" :detail="targetDetail('utilisation')" /><MetricCard label="Capacity utilisation" :value="`${decimal(page.props.metrics.service.capacity_utilisation)}%`" :detail="targetDetail('capacity_utilisation')" /></section>
            <section class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                <h2 class="border-b border-slate-200 px-5 py-4 font-bold">Closed pipeline breakdown · ranked by hours</h2>
                <div class="overflow-x-auto"><table class="w-full text-sm">
                    <thead class="bg-slate-50 text-left text-xs uppercase text-slate-500"><tr><th class="px-5 py-3">Closed pipeline</th><th class="px-3 py-3 text-right">Job cards</th><th class="px-3 py-3 text-right">Hours</th><th class="px-3 py-3 text-right">Share</th><th class="px-3 py-3 text-right">Labour</th><th class="px-3 py-3 text-right">Parts</th><th class="px-5 py-3 text-right">Recon</th></tr></thead>
                    <tbody class="divide-y divide-slate-100"><tr v-for="row in page.props.metrics.service.closed_pipeline.rows" :key="row.name"><td class="px-5 py-3 font-semibold">{{ row.name }}</td><td class="px-3 py-3 text-right">{{ row.jobs }}</td><td class="px-3 py-3 text-right">{{ decimal(row.hours) }}</td><td class="px-3 py-3 text-right">{{ decimal(row.hours_percent) }}%</td><td class="px-3 py-3 text-right">{{ money(row.labour) }}</td><td class="px-3 py-3 text-right">{{ money(row.parts) }}</td><td class="px-5 py-3 text-right">{{ money(row.reconditioning) }}</td></tr>
                    <tr v-if="page.props.metrics.service.closed_pipeline.rows.length" class="bg-slate-50 font-bold"><td class="px-5 py-3">Total</td><td class="px-3 py-3 text-right">{{ page.props.metrics.service.closed_pipeline.totals.jobs }}</td><td class="px-3 py-3 text-right">{{ decimal(page.props.metrics.service.closed_pipeline.totals.hours) }}</td><td class="px-3 py-3 text-right">{{ page.props.metrics.service.closed_pipeline.totals.hours > 0 ? '100%' : '0%' }}</td><td class="px-3 py-3 text-right">{{ money(page.props.metrics.service.closed_pipeline.totals.labour) }}</td><td class="px-3 py-3 text-right">{{ money(page.props.metrics.service.closed_pipeline.totals.parts) }}</td><td class="px-5 py-3 text-right">{{ money(page.props.metrics.service.closed_pipeline.totals.reconditioning) }}</td></tr></tbody>
                </table><p v-if="!page.props.metrics.service.closed_pipeline.rows.length" class="px-5 py-8 text-center text-sm text-slate-500">No closed job cards in this period.</p></div>
            </section>
            <section class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm"><h2 class="border-b border-slate-200 px-5 py-4 font-bold">Technicians ranked by hours sold</h2><div class="overflow-x-auto"><table class="w-full text-sm"><thead class="bg-slate-50 text-left text-xs uppercase text-slate-500"><tr><th class="px-5 py-3">Technician</th><th class="px-3 py-3 text-right">Hours sold</th><th class="px-3 py-3 text-right">Clocked</th><th class="px-3 py-3 text-right">Job cards</th><th class="px-5 py-3 text-right">Productivity</th></tr></thead><tbody class="divide-y divide-slate-100"><tr v-for="row in page.props.metrics.service.technicians" :key="row.id"><td class="px-5 py-3 font-semibold">{{ row.name }}</td><td class="px-3 py-3 text-right">{{ decimal(row.hours_sold) }}</td><td class="px-3 py-3 text-right">{{ decimal(row.hours_clocked) }}</td><td class="px-3 py-3 text-right">{{ row.job_cards }}</td><td class="px-5 py-3 text-right">{{ decimal(row.productivity) }}%</td></tr></tbody></table></div></section>
        </div>

        <div v-else class="mt-5 space-y-6">
            <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4"><MetricCard label="Total stock cost" :value="money(page.props.metrics.stock.total_cost_net)" :detail="targetDetail('stock_value')" :icon="CarFront" /><MetricCard label="Units in stock" :value="page.props.metrics.stock.units" /><MetricCard label="Cars advertised" :value="page.props.metrics.stock.advertised" /><MetricCard label="Stocking balance" :value="money(page.props.metrics.stock.stocking_balance)" /><MetricCard label="Awaiting invoice" :value="page.props.metrics.stock.awaiting_invoice" :detail="`${money(page.props.metrics.stock.awaiting_invoice_turnover)} cost value`" tone="warning" /><MetricCard label="Average days in stock" :value="decimal(page.props.metrics.stock.average_days)" :icon="Clock3" /><MetricCard label="Stock equity" :value="money(page.props.metrics.stock.equity)" :detail="`${page.props.metrics.stock.equity_percent}% equity`" /><MetricCard label="Pricing checks" :value="`${page.props.metrics.stock.price_check_red} / ${page.props.metrics.stock.price_check_orange}`" detail="Red / orange" :icon="Gauge" /></section>
            <section class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm"><h2 class="border-b border-slate-200 px-5 py-4 font-bold">Vehicles flagged for price review</h2><div class="divide-y divide-slate-100"><Link v-for="vehicle in page.props.metrics.stock.flagged_vehicles" :key="vehicle.id" :href="vehicle.url" class="flex items-center justify-between gap-3 px-5 py-3 hover:bg-slate-50"><span><b>{{ vehicle.registration }}</b><small class="ml-2 text-slate-500">{{ vehicle.vehicle }}</small></span><span class="rounded px-2 py-1 text-xs font-bold uppercase" :class="vehicle.status === 'red' ? 'bg-red-50 text-red-700' : 'bg-amber-50 text-amber-700'">{{ vehicle.status }} · {{ vehicle.days_since_check ?? 'Never' }} days</span></Link><p v-if="!page.props.metrics.stock.flagged_vehicles.length" class="px-5 py-8 text-center text-sm text-slate-500">No vehicles currently flagged.</p></div></section>
        </div>
    </DealerLayout>
</template>
