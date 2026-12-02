<script setup lang="ts" generic="Contact extends { id: number; name: string; email?: string | null; phone?: string | null }">
import { ref, shallowRef } from 'vue';

const props = defineProps<{ url: string; result: 'contacts' | 'customers' | 'suppliers'; label: string }>();
const emit = defineEmits<{ choose: [Contact] }>();
const open = ref(false);
const busy = ref(false);
const failed = ref(false);
const results = shallowRef<Contact[]>([]);

async function toggle() {
    open.value = !open.value;
    if (!open.value) return;
    busy.value = true;
    failed.value = false;
    try {
        const url = new URL(props.url, window.location.origin);
        url.searchParams.set('recent', '1');
        const response = await fetch(url, { headers: { Accept: 'application/json' } });
        if (!response.ok) throw new Error('Unable to load contacts');
        results.value = (await response.json())[props.result];
    } catch {
        failed.value = true;
    } finally {
        busy.value = false;
    }
}

function choose(contact: Contact) {
    emit('choose', contact);
    open.value = false;
}
</script>

<template>
    <div class="mt-2" @keydown.esc="open = false">
        <button type="button" class="text-sm font-semibold text-h2o-800 underline" :aria-expanded="open" @click="toggle">{{ label }}</button>
        <div v-if="open" class="mt-2 max-h-52 divide-y overflow-y-auto rounded border bg-white">
            <p v-if="busy || failed || !results.length" class="p-3 text-sm text-slate-500">{{ busy ? 'Loading…' : failed ? 'Unable to load recent contacts.' : 'No eligible contacts.' }}</p>
            <template v-else>
                <button v-for="contact in results" :key="contact.id" type="button" class="block w-full px-3 py-2 text-left text-sm hover:bg-h2o-50" @click="choose(contact)">
                    <span class="block font-semibold">{{ contact.name }}</span><span class="text-xs text-slate-500">{{ contact.email || contact.phone }}</span>
                </button>
            </template>
        </div>
    </div>
</template>
