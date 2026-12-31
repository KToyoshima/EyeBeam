import { describe, expect, test } from 'vitest';
import { applyDrafts } from '../src/applyDrafts';
import { buildMap } from '../src/buildMap';
import type { DraftedRelationship, ProjectDrafts } from '../src/draftTypes';
import { suggestRelationshipNames, suggestTableName } from '../src/suggestNames';
import { createExampleScan } from './exampleScan';

const supplier = 'App\\Models\\Brand';
const product = 'App\\Models\\Product';

function createRelationshipDraft(details: Partial<DraftedRelationship>): DraftedRelationship {
    return {
        id: 'relationship-1',
        type: 'HasMany',
        modelClass: supplier,
        relatedModelClass: product,
        ...suggestRelationshipNames(details.type ?? 'HasMany', details.modelClass ?? supplier, details.relatedModelClass ?? product),
        keyCanBeEmpty: false,
        whenDeleted: 'cascade',
        ...details,
    };
}

const drafts: ProjectDrafts = {
    models: [{ id: 'model-1', modelClass: supplier, connectionName: 'mysql', tableName: 'brands', fields: [] }],
    tableChanges: [{
        id: 'fields-1',
        connectionName: 'mysql',
        tableName: 'orders',
        fields: [{ id: 'field-1', name: 'notes', type: 'text', canBeEmpty: true, isUnique: false, defaultValue: null }],
    }],
    relationships: [createRelationshipDraft({})],
};

describe('drafts on the map', () => {
    test('drafts appear next to what the scan found, and are marked', () => {
        const scanResult = createExampleScan();
        const scanBefore = JSON.stringify(scanResult);
        const { cards, lines } = buildMap(applyDrafts(scanResult, drafts));
        const findCard = (tableName: string) => cards.find((card) => card.title === tableName);

        expect(findCard('brands')).toMatchObject({ isDraft: true, tableExists: true });
        expect(findCard('orders')?.columns.find((column) => column.name === 'notes')).toMatchObject({ isDraft: true, canBeEmpty: true });
        expect(findCard('products')?.columns.at(-1)).toMatchObject({ name: 'brand_id', isDraft: true });
        expect(lines.find((line) => line.keyColumnName === 'brand_id')).toMatchObject({ isDraft: true, hasForeignKey: true, label: 'has many' });
        expect(lines.filter((line) => line.isDraft)).toHaveLength(1);
        expect(JSON.stringify(scanResult)).toBe(scanBefore);
    });

    test('a many to many relationship adds its pivot table', () => {
        const { cards, lines } = buildMap(applyDrafts(createExampleScan(), { ...drafts, relationships: [createRelationshipDraft({ type: 'BelongsToMany' })] }));

        expect(cards.find((card) => card.title === 'brand_product')).toMatchObject({ isDraft: true, isPivotTable: true });
        expect(lines.filter((line) => line.isDraft)).toHaveLength(2);
    });

    test('a relationship with a model that is gone is left out', () => {
        const { lines } = buildMap(applyDrafts(createExampleScan(), { ...drafts, models: [] }));

        expect(lines.filter((line) => line.isDraft)).toHaveLength(0);
    });
});

describe('suggested names', () => {
    test.each([['Supplier', 'suppliers'], ['OrderLine', 'order_lines'], ['Category', 'categories'], ['Box', 'boxes'], ['Day', 'days'], ['', '']])(
        'the table of %s is %s',
        (modelName, tableName) => expect(suggestTableName(modelName)).toBe(tableName),
    );

    test('names follow the conventions of Laravel', () => {
        expect(suggestRelationshipNames('BelongsTo', 'App\\OrderLine', 'App\\Product')).toMatchObject({
            relationshipName: 'product', inverseName: 'orderLines', keyColumnName: 'product_id',
        });
        expect(suggestRelationshipNames('BelongsToMany', 'App\\Product', 'App\\Customer')).toMatchObject({
            pivotTableName: 'customer_product', keyColumnName: 'product_id', relatedKeyColumnName: 'customer_id',
        });
        expect(suggestRelationshipNames('HasMany', 'App\\Page', 'App\\Page')).toMatchObject({
            relationshipName: 'children', inverseName: 'parent', keyColumnName: 'parent_id',
        });
    });
});
