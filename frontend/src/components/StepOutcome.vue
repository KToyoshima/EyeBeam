<script setup lang="ts">
import { computed } from 'vue';
import { shortClassName } from '../buildMap';
import { describeEffect } from '../playback';
import type { DatabaseRow, StepResult } from '../scenarioTypes';

const { stepResult } = defineProps<{ stepResult: StepResult }>();

const rowLists = computed(() => stepResult.tableChanges.flatMap((change) => [
    { title: `${change.tableName}: ${describeEffect('added', change.numberOfRowsAdded)}`, rows: change.addedRows },
    { title: `${change.tableName}: ${describeEffect('changed', change.numberOfRowsChanged)}`, rows: change.changedRows },
    { title: `${change.tableName}: ${describeEffect('removed', change.numberOfRowsRemoved)}`, rows: change.removedRows },
]).filter(({ rows }) => rows.length > 0));

const recordsLeftBehind = computed(() => {
    const expectationShowsThem = stepResult.expectationResults.some(({ explanation }) => explanation.includes('no longer exist'));

    return expectationShowsThem ? [] : stepResult.recordsLeftBehind;
});

function describeValue(value: unknown): string {
    return value === null ? 'empty' : String(value);
}

function columnNamesOf(rows: DatabaseRow[]): string[] {
    return Object.keys(rows[0] ?? {});
}
</script>

<template>
    <div class="step-outcome">
        <p v-if="stepResult.error" class="step-error">{{ stepResult.error }}</p>
        <p v-for="expectationResult in stepResult.expectationResults" :key="expectationResult.explanation" :class="expectationResult.isMet ? 'is-met' : 'is-not-met'">
            {{ expectationResult.isMet ? '✓' : '✗' }} {{ expectationResult.explanation }}
        </p>
        <p v-for="leftBehind in recordsLeftBehind" :key="leftBehind.tableName + leftBehind.keyColumnName" class="is-not-met">
            Left behind: {{ leftBehind.numberOfRows }} in {{ leftBehind.tableName }}, without their row in {{ leftBehind.referencedTableName }}
        </p>
        <p v-for="loadedRecords in stepResult.loadedRecords" :key="loadedRecords.relationshipPath ?? ''" class="quiet-text">
            {{ loadedRecords.relationshipPath ?? shortClassName(loadedRecords.modelClass) }}: {{ loadedRecords.numberOfRecords }} loaded
        </p>
        <p v-for="(message, position) in stepResult.capturedMessages" :key="position" class="quiet-text">
            Held back: {{ message.kind }} {{ message.description }}
        </p>

        <details v-if="rowLists.length > 0">
            <summary>Records</summary>
            <template v-for="{ title, rows } in rowLists" :key="title">
                <h4>{{ title }}</h4>
                <div class="record-table">
                    <table>
                        <thead>
                            <tr><th v-for="columnName in columnNamesOf(rows)" :key="columnName" scope="col">{{ columnName }}</th></tr>
                        </thead>
                        <tbody>
                            <tr v-for="(row, position) in rows" :key="position">
                                <td v-for="columnName in columnNamesOf(rows)" :key="columnName">{{ describeValue(row[columnName]) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </template>
        </details>
        <details v-if="stepResult.numberOfQueries > 0">
            <summary>{{ stepResult.numberOfQueries }} {{ stepResult.numberOfQueries === 1 ? 'query' : 'queries' }} in {{ stepResult.durationInMilliseconds }} ms</summary>
            <ol class="query-list">
                <li v-for="(query, position) in stepResult.queries" :key="position"><code>{{ query.sql }}</code></li>
            </ol>
            <p v-if="stepResult.numberOfQueries > stepResult.queries.length" class="quiet-text">Only the first {{ stepResult.queries.length }} are listed.</p>
        </details>
    </div>
</template>
