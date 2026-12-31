import type { DraftedField, DraftedRelationship, DraftedRelationshipType, ProjectDrafts } from './draftTypes';
import type { ColumnLink, ScannedColumn, ScannedModel, ScannedRelationship, ScannedTable, ScanResult } from './scanTypes';

const inverseTypes: Record<DraftedRelationshipType, DraftedRelationshipType> = {
    HasOne: 'BelongsTo',
    HasMany: 'BelongsTo',
    BelongsTo: 'HasMany',
    BelongsToMany: 'BelongsToMany',
};

function createDraftedColumn(name: string, type: string, details: Partial<ScannedColumn> = {}): ScannedColumn {
    return {
        name,
        type,
        canBeEmpty: false,
        defaultValue: null,
        isPrimaryKey: false,
        isUnique: false,
        increasesAutomatically: false,
        isDraft: true,
        ...details,
    };
}

function columnFromField({ name, type, canBeEmpty, isUnique, defaultValue }: DraftedField): ScannedColumn {
    return createDraftedColumn(name, type, { canBeEmpty, isUnique, defaultValue });
}

function addColumnOnce(table: ScannedTable, column: ScannedColumn): void {
    if (!table.columns.some((existingColumn) => existingColumn.name === column.name)) {
        table.columns.push(column);
    }
}

/** Returns the project as it will look when the drafts are part of it. */
export function applyDrafts(scanResult: ScanResult, drafts: ProjectDrafts): ScanResult {
    const tables: ScannedTable[] = scanResult.tables.map((table) => ({ ...table, columns: [...table.columns] }));
    const models: ScannedModel[] = scanResult.models.map((model) => ({ ...model, relationships: [...model.relationships] }));
    const findTable = (connectionName: string, tableName: string): ScannedTable | undefined => tables
        .find((table) => table.connectionName === connectionName && table.name === tableName);

    for (const draftedModel of drafts.models) {
        if (findTable(draftedModel.connectionName, draftedModel.tableName) === undefined) {
            tables.push({
                connectionName: draftedModel.connectionName,
                name: draftedModel.tableName,
                columns: [
                    createDraftedColumn('id', 'bigInteger', { isPrimaryKey: true, isUnique: true, increasesAutomatically: true }),
                    ...draftedModel.fields.map(columnFromField),
                    createDraftedColumn('created_at', 'dateTime', { canBeEmpty: true }),
                    createDraftedColumn('updated_at', 'dateTime', { canBeEmpty: true }),
                ],
                foreignKeys: [],
                isDraft: true,
            });
        }

        if (!models.some((model) => model.modelClass === draftedModel.modelClass)) {
            models.push({
                modelClass: draftedModel.modelClass,
                filePath: '',
                connectionName: draftedModel.connectionName,
                tableName: draftedModel.tableName,
                relationships: [],
                isDraft: true,
            });
        }
    }

    for (const tableChange of drafts.tableChanges) {
        const table = findTable(tableChange.connectionName, tableChange.tableName);

        for (const field of table === undefined ? [] : tableChange.fields) {
            addColumnOnce(table!, columnFromField(field));
        }
    }

    for (const relationship of drafts.relationships) {
        const model = models.find((otherModel) => otherModel.modelClass === relationship.modelClass);
        const relatedModel = models.find((otherModel) => otherModel.modelClass === relationship.relatedModelClass);

        if (model !== undefined && relatedModel !== undefined) {
            applyRelationship(relationship, model, relatedModel, tables, findTable);
        }
    }

    return { ...scanResult, tables, models };
}

function applyRelationship(
    relationship: DraftedRelationship,
    model: ScannedModel,
    relatedModel: ScannedModel,
    tables: ScannedTable[],
    findTable: (connectionName: string, tableName: string) => ScannedTable | undefined,
): void {
    const primaryKeyOf = (owner: ScannedModel): ScannedColumn | undefined => findTable(owner.connectionName, owner.tableName)
        ?.columns.find((column) => column.isPrimaryKey);

    const linkTo = (keyTable: ScannedTable, keyColumnName: string, referencedModel: ScannedModel): ColumnLink => ({
        keyColumn: { connectionName: keyTable.connectionName, tableName: keyTable.name, columnName: keyColumnName },
        referencedColumn: {
            connectionName: referencedModel.connectionName,
            tableName: referencedModel.tableName,
            columnName: primaryKeyOf(referencedModel)?.name ?? 'id',
        },
        hasForeignKey: keyTable.columns.some((column) => column.name === keyColumnName && column.isDraft)
            || keyTable.foreignKeys.some((foreignKey) => foreignKey.columnNames.includes(keyColumnName)),
    });

    let columnLinks: ColumnLink[];

    if (relationship.type === 'BelongsToMany') {
        const pivotTableName = relationship.pivotTableName ?? '';
        const relatedKeyColumnName = relationship.relatedKeyColumnName ?? '';
        let pivotTable = findTable(model.connectionName, pivotTableName);

        if (pivotTable === undefined) {
            pivotTable = {
                connectionName: model.connectionName,
                name: pivotTableName,
                columns: [relationship.keyColumnName, relatedKeyColumnName].map((columnName) => createDraftedColumn(columnName, 'bigInteger')),
                foreignKeys: [],
                isDraft: true,
            };
            tables.push(pivotTable);
        }

        columnLinks = [
            linkTo(pivotTable, relationship.keyColumnName, model),
            linkTo(pivotTable, relatedKeyColumnName, relatedModel),
        ];
    } else {
        const [modelWithKey, referencedModel] = relationship.type === 'BelongsTo' ? [model, relatedModel] : [relatedModel, model];
        const keyTable = findTable(modelWithKey.connectionName, modelWithKey.tableName);

        if (keyTable === undefined) {
            return;
        }

        addColumnOnce(keyTable, createDraftedColumn(
            relationship.keyColumnName,
            primaryKeyOf(referencedModel)?.type ?? 'bigInteger',
            { canBeEmpty: relationship.keyCanBeEmpty },
        ));
        columnLinks = [linkTo(keyTable, relationship.keyColumnName, referencedModel)];
    }

    const createSide = (methodName: string, type: string, otherModel: ScannedModel, links: ColumnLink[]): ScannedRelationship => ({
        methodName,
        type,
        relatedModelClass: otherModel.modelClass,
        columnLinks: links,
        pivotTableName: relationship.pivotTableName,
        throughModelClass: null,
        modelTypeColumn: null,
        modelKeyColumn: null,
        draftId: relationship.id,
    });

    model.relationships.push(createSide(relationship.relationshipName, relationship.type, relatedModel, columnLinks));

    if (relationship.inverseName !== null) {
        relatedModel.relationships.push(createSide(
            relationship.inverseName,
            inverseTypes[relationship.type],
            model,
            [...columnLinks].reverse(),
        ));
    }
}
