import assert from 'node:assert/strict';
import { test } from 'node:test';
import { editRules, saveRule } from '../../resources/js/Reports/ruleEditor.ts';

const inputFor = (field) => field === 'date_purchased' ? 'date' : field === 'vehicle_type_id' ? 'select' : 'text';
const dateRules = [
    { field: 'date_purchased', operator: '>=', value: '2026-07-01', boolean: 'and' },
    { field: 'date_purchased', operator: '<=', value: '2026-09-30', boolean: 'and' },
];

test('a saved period and multiple categories survive opening and saving the editor', () => {
    const saved = [...dateRules, { field: 'vehicle_type_id', operator: '=', value: ['1', '262', '329'], boolean: 'and' }];
    const edited = editRules(saved, inputFor);
    assert.equal(edited.length, 2);
    assert.equal(edited[0].operator, 'between');
    assert.equal(edited[0].valueTo, '2026-09-30');
    assert.deepEqual(edited.flatMap(saveRule), saved);
    // Editing a period changes only its bounds; the category selections survive.
    edited[0].value = '2026-08-01';
    edited[0].valueTo = '2026-08-31';
    assert.deepEqual(edited.flatMap(saveRule), [
        { ...saved[0], value: '2026-08-01' },
        { ...saved[1], value: '2026-08-31' },
        saved[2],
    ]);
});

test('mixed combinations preserve row order and the existing evaluation results', () => {
    const saved = [
        { field: 'name', operator: '=', value: 'Ava', boolean: 'and' },
        { ...dateRules[0], boolean: 'or' },
        dateRules[1],
        { field: 'vehicle_type_id', operator: '!=', value: ['262', '329'], boolean: 'and' },
    ];
    const edited = editRules(saved, inputFor);
    assert.equal(edited.length, 4);
    assert.deepEqual(edited.flatMap(saveRule), saved);
    const evaluate = (rules, record) => rules.reduce((result, rule, index) => {
        const value = record[rule.field];
        const matches = rule.operator === '>=' ? value >= rule.value : rule.operator === '<=' ? value <= rule.value : rule.operator === '!=' ? !rule.value.includes(value) : value === rule.value;
        return index === 0 ? matches : rule.boolean === 'or' ? result || matches : result && matches;
    }, false);
    for (const name of ['Ava', 'Other']) {
        for (const date of ['2026-06-01', '2026-08-01', '2026-10-01']) {
            for (const category of ['1', '262', '329']) {
                const record = { name, date_purchased: date, vehicle_type_id: category };
                assert.equal(evaluate(edited.flatMap(saveRule), record), evaluate(saved, record));
            }
        }
    }
});

test('separate date filters are not merged across intervening filters or alternative bounds', () => {
    const middle = { field: 'name', operator: 'contains', value: 'Ava', boolean: 'and' };
    const separated = [dateRules[0], middle, dateRules[1]];
    assert.deepEqual(editRules(separated, inputFor).flatMap(saveRule), separated);
    const alternatives = [dateRules[0], { ...dateRules[1], boolean: 'or' }];
    assert.deepEqual(editRules(alternatives, inputFor).flatMap(saveRule), alternatives);
    const stockSnapshot = dateRules.map((rule) => ({ ...rule, field: 'current_stock_date', value: '2026-09-30' }));
    const editedSnapshot = editRules(stockSnapshot, () => 'date');
    assert.equal(editedSnapshot.length, 2);
    assert.deepEqual(editedSnapshot.flatMap(saveRule), stockSnapshot);
});

test('open and empty date ranges never silently remove a filter', () => {
    const range = { field: 'date_purchased', operator: 'between', value: '2026-07-01', valueTo: '', boolean: 'and' };
    assert.deepEqual(saveRule(range), [dateRules[0]]);
    range.value = '';
    range.valueTo = '2026-09-30';
    assert.deepEqual(saveRule(range), [dateRules[1]]);
    range.valueTo = '';
    assert.deepEqual(saveRule(range), [{ ...dateRules[0], value: '' }]);
});
