import type { ColumnLink, ScannedColumn, ScannedRelationship, ScannedTable, ScanResult } from '../src/scanTypes';

export function createColumn(name: string): ScannedColumn {
    return {
        name,
        type: 'bigint',
        canBeEmpty: false,
        defaultValue: null,
        isPrimaryKey: name === 'id',
        isUnique: name === 'id',
        increasesAutomatically: name === 'id',
    };
}

export function createTable(name: string, columnNames: string[], referencedTablesByColumn: Record<string, string> = {}): ScannedTable {
    return {
        connectionName: 'mysql',
        name,
        columns: columnNames.map(createColumn),
        foreignKeys: Object.entries(referencedTablesByColumn).map(([columnName, referencedTableName]) => ({
            columnNames: [columnName],
            referencedTableName,
            referencedColumnNames: ['id'],
            actionOnDelete: null,
            actionOnUpdate: null,
        })),
    };
}

export function createLink(keyTable: string, keyColumn: string, referencedTable: string, hasForeignKey = true): ColumnLink {
    return {
        keyColumn: { connectionName: 'mysql', tableName: keyTable, columnName: keyColumn },
        referencedColumn: { connectionName: 'mysql', tableName: referencedTable, columnName: 'id' },
        hasForeignKey,
    };
}

export function createRelationship(methodName: string, type: string, columnLinks: ColumnLink[], details: Partial<ScannedRelationship> = {}): ScannedRelationship {
    return {
        methodName,
        type,
        relatedModelClass: null,
        columnLinks,
        pivotTableName: null,
        throughModelClass: null,
        modelTypeColumn: null,
        modelKeyColumn: null,
        ...details,
    };
}

/** Customers with orders, orders with products, and three things that do not match. */
export function createExampleScan(): ScanResult {
    const createModel = (name: string, tableName: string, relationships: ScannedRelationship[]) => ({
        modelClass: `App\\Models\\${name}`,
        filePath: `app/Models/${name}.php`,
        connectionName: 'mysql',
        tableName,
        relationships,
    });

    return {
        tables: [
            createTable('customers', ['id', 'email']),
            createTable('orders', ['id', 'customer_id', 'status'], { customer_id: 'customers' }),
            createTable('products', ['id', 'supplier_id'], { supplier_id: 'suppliers' }),
            createTable('order_product', ['id', 'order_id', 'product_id'], { order_id: 'orders', product_id: 'products' }),
            createTable('suppliers', ['id']),
        ],
        models: [
            createModel('Customer', 'customers', [
                createRelationship('orders', 'HasMany', [createLink('orders', 'customer_id', 'customers')]),
            ]),
            createModel('GiftCard', 'gift_cards', []),
            createModel('Order', 'orders', [
                createRelationship('customer', 'BelongsTo', [createLink('orders', 'customer_id', 'customers')]),
                createRelationship('products', 'BelongsToMany', [
                    createLink('order_product', 'order_id', 'orders'),
                    createLink('order_product', 'product_id', 'products'),
                ], { pivotTableName: 'order_product' }),
            ]),
            createModel('Product', 'products', []),
        ],
        problems: [{
            kind: 'model_has_no_table',
            explanation: 'The model App\\Models\\GiftCard uses the table "gift_cards", which does not exist.',
            modelClass: 'App\\Models\\GiftCard',
            connectionName: 'mysql',
            tableName: 'gift_cards',
        }],
        defaultConnectionName: 'mysql',
    };
}
