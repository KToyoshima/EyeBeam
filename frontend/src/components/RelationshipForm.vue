<script setup lang="ts">
import { computed } from 'vue';
import { shortClassName } from '../buildMap';
import type { DraftedRelationship, DraftedRelationshipType } from '../draftTypes';
import { suggestRelationshipNames } from '../suggestNames';
import type { Drafts } from '../useDrafts';

const { drafts } = defineProps<{ drafts: Drafts }>();
const draft = defineModel<DraftedRelationship>({ required: true });
const { models } = drafts;

const modelName = computed(() => shortClassName(draft.value.modelClass));
const relatedModelName = computed(() => shortClassName(draft.value.relatedModelClass));
const tableWithKey = computed(() => {
    const modelClassWithKey = draft.value.type === 'BelongsTo' ? draft.value.modelClass : draft.value.relatedModelClass;

    return models.value.find((model) => model.modelClass === modelClassWithKey)?.tableName ?? '';
});
const referencedModelName = computed(() => draft.value.type === 'BelongsTo' ? relatedModelName.value : modelName.value);

const hasInverse = computed({
    get: () => draft.value.inverseName !== null,
    set: (isWanted: boolean) => {
        draft.value.inverseName = isWanted
            ? suggestRelationshipNames(draft.value.type, draft.value.modelClass, draft.value.relatedModelClass).inverseName ?? ''
            : null;
    },
});

/** Other names fit when the type or a model changes. */
function suggestAgain(changes: { type?: string; modelClass?: string; relatedModelClass?: string }): void {
    draft.value = {
        id: draft.value.id,
        ...drafts.suggestRelationship(
            (changes.type ?? draft.value.type) as DraftedRelationshipType,
            changes.modelClass ?? draft.value.modelClass,
            changes.relatedModelClass ?? draft.value.relatedModelClass,
        ),
    };
}

/** A key that cannot be empty cannot be emptied either. */
function keepDeleteRulePossible(): void {
    if (!draft.value.keyCanBeEmpty && draft.value.whenDeleted === 'set-empty') {
        draft.value.whenDeleted = 'restrict';
    }
}

function valueOf(event: Event): string {
    return (event.target as HTMLSelectElement).value;
}
</script>

<template>
    <div class="relationship-sentence">
        <select aria-label="First model" :value="draft.modelClass" @change="suggestAgain({ modelClass: valueOf($event) })">
            <option v-for="model in models" :key="model.modelClass" :value="model.modelClass">{{ shortClassName(model.modelClass) }}</option>
        </select>
        <select aria-label="Type" :value="draft.type" @change="suggestAgain({ type: valueOf($event) })">
            <option value="HasMany">has many</option>
            <option value="HasOne">has one</option>
            <option value="BelongsTo">belongs to</option>
            <option value="BelongsToMany">belongs to many</option>
        </select>
        <select aria-label="Second model" :value="draft.relatedModelClass" @change="suggestAgain({ relatedModelClass: valueOf($event) })">
            <option v-for="model in models" :key="model.modelClass" :value="model.modelClass">{{ shortClassName(model.modelClass) }}</option>
        </select>
    </div>

    <h3>Names in the code</h3>
    <label class="stacked-label">
        On {{ modelName }}
        <input v-model.trim="draft.relationshipName" type="text" required maxlength="100" aria-label="Relationship name">
    </label>
    <label class="inline-label"><input v-model="hasInverse" type="checkbox"> Also add it to {{ relatedModelName }}</label>
    <input v-if="draft.inverseName !== null" v-model.trim="draft.inverseName" type="text" required maxlength="100" :aria-label="`Name on ${relatedModelName}`">

    <h3>{{ draft.type === 'BelongsToMany' ? 'Pivot table' : 'Key' }}</h3>
    <template v-if="draft.type === 'BelongsToMany'">
        <label class="stacked-label">
            Table name
            <input v-model.trim="draft.pivotTableName" type="text" required maxlength="64">
        </label>
        <label class="stacked-label">
            Key of {{ modelName }}
            <input v-model.trim="draft.keyColumnName" type="text" required maxlength="64">
        </label>
        <label class="stacked-label">
            Key of {{ relatedModelName }}
            <input v-model.trim="draft.relatedKeyColumnName" type="text" required maxlength="64">
        </label>
    </template>
    <template v-else>
        <label class="stacked-label">
            Field in {{ tableWithKey }}
            <input v-model.trim="draft.keyColumnName" type="text" required maxlength="64" aria-label="Key">
        </label>
        <label class="inline-label"><input v-model="draft.keyCanBeEmpty" type="checkbox" @change="keepDeleteRulePossible"> Can be empty</label>
        <label class="stacked-label">
            When the {{ referencedModelName }} is deleted
            <select v-model="draft.whenDeleted">
                <option value="restrict">Refuse, while {{ tableWithKey }} point at it</option>
                <option value="cascade">Delete its {{ tableWithKey }} too</option>
                <option value="set-empty" :disabled="!draft.keyCanBeEmpty">Empty the key</option>
            </select>
        </label>
    </template>
</template>
