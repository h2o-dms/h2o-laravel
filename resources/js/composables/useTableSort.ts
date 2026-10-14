import { computed, ref } from 'vue';

/** For complete, unpaginated datasets such as settings and reconciliation previews. */
export function useTableSort<T extends object>(source: () => T[], values: Record<string, (row: T) => unknown>) {
    const sort = ref<string | null>(null);
    const collator = new Intl.Collator('en-IE', { numeric: true, sensitivity: 'base' });
    const rows = computed(() => {
        const [key, direction] = (sort.value ?? '').split(':');
        const getter = key ? values[key] : undefined;
        if (!getter) return source();
        return source().map((row, index) => ({ row, index })).sort((a, b) => {
            const left = getter(a.row);
            const right = getter(b.row);
            const leftEmpty = left === null || left === undefined || left === '';
            const rightEmpty = right === null || right === undefined || right === '';
            if (leftEmpty || rightEmpty) return leftEmpty === rightEmpty ? a.index - b.index : leftEmpty ? 1 : -1;
            const comparison = typeof left === 'number' && typeof right === 'number' ? left - right : collator.compare(String(left), String(right));
            return (direction === 'desc' ? -comparison : comparison) || a.index - b.index;
        }).map(item => item.row);
    });
    return { rows, sort, setSort: (value: string): void => { sort.value = value; } };
}
