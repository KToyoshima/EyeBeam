<script setup lang="ts">
import { labelsByFieldType } from '../draftTypes';
import type { DraftedField, FieldType } from '../draftTypes';
import { createField } from '../useDrafts';

const fields = defineModel<DraftedField[]>({ required: true });

function canHaveDefault(field: DraftedField): boolean {
    return field.type !== 'text' && field.type !== 'json';
}

function changeType(field: DraftedField, event: Event): void {
    field.type = (event.target as HTMLSelectElement).value as FieldType;
    field.defaultValue = null;
    field.isUnique = field.isUnique && canHaveDefault(field);
}

/** An empty input means that there is no default. */
function changeDefault(field: DraftedField, event: Event): void {
    const enteredText = (event.target as HTMLInputElement | HTMLSelectElement).value;
    field.defaultValue = enteredText === '' ? null : enteredText;
}
</script>

<template>
    <ul class="drafted-fields">
        <li v-for="(field, position) in fields" :key="field.id">
            <div class="field-row">
                <input v-model.trim="field.name" type="text" required maxlength="64" placeholder="Field name" :aria-label="`Name of field ${position + 1}`">
                <select :value="field.type" :aria-label="`Type of field ${position + 1}`" @change="changeType(field, $event)">
                    <option v-for="(label, fieldType) in labelsByFieldType" :key="fieldType" :value="fieldType">{{ label }}</option>
                </select>
                <button type="button" class="remove-button" :aria-label="`Remove field ${position + 1}`" @click="fields.splice(position, 1)">&times;</button>
            </div>
            <div class="field-row">
                <label><input v-model="field.canBeEmpty" type="checkbox"> Can be empty</label>
                <label v-if="canHaveDefault(field)"><input v-model="field.isUnique" type="checkbox"> Unique</label>
                <select v-if="field.type === 'boolean'" :value="field.defaultValue ?? ''" :aria-label="`Default of field ${position + 1}`" @change="changeDefault(field, $event)">
                    <option value="">No default</option>
                    <option value="true">Default: yes</option>
                    <option value="false">Default: no</option>
                </select>
                <input
                    v-else-if="canHaveDefault(field)"
                    type="text"
                    maxlength="255"
                    placeholder="No default"
                    :value="field.defaultValue ?? ''"
                    :aria-label="`Default of field ${position + 1}`"
                    @input="changeDefault(field, $event)"
                >
            </div>
        </li>
    </ul>
    <button type="button" @click="fields.push(createField())">Add field</button>
</template>
