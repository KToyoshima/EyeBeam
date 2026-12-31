import type { ScannedColumn, ScannedModel, ScanProblem } from './scanTypes';

export interface MapPosition {
    x: number;
    y: number;
}

export interface MapBox extends MapPosition {
    width: number;
    height: number;
}

/** One table on the map, or a model whose table does not exist. */
export interface TableCard {
    id: string;
    title: string;
    connectionName: string;
    tableExists: boolean;
    isDraft: boolean;
    columns: ScannedColumn[];
    linkedColumnNames: Set<string>;
    models: ScannedModel[];
    isPivotTable: boolean;
    problems: ScanProblem[];
}

/** One line on the map: a column that stores a key, and the column it points at. */
export interface RelationshipLine {
    id: string;
    keyCardId: string;
    keyColumnName: string;
    referencedCardId: string;
    referencedColumnName: string;
    hasForeignKey: boolean;
    isDraft: boolean;
    label: string;
}

export interface TableGroup {
    id: string;
    name: string;
    colorName: GroupColorName;
    isCollapsed: boolean;
    cardIds: string[];
}

export interface SavedHighlight {
    id: string;
    name: string;
    cardIds: string[];
}

export interface MapLayout {
    cardPositions: Record<string, MapPosition>;
    groups: TableGroup[];
    highlights: SavedHighlight[];
    showsOnlyKeyColumns: boolean;
}

export const groupColorNames = ['blue', 'green', 'purple', 'red', 'teal', 'brown'] as const;

export type GroupColorName = (typeof groupColorNames)[number];
