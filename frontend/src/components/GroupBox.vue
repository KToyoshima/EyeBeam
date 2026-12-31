<script setup lang="ts">
import { Handle, Position } from '@xyflow/vue';
import { groupColorNames } from '../mapTypes';
import type { TableGroup } from '../mapTypes';

const { group } = defineProps<{ group: TableGroup; numberOfCards: number; isFaded: boolean }>();
const emit = defineEmits<{ remove: []; highlight: [] }>();

function rename(inputEvent: Event): void {
    const nameInput = inputEvent.target as HTMLInputElement;

    // A group always keeps a name, so an empty field goes back to the old one.
    group.name = nameInput.value.trim() || group.name;
    nameInput.value = group.name;
}

function useNextColor(): void {
    const nextPosition = (groupColorNames.indexOf(group.colorName) + 1) % groupColorNames.length;

    group.colorName = groupColorNames[nextPosition] ?? 'blue';
}
</script>

<template>
    <div class="group-box" :class="[`color-${group.colorName}`, { 'is-faded': isFaded, 'is-collapsed': group.isCollapsed }]">
        <Handle id="group:left" type="source" :position="Position.Left" />
        <Handle id="group:right" type="source" :position="Position.Right" />
        <header class="group-header">
            <button class="color-button nodrag" type="button" :aria-label="`Change the color of ${group.name}`" title="Change color" @click="useNextColor" />
            <input
                class="nodrag"
                type="text"
                maxlength="100"
                aria-label="Group name"
                :value="group.name"
                @change="rename"
                @keydown.enter="($event.target as HTMLInputElement).blur()"
            >
            <button class="nodrag" type="button" @click="group.isCollapsed = !group.isCollapsed">
                {{ group.isCollapsed ? 'Open' : 'Collapse' }}
            </button>
            <template v-if="!group.isCollapsed">
                <button class="nodrag" type="button" @click="emit('highlight')">Highlight</button>
                <button class="nodrag" type="button" @click="emit('remove')">Ungroup</button>
            </template>
        </header>
        <p v-if="group.isCollapsed" class="group-size">{{ numberOfCards }} {{ numberOfCards === 1 ? 'table' : 'tables' }}</p>
    </div>
</template>
