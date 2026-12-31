<script setup lang="ts">
import { Handle, Position } from '@xyflow/vue';
import { computed } from 'vue';
import { shortClassName } from '../buildMap';
import { visibleColumns } from '../cardSize';
import type { TableCard } from '../mapTypes';
import { describeEffect } from '../playback';
import type { CardEffects, EffectKind } from '../playback';

const { card, effects, showsOnlyKeyColumns } = defineProps<{
    card: TableCard;
    showsOnlyKeyColumns: boolean;
    isHighlighted: boolean;
    isFaded: boolean;
    isOpened: boolean;
    effects?: CardEffects;
}>();

const columns = computed(() => visibleColumns(card, showsOnlyKeyColumns));

const shownEffects = computed(() => (Object.entries(effects ?? {}) as [EffectKind, number][])
    .map(([kind, numberOfRecords]) => ({ kind, text: describeEffect(kind, numberOfRecords) })));

const modelDescription = computed(() => {
    if (card.models.length > 0) {
        return card.models.map((model) => shortClassName(model.modelClass)).join(', ');
    }

    return card.isPivotTable ? 'Pivot table' : 'No model';
});
</script>

<template>
    <div
        class="table-card"
        :class="{ 'is-highlighted': isHighlighted, 'is-faded': isFaded, 'is-opened': isOpened, 'has-no-table': !card.tableExists, 'is-draft': card.isDraft, 'has-records-left-behind': effects?.['left-behind'] }"
    >
        <p v-if="shownEffects.length > 0" class="card-effects">
            <span v-for="{ kind, text } in shownEffects" :key="kind" :class="`effect-${kind}`">{{ text }}</span>
        </p>
        <header>
            <Handle id="header:left" type="source" :position="Position.Left" />
            <Handle id="header:right" type="source" :position="Position.Right" />
            <span class="card-title">{{ card.title }}</span>
            <span class="card-model" :class="{ 'is-missing': card.models.length === 0 && !card.isPivotTable }">{{ modelDescription }}</span>
            <span v-if="card.isDraft" class="draft-tag">Draft</span>
            <span v-if="card.problems.length > 0" class="problem-count" :title="`${card.problems.length} to look at`">{{ card.problems.length }}</span>
        </header>
        <Handle
            v-if="card.tableExists && card.models.length > 0"
            id="new-relationship"
            type="source"
            class="connect-handle nodrag"
            :position="Position.Bottom"
            :is-connectable="true"
            title="Drag to another table to add a relationship"
        />
        <p v-if="!card.tableExists" class="missing-table">This table does not exist</p>
        <ul v-else>
            <li v-for="column in columns" :key="column.name" :class="{ 'is-linked': card.linkedColumnNames.has(column.name), 'is-draft': column.isDraft }">
                <template v-if="card.linkedColumnNames.has(column.name)">
                    <Handle :id="`column:${column.name}:left`" type="source" :position="Position.Left" />
                    <Handle :id="`column:${column.name}:right`" type="source" :position="Position.Right" />
                </template>
                <span class="column-name">{{ column.name }}</span>
                <span v-if="column.isPrimaryKey" class="column-mark">primary</span>
                <span class="column-type">{{ column.type }}{{ column.canBeEmpty ? '?' : '' }}</span>
            </li>
        </ul>
    </div>
</template>
