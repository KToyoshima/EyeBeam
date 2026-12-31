<script setup lang="ts">
import { computed } from 'vue';
import type { Drafts } from '../useDrafts';
import FieldRows from './FieldRows.vue';
import ModelForm from './ModelForm.vue';
import RelationshipForm from './RelationshipForm.vue';

const { drafts } = defineProps<{ drafts: Drafts }>();
const { editedDraft, isEditedDraftSaved, isSaving, loadError, problemsOfEditedDraft, saveError } = drafts;

const title = computed(() => {
    switch (editedDraft.value?.kind) {
        case 'model':
            return isEditedDraftSaved.value ? 'Drafted model' : 'New model';
        case 'table-change':
            return `New fields for ${editedDraft.value.draft.tableName}`;
        default:
            return isEditedDraftSaved.value ? 'Drafted relationship' : 'New relationship';
    }
});
</script>

<template>
    <aside v-if="editedDraft" class="draft-panel" aria-label="Draft">
        <header>
            <h2>{{ title }}</h2>
            <button type="button" class="remove-button" aria-label="Close the draft" @click="drafts.stopEditing()">&times;</button>
        </header>
        <p class="quiet-text">A draft shows on the map and in simulations. Your code and database stay as they are.</p>

        <form @submit.prevent="drafts.saveEditedDraft()">
            <ModelForm v-if="editedDraft.kind === 'model'" v-model="editedDraft.draft" />
            <FieldRows v-else-if="editedDraft.kind === 'table-change'" v-model="editedDraft.draft.fields" />
            <RelationshipForm v-else v-model="editedDraft.draft" :drafts="drafts" />

            <p v-if="loadError ?? saveError" class="is-not-met" role="alert">{{ loadError ?? saveError }}</p>
            <div v-if="problemsOfEditedDraft.length > 0" class="draft-problems" role="status">
                <strong>The draft is saved. Look at this:</strong>
                <p v-for="problem in problemsOfEditedDraft" :key="problem.explanation" :class="{ 'is-not-met': problem.isBlocking }">
                    {{ problem.isBlocking ? 'Fix first:' : 'Note:' }} {{ problem.explanation }}
                </p>
            </div>

            <div class="field-row">
                <button type="submit" class="main-button" :disabled="isSaving || loadError !== null">{{ isSaving ? 'Saving...' : 'Save draft' }}</button>
                <button v-if="isEditedDraftSaved" type="button" :disabled="isSaving" @click="drafts.discardEditedDraft()">Discard draft</button>
                <button type="button" @click="drafts.stopEditing()">{{ problemsOfEditedDraft.length > 0 ? 'Close' : 'Cancel' }}</button>
            </div>
        </form>
    </aside>
</template>
