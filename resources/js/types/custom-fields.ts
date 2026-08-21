export interface CustomFieldDefinition {
    id: number;
    name: string;
    type: 'text' | 'date' | 'dropdown' | 'traffic light';
    category: string;
    required: boolean;
    options: string[];
    value: string | null;
}

export const customFieldValues = (fields: CustomFieldDefinition[]): Record<string, string | null> => Object.fromEntries(
    fields.map((field) => [String(field.id), field.value]),
);
