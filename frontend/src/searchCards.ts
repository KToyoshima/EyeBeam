import { shortClassName } from './buildMap';
import type { TableCard } from './mapTypes';

export interface SearchMatch {
    card: TableCard;
    matchingColumnNames: string[];
}

/** Finds cards by the name of their table, model or columns. */
export function searchCards(cards: TableCard[], searchText: string): SearchMatch[] {
    const wantedText = searchText.trim().toLowerCase();
    const containsWantedText = (text: string): boolean => text.toLowerCase().includes(wantedText);

    return [...cards]
        .sort((firstCard, secondCard) => firstCard.title.localeCompare(secondCard.title))
        .map((card) => ({
            card,
            matchingColumnNames: wantedText === ''
                ? []
                : card.columns.map((column) => column.name).filter(containsWantedText),
        }))
        .filter(({ card, matchingColumnNames }) => wantedText === ''
            || matchingColumnNames.length > 0
            || containsWantedText(card.title)
            || card.models.some((model) => containsWantedText(shortClassName(model.modelClass))));
}
