import type { ColumnReference, ScannedModel, ScannedRelationship, ScannedTable, ScanResult } from './scanTypes';
import type { RelationshipLine, TableCard } from './mapTypes';

const labelsByRelationshipType: Record<string, string> = {
    BelongsTo: 'belongs to',
    BelongsToMany: 'belongs to many',
    HasMany: 'has many',
    HasManyThrough: 'has many through',
    HasOne: 'has one',
    HasOneThrough: 'has one through',
    MorphMany: 'has many (any model)',
    MorphOne: 'has one (any model)',
    MorphTo: 'belongs to any model',
    MorphToMany: 'belongs to many (any model)',
};

export function describeRelationshipType(relationshipType: string): string {
    return labelsByRelationshipType[relationshipType] ?? relationshipType;
}

export function shortClassName(className: string): string {
    return className.split('\\').at(-1) ?? className;
}

export function tableCardId(connectionName: string, tableName: string): string {
    return `table:${connectionName}:${tableName}`;
}

export function buildMap(scanResult: ScanResult): { cards: TableCard[]; lines: RelationshipLine[] } {
    const cardsById = new Map<string, TableCard>();

    for (const table of scanResult.tables) {
        const card = createTableCard(table);
        cardsById.set(card.id, card);
    }

    for (const model of scanResult.models) {
        const card = cardsById.get(tableCardId(model.connectionName, model.tableName));

        if (card !== undefined) {
            card.models.push(model);
        } else {
            const cardWithoutTable = createCardWithoutTable(model);
            cardsById.set(cardWithoutTable.id, cardWithoutTable);
        }
    }

    for (const relationship of scanResult.models.flatMap((model) => model.relationships)) {
        const pivotColumn = relationship.pivotTableName === null ? undefined : relationship.columnLinks[0]?.keyColumn;
        const pivotCard = pivotColumn === undefined ? undefined : findCard(cardsById, pivotColumn);

        if (pivotCard !== undefined) {
            pivotCard.isPivotTable = true;
        }
    }

    const cards = [...cardsById.values()];

    for (const problem of scanResult.problems) {
        for (const card of cards) {
            const isAboutThisTable = problem.tableName !== null
                && card.id === tableCardId(problem.connectionName ?? card.connectionName, problem.tableName);
            const isAboutThisModel = card.models.some((model) => model.modelClass === problem.modelClass);

            if (isAboutThisTable || isAboutThisModel) {
                card.problems.push(problem);
            }
        }
    }

    const lines = buildLines(scanResult, cardsById);

    for (const line of lines) {
        cardsById.get(line.keyCardId)?.linkedColumnNames.add(line.keyColumnName);
        cardsById.get(line.referencedCardId)?.linkedColumnNames.add(line.referencedColumnName);
    }

    return { cards, lines };
}

function createTableCard(table: ScannedTable): TableCard {
    return {
        id: tableCardId(table.connectionName, table.name),
        title: table.name,
        connectionName: table.connectionName,
        tableExists: true,
        isDraft: table.isDraft ?? false,
        columns: table.columns,
        linkedColumnNames: new Set(),
        models: [],
        isPivotTable: false,
        problems: [],
    };
}

function createCardWithoutTable(model: ScannedModel): TableCard {
    return {
        id: `model:${model.modelClass}`,
        title: model.tableName,
        connectionName: model.connectionName,
        tableExists: false,
        isDraft: false,
        columns: [],
        linkedColumnNames: new Set(),
        models: [model],
        isPivotTable: false,
        problems: [],
    };
}

function findCard(cardsById: Map<string, TableCard>, column: ColumnReference): TableCard | undefined {
    return cardsById.get(tableCardId(column.connectionName, column.tableName));
}

/**
 * Both sides of a relationship, such as "a customer has many orders" and "an
 * order belongs to a customer", use the same two columns. They share one line.
 */
function buildLines(scanResult: ScanResult, cardsById: Map<string, TableCard>): RelationshipLine[] {
    const linesById = new Map<string, RelationshipLine>();
    const relationshipTypesByLineId = new Map<string, Set<string>>();

    const addLine = (keyColumn: ColumnReference, referencedColumn: ColumnReference, hasForeignKey: boolean, isDraft: boolean): string | null => {
        const keyCard = findCard(cardsById, keyColumn);
        const referencedCard = findCard(cardsById, referencedColumn);

        if (keyCard === undefined || referencedCard === undefined) {
            return null;
        }

        const lineId = `${keyCard.id}.${keyColumn.columnName} -> ${referencedCard.id}.${referencedColumn.columnName}`;

        if (!linesById.has(lineId)) {
            linesById.set(lineId, {
                id: lineId,
                keyCardId: keyCard.id,
                keyColumnName: keyColumn.columnName,
                referencedCardId: referencedCard.id,
                referencedColumnName: referencedColumn.columnName,
                hasForeignKey,
                isDraft,
                label: '',
            });
            relationshipTypesByLineId.set(lineId, new Set());
        }

        return lineId;
    };

    for (const relationship of scanResult.models.flatMap((model) => model.relationships)) {
        for (const columnLink of relationship.columnLinks) {
            const lineId = addLine(columnLink.keyColumn, columnLink.referencedColumn, columnLink.hasForeignKey, relationship.draftId !== undefined);

            if (lineId !== null && !goesThroughAnotherModel(relationship)) {
                relationshipTypesByLineId.get(lineId)?.add(relationship.type);
            }
        }
    }

    for (const table of scanResult.tables) {
        for (const foreignKey of table.foreignKeys) {
            foreignKey.columnNames.forEach((columnName, columnPosition) => {
                addLine(
                    { connectionName: table.connectionName, tableName: table.name, columnName },
                    {
                        connectionName: table.connectionName,
                        tableName: foreignKey.referencedTableName,
                        columnName: foreignKey.referencedColumnNames[columnPosition] ?? '',
                    },
                    true,
                    false,
                );
            });
        }
    }

    return [...linesById.values()].map((line) => ({
        ...line,
        label: createLineLabel(relationshipTypesByLineId.get(line.id) ?? new Set()),
    }));
}

function goesThroughAnotherModel(relationship: ScannedRelationship): boolean {
    return relationship.throughModelClass !== null;
}

function createLineLabel(relationshipTypes: Set<string>): string {
    if (relationshipTypes.size === 0) {
        return 'foreign key only';
    }

    // "Has many" says more than "belongs to", so the latter shows only by itself.
    const tellingTypes = [...relationshipTypes].filter((relationshipType) => relationshipType !== 'BelongsTo');

    return (tellingTypes.length > 0 ? tellingTypes : ['BelongsTo']).map(describeRelationshipType).sort().join(', ');
}
