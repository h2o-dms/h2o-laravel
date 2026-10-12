<script setup lang="ts">
import { onBeforeUnmount, ref, useId, watch } from 'vue';
interface Item { id: number; code: string; description: string; unit_price_net: string; vat_type_id: number | null; vat_rate: string; meta: string }
const props = defineProps<{ url: string; itemType: 'cost' | 'part'; itemId: number | null; label: string }>();
const emit = defineEmits<{ select: [item: Item]; clear: [] }>();
const id = useId();
const query = ref(props.label);
const matches = ref<Item[]>([]);
const loading = ref(false);
const error = ref('');
const open = ref(false);
const active = ref(0);
let timer: ReturnType<typeof setTimeout> | undefined;
let controller: AbortController | undefined;
const cancel = () => { clearTimeout(timer); controller?.abort(); loading.value = false; };
watch(() => [props.itemType, props.itemId, props.label], (_value, previous) => {
    if (props.itemId !== null || props.itemType !== previous?.[0]) {
        cancel(); query.value = props.itemId ? props.label : ''; matches.value = []; open.value = false; error.value = '';
    }
});
const search = () => {
    cancel(); emit('clear'); matches.value = []; error.value = ''; open.value = false;
    const term = query.value.trim();
    if (term.length < 2) return;
    const request = new AbortController(); controller = request;
    loading.value = true;
    timer = setTimeout(async () => {
        try {
            const params = new URLSearchParams({ type: props.itemType, search: term });
            const response = await fetch(`${props.url}?${params}`, { signal: request.signal, headers: { Accept: 'application/json' } });
            if (!response.ok) throw new Error();
            const data = await response.json();
            if (request.signal.aborted) return;
            matches.value = data.items; active.value = 0; open.value = true;
        } catch { if (!request.signal.aborted) error.value = 'Unable to search items. Please try again.'; }
        finally { if (!request.signal.aborted) loading.value = false; }
    }, 250);
};
const choose = (item: Item) => { cancel(); matches.value = []; open.value = false; emit('select', item); };
const move = (direction: number) => { if (matches.value.length) { open.value = true; active.value = (active.value + direction + matches.value.length) % matches.value.length; } };
onBeforeUnmount(cancel);
</script>

<template>
    <div class="relative">
        <label :for="id" class="block text-sm">Item</label>
        <input :id="id" v-model="query" required autocomplete="off" role="combobox" aria-autocomplete="list" :aria-expanded="open" :aria-controls="`${id}-matches`" :aria-activedescendant="open && matches.length ? `${id}-${active}` : undefined" class="h2o-field mt-1 w-full" placeholder="Search by code or description" @input="search" @focus="open = matches.length > 0" @blur="open = false" @keydown.down.prevent="move(1)" @keydown.up.prevent="move(-1)" @keydown.esc="open = false" @keydown.enter.prevent="open && matches[active] && choose(matches[active])" />
        <div v-if="open" :id="`${id}-matches`" role="listbox" class="absolute z-20 mt-1 max-h-64 w-full overflow-y-auto rounded border bg-white p-1 shadow-lg">
            <button v-for="(item, index) in matches" :id="`${id}-${index}`" :key="item.id" type="button" role="option" :aria-selected="active === index" class="block w-full rounded px-3 py-2 text-left text-sm hover:bg-h2o-50" :class="{ 'bg-h2o-50': active === index }" @mousedown.prevent="choose(item)" @click="choose(item)"><strong>{{ item.code }}</strong><span v-if="item.description !== item.code"> · {{ item.description }}</span></button>
            <p v-if="!matches.length" class="px-3 py-2 text-sm text-slate-500">No matching items.</p>
        </div>
        <p v-if="loading" role="status" class="mt-1 text-xs text-slate-500">Searching…</p>
        <p v-else-if="error" role="alert" class="mt-1 text-xs text-red-700">{{ error }}</p>
        <p v-else-if="!itemId" class="mt-1 text-xs text-slate-500">Type at least 2 characters and select a result.</p>
    </div>
</template>
