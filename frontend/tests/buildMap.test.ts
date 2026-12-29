import { describe, expect, it } from 'vitest';
import { buildMap } from '../src/buildMap';
import { searchCards } from '../src/searchCards';
import { createExampleScan, createLink, createRelationship } from './exampleScan';

describe('buildMap', () => {
    it('makes a card for every table and for a model without a table', () => {
        const { cards } = buildMap(createExampleScan());

        expect(cards.map((card) => card.id)).toEqual([
            'table:mysql:customers',
            'table:mysql:orders',
            'table:mysql:products',
            'table:mysql:order_product',
            'table:mysql:suppliers',
            'model:App\\Models\\GiftCard',
        ]);

        const giftCard = cards.at(-1);
        expect(giftCard?.tableExists).toBe(false);
        expect(giftCard?.problems).toHaveLength(1);
        expect(cards.find((card) => card.title === 'order_product')?.isPivotTable).toBe(true);
    });

    it('draws one line for both sides of a relationship', () => {
        const { lines } = buildMap(createExampleScan());
        const linesFromOrders = lines.filter((line) => line.keyCardId === 'table:mysql:orders');

        expect(linesFromOrders).toHaveLength(1);
        expect(linesFromOrders[0]).toMatchObject({ label: 'has many', hasForeignKey: true });
    });

    it('labels a foreign key that no relationship uses', () => {
        const { lines } = buildMap(createExampleScan());

        expect(lines.find((line) => line.referencedCardId === 'table:mysql:suppliers')?.label).toBe('foreign key only');
    });

    it('marks a relationship without a foreign key', () => {
        const scanResult = createExampleScan();
        scanResult.models[0]?.relationships.push(
            createRelationship('products', 'HasMany', [createLink('products', 'id', 'customers', false)]),
        );

        const { lines } = buildMap(scanResult);

        expect(lines.find((line) => line.keyColumnName === 'id')?.hasForeignKey).toBe(false);
    });
});

describe('searchCards', () => {
    const { cards } = buildMap(createExampleScan());
    const findTitles = (searchText: string): string[] => searchCards(cards, searchText).map(({ card }) => card.title);

    it('finds tables, models and columns', () => {
        expect(findTitles('SUPPLIERS')).toEqual(['suppliers']);
        expect(findTitles('giftcard')).toEqual(['gift_cards']);
        expect(findTitles('customer_id')).toEqual(['orders']);
        expect(findTitles('nothing like this')).toEqual([]);
    });

    it('lists every card when the search is empty', () => {
        expect(findTitles(' ')).toHaveLength(cards.length);
    });
});
