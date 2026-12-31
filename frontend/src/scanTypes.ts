/** These types match the classes in src/Scanning/Results. */

export interface ScannedColumn {
    name: string;
    type: string;
    canBeEmpty: boolean;
    defaultValue: string | null;
    isPrimaryKey: boolean;
    isUnique: boolean;
    increasesAutomatically: boolean;
}

export interface ScannedForeignKey {
    columnNames: string[];
    referencedTableName: string;
    referencedColumnNames: string[];
    actionOnDelete: string | null;
    actionOnUpdate: string | null;
}

export interface ScannedTable {
    connectionName: string;
    name: string;
    columns: ScannedColumn[];
    foreignKeys: ScannedForeignKey[];
}

export interface ColumnReference {
    connectionName: string;
    tableName: string;
    columnName: string;
}

export interface ColumnLink {
    keyColumn: ColumnReference;
    referencedColumn: ColumnReference;
    hasForeignKey: boolean;
}

export interface ScannedRelationship {
    methodName: string;
    type: string;
    relatedModelClass: string | null;
    columnLinks: ColumnLink[];
    pivotTableName: string | null;
    throughModelClass: string | null;
    modelTypeColumn: ColumnReference | null;
    modelKeyColumn: ColumnReference | null;
}

export interface ScannedModel {
    modelClass: string;
    filePath: string;
    connectionName: string;
    tableName: string;
    relationships: ScannedRelationship[];
}

export interface ScanProblem {
    kind: string;
    explanation: string;
    modelClass: string | null;
    connectionName: string | null;
    tableName: string | null;
}

export interface ScanResult {
    models: ScannedModel[];
    tables: ScannedTable[];
    problems: ScanProblem[];
}
