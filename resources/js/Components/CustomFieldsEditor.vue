<script setup lang="ts">
import { computed } from 'vue';
import type { CustomFieldDefinition } from '../types/custom-fields';

const props = defineProps<{
    fields: CustomFieldDefinition[];
    errors?: Record<string, string>;
}>();

const model = defineModel<Record<string, string | null>>({ required: true });
const groups = computed(() => Object.entries(props.fields.reduce<Record<string, CustomFieldDefinition[]>>((result, field) => {
    const category = field.category || 'General';
    result[category] = [...(result[category] ?? []), field];

    return result;
}, {})));
const fieldError = (id: number): string | undefined => props.errors?.[`custom_fields.${id}`];
</script>

<template>
    <section v-if="fields.length" class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
        <div class="border-b border-slate-200 px-5 py-4 sm:px-6">
            <h2 class="font-bold text-slate-900">Custom fields</h2>
        </div>
        <div class="space-y-6 p-5 sm:p-6">
            <div v-for="([category, categoryFields]) in groups" :key="category">
                <h3 class="mb-3 text-xs font-bold uppercase text-h2o-700">{{ category }}</h3>
                <div class="grid gap-5 sm:grid-cols-2">
                    <label v-for="field in categoryFields" :key="field.id" class="block">
                        <span class="h2o-label">{{ field.name }}{{ field.required ? ' *' : '' }}</span>
                        <select
                            v-if="field.type === 'dropdown'"
                            :id="`custom-field-${field.id}`"
                            v-model="model[String(field.id)]"
                            class="h2o-field mt-1 w-full"
                        >
                            <option :value="null">Select an option</option>
                            <option v-for="option in field.options" :key="option" :value="option">{{ option }}</option>
                        </select>
                        <select
                            v-else-if="field.type === 'traffic light'"
                            :id="`custom-field-${field.id}`"
                            v-model="model[String(field.id)]"
                            class="h2o-field mt-1 w-full"
                        >
                            <option :value="null">Not set</option>
                            <option value="green">Green</option>
                            <option value="amber">Amber</option>
                            <option value="red">Red</option>
                        </select>
                        <input
                            v-else
                            :id="`custom-field-${field.id}`"
                            v-model="model[String(field.id)]"
                            :type="field.type === 'date' ? 'date' : 'text'"
                            class="h2o-field mt-1 w-full"
                            maxlength="2000"
                        >
                        <span v-if="fieldError(field.id)" class="h2o-error">{{ fieldError(field.id) }}</span>
                    </label>
                </div>
            </div>
        </div>
    </section>
</template>
