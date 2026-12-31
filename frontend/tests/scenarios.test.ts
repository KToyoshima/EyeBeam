import { describe, expect, test } from 'vitest';
import { buildMap } from '../src/buildMap';
import { buildPlaybackFrame } from '../src/playback';
import type { StepResult } from '../src/scenarioTypes';
import { describeStep, leaveOutPackageModels, relationshipPaths, suggestScenario } from '../src/scenarioSteps';
import { createLink, createRelationship, createTable } from './exampleScan';
import type { ScannedModel, ScannedRelationship } from '../src/scanTypes';

function createModel(modelName: string, tableName: string, relationships: ScannedRelationship[]): ScannedModel {
    return { modelClass: `App\\Models\\${modelName}`, filePath: '', connectionName: 'mysql', tableName, relationships };
}

const models = [
    createModel('Customer', 'customers', [
        createRelationship('orders', 'HasMany', [createLink('orders', 'customer_id', 'customers')], { relatedModelClass: 'App\\Models\\Order' }),
        createRelationship('reviews', 'HasMany', [createLink('reviews', 'customer_id', 'customers', false)], { relatedModelClass: 'App\\Models\\Review' }),
    ]),
    createModel('Order', 'orders', [
        createRelationship('products', 'BelongsToMany', [], { relatedModelClass: 'App\\Models\\Product' }),
    ]),
    createModel('Product', 'products', []),
    createModel('Review', 'reviews', []),
];

const { cards, lines } = buildMap({
    models,
    tables: [
        createTable('customers', ['id']),
        createTable('orders', ['id', 'customer_id']),
        createTable('products', ['id']),
        createTable('reviews', ['id', 'customer_id']),
    ],
    problems: [],
    defaultConnectionName: 'mysql',
});

const emptyStepResult: StepResult = {
    status: 'passed',
    error: null,
    durationInMilliseconds: 1,
    tableChanges: [],
    loadedRecords: [],
    recordsLeftBehind: [],
    expectationResults: [],
    queries: [],
    numberOfQueries: 0,
    capturedMessages: [],
};

function createChange(tableName: string, numberOfRowsAdded: number, numberOfRowsRemoved: number) {
    return { connectionName: 'mysql', tableName, numberOfRowsAdded, numberOfRowsChanged: 0, numberOfRowsRemoved, addedRows: [], changedRows: [], removedRows: [] };
}

describe('scenarios', () => {
    test('a model in a package is not part of a scenario', () => {
        const user = createModel('User', 'users', [
            createRelationship('notifications', 'MorphMany', [], { relatedModelClass: 'Illuminate\\Notifications\\DatabaseNotification' }),
        ]);

        expect(suggestScenario(leaveOutPackageModels([user]))).toBeNull();
        expect(leaveOutPackageModels(models)).toEqual(models);
    });

    test('the first scenario uses the model that owns the most others', () => {
        expect(suggestScenario(models)?.steps.map(describeStep)).toEqual([
            'Create 1 Customer with 3 orders and 3 reviews',
            'Attach 2 products to every Order',
            'Load every Customer with orders and reviews',
            'Delete the first Customer',
        ]);
    });

    test('there is no suggestion without relationships', () => {
        expect(suggestScenario([createModel('Product', 'products', [])])).toBeNull();
    });

    test('paths include the relationships of related models', () => {
        expect(relationshipPaths(models[0], models)).toEqual(['orders', 'orders.products', 'reviews']);
    });
});

describe('playback', () => {
    test('it shows what happened to each table and on the lines between them', () => {
        const frame = buildPlaybackFrame('first', {
            ...emptyStepResult,
            tableChanges: [createChange('customers', 0, 1), createChange('orders', 0, 3)],
            recordsLeftBehind: [{
                connectionName: 'mysql',
                tableName: 'reviews',
                keyColumnName: 'customer_id',
                referencedTableName: 'customers',
                referencedColumnName: 'id',
                numberOfRows: 2,
            }],
        }, cards, lines);

        expect(Object.fromEntries(frame.effectsByCardId)).toEqual({
            'table:mysql:customers': { removed: 1 },
            'table:mysql:orders': { removed: 3 },
            'table:mysql:reviews': { 'left-behind': 2 },
        });
        expect([...frame.effectsByLineId.values()]).toEqual(expect.arrayContaining([
            { kind: 'removed', numberOfRecords: 3 },
            { kind: 'left-behind', numberOfRecords: 2 },
        ]));
    });

    test('loaded records are shown on the table of their model', () => {
        const frame = buildPlaybackFrame('first', {
            ...emptyStepResult,
            loadedRecords: [{ modelClass: 'App\\Models\\Order', relationshipPath: 'orders', numberOfRecords: 3 }],
        }, cards, lines);

        expect(Object.fromEntries(frame.effectsByCardId)).toEqual({ 'table:mysql:orders': { loaded: 3 } });
    });
});
