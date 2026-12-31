import type { DraftProblem, ProjectDrafts } from './draftTypes';
import type { MapLayout } from './mapTypes';
import type { Scenario, ScenarioResult } from './scenarioTypes';
import type { ScanResult } from './scanTypes';

const pageElement = document.querySelector<HTMLElement>('#eyebeam');
const pageAddress = (pageElement?.dataset.pageAddress ?? '/eyebeam').replace(/\/$/, '');
const forgeryToken = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';

export const projectName = pageElement?.dataset.projectName ?? '';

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

        throw new Error(errorContent.message || `The project answered with error ${response.status}.`);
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

export async function requestSavedScenarios(): Promise<Scenario[]> {
    return (await sendRequest<{ scenarios: Scenario[] }>('scenarios')).scenarios;
}

export function sendScenarios(scenarios: Scenario[]): Promise<unknown> {
    return sendRequest('scenarios', { method: 'PUT', body: JSON.stringify({ scenarios }) });
}

export function requestSimulation(scenario: Scenario): Promise<ScenarioResult> {
    return sendRequest('simulations', { method: 'POST', body: JSON.stringify(scenario) });
}

export function requestSavedDrafts(): Promise<{ drafts: ProjectDrafts; problems: DraftProblem[] }> {
    return sendRequest('drafts');
}

export function sendDrafts(drafts: ProjectDrafts): Promise<{ problems: DraftProblem[] }> {
    return sendRequest('drafts', { method: 'PUT', body: JSON.stringify(drafts) });
}
