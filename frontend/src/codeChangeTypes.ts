/** These types match the answers of CodeChangeController.php and DatabaseUpdateController.php. */

export interface FileChange {
    path: string;
    /** Null when the file is new. */
    contentBefore: string | null;
    contentAfter: string;
}

export interface CodePreview {
    plannedAt: string;
    fingerprint: string;
    files: FileChange[];
    notes: string[];
}

export interface MigrationPreview {
    name: string;
    queries: string[];
    error: string | null;
}

export interface DatabasePreview {
    migrationNames: string[];
    fingerprint: string;
    /** Fewer than the names when a migration fails, or when there is a problem. */
    migrations: MigrationPreview[];
    problem: string | null;
}
