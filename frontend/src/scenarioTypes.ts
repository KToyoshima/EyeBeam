/** These types match src/Simulation/ScenarioRules.php and src/Simulation/Results. */

export type StepAction = 'create' | 'attach' | 'load' | 'delete';

export interface RelatedRecords {
    relationshipName: string;
    count: number;
}

export type Expectation =
    | { kind: 'row-count'; connectionName: string; tableName: string; count: number }
    | { kind: 'related-count'; modelClass: string; relationshipName: string; count: number }
    | { kind: 'no-records-left-behind' }
    | { kind: 'is-refused' };

interface StepBase {
    id: string;
    modelClass: string;
    expectations: Expectation[];
}

export type ScenarioStep = StepBase & (
    | { action: 'create'; count: number; relatedRecords: RelatedRecords[] }
    | { action: 'attach'; relationshipName: string; count: number }
    | { action: 'load'; relationshipPaths: string[] }
    | { action: 'delete'; howMany: 'first' | 'all' }
);

export interface Scenario {
    id: string;
    name: string;
    steps: ScenarioStep[];
}

export type DatabaseRow = Record<string, unknown>;

export interface TableChange {
    connectionName: string;
    tableName: string;
    numberOfRowsAdded: number;
    numberOfRowsChanged: number;
    numberOfRowsRemoved: number;
    addedRows: DatabaseRow[];
    changedRows: DatabaseRow[];
    removedRows: DatabaseRow[];
}

export interface LoadedRecords {
    modelClass: string;
    relationshipPath: string | null;
    numberOfRecords: number;
}

export interface RecordsLeftBehind {
    connectionName: string;
    tableName: string;
    keyColumnName: string;
    referencedTableName: string;
    referencedColumnName: string;
    numberOfRows: number;
}

export interface StepResult {
    status: 'passed' | 'failed' | 'not-run';
    error: string | null;
    durationInMilliseconds: number;
    tableChanges: TableChange[];
    loadedRecords: LoadedRecords[];
    recordsLeftBehind: RecordsLeftBehind[];
    expectationResults: { isMet: boolean; explanation: string }[];
    queries: { sql: string; durationInMilliseconds: number }[];
    numberOfQueries: number;
    capturedMessages: { kind: string; description: string }[];
}

export interface ScenarioResult {
    status: 'passed' | 'failed' | 'could-not-run';
    explanation: string | null;
    steps: StepResult[];
}
