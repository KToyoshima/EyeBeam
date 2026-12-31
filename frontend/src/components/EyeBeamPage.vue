<script setup lang="ts">
import { VueFlowProvider } from '@xyflow/vue';
import { computed, nextTick, onMounted, useTemplateRef } from 'vue';
import type { TableCard } from '../mapTypes';
import { projectName } from '../serverRequests';
import { useProjectMap } from '../useProjectMap';
import { useSimulation } from '../useSimulation';
import CardDetails from './CardDetails.vue';
import HighlightBar from './HighlightBar.vue';
import MapCanvas from './MapCanvas.vue';
import SimulationPanel from './SimulationPanel.vue';
import TableList from './TableList.vue';

const projectMap = useProjectMap();
const { cards, highlightedCardIds, isScanning, layout, layoutError, openedCard, openedCardId, saveStatus, scanError } = projectMap;
const simulation = useSimulation(projectMap);
const { isOpen: isSimulationOpen, playbackFrame } = simulation;
const mapCanvas = useTemplateRef('mapCanvas');

const statusText = computed(() => {
    if (isScanning.value) {
        return 'Scanning...';
    }

    return { saved: '', saving: 'Saving...', failed: 'Not saved' }[saveStatus.value];
});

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

    if (isSimulationOpen.value) {
        simulation.close();
    } else {
        await simulation.open();
    }

    // The panel takes a part of the map's space.
    await nextTick();
    mapCanvas.value?.showEverything();
}

onMounted(async () => {
    await projectMap.start();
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
            <button type="button" :disabled="isScanning" @click="arrangeEverything">Arrange</button>
            <button type="button" :disabled="isScanning" @click="projectMap.scan()">Scan again</button>
            <button type="button" class="simulate-button" :aria-pressed="isSimulationOpen" :disabled="isScanning" @click="toggleSimulation">Simulate</button>
        </header>

        <p v-if="scanError" class="error-message" role="alert">{{ scanError }}</p>
        <p v-if="layoutError" class="error-message" role="alert">{{ layoutError }}</p>

        <div class="page-content">
            <TableList :project-map="projectMap" @show="showCard" />
            <main>
                <VueFlowProvider>
                    <MapCanvas ref="mapCanvas" :project-map="projectMap" :playback-frame="playbackFrame" @leave-playback="simulation.showStep(null)" />
                </VueFlowProvider>
                <p v-if="!isScanning && !scanError && cards.length === 0" class="empty-map">
                    No tables or models were found. Run your migrations, then choose Scan again.
                </p>
                <HighlightBar v-if="highlightedCardIds.size > 0 && !playbackFrame" :project-map="projectMap" />
            </main>
            <SimulationPanel v-if="isSimulationOpen" :simulation="simulation" />
            <CardDetails v-else-if="openedCard" :card="openedCard" :project-map="projectMap" @close="openedCardId = null" />
        </div>
    </div>
</template>
