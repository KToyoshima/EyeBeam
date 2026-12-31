<script setup lang="ts">
import { Background, ConnectionMode, Controls, MarkerType, MiniMap, useVueFlow, VueFlow } from '@xyflow/vue';
import type { Edge, Node, NodeDragEvent, NodeMouseEvent } from '@xyflow/vue';
import { computed } from 'vue';
import { boxAround, boxContains, cardHeight, cardWidth, centerOf, collapsedGroupHeight, collapsedGroupWidth } from '../cardSize';
import type { MapBox, RelationshipLine, TableCard, TableGroup } from '../mapTypes';
import type { CardEffects, LineEffect, PlaybackFrame } from '../playback';
import type { ProjectMap } from '../useProjectMap';
import GroupBox from './GroupBox.vue';
import MovingLine from './MovingLine.vue';
import TableCardBox from './TableCardBox.vue';

const mostLinesWithLabels = 40;
const mostLinesThatMove = 80;
const fewestCardsWithMiniMap = 15;

const { projectMap, playbackFrame } = defineProps<{ projectMap: ProjectMap; playbackFrame: PlaybackFrame | null }>();
const emit = defineEmits<{ leavePlayback: []; connectCards: [card: TableCard, relatedCard: TableCard] }>();
const { cards, cardsById, layout, lines, openedCardId } = projectMap;
const { fitBounds, setCenter } = useVueFlow();

type TableCardNode = Node<{
    card: TableCard;
    showsOnlyKeyColumns: boolean;
    isHighlighted: boolean;
    isFaded: boolean;
    isOpened: boolean;
    effects: CardEffects | undefined;
}, 'table-card'>;

type GroupBoxNode = Node<{ group: TableGroup; numberOfCards: number; isFaded: boolean }, 'group-box'>;

type LineOnMap = Edge<{ isMoving: boolean; distanceFromCard: number; effect: LineEffect | undefined; frameId: string | undefined }, 'moving-line'>;

interface GroupOnMap {
    group: TableGroup;
    cardIds: string[];
    box: MapBox;
}

/** While a scenario is shown, the tables of its current step stand out. */
const highlightedCardIds = computed<ReadonlySet<string>>(() => playbackFrame === null || playbackFrame.effectsByCardId.size === 0
    ? projectMap.highlightedCardIds.value
    : new Set(playbackFrame.effectsByCardId.keys()));

const hasHighlight = computed(() => highlightedCardIds.value.size > 0);

function boxOfCard(card: TableCard): MapBox {
    const position = layout.value.cardPositions[card.id] ?? { x: 0, y: 0 };

    return { ...position, width: cardWidth, height: cardHeight(card, layout.value.showsOnlyKeyColumns) };
}

function boxOfGroup(group: TableGroup, cardIds: string[]): MapBox {
    const boxesOfCards = cardIds.flatMap((cardId) => {
        const card = cardsById.value.get(cardId);

        return card === undefined ? [] : [boxOfCard(card)];
    });
    const surroundingBox = boxAround(boxesOfCards);

    return group.isCollapsed
        ? { ...surroundingBox, width: collapsedGroupWidth, height: collapsedGroupHeight }
        : surroundingBox;
}

// A saved group can contain tables that no longer exist.
const groupsOnMap = computed<GroupOnMap[]>(() => layout.value.groups.flatMap((group) => {
    const cardIds = group.cardIds.filter((cardId) => cardsById.value.has(cardId));

    return cardIds.length === 0 ? [] : [{ group, cardIds, box: boxOfGroup(group, cardIds) }];
}));

const collapsedGroupByCardId = computed(() => new Map(groupsOnMap.value
    .filter(({ group }) => group.isCollapsed)
    .flatMap((groupOnMap) => groupOnMap.cardIds.map((cardId) => [cardId, groupOnMap] as const))));

const nodes = computed<(TableCardNode | GroupBoxNode)[]>(() => [
    ...groupsOnMap.value.map(({ group, cardIds, box }): GroupBoxNode => ({
        id: group.id,
        type: 'group-box',
        position: { x: box.x, y: box.y },
        width: box.width,
        height: box.height,
        dragHandle: '.group-header',
        zIndex: group.isCollapsed ? 1 : -1,
        class: group.isCollapsed ? 'collapsed-group' : 'open-group',
        ariaLabel: `Group ${group.name}`,
        data: {
            group,
            numberOfCards: cardIds.length,
            isFaded: hasHighlight.value && !cardIds.some((cardId) => highlightedCardIds.value.has(cardId)),
        },
    })),
    ...cards.value.filter((card) => !collapsedGroupByCardId.value.has(card.id)).map((card): TableCardNode => {
        const box = boxOfCard(card);

        return {
            id: card.id,
            type: 'table-card',
            position: { x: box.x, y: box.y },
            width: box.width,
            height: box.height,
            ariaLabel: `Table ${card.title}`,
            data: {
                card,
                showsOnlyKeyColumns: layout.value.showsOnlyKeyColumns,
                isHighlighted: highlightedCardIds.value.has(card.id),
                isFaded: hasHighlight.value && !highlightedCardIds.value.has(card.id),
                isOpened: openedCardId.value === card.id,
                effects: playbackFrame?.effectsByCardId.get(card.id),
            },
        };
    }),
]);

interface LineEnd {
    nodeId: string;
    box: MapBox;
    handleName: string;
}

function endOfLine(cardId: string, columnName: string): LineEnd | null {
    const collapsedGroup = collapsedGroupByCardId.value.get(cardId);

    if (collapsedGroup !== undefined) {
        return { nodeId: collapsedGroup.group.id, box: collapsedGroup.box, handleName: 'group' };
    }

    const card = cardsById.value.get(cardId);

    if (card === undefined) {
        return null;
    }

    const columnExists = card.columns.some((column) => column.name === columnName);

    return { nodeId: cardId, box: boxOfCard(card), handleName: columnExists ? `column:${columnName}` : 'header' };
}

/** Lets a line leave each card on the side that faces the other card. */
function chooseSides(keyBox: MapBox, referencedBox: MapBox): [keySide: string, referencedSide: string] {
    if (referencedBox.x > keyBox.x + keyBox.width) {
        return ['right', 'left'];
    }

    if (keyBox.x > referencedBox.x + referencedBox.width) {
        return ['left', 'right'];
    }

    return ['right', 'right'];
}

const edges = computed<LineOnMap[]>(() => {
    const edgesById = new Map<string, LineOnMap>();

    for (const line of lines.value) {
        const edge = createEdge(line);

        if (edge !== null && !edgesById.has(edge.id)) {
            edgesById.set(edge.id, edge);
        }
    }

    return [...edgesById.values()];
});

function createEdge(line: RelationshipLine): LineOnMap | null {
    const keyEnd = endOfLine(line.keyCardId, line.keyColumnName);
    const referencedEnd = endOfLine(line.referencedCardId, line.referencedColumnName);

    if (keyEnd === null || referencedEnd === null) {
        return null;
    }

    const touchesCollapsedGroup = keyEnd.handleName === 'group' || referencedEnd.handleName === 'group';

    if (touchesCollapsedGroup && keyEnd.nodeId === referencedEnd.nodeId) {
        return null;
    }

    const [keySide, referencedSide] = chooseSides(keyEnd.box, referencedEnd.box);
    const effect = playbackFrame?.effectsByLineId.get(line.id);
    const isHighlighted = effect !== undefined || (highlightedCardIds.value.has(line.keyCardId) && highlightedCardIds.value.has(line.referencedCardId));
    const showsLabel = !touchesCollapsedGroup && (isHighlighted || (!hasHighlight.value && lines.value.length <= mostLinesWithLabels));

    return {
        // Lines from a collapsed group to the same column look the same, so they share an id.
        id: `${keyEnd.nodeId}/${keyEnd.handleName} -> ${referencedEnd.nodeId}/${referencedEnd.handleName}`,
        type: 'moving-line',
        source: keyEnd.nodeId,
        sourceHandle: `${keyEnd.handleName}:${keySide}`,
        target: referencedEnd.nodeId,
        targetHandle: `${referencedEnd.handleName}:${referencedSide}`,
        label: showsLabel ? line.label : undefined,
        markerEnd: { type: MarkerType.ArrowClosed, width: 16, height: 16, color: isHighlighted ? 'var(--beam)' : 'var(--line)' },
        data: {
            // On a large map only the highlighted lines move, to keep it fast and readable.
            isMoving: (isHighlighted && effect === undefined) || (!hasHighlight.value && lines.value.length <= mostLinesThatMove),
            distanceFromCard: line.keyCardId === line.referencedCardId ? 56 : 20,
            effect,
            frameId: playbackFrame?.id,
        },
        zIndex: isHighlighted ? 2 : -2,
        class: {
            'relationship-line': true,
            'without-foreign-key': !line.hasForeignKey,
            'is-draft': line.isDraft,
            'is-highlighted': isHighlighted,
            'is-faded': hasHighlight.value && !isHighlighted,
            'is-broken': effect?.kind === 'left-behind',
        },
    };
}

function handleClick({ node }: NodeMouseEvent): void {
    if (!cardsById.value.has(node.id)) {
        return;
    }

    if (playbackFrame !== null) {
        emit('leavePlayback');

        return;
    }

    projectMap.toggleHighlight(node.id);
    openedCardId.value = node.id;
}

function followDrag({ node }: NodeDragEvent): void {
    const draggedGroup = groupsOnMap.value.find(({ group }) => group.id === node.id);
    const draggedCard = cardsById.value.get(node.id);
    const previousBox = draggedGroup?.box ?? (draggedCard === undefined ? undefined : boxOfCard(draggedCard));

    if (previousBox !== undefined) {
        projectMap.moveCards(draggedGroup?.cardIds ?? [node.id], {
            x: node.position.x - previousBox.x,
            y: node.position.y - previousBox.y,
        });
    }
}

/** A card that is dropped on a group joins it. */
function finishDrag(dragEvent: NodeDragEvent): void {
    followDrag(dragEvent);

    const droppedCard = cardsById.value.get(dragEvent.node.id);

    if (droppedCard === undefined) {
        return;
    }

    const groupUnderCard = groupsOnMap.value.find(({ cardIds, box }) => !cardIds.includes(droppedCard.id)
        && boxContains(box, centerOf(boxOfCard(droppedCard))));

    if (groupUnderCard !== undefined) {
        projectMap.joinGroup(droppedCard.id, groupUnderCard.group);
    }
}

let connectingCardId: string | null = null;

/** The new line can be dropped anywhere on the other card. */
function finishConnecting({ event }: { event: MouseEvent | TouchEvent }): void {
    const dropPoint = 'changedTouches' in event ? event.changedTouches[0] : event;
    const elementUnderPointer = dropPoint === undefined ? null : document.elementFromPoint(dropPoint.clientX, dropPoint.clientY);
    const relatedCard = cardsById.value.get(elementUnderPointer?.closest<HTMLElement>('.vue-flow__node')?.dataset.id ?? '');
    const card = cardsById.value.get(connectingCardId ?? '');

    connectingCardId = null;

    if (card !== undefined && relatedCard !== undefined) {
        emit('connectCards', card, relatedCard);
    }
}

function showCard(card: TableCard): void {
    const box = collapsedGroupByCardId.value.get(card.id)?.box ?? boxOfCard(card);
    const center = centerOf(box);

    void setCenter(center.x, center.y, { zoom: 1, duration: 300 });
}

function showEverything(): void {
    const boxes = cards.value.map(boxOfCard);

    // Vue Flow's own version leaves out cards that were not on the screen yet.
    if (boxes.length > 0) {
        const box = boxAround(boxes);
        const margin = { x: box.width * 0.04, y: box.height * 0.04 };

        void fitBounds({
            x: box.x - margin.x,
            y: box.y - margin.y,
            width: box.width + margin.x * 2,
            height: box.height + margin.y * 2,
        }, { duration: 300 });
    }
}

defineExpose({ showCard, showEverything });
</script>

<template>
    <VueFlow
        :nodes="nodes"
        :edges="edges"
        :connection-mode="ConnectionMode.Loose"
        nodes-draggable
        nodes-focusable
        :pan-on-drag="true"
        zoom-on-scroll
        zoom-on-pinch
        prevent-scrolling
        :zoom-on-double-click="false"
        :nodes-connectable="false"
        :elements-selectable="false"
        :delete-key-code="null"
        :min-zoom="0.05"
        :max-zoom="2"
        only-render-visible-elements
        @connect-start="connectingCardId = $event.nodeId"
        @connect-end="finishConnecting"
        @node-click="handleClick"
        @node-drag="followDrag"
        @node-drag-stop="finishDrag"
    >
        <template #node-table-card="{ data }">
            <TableCardBox v-bind="data" />
        </template>
        <template #node-group-box="{ data }">
            <GroupBox v-bind="data" @remove="projectMap.removeGroup(data.group)" @highlight="projectMap.highlight(data.group.cardIds)" />
        </template>
        <template #edge-moving-line="lineProps">
            <MovingLine v-bind="lineProps" />
        </template>
        <Background :gap="24" :size="1.5" color="var(--grid-dot)" />
        <MiniMap v-if="cards.length > fewestCardsWithMiniMap" pannable zoomable node-color="var(--minimap-card)" />
        <Controls :show-interactive="false" />
    </VueFlow>
</template>
