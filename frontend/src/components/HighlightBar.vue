<script setup lang="ts">
import { nextTick, ref, useTemplateRef } from 'vue';
import type { ProjectMap } from '../useProjectMap';

const { projectMap } = defineProps<{ projectMap: ProjectMap }>();
const { highlightedCardIds } = projectMap;

const nameBeingEntered = ref<'group' | 'highlight' | null>(null);
const enteredName = ref('');
const nameInput = useTemplateRef<HTMLInputElement>('nameInput');

async function askForName(purpose: 'group' | 'highlight'): Promise<void> {
    nameBeingEntered.value = purpose;
    enteredName.value = '';
    await nextTick();
    nameInput.value?.focus();
}

function useEnteredName(): void {
    const name = enteredName.value.trim();

    if (name === '') {
        return;
    }

    if (nameBeingEntered.value === 'group') {
        void projectMap.createGroup(name, [...highlightedCardIds.value]);
    } else {
        projectMap.saveHighlight(name);
    }

    nameBeingEntered.value = null;
}
</script>

<template>
    <div class="highlight-bar" role="toolbar" aria-label="Highlighted tables">
        <form v-if="nameBeingEntered" @submit.prevent="useEnteredName" @keydown.esc="nameBeingEntered = null">
            <input
                ref="nameInput"
                v-model="enteredName"
                type="text"
                maxlength="100"
                :placeholder="nameBeingEntered === 'group' ? 'Group name' : 'Highlight name'"
                :aria-label="nameBeingEntered === 'group' ? 'Group name' : 'Highlight name'"
            >
            <button type="submit" class="main-button" :disabled="enteredName.trim() === ''">
                {{ nameBeingEntered === 'group' ? 'Create group' : 'Save highlight' }}
            </button>
            <button type="button" @click="nameBeingEntered = null">Cancel</button>
        </form>
        <template v-else>
            <strong>{{ highlightedCardIds.size }} highlighted</strong>
            <button type="button" @click="projectMap.highlightConnectedCards()">Add connected</button>
            <button type="button" @click="askForName('group')">Group</button>
            <button type="button" @click="askForName('highlight')">Save highlight</button>
            <button type="button" @click="projectMap.highlight([])">Clear</button>
        </template>
    </div>
</template>
