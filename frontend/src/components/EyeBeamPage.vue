<script setup lang="ts">
import { VueFlowProvider } from '@xyflow/vue';
import { computed, nextTick, onMounted, useTemplateRef, watch } from 'vue';
import type { TableCard } from '../mapTypes';
import { projectName } from '../serverRequests';
import { hasAiId } from '../madeByAiTool';
import { useAiActivity } from '../useAiActivity';
import { useCodeChanges } from '../useCodeChanges';
import { useDrafts } from '../useDrafts';
import { useProjectMap } from '../useProjectMap';
import { useSimulation } from '../useSimulation';
import CardDetails from './CardDetails.vue';
import ChangesPanel from './ChangesPanel.vue';
import DraftPanel from './DraftPanel.vue';
import HighlightBar from './HighlightBar.vue';
import MapCanvas from './MapCanvas.vue';
import SimulationPanel from './SimulationPanel.vue';
import TableList from './TableList.vue';

const projectMap = useProjectMap();
const { cards, highlightedCardIds, isScanning, layout, layoutError, openedCard, openedCardId, saveStatus, scanError } = projectMap;
const drafts = useDrafts(projectMap, () => codeChanges.writeWhenWanted());
const codeChanges = useCodeChanges(projectMap, drafts);
const { openedStep, pendingMigrationNames } = codeChanges;
const { editedDraft } = drafts;
const simulation = useSimulation(projectMap);
const { isOpen: isSimulationOpen, playbackFrame } = simulation;
const aiActivity = useAiActivity(drafts, simulation, codeChanges);
const { approvalRequest, declineError } = aiActivity;
const mapCanvas = useTemplateRef('mapCanvas');

const statusText = computed(() => {
    if (isScanning.value) {
        return 'Scanning...';
    }

    return { saved: '', saving: 'Saving...', failed: 'Not saved' }[saveStatus.value];
});

async function scanAgain(): Promise<void> {
    await Promise.all([projectMap.scan(), codeChanges.findPendingMigrations()]);
}

function showCard(card: TableCard): void {
    openedCardId.value = card.id;
    mapCanvas.value?.showCard(card);
}

async function arrangeEverything(): Promise<void> {
    await projectMap.arrange();
    await nextTick();
    mapCanvas.value?.showEverything();
}

async function toggleSimulation(): Promise<void> {
    openedCardId.value = null;
    drafts.stopEditing();
    codeChanges.close();

    if (isSimulationOpen.value) {
        simulation.close();
    } else {
        await simulation.open();
    }

    // The panel takes a part of the map's space.
    await nextTick();
    mapCanvas.value?.showEverything();
}

/** A new card can be placed outside the part of the map that is on the screen. */
watch(() => projectMap.drafts.value.models, async (models, previousModels) => {
    // The map stays where it is when an AI tool drafts something.
    const newModel = models.find((model) => !hasAiId(model) && !previousModels.some((previousModel) => previousModel.id === model.id));
    const card = projectMap.cards.value.find((otherCard) => otherCard.title === newModel?.tableName && otherCard.connectionName === newModel.connectionName);

    if (card !== undefined) {
        await nextTick();
        mapCanvas.value?.showCard(card);
    }
});

function startRelationship(card: TableCard, relatedCard: TableCard): void {
    const [model] = card.models;
    const [relatedModel] = relatedCard.models;

    if (model !== undefined && relatedModel !== undefined) {
        drafts.startRelationship(model.modelClass, relatedModel.modelClass);
    }
}

onMounted(async () => {
    await drafts.load();
    await projectMap.start();
    await codeChanges.findPendingMigrations();
    await aiActivity.check();
    await nextTick();
    mapCanvas.value?.showEverything();
});
</script>

<template>
    <div class="page">
        <header class="page-header">
            <h1>EyeBeam <span>{{ projectName }}</span></h1>
            <span class="status" role="status">{{ statusText }}</span>
            <label><input v-model="layout.showsOnlyKeyColumns" type="checkbox"> Key columns only</label>
            <button type="button" :disabled="isScanning" @click="drafts.startModel()">Add model</button>
            <button type="button" :disabled="isScanning" @click="arrangeEverything">Arrange</button>
            <button type="button" :disabled="isScanning" @click="scanAgain">Scan again</button>
            <button type="button" class="simulate-button" :aria-pressed="isSimulationOpen" :disabled="isScanning" @click="toggleSimulation">Simulate</button>
        </header>

        <p v-if="scanError" class="error-message" role="alert">{{ scanError }}</p>
        <p v-if="layoutError" class="error-message" role="alert">{{ layoutError }}</p>

        <div v-if="approvalRequest" class="approval-request" role="region" aria-label="Request of an AI tool">
            <p>
                <strong>An AI tool asks to {{ approvalRequest.kind === 'write-to-code' ? 'write the drafts to your code' : 'update your database' }}.</strong>
                {{ approvalRequest.reason }}
            </p>
            <button v-if="openedStep !== (approvalRequest.kind === 'write-to-code' ? 'code' : 'database')" type="button" class="main-button" @click="aiActivity.lookAtChanges()">Look at the changes</button>
            <button type="button" @click="aiActivity.decline()">Decline</button>
            <p v-if="declineError" class="is-not-met" role="alert">{{ declineError }}</p>
        </div>

        <p v-if="pendingMigrationNames.length > 0 && openedStep !== 'database'" class="update-message" role="status">
            {{ pendingMigrationNames.length === 1 ? '1 migration has' : `${pendingMigrationNames.length} migrations have` }} not run yet, so your database is behind your code.
            <button type="button" @click="codeChanges.openDatabase()">Update database</button>
        </p>

        <div class="page-content">
            <TableList :project-map="projectMap" :drafts="drafts" :code-changes="codeChanges" @show="showCard" />
            <main>
                <VueFlowProvider>
                    <MapCanvas ref="mapCanvas" :project-map="projectMap" :playback-frame="playbackFrame" @leave-playback="simulation.showStep(null)" @connect-cards="startRelationship" />
                </VueFlowProvider>
                <p v-if="!isScanning && !scanError && cards.length === 0" class="empty-map">
                    No tables or models were found. Run your migrations, then choose Scan again.
                </p>
                <HighlightBar v-if="highlightedCardIds.size > 0 && !playbackFrame" :project-map="projectMap" />
            </main>
            <DraftPanel v-if="editedDraft" :drafts="drafts" />
            <ChangesPanel v-else-if="openedStep" :code-changes="codeChanges" />
            <SimulationPanel v-else-if="isSimulationOpen" :simulation="simulation" :number-of-drafts="drafts.allDrafts.value.length" />
            <CardDetails v-else-if="openedCard" :card="openedCard" :project-map="projectMap" :drafts="drafts" @close="openedCardId = null" />
        </div>
    </div>
</template>
