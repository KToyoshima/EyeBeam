import type { MapBox, MapPosition, TableCard } from './mapTypes';
import type { ScannedColumn } from './scanTypes';

export const cardWidth = 256;
export const cardHeaderHeight = 52;
export const columnRowHeight = 24;
export const collapsedGroupWidth = 220;
export const collapsedGroupHeight = 64;
export const groupHeaderHeight = 40;
export const groupPadding = 20;

const cardBottomSpace = 8;

export function visibleColumns(card: TableCard, showsOnlyKeyColumns: boolean): ScannedColumn[] {
    return showsOnlyKeyColumns
        ? card.columns.filter((column) => column.isPrimaryKey || card.linkedColumnNames.has(column.name))
        : card.columns;
}

export function cardHeight(card: TableCard, showsOnlyKeyColumns: boolean): number {
    const numberOfRows = Math.max(visibleColumns(card, showsOnlyKeyColumns).length, card.tableExists ? 0 : 1);

    return cardHeaderHeight + numberOfRows * columnRowHeight + cardBottomSpace;
}

export function boxAround(boxes: MapBox[]): MapBox {
    const left = Math.min(...boxes.map((box) => box.x)) - groupPadding;
    const top = Math.min(...boxes.map((box) => box.y)) - groupPadding - groupHeaderHeight;
    const right = Math.max(...boxes.map((box) => box.x + box.width)) + groupPadding;
    const bottom = Math.max(...boxes.map((box) => box.y + box.height)) + groupPadding;

    return { x: left, y: top, width: right - left, height: bottom - top };
}

export function centerOf(box: MapBox): MapPosition {
    return { x: box.x + box.width / 2, y: box.y + box.height / 2 };
}

export function boxContains(box: MapBox, position: MapPosition): boolean {
    return position.x >= box.x
        && position.x <= box.x + box.width
        && position.y >= box.y
        && position.y <= box.y + box.height;
}
