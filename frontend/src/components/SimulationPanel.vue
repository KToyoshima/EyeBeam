<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import type { Scenario, ScenarioStep, StepResult } from '../scenarioTypes';
import { createStep, describeExpectation, describeStep } from '../scenarioSteps';
import type { Simulation } from '../useSimulation';
import StepEditor from './StepEditor.vue';
import StepOutcome from './StepOutcome.vue';

const { simulation } = defineProps<{ simulation: Simulation; numberOfDrafts: number }>();
const { isPlaying, isRunning, models, result, runError, saveError, scenarios, selectedScenario, selectedScenarioId, shownStepPosition } = simulation;

const editedStepId = ref<string | null>(null);
const scenarioIdToDelete = ref<string | null>(null);

const summary = computed(() => {
    if (result.value === null) {
        return null;
    }

    const failedStepPosition = result.value.steps.findIndex((stepResult) => stepResult.status === 'failed');

    return {
        'passed': 'Every step passed.',
        'failed': `Step ${failedStepPosition + 1} failed.`,
        'could-not-run': result.value.explanation ?? 'The scenario could not run.',
    }[result.value.status];
});

watch(isRunning, (hasStarted) => {
    if (hasStarted) {
        editedStepId.value = null;
    }
});

function resultOf(stepPosition: number): StepResult | undefined {
    return result.value?.steps[stepPosition];
}

function statusText(stepResult: StepResult): string {
    return { 'passed': 'Passed', 'failed': 'Failed', 'not-run': 'Not run' }[stepResult.status];
}

/** The first press asks, the second one deletes. */
function deleteScenario(scenario: Scenario): void {
    if (scenarioIdToDelete.value === scenario.id) {
        simulation.removeScenario(scenario);
        scenarioIdToDelete.value = null;
    } else {
        scenarioIdToDelete.value = scenario.id;
    }
}

function addStep(): void {
    const lastStep = selectedScenario.value?.steps.at(-1);
    const model = models.value.find((otherModel) => otherModel.modelClass === lastStep?.modelClass) ?? models.value[0];

    if (selectedScenario.value !== null && model !== undefined) {
        const newStep = createStep('create', model);
        selectedScenario.value.steps.push(newStep);
        editedStepId.value = newStep.id;
    }
}

function moveStepUp(stepPosition: number): void {
    const steps = selectedScenario.value?.steps;
    const [movedStep] = steps?.splice(stepPosition, 1) ?? [];

    if (movedStep !== undefined) {
        steps?.splice(stepPosition - 1, 0, movedStep);
    }
}

function toggleEditing(step: ScenarioStep): void {
    editedStepId.value = editedStepId.value === step.id ? null : step.id;
}
</script>

<template>
    <aside class="simulation-panel" aria-label="Simulation">
        <header>
            <h2>Simulate</h2>
            <button type="button" class="remove-button" aria-label="Close the simulation" @click="simulation.close()">&times;</button>
        </header>
        <p class="quiet-text">Runs sample data through your real models, in a separate database. Your own data is not touched.</p>
        <p v-if="numberOfDrafts > 0" class="draft-note">Includes your {{ numberOfDrafts === 1 ? 'draft' : `${numberOfDrafts} drafts` }}.</p>
        <p v-if="saveError" class="is-not-met" role="alert">{{ saveError }}</p>

        <div class="field-row">
            <select v-if="scenarios.length > 0" v-model="selectedScenarioId" aria-label="Scenario">
                <option v-for="scenario in scenarios" :key="scenario.id" :value="scenario.id">{{ scenario.name }}</option>
            </select>
            <button type="button" :disabled="models.length === 0" @click="simulation.addScenario()">New scenario</button>
        </div>

        <template v-if="selectedScenario">
            <div class="field-row">
                <input v-model.lazy.trim="selectedScenario.name" type="text" maxlength="100" required aria-label="Scenario name">
                <button type="button" @click="deleteScenario(selectedScenario)" @blur="scenarioIdToDelete = null">
                    {{ scenarioIdToDelete === selectedScenario.id ? 'Delete for good?' : 'Delete' }}
                </button>
            </div>

            <div class="run-bar">
                <button type="button" class="main-button" :disabled="isRunning || selectedScenario.steps.length === 0" @click="simulation.run()">
                    {{ isRunning ? 'Running...' : 'Run scenario' }}
                </button>
                <template v-if="result && result.steps.length > 0">
                    <button v-if="isPlaying" type="button" @click="simulation.pause()">Pause</button>
                    <button v-else type="button" @click="simulation.play()">Play again</button>
                </template>
            </div>

            <p v-if="runError" class="is-not-met" role="alert">{{ runError }}</p>
            <p v-if="summary" class="run-summary" :class="result?.status === 'passed' ? 'is-met' : 'is-not-met'" role="status">{{ summary }}</p>

            <ol class="step-list">
                <li
                    v-for="(step, stepPosition) in selectedScenario.steps"
                    :key="step.id"
                    :class="{ 'is-shown': shownStepPosition === stepPosition }"
                >
                    <div class="step-title">
                        <button
                            v-if="resultOf(stepPosition)"
                            type="button"
                            class="step-name"
                            :aria-label="`Show step ${stepPosition + 1} on the map`"
                            @click="simulation.showStep(stepPosition)"
                        >
                            {{ stepPosition + 1 }}. {{ describeStep(step) }}
                        </button>
                        <span v-else class="step-name">{{ stepPosition + 1 }}. {{ describeStep(step) }}</span>
                        <span v-if="resultOf(stepPosition)" class="step-status" :class="`is-${resultOf(stepPosition)?.status}`">
                            {{ statusText(resultOf(stepPosition)!) }}
                        </span>
                    </div>

                    <StepOutcome v-if="resultOf(stepPosition)" :step-result="resultOf(stepPosition)!" />
                    <ul v-else-if="editedStepId !== step.id" class="expected-list">
                        <li v-for="(expectation, position) in step.expectations" :key="position">Expect: {{ describeExpectation(expectation) }}</li>
                    </ul>

                    <StepEditor v-if="editedStepId === step.id" v-model="selectedScenario.steps[stepPosition]!" :simulation="simulation" />

                    <div class="step-buttons">
                        <button type="button" :aria-label="`${editedStepId === step.id ? 'Finish' : 'Edit'} step ${stepPosition + 1}`" @click="toggleEditing(step)">
                            {{ editedStepId === step.id ? 'Done' : 'Edit' }}
                        </button>
                        <button v-if="stepPosition > 0" type="button" :aria-label="`Move step ${stepPosition + 1} up`" @click="moveStepUp(stepPosition)">Move up</button>
                        <button type="button" :aria-label="`Remove step ${stepPosition + 1}`" @click="selectedScenario.steps.splice(stepPosition, 1)">Remove</button>
                    </div>
                </li>
            </ol>
            <button type="button" @click="addStep">Add step</button>
        </template>
        <p v-else class="quiet-text">Make a scenario to see what happens to your records.</p>
    </aside>
</template>
