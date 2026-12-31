<script setup lang="ts">
import { computed } from 'vue';
import { describeRelationshipType, shortClassName } from '../buildMap';
import type { TableCard } from '../mapTypes';
import type { ScannedRelationship } from '../scanTypes';
import type { Drafts } from '../useDrafts';
import type { ProjectMap } from '../useProjectMap';

const { card, drafts, projectMap } = defineProps<{ card: TableCard; drafts: Drafts; projectMap: ProjectMap }>();
const emit = defineEmits<{ close: [] }>();

const groupOfCard = computed(() => projectMap.layout.value.groups.find((group) => group.cardIds.includes(card.id)));

function describeRelatedModel(relationship: ScannedRelationship): string {
    const throughModel = relationship.throughModelClass === null ? '' : ` through ${shortClassName(relationship.throughModelClass)}`;

    return relationship.relatedModelClass === null ? '' : shortClassName(relationship.relatedModelClass) + throughModel;
}

function describeType(relationship: ScannedRelationship): string {
    return describeRelationshipType(relationship.type).replace(' through', '');
}
</script>

<template>
    <aside class="card-details" :aria-label="`Details of ${card.title}`">
        <header>
            <h2>{{ card.title }}</h2>
            <button type="button" class="remove-button" aria-label="Close the details" @click="emit('close')">&times;</button>
        </header>

        <div class="field-row">
            <button v-if="card.tableExists && !(card.isDraft && card.isPivotTable)" type="button" @click="drafts.startFields(card)">Add fields</button>
            <button v-if="card.tableExists && card.models[0]" type="button" @click="drafts.startRelationship(card.models[0].modelClass)">Add relationship</button>
        </div>

        <p v-if="groupOfCard" class="group-membership">
            In the group {{ groupOfCard.name }}
            <button type="button" @click="projectMap.leaveGroup([card.id])">Take out</button>
        </p>

        <section v-if="card.problems.length > 0" class="problems">
            <h3>To look at</h3>
            <p v-for="problem in card.problems" :key="problem.explanation">{{ problem.explanation }}</p>
        </section>

        <section v-for="model in card.models" :key="model.modelClass">
            <h3>{{ shortClassName(model.modelClass) }} model</h3>
            <p class="file-path">{{ model.isDraft ? 'A draft, not in your code yet' : model.filePath }}</p>
            <ul v-if="model.relationships.length > 0" class="relationships">
                <li v-for="relationship in model.relationships" :key="relationship.methodName">
                    <code>{{ relationship.methodName }}()</code>
                    <span>{{ describeType(relationship) }} <strong>{{ describeRelatedModel(relationship) }}</strong></span>
                    <button v-if="relationship.draftId" type="button" class="draft-button" @click="drafts.editDraftWithId(relationship.draftId)">Edit draft</button>
                </li>
            </ul>
            <p v-else class="quiet-text">This model has no relationships.</p>
        </section>

        <section v-if="card.columns.length > 0">
            <h3>Columns</h3>
            <table>
                <tbody>
                    <tr v-for="column in card.columns" :key="column.name">
                        <th scope="row">{{ column.name }}</th>
                        <td>
                            {{ column.type }}
                            <small v-if="column.isDraft" class="draft-mark">draft</small>
                            <small v-if="column.isPrimaryKey">primary key</small>
                            <small v-else-if="column.isUnique">unique</small>
                            <small v-if="column.canBeEmpty">can be empty</small>
                            <small v-if="column.defaultValue !== null">default {{ column.defaultValue }}</small>
                        </td>
                    </tr>
                </tbody>
            </table>
        </section>
    </aside>
</template>
