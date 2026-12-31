import { describe, expect, it } from 'vitest';
import { arrangeCards, placeNewCards } from '../src/arrangeCards';
import { buildMap } from '../src/buildMap';
import { boxAround, boxContains, cardHeight, cardWidth, centerOf } from '../src/cardSize';
import type { MapBox, MapPosition, TableCard, TableGroup } from '../src/mapTypes';
import { createExampleScan } from './exampleScan';

const { cards, lines } = buildMap(createExampleScan());

function boxesOf(cardsToMeasure: TableCard[], cardPositions: Record<string, MapPosition>): MapBox[] {
    return cardsToMeasure.map((card) => ({
        ...cardPositions[card.id]!,
        width: cardWidth,
        height: cardHeight(card, false),
    }));
}

function countOverlaps(boxes: MapBox[]): number {
    return boxes.flatMap((firstBox, position) => boxes.slice(position + 1).filter((secondBox) => firstBox.x < secondBox.x + secondBox.width
        && secondBox.x < firstBox.x + firstBox.width
        && firstBox.y < secondBox.y + secondBox.height
        && secondBox.y < firstBox.y + firstBox.height)).length;
}

describe('arrangeCards', () => {
    it('places every card without overlaps', async () => {
        const cardPositions = await arrangeCards(cards, lines, [], false);

        expect(Object.keys(cardPositions)).toHaveLength(cards.length);
        expect(countOverlaps(boxesOf(cards, cardPositions))).toBe(0);
    });

    it('keeps other cards out of the box of a group', async () => {
        const group: TableGroup = {
            id: 'group-1',
            name: 'Buying',
            colorName: 'blue',
            isCollapsed: false,
            cardIds: ['table:mysql:customers', 'table:mysql:products', 'table:mysql:deleted_table'],
        };
        const cardPositions = await arrangeCards(cards, lines, [group], false);
        const cardsInGroup = cards.filter((card) => group.cardIds.includes(card.id));
        const groupBox = boxAround(boxesOf(cardsInGroup, cardPositions));

        for (const otherBox of boxesOf(cards.filter((card) => !cardsInGroup.includes(card)), cardPositions)) {
            expect(boxContains(groupBox, centerOf(otherBox))).toBe(false);
        }
    });
});

describe('arrangeCards on a large map', () => {
    it('does not put tables that point at one table in a single column', async () => {
        const firstCard = cards[0]!;
        const manyCards = Array.from({ length: 80 }, (_, cardNumber) => ({ ...firstCard, id: `card-${cardNumber}` }));
        const manyLines = manyCards.slice(1).map((card) => ({ ...lines[0]!, id: card.id, keyCardId: card.id, referencedCardId: 'card-0' }));
        const boxes = boxesOf(manyCards, await arrangeCards(manyCards, manyLines, [], false));
        const wholeMap = boxAround(boxes);

        expect(countOverlaps(boxes)).toBe(0);
        expect(wholeMap.height).toBeLessThan(wholeMap.width);
    });
});

describe('placeNewCards', () => {
    it('keeps saved positions and puts new cards below them', () => {
        const savedPositions = { 'table:mysql:customers': { x: 10, y: 20 } };
        const cardPositions = placeNewCards(cards, savedPositions, false);

        expect(cardPositions['table:mysql:customers']).toEqual({ x: 10, y: 20 });
        expect(Object.keys(cardPositions)).toHaveLength(cards.length);
        expect(countOverlaps(boxesOf(cards, cardPositions))).toBe(0);
    });
});
