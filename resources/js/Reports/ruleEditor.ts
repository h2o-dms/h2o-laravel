export type SavedRule = { field: string; operator: string; value: string | string[]; boolean: 'and' | 'or' };
export type EditorRule = SavedRule & { valueTo: string };
export type RuleInput = 'date' | 'number' | 'select' | 'text' | null;

export function editRules(rules: SavedRule[], inputFor: (field: string) => RuleInput | undefined): EditorRule[] {
    const result: EditorRule[] = [];
    // Mixed combinations retain their original rows and order.
    const simple = rules.slice(1).every((rule) => rule.boolean === 'and');
    for (let index = 0; index < rules.length; index++) {
        const rule = rules[index];
        const input = inputFor(rule.field);
        const next = rules[index + 1];
        if (simple && input === 'date' && rule.field !== 'current_stock_date' && rule.operator === '>=' && next?.field === rule.field && next.operator === '<=' && next.boolean === 'and') {
            result.push({ ...rule, operator: 'between', value: String(rule.value), valueTo: String(next.value) });
            index++;
            continue;
        }
        result.push({
            ...rule,
            value: input === 'select'
                ? (Array.isArray(rule.value) ? rule.value : [rule.value]).map(String).filter(Boolean)
                : Array.isArray(rule.value) ? rule.value.join(', ') : String(rule.value ?? ''),
            valueTo: '',
        });
    }
    return result;
}

export function saveRule(rule: EditorRule): SavedRule[] {
    if (rule.operator === 'between') {
        const bounds: SavedRule[] = [];
        if (rule.value) bounds.push({ field: rule.field, operator: '>=', value: rule.value, boolean: rule.boolean });
        if (rule.valueTo) bounds.push({ field: rule.field, operator: '<=', value: rule.valueTo, boolean: 'and' });
        // Keep an empty filter visible to server validation rather than silently dropping it.
        return bounds.length ? bounds : [{ field: rule.field, operator: '>=', value: '', boolean: rule.boolean }];
    }
    return [{
        field: rule.field,
        operator: rule.operator,
        value: typeof rule.value === 'string' && ['=', '!='].includes(rule.operator) && rule.value.includes(',')
            ? rule.value.split(',').map((value) => value.trim()).filter(Boolean)
            : rule.value,
        boolean: rule.boolean,
    }];
}

export function operatorLabel(operator: string, input?: RuleInput): string {
    if (input === 'select') return operator === '!=' ? 'Excludes all of' : 'Includes any of';
    if (input === 'date') {
        return ({ '=': 'On', '!=': 'Not on', '<': 'Before', '<=': 'On or before', '>': 'After', '>=': 'On or after', between: 'Within date range' } as Record<string, string>)[operator] || operator;
    }
    return ({ '=': 'Is equal to', '!=': 'Is not equal to', '<': 'Is less than', '<=': 'Is at most', '>': 'Is greater than', '>=': 'Is at least', contains: 'Contains', not_contains: 'Does not contain' } as Record<string, string>)[operator] || operator;
}
