<script setup lang="ts">
import { computed } from 'vue';
import { shortClassName } from '../buildMap';
import type { DraftedModel } from '../draftTypes';
import { suggestTableName } from '../suggestNames';
import FieldRows from './FieldRows.vue';

const draft = defineModel<DraftedModel>({ required: true });

const modelName = computed({
    get: () => shortClassName(draft.value.modelClass),
    set: (newName: string) => {
        const namespace = draft.value.modelClass.slice(0, draft.value.modelClass.length - modelName.value.length);

        // The table name follows until the person chooses another one.
        if (draft.value.tableName === suggestTableName(modelName.value)) {
            draft.value.tableName = suggestTableName(newName);
        }

        draft.value.modelClass = namespace + newName;
    },
});
</script>

<template>
    <label class="stacked-label">
        Model name
        <input v-model.trim="modelName" type="text" required maxlength="100" placeholder="Supplier">
    </label>
    <label class="stacked-label">
        Table name
        <input v-model.trim="draft.tableName" type="text" required maxlength="64" placeholder="suppliers">
    </label>
    <h3>Fields</h3>
    <p class="quiet-text">Every new table also gets id, created_at and updated_at.</p>
    <FieldRows v-model="draft.fields" />
</template>
