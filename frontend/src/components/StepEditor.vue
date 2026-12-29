<script setup lang="ts">
import { computed } from 'vue';
import { shortClassName } from '../buildMap';
import type { Expectation, ScenarioStep, StepAction } from '../scenarioTypes';
import { createStep, relationshipPaths, relationshipsToAttach, relationshipsToCreateThrough } from '../scenarioSteps';
import type { Simulation } from '../useSimulation';
import NumberField from './NumberField.vue';

const { simulation } = defineProps<{ simulation: Simulation }>();
const step = defineModel<ScenarioStep>({ required: true });
const { models, tables } = simulation;

const model = computed(() => models.value.find((otherModel) => otherModel.modelClass === step.value.modelClass));
const modelsToChoose = computed(() => step.value.action === 'attach'
    ? models.value.filter((otherModel) => relationshipsToAttach(otherModel).length > 0)
    : models.value);
const canAttach = computed(() => models.value.some((otherModel) => relationshipsToAttach(otherModel).length > 0));

const unusedRelationships = computed(() => {
    const currentStep = step.value;

    return currentStep.action !== 'create' ? [] : relationshipsToCreateThrough(model.value)
        .filter((relationship) => !currentStep.relatedRecords.some(({ relationshipName }) => relationshipName === relationship.methodName));
});

const unusedPaths = computed(() => {
    const currentStep = step.value;

    return currentStep.action !== 'load' ? [] : relationshipPaths(model.value, models.value)
        .filter((relationshipPath) => !currentStep.relationshipPaths.includes(relationshipPath));
});

/** Other fields depend on the action and the model, so they start again. */
function replaceStep(action: StepAction, modelClass: string): void {
    const suitableModels = action === 'attach'
        ? models.value.filter((otherModel) => relationshipsToAttach(otherModel).length > 0)
        : models.value;
    const chosenModel = suitableModels.find((otherModel) => otherModel.modelClass === modelClass) ?? suitableModels[0];

    if (chosenModel !== undefined) {
        step.value = { ...createStep(action, chosenModel), id: step.value.id, expectations: step.value.expectations };
    }
}

/** Returns what was chosen and shows the first option again. */
function takeChoice(event: Event): string {
    const select = event.target as HTMLSelectElement;
    const chosenValue = select.value;
    select.value = '';

    return chosenValue;
}

function createExpectation(kind: string): Expectation | null {
    const firstTable = tables.value[0];
    const firstModel = model.value ?? models.value[0];

    switch (kind) {
        case 'row-count':
            return firstTable === undefined ? null : { kind, connectionName: firstTable.connectionName, tableName: firstTable.title, count: 1 };
        case 'related-count':
            return firstModel === undefined ? null : {
                kind,
                modelClass: firstModel.modelClass,
                relationshipName: firstModel.relationships[0]?.methodName ?? '',
                count: 1,
            };
        case 'no-records-left-behind':
        case 'is-refused':
            return { kind };
        default:
            return null;
    }
}

function addExpectation(event: Event): void {
    const newExpectation = createExpectation(takeChoice(event));

    if (newExpectation !== null) {
        step.value.expectations.push(newExpectation);
    }
}

function chooseTable(expectation: Expectation, cardId: string): void {
    const table = tables.value.find((card) => card.id === cardId);

    if (expectation.kind === 'row-count' && table !== undefined) {
        expectation.connectionName = table.connectionName;
        expectation.tableName = table.title;
    }
}

function relationshipsOf(modelClass: string): string[] {
    return models.value.find((otherModel) => otherModel.modelClass === modelClass)
        ?.relationships.map((relationship) => relationship.methodName) ?? [];
}

function chooseModelOfExpectation(expectation: Expectation, modelClass: string): void {
    if (expectation.kind === 'related-count') {
        expectation.modelClass = modelClass;
        expectation.relationshipName = relationshipsOf(modelClass)[0] ?? '';
    }
}

function valueOf(event: Event): string {
    return (event.target as HTMLSelectElement).value;
}
</script>

<template>
    <div class="step-editor">
        <div class="field-row">
            <select aria-label="Action" :value="step.action" @change="replaceStep(valueOf($event) as StepAction, step.modelClass)">
                <option value="create">Create</option>
                <option value="attach" :disabled="!canAttach">Attach</option>
                <option value="load">Load</option>
                <option value="delete">Delete</option>
            </select>
            <NumberField v-if="step.action === 'create'" v-model="step.count" label="Number of records" />
            <select v-if="step.action === 'delete'" v-model="step.howMany" aria-label="Which records">
                <option value="first">the first</option>
                <option value="all">every</option>
            </select>
            <template v-if="step.action === 'attach'">
                <NumberField v-model="step.count" label="Number of records" />
                <select v-model="step.relationshipName" aria-label="Relationship">
                    <option v-for="relationship in relationshipsToAttach(model)" :key="relationship.methodName">{{ relationship.methodName }}</option>
                </select>
            </template>
            <span v-if="step.action === 'attach'">to every</span>
            <span v-if="step.action === 'load'">every</span>
            <select aria-label="Model" :value="step.modelClass" @change="replaceStep(step.action, valueOf($event))">
                <option v-for="otherModel in modelsToChoose" :key="otherModel.modelClass" :value="otherModel.modelClass">
                    {{ shortClassName(otherModel.modelClass) }}
                </option>
            </select>
        </div>

        <template v-if="step.action === 'create'">
            <div v-for="(relatedRecords, position) in step.relatedRecords" :key="relatedRecords.relationshipName" class="field-row">
                <span>with</span>
                <NumberField v-model="relatedRecords.count" :label="`Number of ${relatedRecords.relationshipName}`" />
                <span class="field-text">{{ relatedRecords.relationshipName }}</span>
                <button type="button" class="remove-button" :aria-label="`Remove ${relatedRecords.relationshipName}`" @click="step.relatedRecords.splice(position, 1)">&times;</button>
            </div>
            <select
                v-if="unusedRelationships.length > 0"
                aria-label="Add related records"
                @change="step.relatedRecords.push({ relationshipName: takeChoice($event), count: 1 })"
            >
                <option value="">Add related records...</option>
                <option v-for="relationship in unusedRelationships" :key="relationship.methodName">{{ relationship.methodName }}</option>
            </select>
        </template>

        <template v-if="step.action === 'load'">
            <div v-for="(relationshipPath, position) in step.relationshipPaths" :key="relationshipPath" class="field-row">
                <span>with</span>
                <span class="field-text">{{ relationshipPath }}</span>
                <button type="button" class="remove-button" :aria-label="`Remove ${relationshipPath}`" @click="step.relationshipPaths.splice(position, 1)">&times;</button>
            </div>
            <select v-if="unusedPaths.length > 0" aria-label="Add a relationship" @change="step.relationshipPaths.push(takeChoice($event))">
                <option value="">Add a relationship...</option>
                <option v-for="relationshipPath in unusedPaths" :key="relationshipPath">{{ relationshipPath }}</option>
            </select>
        </template>

        <h4>What you expect</h4>
        <div v-for="(expectation, position) in step.expectations" :key="position" class="field-row">
            <template v-if="expectation.kind === 'row-count'">
                <select
                    aria-label="Table"
                    :value="`table:${expectation.connectionName}:${expectation.tableName}`"
                    @change="chooseTable(expectation, valueOf($event))"
                >
                    <option v-for="table in tables" :key="table.id" :value="table.id">{{ table.title }}</option>
                </select>
                <span>has</span>
                <NumberField v-model="expectation.count" label="Expected number of rows" :smallest="0" :largest="1000000" />
                <span>rows</span>
            </template>
            <template v-else-if="expectation.kind === 'related-count'">
                <span>Every</span>
                <select aria-label="Expected model" :value="expectation.modelClass" @change="chooseModelOfExpectation(expectation, valueOf($event))">
                    <option v-for="otherModel in models" :key="otherModel.modelClass" :value="otherModel.modelClass">
                        {{ shortClassName(otherModel.modelClass) }}
                    </option>
                </select>
                <span>has</span>
                <NumberField v-model="expectation.count" label="Expected number of related records" :smallest="0" :largest="1000000" />
                <select v-model="expectation.relationshipName" aria-label="Expected relationship">
                    <option v-for="relationshipName in relationshipsOf(expectation.modelClass)" :key="relationshipName">{{ relationshipName }}</option>
                </select>
            </template>
            <span v-else class="field-text">
                {{ expectation.kind === 'is-refused' ? 'The database refuses this step' : 'No records are left behind' }}
            </span>
            <button type="button" class="remove-button" aria-label="Remove this expectation" @click="step.expectations.splice(position, 1)">&times;</button>
        </div>
        <select aria-label="Add an expectation" @change="addExpectation">
            <option value="">Add an expectation...</option>
            <option value="row-count">A table has a number of rows</option>
            <option value="related-count">Records have a number of related records</option>
            <option value="no-records-left-behind">No records are left behind</option>
            <option value="is-refused">The database refuses this step</option>
        </select>
    </div>
</template>
