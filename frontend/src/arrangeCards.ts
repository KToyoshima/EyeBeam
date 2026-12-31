import type { ElkNode } from 'elkjs/lib/elk-api';
import ElkLayoutEngine from 'elkjs/lib/elk.bundled.js';
import { boxAround, cardHeight, cardWidth, groupHeaderHeight, groupPadding } from './cardSize';
import type { MapBox, MapPosition, RelationshipLine, TableCard, TableGroup } from './mapTypes';

const layoutEngine = new ElkLayoutEngine();
const mostBoxesWithFreeColumns = 30;
const spaceInColumn = 40;

interface BoxToArrange {
    id: string;
    width: number;
    height: number;
}

interface Connection {
    fromId: string;
    toId: string;
}

/** Places every card so that connected cards are close and groups stay together. */
export async function arrangeCards(
    cards: TableCard[],
    lines: RelationshipLine[],
    groups: TableGroup[],
    showsOnlyKeyColumns: boolean,
): Promise<Record<string, MapPosition>> {
    const boxesByCardId = new Map<string, BoxToArrange>(cards.map((card) => [card.id, {
        id: card.id,
        width: cardWidth,
        height: cardHeight(card, showsOnlyKeyColumns),
    }]));
    const connections = lines.map((line) => ({ fromId: line.referencedCardId, toId: line.keyCardId }));
    const groupIdByCardId = new Map<string, string>();
    const positionsInGroups = new Map<string, Map<string, MapPosition>>();
    const outerBoxes: BoxToArrange[] = [];

    // First the cards inside each group, then the groups among the other cards.
    for (const group of groups) {
        const boxesInGroup = group.cardIds.flatMap((cardId) => boxesByCardId.get(cardId) ?? []);

        if (boxesInGroup.length === 0) {
            continue;
        }

        const positions = await arrangeBoxes(boxesInGroup, connections);
        const { width, height } = boxAround(boxesInGroup.map((box) => ({ ...box, ...positionOf(positions, box.id) })));

        boxesInGroup.forEach((box) => groupIdByCardId.set(box.id, group.id));
        positionsInGroups.set(group.id, positions);
        outerBoxes.push({ id: group.id, width, height });
    }

    outerBoxes.push(...[...boxesByCardId.values()].filter((box) => !groupIdByCardId.has(box.id)));

    const outerPositions = await arrangeBoxes(outerBoxes, connections.map(({ fromId, toId }) => ({
        fromId: groupIdByCardId.get(fromId) ?? fromId,
        toId: groupIdByCardId.get(toId) ?? toId,
    })));

    return Object.fromEntries(cards.map((card) => {
        const groupId = groupIdByCardId.get(card.id);

        if (groupId === undefined) {
            return [card.id, positionOf(outerPositions, card.id)];
        }

        const groupPosition = positionOf(outerPositions, groupId);
        const positionInGroup = positionOf(positionsInGroups.get(groupId) ?? new Map(), card.id);

        return [card.id, {
            x: groupPosition.x + groupPadding + positionInGroup.x,
            y: groupPosition.y + groupPadding + groupHeaderHeight + positionInGroup.y,
        }];
    }));
}

function positionOf(positions: Map<string, MapPosition>, boxId: string): MapPosition {
    return positions.get(boxId) ?? { x: 0, y: 0 };
}

/** Places boxes in columns from left to right, starting at the position 0, 0. */
async function arrangeBoxes(boxes: BoxToArrange[], connections: Connection[]): Promise<Map<string, MapPosition>> {
    const boxIds = new Set(boxes.map((box) => box.id));
    const isLargeMap = boxes.length > mostBoxesWithFreeColumns;

    const arrangedMap = await layoutEngine.layout({
        id: 'map',
        layoutOptions: {
            'elk.algorithm': 'layered',
            'elk.direction': 'RIGHT',
            'elk.aspectRatio': '1.6',
            'elk.padding': '[top=0,left=0,bottom=0,right=0]',
            'elk.spacing.nodeNode': String(spaceInColumn),
            'elk.spacing.componentComponent': '60',
            'elk.layered.spacing.nodeNodeBetweenLayers': '150',
            // Without a limit, many tables that point at one table form a single tall column.
            ...(isLargeMap ? {
                'elk.separateConnectedComponents': 'false',
                'elk.layered.layering.strategy': 'COFFMAN_GRAHAM',
                'elk.layered.layering.coffmanGraham.layerBound': String(Math.ceil(Math.sqrt(boxes.length))),
            } : {}),
        },
        children: boxes.map((box): ElkNode => ({ ...box })),
        edges: connections
            .filter(({ fromId, toId }) => fromId !== toId && boxIds.has(fromId) && boxIds.has(toId))
            .map(({ fromId, toId }, connectionNumber) => ({ id: `connection-${connectionNumber}`, sources: [fromId], targets: [toId] })),
    });

    const arrangedBoxes = (arrangedMap.children ?? []).map((box) => ({
        id: box.id,
        x: box.x ?? 0,
        y: box.y ?? 0,
        width: box.width ?? 0,
        height: box.height ?? 0,
    }));

    if (isLargeMap) {
        closeGapsInColumns(arrangedBoxes);
    }

    const left = Math.min(...arrangedBoxes.map((box) => box.x));
    const top = Math.min(...arrangedBoxes.map((box) => box.y));

    return new Map(arrangedBoxes.map((box) => [box.id, { x: Math.round(box.x - left), y: Math.round(box.y - top) }]));
}

/**
 * The layout engine keeps space free for lines that pass a column. The map draws
 * its own lines, and on a large map that space would push the cards far apart.
 */
function closeGapsInColumns(boxes: (MapBox & { id: string })[]): void {
    const columns: (MapBox & { id: string })[][] = [];
    let rightOfColumn = -Infinity;

    for (const box of [...boxes].sort((firstBox, secondBox) => firstBox.x - secondBox.x)) {
        if (box.x >= rightOfColumn) {
            columns.push([]);
        }

        columns.at(-1)?.push(box);
        rightOfColumn = Math.max(rightOfColumn, box.x + box.width);
    }

    for (const column of columns) {
        const columnHeight = column.reduce((height, box) => height + box.height + spaceInColumn, 0);
        let nextTop = -columnHeight / 2;

        for (const box of column.sort((firstBox, secondBox) => firstBox.y - secondBox.y)) {
            box.y = nextTop;
            nextTop += box.height + spaceInColumn;
        }
    }
}

/** Puts cards that have no position yet in rows below the cards that do. */
export function placeNewCards(
    cards: TableCard[],
    cardPositions: Record<string, MapPosition>,
    showsOnlyKeyColumns: boolean,
): Record<string, MapPosition> {
    const cardsPerRow = 4;
    const spaceBetweenNewCards = 48;
    const placedCards = cards.filter((card) => cardPositions[card.id] !== undefined);
    const newCards = cards.filter((card) => cardPositions[card.id] === undefined);

    if (newCards.length === 0) {
        return cardPositions;
    }

    const savedPositionOf = (card: TableCard): MapPosition => cardPositions[card.id] ?? { x: 0, y: 0 };
    const left = Math.min(...placedCards.map((card) => savedPositionOf(card).x));
    let rowTop = Math.max(...placedCards.map((card) => savedPositionOf(card).y + cardHeight(card, showsOnlyKeyColumns)))
        + spaceBetweenNewCards * 2;
    const completedPositions = { ...cardPositions };

    for (let firstInRow = 0; firstInRow < newCards.length; firstInRow += cardsPerRow) {
        const cardsInRow = newCards.slice(firstInRow, firstInRow + cardsPerRow);

        cardsInRow.forEach((card, positionInRow) => {
            completedPositions[card.id] = { x: left + positionInRow * (cardWidth + spaceBetweenNewCards), y: rowTop };
        });
        rowTop += Math.max(...cardsInRow.map((card) => cardHeight(card, showsOnlyKeyColumns))) + spaceBetweenNewCards;
    }

    return completedPositions;
}
