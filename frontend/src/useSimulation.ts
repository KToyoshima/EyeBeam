import { computed, nextTick, ref, watch } from 'vue';
import { createId } from './createId';
import { mergeScenarios } from './mergeScenarios';
import { buildPlaybackFrame } from './playback';
import type { PlaybackFrame } from './playback';
import type { Scenario, ScenarioResult } from './scenarioTypes';
import { createStep, leaveOutPackageModels, suggestScenario } from './scenarioSteps';
import { ChangedSomewhereElse, requestSavedScenarios, requestSimulation, sendScenarios } from './serverRequests';
import type { ProjectMap } from './useProjectMap';

const waitBeforeSavingInMilliseconds = 400;
const timePerStepInMilliseconds = 2600;

function describeError(error: unknown): string {
    return error instanceof Error ? error.message : String(error);
}

/** Holds the scenarios of the project and the result of the last run. */
export function useSimulation(projectMap: ProjectMap) {
    const scenarios = ref<Scenario[]>([]);
    const selectedScenarioId = ref<string | null>(null);
    const result = ref<ScenarioResult | null>(null);
    const isOpen = ref(false);
    const isRunning = ref(false);
    const isPlaying = ref(false);
    const shownStepPosition = ref<number | null>(null);
    const runNumber = ref(0);
    const runError = ref<string | null>(null);
    const saveError = ref<string | null>(null);

    const models = computed(() => leaveOutPackageModels(projectMap.cards.value.flatMap((card) => card.models))
        .sort((firstModel, secondModel) => firstModel.modelClass.localeCompare(secondModel.modelClass)));
    const tables = computed(() => projectMap.cards.value.filter((card) => card.tableExists));
    const selectedScenario = computed(() => scenarios.value.find((scenario) => scenario.id === selectedScenarioId.value) ?? null);

    const playbackFrame = computed<PlaybackFrame | null>(() => {
        const stepResult = result.value?.steps[shownStepPosition.value ?? -1];

        return !isOpen.value || stepResult === undefined || stepResult.status === 'not-run'
            ? null
            : buildPlaybackFrame(`${runNumber.value}/${shownStepPosition.value}`, stepResult, projectMap.cards.value, projectMap.lines.value);
    });

    let hasLoadedScenarios = false;
    let isSavingAllowed = false;
    let hasUnsavedChanges = false;
    let knownFingerprint = '';
    let knownScenarioIds: ReadonlySet<string> = new Set();
    let saveTimer: ReturnType<typeof setTimeout> | undefined;
    let playbackTimer: ReturnType<typeof setTimeout> | undefined;
    let lastSave: Promise<void> = Promise.resolve();

    async function saveScenarios(canMerge = true): Promise<void> {
        try {
            hasUnsavedChanges = false;
            const sentScenarioIds = new Set(scenarios.value.map((scenario) => scenario.id));
            knownFingerprint = (await sendScenarios(scenarios.value, knownFingerprint)).fingerprint;
            knownScenarioIds = sentScenarioIds;
            saveError.value = null;
        } catch (error) {
            hasUnsavedChanges = true;

            if (error instanceof ChangedSomewhereElse && canMerge) {
                await addNewSavedScenarios();

                return;
            }

            saveError.value = `The last change to your scenarios is not saved. ${describeError(error)}`;
        }
    }

    async function addNewSavedScenarios(): Promise<void> {
        try {
            const saved = await requestSavedScenarios();
            scenarios.value = mergeScenarios(scenarios.value, saved.scenarios, knownScenarioIds);
            knownFingerprint = saved.fingerprint;
        } catch (error) {
            saveError.value = `The last change to your scenarios is not saved. ${describeError(error)}`;

            return;
        }

        await saveScenarios(false);
    }

    /** Runs when the page hears about the saved scenarios. */
    async function loadWhenChanged(savedFingerprint: string): Promise<void> {
        await lastSave;

        // Unsaved changes are merged when they are saved.
        if (!isSavingAllowed || hasUnsavedChanges || savedFingerprint === knownFingerprint) {
            return;
        }

        const saved = await requestSavedScenarios();

        if (hasUnsavedChanges) {
            return;
        }

        scenarios.value = saved.scenarios;
        rememberSaved(saved);
        selectedScenarioId.value = selectedScenario.value?.id ?? scenarios.value[0]?.id ?? null;
        await nextTick();
        clearTimeout(saveTimer);
        hasUnsavedChanges = false;
    }

    function rememberSaved(saved: { scenarios: Scenario[]; fingerprint: string }): void {
        knownFingerprint = saved.fingerprint;
        knownScenarioIds = new Set(saved.scenarios.map((scenario) => scenario.id));
    }

    // A result only says something about the steps that were run.
    watch(() => JSON.stringify(selectedScenario.value), clearResult);

    watch(scenarios, () => {
        if (isSavingAllowed) {
            hasUnsavedChanges = true;
            clearTimeout(saveTimer);
            saveTimer = setTimeout(() => {
                lastSave = lastSave.then(() => saveScenarios());
            }, waitBeforeSavingInMilliseconds);
        }
    }, { deep: true });

    function clearResult(): void {
        pause();
        result.value = null;
        runError.value = null;
        shownStepPosition.value = null;
    }

    async function open(): Promise<void> {
        isOpen.value = true;

        if (hasLoadedScenarios) {
            return;
        }

        try {
            const saved = await requestSavedScenarios();
            scenarios.value = saved.scenarios;
            rememberSaved(saved);
            isSavingAllowed = true;
        } catch (error) {
            // Saving now would replace a file that the person may want to repair.
            saveError.value = `Changes to your scenarios are not saved. ${describeError(error)}`;
        }

        const suggestedScenario = scenarios.value.length === 0 ? suggestScenario(models.value) : null;

        if (suggestedScenario !== null) {
            scenarios.value.push(suggestedScenario);
        }

        hasLoadedScenarios = true;
        selectedScenarioId.value = scenarios.value[0]?.id ?? null;
        await nextTick();
        // The suggestion is saved once the person changes something.
        clearTimeout(saveTimer);
        hasUnsavedChanges = false;
    }

    function close(): void {
        isOpen.value = false;
        pause();
    }

    function addScenario(): void {
        const firstModel = models.value[0];
        const newScenario: Scenario = {
            id: createId('scenario'),
            name: `Scenario ${scenarios.value.length + 1}`,
            steps: firstModel === undefined ? [] : [createStep('create', firstModel)],
        };

        scenarios.value.push(newScenario);
        selectedScenarioId.value = newScenario.id;
    }

    function removeScenario(scenarioToRemove: Scenario): void {
        scenarios.value = scenarios.value.filter((scenario) => scenario.id !== scenarioToRemove.id);
        selectedScenarioId.value = scenarios.value[0]?.id ?? null;
    }

    async function run(): Promise<void> {
        const scenario = selectedScenario.value;

        if (scenario === null || isRunning.value) {
            return;
        }

        clearResult();
        isRunning.value = true;
        const scenarioAsSent = JSON.stringify(scenario);

        try {
            const newResult = await requestSimulation(scenario);

            if (JSON.stringify(selectedScenario.value) !== scenarioAsSent) {
                runError.value = 'The scenario changed while it was running. Run it again to see the new result.';
            } else {
                runNumber.value++;
                result.value = newResult;
                play();
            }
        } catch (error) {
            runError.value = `The scenario could not run. ${describeError(error)}`;
        } finally {
            isRunning.value = false;
        }
    }

    function showStep(stepPosition: number | null): void {
        pause();
        shownStepPosition.value = stepPosition;
    }

    function pause(): void {
        clearTimeout(playbackTimer);
        isPlaying.value = false;
    }

    function play(): void {
        pause();

        if (result.value === null || result.value.steps.length === 0) {
            return;
        }

        isPlaying.value = true;
        shownStepPosition.value = 0;
        playbackTimer = setTimeout(showNextStep, timePerStepInMilliseconds);
    }

    function showNextStep(): void {
        const nextStepPosition = (shownStepPosition.value ?? -1) + 1;
        const nextStep = result.value?.steps[nextStepPosition];

        if (nextStep === undefined || nextStep.status === 'not-run') {
            isPlaying.value = false;

            return;
        }

        shownStepPosition.value = nextStepPosition;
        playbackTimer = setTimeout(showNextStep, timePerStepInMilliseconds);
    }

    return {
        addScenario,
        close,
        isOpen,
        isPlaying,
        isRunning,
        loadWhenChanged,
        models,
        open,
        pause,
        play,
        playbackFrame,
        removeScenario,
        result,
        run,
        runError,
        saveError,
        scenarios,
        selectedScenario,
        selectedScenarioId,
        showStep,
        shownStepPosition,
        tables,
    };
}

export type Simulation = ReturnType<typeof useSimulation>;
