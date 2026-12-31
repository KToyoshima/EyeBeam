import { computed, ref, watch } from 'vue';
import type { CodePreview, DatabasePreview } from './codeChangeTypes';
import { isMadeByAiTool } from './madeByAiTool';
import {
    requestCodePreview,
    requestDatabasePreview,
    requestPendingMigrations,
    sendApprovalOfCode,
    sendApprovalOfDatabaseUpdate,
} from './serverRequests';
import type { Drafts } from './useDrafts';
import type { ProjectMap } from './useProjectMap';

const settingName = 'eyebeam-writes-immediately';

function readSetting(): boolean {
    try {
        return localStorage.getItem(settingName) === 'yes';
    } catch {
        return false;
    }
}

function describeError(error: unknown): string {
    return error instanceof Error ? error.message : String(error);
}

/** Writes drafts to the code of the project and, as a separate step, updates its database. */
export function useCodeChanges(projectMap: ProjectMap, drafts: Drafts) {
    const openedStep = ref<'code' | 'database' | null>(null);
    const codePreview = ref<CodePreview | null>(null);
    const databasePreview = ref<DatabasePreview | null>(null);
    const pendingMigrationNames = ref<string[]>([]);
    const problem = ref<string | null>(null);
    const successMessage = ref<string | null>(null);
    const isBusy = ref(false);
    /** A choice of this person, so it stays in the browser and is not shared with the team. */
    const writesImmediately = ref(readSetting());

    const canWriteDrafts = computed(() => drafts.allDrafts.value.length > 0 && !drafts.problems.value.some((draftProblem) => draftProblem.isBlocking));

    watch(writesImmediately, (isWanted) => {
        try {
            localStorage.setItem(settingName, isWanted ? 'yes' : 'no');
        } catch {
            // The choice then lasts until the page is closed.
        }
    });

    /** @returns Whether it worked. */
    async function attempt(work: () => Promise<void>): Promise<boolean> {
        if (isBusy.value) {
            return false;
        }

        isBusy.value = true;
        problem.value = null;

        try {
            await work();

            return true;
        } catch (error) {
            problem.value = describeError(error);

            return false;
        } finally {
            isBusy.value = false;
        }
    }

    async function findPendingMigrations(): Promise<void> {
        try {
            pendingMigrationNames.value = await requestPendingMigrations();
        } catch {
            // The map already explains why the database cannot be read.
            pendingMigrationNames.value = [];
        }
    }

    async function openCode(): Promise<void> {
        drafts.stopEditing();
        openedStep.value = 'code';
        codePreview.value = null;
        successMessage.value = null;

        await attempt(async () => {
            codePreview.value = await requestCodePreview();
        });
    }

    async function openDatabase(message: string | null = null): Promise<void> {
        drafts.stopEditing();
        openedStep.value = 'database';
        databasePreview.value = null;
        successMessage.value = message;

        await attempt(async () => {
            databasePreview.value = await requestDatabasePreview();
        });
        await findPendingMigrations();
    }

    function close(): void {
        openedStep.value = null;
        problem.value = null;
    }

    async function writeCode(): Promise<void> {
        const approvedPreview = codePreview.value;

        if (approvedPreview === null) {
            return;
        }

        const isWritten = await attempt(() => sendApprovalOfCode(approvedPreview));

        if (!isWritten) {
            // The old preview can no longer be approved.
            codePreview.value = null;

            return;
        }

        const numberOfFiles = approvedPreview.files.length;
        await drafts.load();
        await projectMap.scan();
        await openDatabase([
            `${numberOfFiles} ${numberOfFiles === 1 ? 'file' : 'files'} written to your project.`,
            ...approvedPreview.notes,
        ].join('\n'));
    }

    async function updateDatabase(): Promise<void> {
        const approvedPreview = databasePreview.value;

        if (approvedPreview === null) {
            return;
        }

        const isUpdated = await attempt(() => sendApprovalOfDatabaseUpdate(approvedPreview));

        await Promise.all([findPendingMigrations(), projectMap.scan()]);
        databasePreview.value = null;
        successMessage.value = isUpdated ? 'Your database is up to date.' : null;
    }

    /** Runs after a draft is saved. */
    async function writeWhenWanted(): Promise<void> {
        if (!writesImmediately.value || !canWriteDrafts.value) {
            return;
        }

        await openCode();

        // The choice to skip the preview is about the person's own changes.
        if (!drafts.allDrafts.value.some(isMadeByAiTool)) {
            await writeCode();
        }
    }

    return {
        canWriteDrafts,
        close,
        codePreview,
        databasePreview,
        findPendingMigrations,
        isBusy,
        openCode,
        openDatabase,
        openedStep,
        pendingMigrationNames,
        problem,
        successMessage,
        updateDatabase,
        writeCode,
        writesImmediately,
        writeWhenWanted,
    };
}

export type CodeChanges = ReturnType<typeof useCodeChanges>;
