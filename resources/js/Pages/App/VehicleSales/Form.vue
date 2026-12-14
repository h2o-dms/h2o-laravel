<script setup lang="ts">
import RecentContacts from '../../../Components/RecentContacts.vue';
import { useUnsavedChanges } from '../../../composables/useUnsavedChanges';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { ArrowLeft, ArrowRight, Calculator, CarFront, CirclePlus, CreditCard, Plus, Save, Search, Trash2 } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import VehicleTradeInEditor from '../../../Components/VehicleTradeInEditor.vue';
import DealerLayout from '../../../Layouts/DealerLayout.vue';
import { http } from '../../../http';
import { customFieldValues } from '../../../types/custom-fields';
import type { AppPageProps } from '../../../types/page';
import type { TradeInSetup, TradeInVehicleFormData } from '../../../types/vehicle-form';

interface Vehicle { id:number; registration:string|null; stock_number:number|null; display_name:string; sticker_price:string|number; purchase_price:string|number; first_registration:string|null }
interface Match { id:number; name:string; email:string|null; phone:string|null }
interface Option { id:number; name:string; rate?:string|number; scheme?:string }
interface Workflow { status:string; status_label:string; next_status:string|null; next_label:string|null }
interface Charge { key:string; description:string; net_amount:string; vat_type_id:number|null; vat_rate:string }
interface Accessory { lineId:number|null; partId?:number; name?:string; qty:string; amount:string; vatRate:string }
interface AccessoryOption { lineId:number; partId:number; name:string; qty:string; amount:string; vatRate:string; job:string|number }
interface SalePrefill { company:string|null; id:number; customer_id:number|null; customer_name:string; customer_email:string|null; customer_phone:string|null; salesperson_id:number|null; vat_type_id:number|null; status:string; sale_date:string; expected_date:string|null; retail_price:string; sales_invoice:string; discount:string; finance_subsidy:string; odometer:string|null; odometer_type:string; warranty_expiry:string|null; key_terms:string|null; payment_partner_id:number|null; finance_details:Record<string,string|number|null>; charges:Omit<Charge,'key'>[]; accessories:Accessory[] }
interface FinancialPreview { invoice_net:string; invoice_vat:string; invoice_gross:string; purchase_net:string; total_cost_net:string; vehicle_output_vat:string; accounting_gross_profit:string; accounting_net_profit:string; actual_net_profit:string; finance_subsidy:string; profit_including_finance_subsidy:string }

const props=defineProps<{locations:string[];mode:'create'|'edit';vehicle:Vehicle;sale:SalePrefill|null;workflow:Workflow;salespeople:Option[];vat_types:Option[];payment_partners:Option[];trade_in:TradeInSetup;action:string;customer_matches_url:string;financial_preview_url:string;can_view_profit:boolean;accessory_options:AccessoryOption[]}>();
const page=usePage<AppPageProps>();
const makeCharge=(value?:Partial<Charge>):Charge=>({key:crypto.randomUUID(),description:'',net_amount:'0.00',vat_type_id:null,vat_rate:'23.00',...value});
const initialTradeVehicle=():TradeInVehicleFormData=>({
    ...props.trade_in.vehicle,
    import_data:{...(props.trade_in.vehicle.import_data||{})},
    custom_fields:customFieldValues(props.trade_in.custom_fields),
});
const form=useForm({
    company:props.sale?.company||'',
    customer_id:props.sale?.customer_id||null as number|null,
    salesperson_id:props.sale?.salesperson_id||page.props.auth.user?.id||null as number|null,
    vat_type_id:props.sale?.vat_type_id||props.vat_types[0]?.id||null as number|null,
    status:props.sale?.status||'awaiting invoice',sale_date:props.sale?.sale_date||new Date().toISOString().slice(0,10),expected_date:props.sale?.expected_date||'',
    retail_price:String(props.sale?.retail_price??props.vehicle.sticker_price??'0.00'),discount:String(props.sale?.discount??'0.00'),finance_subsidy:String(props.sale?.finance_subsidy??'0.00'),
    odometer:props.sale?.odometer||'',odometer_type:props.sale?.odometer_type||'km',warranty_expiry:props.sale?.warranty_expiry||'',key_terms:props.sale?.key_terms||'',
    payment_partner_id:props.sale?.payment_partner_id||null as number|null,
    finance_details:{finance_type:props.sale?.finance_details.finance_type||'',repayment:props.sale?.finance_details.repayment||'',term:props.sale?.finance_details.term||'',apr:props.sale?.finance_details.apr||'',buy_back:props.sale?.finance_details.buy_back||'',settlement:props.sale?.finance_details.settlement||'',cash_deposit:props.sale?.finance_details.cash_deposit||'',bank_reference_number:props.sale?.finance_details.bank_reference_number||''},
    has_trade_in:props.trade_in.enabled,trade_in_vehicle:initialTradeVehicle(),charges:props.sale?.charges.map(value=>makeCharge(value))||[], accessories:props.sale?.accessories.map(row=>({...row}))||[] as Accessory[],
});
const customerQuery=ref(props.sale?.customer_name||'');const customerMatches=ref<Match[]>([]);const customerOpen=ref(false);let customerTimer:number|undefined;
watch(customerQuery,value=>{if(form.customer_id)return;clearTimeout(customerTimer);if(value.trim().length<2){customerMatches.value=[];return;}customerTimer=window.setTimeout(async()=>{const response=await fetch(`${props.customer_matches_url}?search=${encodeURIComponent(value.trim())}`);customerMatches.value=(await response.json()).customers;customerOpen.value=true;},200);});
const customerDetails = ref({ email: props.sale?.customer_email, phone: props.sale?.customer_phone });
const chooseCustomer=(item:Match):void=>{form.customer_id=item.id;customerQuery.value=item.name;customerDetails.value=item;customerOpen.value=false;};
const invalidateCustomer=():void=>{form.customer_id=null;customerDetails.value={email:null,phone:null};};
const selectedVat=computed(()=>props.vat_types.find(item=>item.id===form.vat_type_id));
const vehicleGross=computed(()=>Math.max(0,Number(form.retail_price||0)-Number(form.discount||0)));
const chargeAmounts=computed(()=>[
    ...form.charges.map(row=>({net:Math.round(Number(row.net_amount||0)*100),rate:Number(row.vat_rate||0)})),
    ...form.accessories.map(row=>({net:Math.round(Math.round(Number(row.amount||0)*100)*Math.round(Number(row.qty||0)*1000)/1000),rate:Number(row.vatRate||0)})),
]);
const chargesNet=computed(()=>chargeAmounts.value.reduce((sum,row)=>sum+row.net,0)/100);
const chargesVat=computed(()=>chargeAmounts.value.reduce((sum,row)=>sum+Math.round(row.net*Math.round(row.rate*100)/10000),0)/100);
const invoiceGross=computed(()=>vehicleGross.value+chargesNet.value+chargesVat.value);
const tradeAllowance=computed(()=>form.has_trade_in?Number(form.trade_in_vehicle.purchase_price||0):0);
const estimatedBalance=computed(()=>invoiceGross.value-tradeAllowance.value);
const backUrl=computed(()=>props.mode==='edit'?`/app/vehicle-sales/${props.sale?.id}`:`/app/vehicles/${props.vehicle.id}`);
const advanceLabel=computed(()=>props.workflow.next_status==='sold'?'Complete invoice':'Save for approval');
const statusClass=computed(()=>({
    'awaiting invoice':'border-amber-200 bg-amber-50 text-amber-800',
    'awaiting approval':'border-sky-200 bg-sky-50 text-sky-800',
}[props.workflow.status]||'border-slate-200 bg-slate-50 text-slate-700'));
const money=(value:number):string=>new Intl.NumberFormat('en-IE',{style:'currency',currency:page.props.dealer?.currency||'EUR'}).format(value);
const financialPreview=ref<FinancialPreview|null>(null);
const previewLoading=ref(false);
const previewError=ref('');
let previewTimer:number|undefined;
let previewRequest=0;
const loadFinancialPreview=async():Promise<void>=>{
    if(!props.can_view_profit||!form.sale_date||!form.vat_type_id||Number(form.discount)>Number(form.retail_price)){financialPreview.value=null;return;}
    const request=++previewRequest;
    previewLoading.value=true;
    previewError.value='';
    try{
        const response=await http<{financial:FinancialPreview}>(props.financial_preview_url,{
            method:'POST',
            body:JSON.stringify({
                sale_date:form.sale_date,
                vat_type_id:form.vat_type_id,
                retail_price:form.retail_price,
                discount:form.discount,
                finance_subsidy:form.finance_subsidy,
                charges:form.charges.map(charge=>({net_amount:charge.net_amount,vat_rate:charge.vat_rate})), accessories:form.accessories,
            }),
        });
        if(request===previewRequest)financialPreview.value=response.financial;
    }catch{
        if(request===previewRequest){financialPreview.value=null;previewError.value='Profit calculations could not be refreshed.';}
    }finally{
        if(request===previewRequest)previewLoading.value=false;
    }
};
watch(()=>JSON.stringify({sale_date:form.sale_date,vat_type_id:form.vat_type_id,retail_price:form.retail_price,discount:form.discount,finance_subsidy:form.finance_subsidy,charges:form.charges.map(({net_amount,vat_rate})=>({net_amount,vat_rate})),accessories:form.accessories}),()=>{
    window.clearTimeout(previewTimer);
    previewTimer=window.setTimeout(loadFinancialPreview,250);
},{immediate:true});
const chooseAccessory=(row:Accessory):void=>{const option=props.accessory_options.find(item=>item.lineId===row.lineId);if(option)Object.assign(row,option);};
const availableAccessories=(row:Accessory):AccessoryOption[]=>props.accessory_options.filter(item=>item.lineId===row.lineId||!form.accessories.some(other=>other.lineId===item.lineId));
const addCharge = (): void => {
    const standardVat = props.vat_types.find((option) => Number(option.rate) === 23 && option.scheme === 'qualifying')
        ?? props.vat_types.find((option) => Number(option.rate) === 23);
    form.charges.push(makeCharge({ vat_type_id: standardVat?.id ?? null, vat_rate: '23.00' }));
};
const selectChargeVat=(charge:Charge):void=>{const vat=props.vat_types.find(item=>item.id===charge.vat_type_id);charge.vat_rate=String(vat?.rate||'0.00');};
const removeTradeIn=():void=>{if(form.trade_in_vehicle.id&&!window.confirm('Remove this trade-in from the sale? The draft vehicle will be archived.'))return;form.has_trade_in=false;};
const submit=(status:string=props.workflow.status):void=>{
    form.status=status;
    props.mode==='edit'?form.put(props.action):form.post(props.action);
};
useUnsavedChanges(form);
</script>

<template>
    <Head :title="mode==='edit'?'Edit Vehicle Sale':'Sell Vehicle'" />
    <DealerLayout>
        <Link :href="backUrl" class="inline-flex items-center gap-2 text-sm font-semibold text-h2o-800"><ArrowLeft :size="17" /> Back</Link>
        <div class="mt-3"><div class="text-xs font-bold uppercase text-h2o-700">Sales / Vehicle Sales</div><h1 class="mt-1 text-2xl font-bold text-slate-950">{{ mode==='edit'?'Edit vehicle sale':'Sell vehicle' }}</h1></div>
        <form class="mt-6 space-y-5" @submit.prevent="submit()">
            <section class="rounded-lg border border-slate-200 bg-white shadow-sm">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-5 py-4">
                    <div class="flex items-center gap-3"><CarFront :size="20" class="text-h2o-800" /><div><h2 class="font-bold text-slate-900">{{ vehicle.display_name }}</h2><p class="mt-1 text-xs text-slate-500">Stock {{ vehicle.stock_number || '—' }} · Purchase {{ money(Number(vehicle.purchase_price)) }}</p></div></div>
                    <Link :href="`/app/vehicles/${vehicle.id}`" class="rounded-md border border-slate-300 bg-slate-50 px-2 py-1 text-sm font-bold uppercase tracking-wide text-h2o-900 hover:underline">{{ vehicle.registration || 'Open vehicle' }}</Link>
                </div>
                <div class="grid gap-5 p-5 sm:grid-cols-2 xl:grid-cols-4">
                    <div class="relative sm:col-span-2">
                        <label for="sale-customer" class="h2o-label">Customer</label>
                        <div class="relative mt-1"><Search class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" :size="17"/><input id="sale-customer" v-model="customerQuery" required autocomplete="off" class="h2o-field w-full pl-9" placeholder="Search active customers" @input="invalidateCustomer"></div>
                        <div v-if="customerOpen&&!form.customer_id" class="absolute z-30 mt-1 max-h-60 w-full overflow-auto rounded-md border border-slate-200 bg-white p-1 shadow-xl"><button v-for="item in customerMatches" :key="item.id" type="button" class="block w-full rounded px-3 py-2 text-left hover:bg-h2o-50" @mousedown.prevent="chooseCustomer(item)"><strong class="block text-sm">{{ item.name }}</strong><span class="text-xs text-slate-500">{{ item.email||item.phone }}</span></button></div>
                        <div v-if="form.customer_id" class="mt-2 rounded-md border border-slate-200 bg-slate-50 px-3 py-2 text-sm">
                            <p v-if="customerDetails.email || customerDetails.phone" class="break-all text-slate-600">{{ [customerDetails.email, customerDetails.phone].filter(Boolean).join(' · ') }}</p>
                            <a v-if="page.props.auth.can.create_contacts" :href="`/app/contacts/${form.customer_id}/edit`" target="_blank" rel="noopener" class="font-semibold text-h2o-800 underline">Edit contact (new tab)</a>
                        </div>
                        <RecentContacts v-if="!form.customer_id" :url="customer_matches_url" result="customers" label="Recent customers" @choose="contact => chooseCustomer(contact as Match)" /><span v-if="form.errors.customer_id" class="h2o-error">{{ form.errors.customer_id }}</span>
                    </div>
                    <div><label class="h2o-label">Salesperson</label><select v-model="form.salesperson_id" required class="h2o-field mt-1 w-full"><option :value="null">Select salesperson</option><option v-for="item in salespeople" :key="item.id" :value="item.id">{{ item.name }}</option></select><span v-if="form.errors.salesperson_id" class="h2o-error">{{ form.errors.salesperson_id }}</span><p v-if="!salespeople.length" class="mt-1 text-sm text-slate-600">Add a Sales Manager or Sales Executive in Manage → Users before saving a sale.</p></div>
                    <div>
                        <label class="h2o-label">Status</label>
                        <div class="mt-2">
                            <span class="inline-flex rounded-full border px-2.5 py-1 text-xs font-semibold" :class="statusClass">{{ workflow.status_label }}</span>
                        </div>
                        <span v-if="form.errors.status" class="h2o-error">{{ form.errors.status }}</span>
                    </div>
                    <div>
                        <label for="vehicle-sale-date" class="h2o-label">Sale date</label>
                        <input id="vehicle-sale-date" v-model="form.sale_date" type="date" required class="h2o-field mt-1 w-full" :aria-invalid="Boolean(form.errors.sale_date)" :aria-describedby="form.errors.sale_date ? 'vehicle-sale-date-error' : undefined">
                        <p v-if="form.errors.sale_date" id="vehicle-sale-date-error" class="h2o-error mt-1" role="alert">{{ form.errors.sale_date }}</p>
                    </div>
                    <div><label class="h2o-label">Expected date</label><input v-model="form.expected_date" type="date" class="h2o-field mt-1 w-full"></div>
                    <div><label class="h2o-label">Date of first registration</label><input :value="vehicle.first_registration || ''" type="date" readonly class="h2o-field mt-1 w-full bg-slate-50 text-slate-600"></div>
                    <div><label class="h2o-label">VAT type</label><select v-model="form.vat_type_id" required class="h2o-field mt-1 w-full"><option v-for="item in vat_types" :key="item.id" :value="item.id">{{ item.name }} · {{ item.scheme }} {{ item.rate }}%</option></select><p class="mt-1 text-xs text-slate-500">{{ selectedVat?.scheme==='margin'?'Margin VAT is fixed from the fiscal sale date.':'VAT uses the selected registered rate.' }}</p></div>
                    <div><label class="h2o-label">Odometer</label><div class="mt-1 flex"><input v-model="form.odometer" type="number" min="0" class="h2o-field min-w-0 flex-1 rounded-r-none"><select v-model="form.odometer_type" class="h2o-field w-24 rounded-l-none border-l-0"><option value="km">km</option><option value="miles">miles</option></select></div></div><div><label for="sale-warranty-expiry" class="h2o-label">Warranty expiry</label><input id="sale-warranty-expiry" v-model="form.warranty_expiry" type="date" :class="{ 'border-red-400 bg-red-50': !form.warranty_expiry }" :aria-describedby="!form.warranty_expiry ? 'sale-warranty-hint' : undefined" class="h2o-field mt-1 w-full"><p v-if="!form.warranty_expiry" id="sale-warranty-hint" class="mt-1 text-xs text-red-700">Warranty expiry has not been set.</p></div>
                </div>
            </section>

            <section class="rounded-lg border border-slate-200 bg-white shadow-sm">
                <div class="flex items-center gap-3 border-b border-slate-200 px-5 py-4"><Calculator :size="20" class="text-h2o-800"/><div><h2 class="font-bold text-slate-900">Sale values</h2><p class="text-xs text-slate-500">The server recalculates and stores the complete financial snapshot.</p></div></div>
                <div class="grid gap-5 p-5 sm:grid-cols-2 xl:grid-cols-4">
                    <div><label class="h2o-label">Retail price</label><input v-model="form.retail_price" type="number" min="0" step="0.01" required class="h2o-field mt-1 w-full"><p class="mt-1 text-xs text-slate-500">Gross advertised price before discount.</p></div>
                    <div><label class="h2o-label">Discount</label><input v-model="form.discount" type="number" min="0" step="0.01" required class="h2o-field mt-1 w-full"><span v-if="form.errors.discount" class="h2o-error">{{ form.errors.discount }}</span></div>
                    <div><label class="h2o-label" title="Vehicle price minus discount plus charges and accessories, including their VAT.">Sales Invoice</label><input :value="invoiceGross.toFixed(2)" type="number" readonly class="h2o-field mt-1 w-full bg-slate-50 font-semibold text-slate-700"><p class="mt-1 text-xs text-slate-500">Retail price minus discount plus additional charges.</p></div>
                    <div><label class="h2o-label">Finance subsidy</label><input v-model="form.finance_subsidy" type="number" min="0" step="0.01" required class="h2o-field mt-1 w-full"></div>
                </div>
                <div class="border-t border-slate-200 px-5 py-4"><div class="flex items-center justify-between"><div><h3 class="font-bold text-slate-900">Additional charges</h3><p class="text-xs text-slate-500">Each charge carries its own net amount and VAT.</p></div><button type="button" class="h2o-button-secondary" @click="addCharge"><CirclePlus :size="17"/> Add charge</button></div><div class="mt-4 space-y-3"><div v-for="(charge,index) in form.charges" :key="charge.key" class="grid gap-3 rounded-md bg-slate-50 p-3 sm:grid-cols-[1fr_10rem_13rem_3rem]"><input v-model="charge.description" required maxlength="255" class="h2o-field" placeholder="Description"><input v-model="charge.net_amount" required type="number" min="0" step="0.01" class="h2o-field" placeholder="Net amount"><select v-model="charge.vat_type_id" class="h2o-field" @change="selectChargeVat(charge)"><option :value="null">Manual VAT {{ charge.vat_rate }}%</option><option v-for="item in vat_types" :key="item.id" :value="item.id">{{ item.name }} · {{ item.rate }}%</option></select><button type="button" class="grid size-10 place-items-center text-red-600" title="Remove charge" @click="form.charges.splice(index,1)"><Trash2 :size="18"/></button></div></div></div>
                <div class="border-t border-slate-200 px-5 py-4">
                    <div class="flex flex-wrap items-center justify-between gap-3"><div><h3 class="font-bold text-slate-900">Accessories</h3><p class="text-xs text-slate-500">Parts from closed job cards on this vehicle. Defaults use retail price and VAT; stock was already charged by the job card.</p></div><button type="button" class="h2o-button-secondary" :disabled="form.accessories.length >= accessory_options.length" @click="form.accessories.push({lineId:null,qty:'1',amount:'0.00',vatRate:'23.00'})"><CirclePlus :size="17" /> Add accessory</button></div>
                    <div v-for="(row,index) in form.accessories" :key="index" class="mt-3 grid gap-3 rounded bg-slate-50 p-3 sm:grid-cols-2 xl:grid-cols-[2fr_6rem_8rem_7rem_auto]">
                        <label class="min-w-0"><span class="h2o-label">Part</span><select v-model="row.lineId" required class="h2o-field mt-1 w-full" @change="chooseAccessory(row)"><option :value="null">Choose part</option><option v-for="option in availableAccessories(row)" :key="option.lineId" :value="option.lineId">{{ option.name }} · Job #{{ option.job }}</option><option v-if="row.lineId && !accessory_options.some(option=>option.lineId===row.lineId)" :value="row.lineId">{{ row.name || 'Unavailable accessory' }}</option></select></label>
                        <label><span class="h2o-label">Qty</span><input v-model="row.qty" required type="number" min="0.001" step="0.001" class="h2o-field mt-1 w-full"></label>
                        <label><span class="h2o-label">Unit ex VAT</span><input v-model="row.amount" required type="number" min="0" step="0.01" class="h2o-field mt-1 w-full"></label>
                        <label><span class="h2o-label">VAT %</span><input v-model="row.vatRate" required type="number" min="0" max="100" step="0.01" class="h2o-field mt-1 w-full"></label>
                        <button type="button" class="mt-5 grid size-10 place-items-center text-red-700" aria-label="Remove accessory" @click="form.accessories.splice(index,1)"><Trash2 :size="18" /></button>
                    </div>
                    <p v-for="(message,path) in form.errors" :key="path" v-show="String(path).startsWith('accessories')" class="mt-2 text-sm text-red-700" role="alert">{{ message }}</p>
                </div>
                <div class="flex justify-end border-t border-slate-200 bg-slate-50 px-5 py-4"><dl class="grid w-full max-w-sm grid-cols-2 gap-2 text-sm"><dt class="text-slate-500">Vehicle after discount</dt><dd class="text-right font-semibold">{{ money(vehicleGross) }}</dd><dt class="text-slate-500">Charges net</dt><dd class="text-right font-semibold">{{ money(chargesNet) }}</dd><dt class="text-slate-500">Charges VAT</dt><dd class="text-right font-semibold">{{ money(chargesVat) }}</dd><template v-if="form.has_trade_in"><dt class="text-slate-500">Less trade-in allowance</dt><dd class="text-right font-semibold">-{{ money(tradeAllowance) }}</dd></template><dt class="border-t pt-2 font-bold">{{ form.has_trade_in?'Balance after trade-in':'Sales Invoice' }}</dt><dd class="border-t pt-2 text-right text-lg font-bold">{{ money(form.has_trade_in?estimatedBalance:invoiceGross) }}</dd></dl></div>
                <div v-if="can_view_profit" class="border-t border-slate-200 px-5 py-5">
                    <div class="flex items-center justify-between gap-4"><div><h3 class="font-bold text-slate-900">Profit calculations</h3><p class="text-xs text-slate-500">Live preview using the same calculation saved by the server.</p></div><span v-if="previewLoading" class="text-xs font-semibold text-slate-500">Refreshing...</span></div>
                    <p v-if="previewError" class="mt-3 text-sm font-semibold text-red-700">{{ previewError }}</p>
                    <dl v-else-if="financialPreview" class="mt-4 grid gap-px overflow-hidden rounded-md border border-slate-200 bg-slate-200 sm:grid-cols-2 xl:grid-cols-4">
                        <div class="bg-white p-4"><dt class="text-xs font-bold uppercase text-slate-500">Invoice price ex VAT</dt><dd class="mt-1 text-lg font-bold">{{ money(Number(financialPreview.invoice_net)) }}</dd></div>
                        <div class="bg-white p-4"><dt class="text-xs font-bold uppercase text-slate-500">Invoice VAT</dt><dd class="mt-1 text-lg font-bold">{{ money(Number(financialPreview.invoice_vat)) }}</dd></div>
                        <div class="bg-white p-4"><dt class="text-xs font-bold uppercase text-slate-500">Purchase ex VAT</dt><dd class="mt-1 text-lg font-bold">{{ money(Number(financialPreview.purchase_net)) }}</dd></div>
                        <div class="bg-white p-4"><dt class="text-xs font-bold uppercase text-slate-500">Other costs ex VAT</dt><dd class="mt-1 text-lg font-bold">{{ money(Math.max(0, Number(financialPreview.total_cost_net) - Number(financialPreview.purchase_net))) }}</dd></div>
                        <div class="bg-white p-4"><dt class="text-xs font-bold uppercase text-slate-500">Accounting gross profit</dt><dd class="mt-1 text-lg font-bold" :class="Number(financialPreview.accounting_gross_profit)<0?'text-red-700':'text-slate-950'">{{ money(Number(financialPreview.accounting_gross_profit)) }}</dd></div>
                        <div class="bg-white p-4"><dt class="text-xs font-bold uppercase text-slate-500">Accounting net profit</dt><dd class="mt-1 text-lg font-bold" :class="Number(financialPreview.accounting_net_profit)<0?'text-red-700':'text-slate-950'">{{ money(Number(financialPreview.accounting_net_profit)) }}</dd></div>
                        <div class="bg-white p-4"><dt class="text-xs font-bold uppercase text-slate-500">Actual net profit</dt><dd class="mt-1 text-lg font-bold" :class="Number(financialPreview.actual_net_profit)<0?'text-red-700':'text-slate-950'">{{ money(Number(financialPreview.actual_net_profit)) }}</dd></div>
                        <div class="bg-white p-4"><dt class="text-xs font-bold uppercase text-slate-500">Profit including finance subsidy</dt><dd class="mt-1 text-lg font-bold" :class="Number(financialPreview.profit_including_finance_subsidy)<0?'text-red-700':'text-slate-950'">{{ money(Number(financialPreview.profit_including_finance_subsidy)) }}</dd></div>
                    </dl>
                </div>
            </section>

            <section class="rounded-lg border border-slate-200 bg-white shadow-sm"><div class="flex items-center gap-3 border-b border-slate-200 px-5 py-4"><CreditCard :size="20" class="text-h2o-800"/><h2 class="font-bold text-slate-900">Payment</h2></div><div class="grid gap-5 p-5 sm:grid-cols-2 xl:grid-cols-4"><div class="sm:col-span-2"><label class="h2o-label">Finance partner</label><select v-model="form.payment_partner_id" class="h2o-field mt-1 w-full"><option :value="null">No finance partner</option><option v-for="item in payment_partners" :key="item.id" :value="item.id">{{ item.name }}</option></select></div><template v-if="form.payment_partner_id"><div><label class="h2o-label">Finance type</label><input v-model="form.finance_details.finance_type" class="h2o-field mt-1 w-full"></div><div><label class="h2o-label">Repayment</label><input v-model="form.finance_details.repayment" type="number" min="0" step="0.01" class="h2o-field mt-1 w-full"></div><div><label class="h2o-label">Term (months)</label><input v-model="form.finance_details.term" type="number" min="1" class="h2o-field mt-1 w-full"></div><div><label class="h2o-label">APR %</label><input v-model="form.finance_details.apr" type="number" min="0" step="0.01" class="h2o-field mt-1 w-full"></div><div><label class="h2o-label">Buy back</label><input v-model="form.finance_details.buy_back" type="number" min="0" step="0.01" class="h2o-field mt-1 w-full"></div><div><label class="h2o-label">Settlement</label><input v-model="form.finance_details.settlement" type="number" min="0" step="0.01" class="h2o-field mt-1 w-full"></div><div><label class="h2o-label">Cash deposit</label><input v-model="form.finance_details.cash_deposit" type="number" min="0" step="0.01" class="h2o-field mt-1 w-full"></div><div><label class="h2o-label">Bank reference</label><input v-model="form.finance_details.bank_reference_number" class="h2o-field mt-1 w-full"></div></template><div class="sm:col-span-2 xl:col-span-4"><label class="h2o-label">Key terms</label><textarea v-model="form.key_terms" rows="3" maxlength="2000" class="h2o-field mt-1 w-full"></textarea></div></div></section>

            <label v-if="locations.length" class="block"><span class="h2o-label">Location</span><select v-model="form.company" class="h2o-field mt-1 w-full"><option value="">Main</option><option v-for="location in locations" :key="location" :value="location">{{ location }}</option></select><span v-if="form.errors.company" class="h2o-error">{{ form.errors.company }}</span></label>
            <VehicleTradeInEditor v-if="form.has_trade_in" v-model="form.trade_in_vehicle" :options="trade_in.options" :motorcheck="trade_in.motorcheck" :custom-fields="trade_in.custom_fields" :customer-name="customerQuery" :max-allowance="vehicleGross" :errors="form.errors" @remove="removeTradeIn" />
            <section v-else class="rounded-lg border border-dashed border-slate-300 bg-white p-5"><div class="flex flex-wrap items-center justify-between gap-4"><div><h2 class="font-bold text-slate-900">Trade-in vehicle</h2><p class="mt-1 text-sm text-slate-500">No vehicle is being received as part of this sale.</p></div><button type="button" class="h2o-button-secondary" @click="form.has_trade_in=true"><Plus :size="18"/> Add trade-in</button></div></section>
            <div class="sticky bottom-3 z-10 flex flex-wrap gap-3 rounded-lg border border-slate-200 bg-white/95 p-4 shadow-lg backdrop-blur">
                <button type="submit" :class="workflow.next_status ? 'h2o-button-secondary' : 'h2o-button-primary'" :disabled="form.processing">
                    <Save :size="18" />
                    {{ form.processing ? 'Saving...' : mode === 'create' ? 'Send to awaiting invoice' : 'Save changes' }}
                </button>
                <button v-if="mode === 'edit' && workflow.next_status" type="button" class="h2o-button-primary" :disabled="form.processing" @click="submit(workflow.next_status)">
                    <ArrowRight :size="18" />
                    {{ form.processing ? 'Saving...' : advanceLabel }}
                </button>
                <Link :href="backUrl" class="h2o-button-secondary">Cancel</Link>
            </div>
        </form>
    </DealerLayout>
</template>
