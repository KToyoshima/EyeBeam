import type { AiActivity } from './aiActivityTypes';
import type { CodePreview, DatabasePreview } from './codeChangeTypes';
import type { DraftProblem, ProjectDrafts } from './draftTypes';
import type { MapLayout } from './mapTypes';
import type { Scenario, ScenarioResult } from './scenarioTypes';
import type { ScanResult } from './scanTypes';

const pageElement = document.querySelector<HTMLElement>('#eyebeam');
const pageAddress = (pageElement?.dataset.pageAddress ?? '/eyebeam').replace(/\/$/, '');
const forgeryToken = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';

export const projectName = pageElement?.dataset.projectName ?? '';

/** The file on the server has other content than the page last saw. */
export class ChangedSomewhereElse extends Error {}

async function sendRequest<ResponseContent>(path: string, options: RequestInit = {}): Promise<ResponseContent> {
    const response = await fetch(`${pageAddress}/${path}`, {
        ...options,
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': forgeryToken,
        },
    });

    if (!response.ok) {
        const errorContent: { message?: string } = await response.json().catch(() => ({}));

        const explanation = errorContent.message || `The project answered with error ${response.status}.`;

        throw response.status === 409 ? new ChangedSomewhereElse(explanation) : new Error(explanation);
    }

    return await response.json() as ResponseContent;
}

export function requestScan(): Promise<ScanResult> {
    return sendRequest('scan');
}

export function requestSavedLayout(): Promise<MapLayout> {
    return sendRequest('layout');
}

export function sendLayout(layout: MapLayout): Promise<unknown> {
    return sendRequest('layout', { method: 'PUT', body: JSON.stringify(layout) });
}

export function requestSavedScenarios(): Promise<{ scenarios: Scenario[]; fingerprint: string }> {
    return sendRequest('scenarios');
}

/** @param basedOn The fingerprint of the saved scenarios that the page knows. */
export function sendScenarios(scenarios: Scenario[], basedOn: string): Promise<{ fingerprint: string }> {
    return sendRequest('scenarios', { method: 'PUT', body: JSON.stringify({ scenarios, basedOn }) });
}

export function requestSimulation(scenario: Scenario): Promise<ScenarioResult> {
    return sendRequest('simulations', { method: 'POST', body: JSON.stringify(scenario) });
}

export function requestSavedDrafts(): Promise<{ drafts: ProjectDrafts; problems: DraftProblem[]; fingerprint: string }> {
    return sendRequest('drafts');
}

/** @param basedOn The fingerprint of the saved drafts that the page knows. */
export function sendDrafts(drafts: ProjectDrafts, basedOn: string): Promise<{ problems: DraftProblem[]; fingerprint: string }> {
    return sendRequest('drafts', { method: 'PUT', body: JSON.stringify({ ...drafts, basedOn }) });
}

export function requestAiActivity(): Promise<AiActivity> {
    return sendRequest('ai-activity');
}

export function sendDeclineOfRequest(id: string): Promise<unknown> {
    return sendRequest('approval-request/decline', { method: 'POST', body: JSON.stringify({ id }) });
}

export function requestCodePreview(): Promise<CodePreview> {
    return sendRequest('code-changes/preview', { method: 'POST' });
}

export function sendApprovalOfCode({ plannedAt, fingerprint }: CodePreview): Promise<void> {
    return sendRequest('code-changes', { method: 'POST', body: JSON.stringify({ plannedAt, fingerprint }) });
}

export async function requestPendingMigrations(): Promise<string[]> {
    return (await sendRequest<{ migrationNames: string[] }>('database-update')).migrationNames;
}

export function requestDatabasePreview(): Promise<DatabasePreview> {
    return sendRequest('database-update/preview', { method: 'POST' });
}

export function sendApprovalOfDatabaseUpdate({ fingerprint }: DatabasePreview): Promise<void> {
    return sendRequest('database-update', { method: 'POST', body: JSON.stringify({ fingerprint }) });
}
