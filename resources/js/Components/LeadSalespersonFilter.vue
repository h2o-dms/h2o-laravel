<script setup lang="ts">
defineProps<{ people: { id: number; name: string }[]; disabled?: boolean }>();
const selected = defineModel<number[]>({ required: true });
const emit = defineEmits<{ change: [] }>();
</script>

<template>
    <details class="relative">
        <summary class="h2o-field cursor-pointer">{{ selected.length ? selected.length + ' selected' : 'All salespeople' }}</summary>
        <fieldset :disabled="disabled" class="absolute z-20 mt-1 grid max-h-60 w-56 gap-2 overflow-y-auto rounded-md border border-slate-200 bg-white p-3 text-sm shadow" @change="emit('change')">
            <legend class="sr-only">Assigned salespeople</legend>
            <label class="flex items-center gap-2"><input v-model="selected" type="checkbox" :value="0"> Unassigned</label>
            <label v-for="person in people" :key="person.id" class="flex items-center gap-2"><input v-model="selected" type="checkbox" :value="person.id"> {{ person.name }}</label>
        </fieldset>
    </details>
</template>
