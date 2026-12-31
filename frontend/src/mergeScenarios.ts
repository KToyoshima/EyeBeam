import type { Scenario } from './scenarioTypes';

/**
 * Adds what an AI tool saved to scenarios that also changed on the page.
 *
 * @param knownScenarioIds The scenarios that the page has seen. One that is missing here was removed by the person.
 */
export function mergeScenarios(shownScenarios: Scenario[], savedScenarios: Scenario[], knownScenarioIds: ReadonlySet<string>): Scenario[] {
    const shownScenarioIds = new Set(shownScenarios.map((scenario) => scenario.id));

    return [
        ...shownScenarios,
        ...savedScenarios.filter((scenario) => !knownScenarioIds.has(scenario.id) && !shownScenarioIds.has(scenario.id)),
    ];
}
