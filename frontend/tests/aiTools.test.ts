import { expect, test } from 'vitest';
import type { DraftedField } from '../src/draftTypes';
import { isMadeByAiTool } from '../src/madeByAiTool';
import { mergeScenarios } from '../src/mergeScenarios';
import type { Scenario } from '../src/scenarioTypes';

const createScenario = (id: string, name = id): Scenario => ({ id, name, steps: [] });

test('scenarios saved elsewhere are added, and removed ones stay removed', () => {
    const shownScenarios = [createScenario('kept', 'New name'), createScenario('new')];
    const savedScenarios = [createScenario('kept', 'Old name'), createScenario('removed'), createScenario('ai-1')];

    expect(mergeScenarios(shownScenarios, savedScenarios, new Set(['kept', 'removed'])).map((scenario) => scenario.name))
        .toEqual(['New name', 'new', 'ai-1']);
});

test('a draft of the person counts as made by an AI tool once it has a field of one', () => {
    const createField = (id: string): DraftedField => ({ id, name: id, type: 'string', canBeEmpty: false, isUnique: false, defaultValue: null });
    const draft = { id: 'fields-1', connectionName: 'mysql', tableName: 'orders', fields: [createField('field-1')] };

    expect(isMadeByAiTool({ kind: 'table-change', draft })).toBe(false);
    expect(isMadeByAiTool({ kind: 'table-change', draft: { ...draft, fields: [...draft.fields, createField('ai-1')] } })).toBe(true);
});
