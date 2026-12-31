/** These types match src/Drafts/DraftRules.php and src/Drafts/DraftProblem.php. */

export const labelsByFieldType = {
    string: 'Short text',
    text: 'Long text',
    integer: 'Whole number',
    bigInteger: 'Large whole number',
    decimal: 'Decimal number',
    boolean: 'Yes or no',
    date: 'Date',
    dateTime: 'Date and time',
    json: 'JSON',
} as const;

export type FieldType = keyof typeof labelsByFieldType;

export interface DraftedField {
    id: string;
    name: string;
    type: FieldType;
    canBeEmpty: boolean;
    isUnique: boolean;
    defaultValue: string | null;
}

export interface DraftedModel {
    id: string;
    modelClass: string;
    connectionName: string;
    tableName: string;
    fields: DraftedField[];
}

/** New fields for a table that already exists. */
export interface DraftedTableChange {
    id: string;
    connectionName: string;
    tableName: string;
    fields: DraftedField[];
}

export type DraftedRelationshipType = 'HasOne' | 'HasMany' | 'BelongsTo' | 'BelongsToMany';

export interface DraftedRelationship {
    id: string;
    type: DraftedRelationshipType;
    modelClass: string;
    relatedModelClass: string;
    relationshipName: string;
    inverseName: string | null;
    keyColumnName: string;
    pivotTableName: string | null;
    relatedKeyColumnName: string | null;
    keyCanBeEmpty: boolean;
    whenDeleted: 'cascade' | 'restrict' | 'set-empty';
}

export interface ProjectDrafts {
    models: DraftedModel[];
    tableChanges: DraftedTableChange[];
    relationships: DraftedRelationship[];
}

export interface DraftProblem {
    draftId: string;
    explanation: string;
    isBlocking: boolean;
}

export type EditedDraft =
    | { kind: 'model'; draft: DraftedModel }
    | { kind: 'table-change'; draft: DraftedTableChange }
    | { kind: 'relationship'; draft: DraftedRelationship };

export function createEmptyDrafts(): ProjectDrafts {
    return { models: [], tableChanges: [], relationships: [] };
}
