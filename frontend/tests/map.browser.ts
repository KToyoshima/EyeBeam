import { expect, test } from '@playwright/test';
import type { Locator, Page } from '@playwright/test';

const emptyLayout = { cardPositions: {}, groups: [], highlights: [], showsOnlyKeyColumns: false };

function findCard(page: Page, tableName: string): Locator {
    return page.locator('.table-card').filter({ has: page.locator('.card-title', { hasText: new RegExp(`^${tableName}$`) }) });
}

async function measure(element: Locator): Promise<{ x: number; y: number; width: number; height: number }> {
    const box = await element.boundingBox();

    if (box === null) {
        throw new Error('The element is not on the page.');
    }

    return box;
}

function openMap(page: Page): Promise<void> {
    return openMapWithCards(page, 11);
}

async function openMapWithCards(page: Page, numberOfCards: number): Promise<void> {
    await page.goto('/eyebeam');
    await expect(page.locator('.table-card')).toHaveCount(numberOfCards);
    // The map zooms to show everything first.
    await page.waitForTimeout(500);
}

async function drag(page: Page, start: { x: number; y: number }, end: { x: number; y: number }): Promise<void> {
    await page.mouse.move(start.x, start.y);
    await page.mouse.down();
    await page.mouse.move(end.x, end.y, { steps: 20 });
    await page.mouse.up();
}

async function createGroup(page: Page, groupName: string, tableNames: string[]): Promise<void> {
    for (const tableName of tableNames) {
        await page.getByRole('checkbox', { name: `Highlight ${tableName}`, exact: true }).check();
    }

    await page.getByRole('toolbar').getByRole('button', { name: 'Group' }).click();
    await page.getByRole('textbox', { name: 'Group name' }).last().fill(groupName);
    await page.keyboard.press('Enter');
    await page.getByRole('button', { name: 'Clear' }).click();
    await page.getByRole('button', { name: 'Arrange' }).click();
    await page.waitForTimeout(500);
}

function waitForSave(page: Page): Promise<unknown> {
    return page.waitForResponse((response) => response.request().method() === 'PUT' && response.ok());
}

const emptyDrafts = { models: [], tableChanges: [], relationships: [] };

function saveFiles(page: Page, contentByFileName: Record<string, unknown>): Promise<number[]> {
    return page.evaluate(async (contents) => {
        const forgeryToken = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
        const statusCodes: number[] = [];

        for (const [fileName, content] of Object.entries(contents)) {
            const response = await fetch(`/eyebeam/${fileName}`, {
                method: 'PUT',
                headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': forgeryToken },
                body: JSON.stringify(content),
            });
            statusCodes.push(response.status);
        }

        return statusCodes;
    }, contentByFileName);
}

test.beforeEach(async ({ page }) => {
    await page.goto('/eyebeam');

    expect(await saveFiles(page, { layout: emptyLayout, scenarios: { scenarios: [] }, drafts: emptyDrafts })).toEqual([200, 200, 200]);
    await openMap(page);
});

test('the whole map fits on the screen at first', async ({ page }) => {
    const map = await measure(page.locator('.vue-flow'));

    for (const card of await page.locator('.table-card').all()) {
        const box = await measure(card);

        expect(box.x).toBeGreaterThanOrEqual(map.x);
        expect(box.y).toBeGreaterThanOrEqual(map.y);
        expect(box.x + box.width).toBeLessThanOrEqual(map.x + map.width);
        expect(box.y + box.height).toBeLessThanOrEqual(map.y + map.height);
    }

    await expect(page.locator('.relationship-line')).toHaveCount(11);
    await expect(page.locator('.relationship-line.without-foreign-key')).toHaveCount(3);
});

test('a moved card stays in place after a reload', async ({ page }) => {
    const before = await measure(findCard(page, 'customers'));
    const saved = waitForSave(page);

    await drag(page, { x: before.x + 40, y: before.y + 10 }, { x: before.x + 40, y: before.y - 90 });
    await saved;

    const readPositionOnMap = () => page.locator('.vue-flow__node', { has: findCard(page, 'customers') })
        .evaluate((element) => (element as HTMLElement).style.transform);
    const positionAfterDrag = await readPositionOnMap();

    expect((await measure(findCard(page, 'customers'))).y).toBeLessThan(before.y - 70);
    await openMap(page);
    expect(await readPositionOnMap()).toBe(positionAfterDrag);
});

test('several tables can be highlighted, saved and highlighted again', async ({ page }) => {
    await findCard(page, 'orders').click();
    await findCard(page, 'products').click();
    // The details panel takes the place of the part of the map with the last card.
    await page.getByRole('button', { name: 'Close the details' }).click();
    await findCard(page, 'order_product').click();
    await page.getByRole('button', { name: 'Close the details' }).click();

    await expect(page.locator('.table-card.is-highlighted')).toHaveCount(3);
    await expect(page.locator('.table-card.is-faded')).toHaveCount(8);
    await expect(page.locator('.relationship-line.is-highlighted')).toHaveCount(2);

    await page.getByRole('button', { name: 'Save highlight' }).click();
    await page.getByRole('textbox', { name: 'Highlight name' }).fill('Checkout');
    const saved = waitForSave(page);
    await page.keyboard.press('Enter');
    await saved;

    await openMap(page);
    await expect(page.locator('.table-card.is-highlighted')).toHaveCount(0);
    await page.getByRole('button', { name: 'Checkout', exact: true }).click();
    await expect(page.locator('.table-card.is-highlighted')).toHaveCount(3);
});

test('a group moves together, accepts dropped cards and collapses', async ({ page }) => {
    await createGroup(page, 'Sales', ['orders', 'payments']);

    const ordersBefore = await measure(findCard(page, 'orders'));
    const paymentsBefore = await measure(findCard(page, 'payments'));
    const groupHeader = await measure(page.locator('.group-header'));
    const gripOnHeader = { x: groupHeader.x + groupHeader.width / 2, y: groupHeader.y + 2 };

    await drag(page, gripOnHeader, { x: gripOnHeader.x + 40, y: gripOnHeader.y + 60 });

    const ordersMovedBy = (await measure(findCard(page, 'orders'))).y - ordersBefore.y;
    const paymentsMovedBy = (await measure(findCard(page, 'payments'))).y - paymentsBefore.y;
    expect(ordersMovedBy).toBeGreaterThan(45);
    expect(paymentsMovedBy).toBeCloseTo(ordersMovedBy, 0);

    const storeVisits = await measure(findCard(page, 'store_visits'));
    const groupBox = await measure(page.locator('.group-box'));
    await drag(
        page,
        { x: storeVisits.x + storeVisits.width / 2, y: storeVisits.y + 8 },
        { x: groupBox.x + groupBox.width / 2, y: groupBox.y + groupBox.height / 2 },
    );

    const saved = waitForSave(page);
    await page.getByRole('button', { name: 'Collapse' }).click();
    await expect(page.locator('.group-size')).toHaveText('3 tables');
    await saved;

    await openMapWithCollapsedGroup(page);
    await page.getByRole('button', { name: 'Open', exact: true }).click();
    await expect(page.locator('.table-card')).toHaveCount(11);
});

async function openMapWithCollapsedGroup(page: Page): Promise<void> {
    await page.goto('/eyebeam');
    await expect(page.locator('.table-card')).toHaveCount(8);
    await expect(page.locator('.group-size')).toHaveText('3 tables');
    await expect(page.getByRole('textbox', { name: 'Group name' })).toHaveValue('Sales');
    await page.waitForTimeout(500);
}

test('dots move along the lines, and only along highlighted lines during a highlight', async ({ page }) => {
    const movingDots = page.locator('.moving-dots');
    const readDotPosition = () => movingDots.first().evaluate((element) => getComputedStyle(element).strokeDashoffset);

    await expect(movingDots).toHaveCount(11);
    const positionAtStart = await readDotPosition();
    await expect.poll(readDotPosition).not.toBe(positionAtStart);

    await page.getByRole('checkbox', { name: 'Highlight customers', exact: true }).check();
    await page.getByRole('checkbox', { name: 'Highlight orders', exact: true }).check();
    await expect(movingDots).toHaveCount(1);
});

test('every label has a background, so its line does not run through the words', async ({ page }) => {
    const labels = page.locator('.vue-flow__edge-textwrapper');
    await expect(labels.first()).toBeVisible();
    await expect(page.locator('.vue-flow__edge-textbg')).toHaveCount(await labels.count());
});

test('the lines stand still for people who prefer less motion', async ({ page }) => {
    await page.emulateMedia({ reducedMotion: 'reduce' });
    await expect(page.locator('.moving-dots').first()).toBeHidden();
    await expect(page.locator('.relationship-line')).toHaveCount(11);
});

test('search finds a column and highlights its tables', async ({ page }) => {
    await page.getByRole('searchbox').fill('customer_id');
    await expect(page.locator('.table-rows li')).toHaveCount(3);
    await page.keyboard.press('Enter');
    await expect(page.locator('.table-card.is-highlighted')).toHaveCount(3);
});

test('the map can be moved and zoomed', async ({ page }) => {
    const readView = () => page.locator('.vue-flow__viewport').evaluate((element) => (element as HTMLElement).style.transform);
    const map = await measure(page.locator('.vue-flow'));
    const emptySpot = { x: map.x + 60, y: map.y + 60 };
    const viewAtStart = await readView();

    await drag(page, emptySpot, { x: emptySpot.x + 80, y: emptySpot.y + 40 });
    const viewAfterMove = await readView();
    expect(viewAfterMove).not.toBe(viewAtStart);

    await page.mouse.wheel(0, -200);
    await expect.poll(readView).not.toBe(viewAfterMove);
});

test('the suggested scenario finds the reviews that are left behind', async ({ page }) => {
    await page.getByRole('button', { name: 'Simulate', exact: true }).click();
    const simulationPanel = page.getByRole('complementary', { name: 'Simulation' });

    await simulationPanel.getByRole('button', { name: 'Run scenario' }).click();
    await expect(simulationPanel.getByRole('status')).toHaveText('Step 4 failed.', { timeout: 40_000 });
    await expect(simulationPanel).toContainText('3 rows in reviews point at customers that no longer exist');

    await simulationPanel.getByRole('button', { name: 'Show step 1 on the map' }).click();
    await expect(findCard(page, 'customers').locator('.card-effects')).toHaveText('+1');
    await expect(findCard(page, 'orders').locator('.card-effects')).toHaveText('+3');
    await expect(page.locator('.travelling-record').first()).toBeAttached();

    await simulationPanel.getByRole('button', { name: 'Show step 4 on the map' }).click();
    await expect(findCard(page, 'orders').locator('.card-effects')).toHaveText('−3');
    await expect(findCard(page, 'reviews').locator('.card-effects')).toHaveText('3 left behind');
    await expect(page.locator('.relationship-line.is-broken')).toHaveCount(1);
});

test('a scenario can be built, is saved, and passes', async ({ page }) => {
    const simulationPanel = page.getByRole('complementary', { name: 'Simulation' });

    await page.getByRole('button', { name: 'Simulate', exact: true }).click();
    await simulationPanel.getByRole('button', { name: 'New scenario' }).click();
    await simulationPanel.getByRole('textbox', { name: 'Scenario name' }).fill('Two products');
    await simulationPanel.getByRole('button', { name: 'Edit step 1' }).click();
    await simulationPanel.getByRole('combobox', { name: 'Model', exact: true }).selectOption('Product');
    await simulationPanel.getByRole('spinbutton', { name: 'Number of records' }).fill('2');
    await simulationPanel.getByRole('combobox', { name: 'Add related records' }).selectOption('photos');
    await simulationPanel.getByRole('combobox', { name: 'Add an expectation' }).selectOption('row-count');
    await simulationPanel.getByRole('combobox', { name: 'Table' }).selectOption('photos');
    const saved = waitForSave(page);
    await simulationPanel.getByRole('spinbutton', { name: 'Expected number of rows' }).fill('2');
    await simulationPanel.getByRole('button', { name: 'Finish step 1' }).click();
    await saved;

    await openMap(page);
    await page.getByRole('button', { name: 'Simulate', exact: true }).click();
    await simulationPanel.getByRole('combobox', { name: 'Scenario' }).selectOption('Two products');
    await expect(simulationPanel).toContainText('Create 2 Product, each with 1 photos');
    await simulationPanel.getByRole('button', { name: 'Run scenario' }).click();
    await expect(simulationPanel.getByRole('status')).toHaveText('Every step passed.', { timeout: 40_000 });
    await expect(simulationPanel).toContainText('photos has 2 rows.');
});

test('a drafted model with a drafted relationship can be simulated', async ({ page }) => {
    const draftPanel = page.getByRole('complementary', { name: 'Draft' });

    await page.getByRole('button', { name: 'Add model' }).click();
    await draftPanel.getByRole('textbox', { name: 'Model name' }).fill('Supplier');
    await expect(draftPanel.getByRole('textbox', { name: 'Table name' })).toHaveValue('suppliers');
    await draftPanel.getByRole('button', { name: 'Add field' }).click();
    await draftPanel.getByRole('textbox', { name: 'Name of field 2' }).fill('is_active');
    await draftPanel.getByRole('combobox', { name: 'Type of field 2' }).selectOption('Yes or no');
    await draftPanel.getByRole('button', { name: 'Save draft' }).click();
    await expect(draftPanel).toBeHidden();
    await expect(findCard(page, 'suppliers')).toHaveClass(/is-draft/);
    await expect(findCard(page, 'suppliers')).toBeInViewport({ ratio: 1 });

    await page.getByRole('button', { name: 'Arrange' }).click();
    await page.waitForTimeout(600);
    await findCard(page, 'suppliers').hover();
    const connectHandle = await measure(findCard(page, 'suppliers').locator('.connect-handle'));
    const productsCard = await measure(findCard(page, 'products'));
    await drag(
        page,
        { x: connectHandle.x + connectHandle.width / 2, y: connectHandle.y + connectHandle.height / 2 },
        { x: productsCard.x + productsCard.width / 2, y: productsCard.y + productsCard.height / 2 },
    );

    await expect(draftPanel.getByRole('combobox', { name: 'First model' })).toHaveValue('App\\Models\\Supplier');
    await expect(draftPanel.getByRole('combobox', { name: 'Second model' })).toHaveValue('App\\Models\\Product');
    await expect(draftPanel.getByRole('textbox', { name: 'Key' })).toHaveValue('supplier_id');
    await draftPanel.getByRole('button', { name: 'Save draft' }).click();
    await expect(draftPanel).toBeHidden();
    await expect(page.locator('.relationship-line.is-draft')).toHaveCount(1);

    await openMapWithCards(page, 12);
    await expect(page.locator('.relationship-line.is-draft')).toHaveCount(1);

    const simulationPanel = page.getByRole('complementary', { name: 'Simulation' });
    await page.getByRole('button', { name: 'Simulate', exact: true }).click();
    await expect(simulationPanel).toContainText('Includes your 2 drafts.');
    await simulationPanel.getByRole('button', { name: 'New scenario' }).click();
    await simulationPanel.getByRole('button', { name: 'Edit step 1' }).click();
    await simulationPanel.getByRole('combobox', { name: 'Model', exact: true }).selectOption('Supplier');
    await simulationPanel.getByRole('combobox', { name: 'Add related records' }).selectOption('products');
    await simulationPanel.getByRole('button', { name: 'Run scenario' }).click();
    await expect(simulationPanel.getByRole('status')).toHaveText('Every step passed.', { timeout: 40_000 });
    await expect(findCard(page, 'suppliers').locator('.card-effects')).toHaveText('+1');
});

test('a draft that does not fit is explained, and can be discarded', async ({ page }) => {
    const draftPanel = page.getByRole('complementary', { name: 'Draft' });

    await page.getByRole('button', { name: 'customers Customer' }).click();
    await page.getByRole('button', { name: 'Add fields' }).click();
    await draftPanel.getByRole('textbox', { name: 'Name of field 1' }).fill('first name');
    await draftPanel.getByRole('button', { name: 'Save draft' }).click();
    await expect(draftPanel.getByRole('alert')).toContainText('only letters, digits and underscores');

    await draftPanel.getByRole('textbox', { name: 'Name of field 1' }).fill('email');
    await draftPanel.getByRole('button', { name: 'Save draft' }).click();
    await expect(draftPanel.getByRole('status')).toContainText('customers already has a field called email.');
    await expect(page.locator('.draft-list')).toContainText('Fix first');

    await draftPanel.getByRole('button', { name: 'Discard draft' }).click();
    await expect(page.locator('.draft-list')).toHaveCount(0);
});

test('the code and the database change only after each is approved', async ({ page }) => {
    const changesPanel = page.getByRole('complementary', { name: 'Changes' });
    const approvals: string[] = [];

    // The preview is real. The approvals stop here, so that this test does not change the demo shop.
    await page.route(/\/eyebeam\/code-changes$/, async (route) => {
        approvals.push('code');
        await saveFiles(page, { drafts: emptyDrafts });
        await route.fulfill({ json: { message: 'Written.' } });
    });
    await page.route(/\/eyebeam\/database-update/, async (route) => {
        const isApproval = route.request().method() === 'POST' && !route.request().url().endsWith('/preview');

        if (isApproval) {
            approvals.push('database');
        }

        const migrationNames = approvals.length === 1 ? ['2030_01_01_000000_create_suppliers_table'] : [];
        await route.fulfill({
            json: {
                migrationNames,
                fingerprint: 'example',
                migrations: migrationNames.map((name) => ({ name, queries: ['create table `suppliers` (`id` bigint)'], error: null })),
                problem: null,
            },
        });
    });

    await page.getByRole('button', { name: 'Add model' }).click();
    await page.getByRole('textbox', { name: 'Model name' }).fill('Supplier');
    await page.getByRole('button', { name: 'Save draft' }).click();
    await page.getByRole('button', { name: 'Write to code' }).click();

    await expect(changesPanel.locator('.file-comparison summary')).toHaveText([
        /^database\/migrations\/\d{4}_\d\d_\d\d_\d{6}_create_suppliers_table\.php\s*New file$/,
        /^database\/factories\/SupplierFactory\.php\s*New file$/,
        /^app\/Models\/Supplier\.php\s*New file$/,
    ]);
    await expect(changesPanel).toContainText('class Supplier extends Model');
    expect(approvals).toEqual([]);

    await changesPanel.getByRole('button', { name: 'Write to code' }).click();
    await expect(changesPanel).toContainText('3 files written to your project.');
    await expect(changesPanel).toContainText('create table `suppliers`');
    expect(approvals).toEqual(['code']);

    await changesPanel.getByRole('button', { name: 'Not now' }).click();
    await expect(page.locator('.update-message')).toContainText('1 migration has not run yet');
    await page.getByRole('button', { name: 'Update database' }).click();
    await changesPanel.getByRole('button', { name: 'Update database' }).click();
    await expect(changesPanel).toContainText('Your database is up to date.');
    await expect(page.locator('.update-message')).toHaveCount(0);
    expect(approvals).toEqual(['code', 'database']);
});

test('saving a draft writes it immediately when the person chose that', async ({ page }) => {
    await page.route(/\/eyebeam\/code-changes$/, async (route) => {
        await saveFiles(page, { drafts: emptyDrafts });
        await route.fulfill({ json: { message: 'Written.' } });
    });
    await page.evaluate(() => localStorage.setItem('eyebeam-writes-immediately', 'yes'));
    await openMap(page);

    await page.getByRole('button', { name: 'Add model' }).click();
    await page.getByRole('textbox', { name: 'Model name' }).fill('Supplier');
    await page.getByRole('button', { name: 'Save draft' }).click();

    await expect(page.getByRole('complementary', { name: 'Changes' })).toContainText('3 files written to your project.');
    await expect(page.locator('.draft-list')).toHaveCount(0);
});

test('the work of an AI tool shows up, and its request waits for the person', async ({ page }) => {
    const request = page.getByRole('region', { name: 'Request of an AI tool' });
    let approvalRequest: { id: string; kind: string; reason: string } | null = null;

    await page.route(/\/eyebeam\/ai-activity$/, async (route) => {
        const response = await route.fetch();
        await route.fulfill({ response, json: { ...await response.json(), approvalRequest } });
    });
    await page.route(/\/eyebeam\/approval-request\/decline$/, async (route) => {
        expect(route.request().postDataJSON()).toEqual({ id: 'request-1' });
        approvalRequest = null;
        await route.fulfill({ json: { message: 'Declined.' } });
    });

    // An AI tool may not use the choice of the person to skip the preview.
    await page.evaluate(() => localStorage.setItem('eyebeam-writes-immediately', 'yes'));
    await openMap(page);
    await saveFiles(page, {
        drafts: { ...emptyDrafts, models: [{ id: 'ai-1', modelClass: 'App\\Models\\Supplier', connectionName: 'sqlite', tableName: 'suppliers', fields: [] }] },
    });
    approvalRequest = { id: 'request-1', kind: 'write-to-code', reason: 'Each product needs a supplier.' };

    await expect(request).toContainText('write the drafts to your code. Each product needs a supplier.', { timeout: 10_000 });
    await expect(page.locator('.draft-list')).toContainText('Supplier model AI');
    // The map does not move by itself, so the new card can be outside the screen.
    await page.getByRole('button', { name: 'suppliers Supplier', exact: true }).click();
    await expect(findCard(page, 'suppliers')).toHaveClass(/is-draft/);

    await request.getByRole('button', { name: 'Look at the changes' }).click();
    await expect(page.getByRole('complementary', { name: 'Changes' })).toContainText('class Supplier extends Model');
    await request.getByRole('button', { name: 'Decline' }).click();
    await expect(request).toHaveCount(0);

    await page.getByRole('button', { name: 'Supplier model AI' }).click();
    await page.getByRole('button', { name: 'Save draft' }).click();
    await expect(page.getByRole('complementary', { name: 'Changes' }).getByRole('button', { name: 'Write to code' })).toBeVisible();

    // The page keeps asking, and an answer must not arrive after the test.
    await page.unrouteAll({ behavior: 'wait' });
});

test('a draft and a scenario that were saved elsewhere are not overwritten', async ({ page }) => {
    // The page does not hear about the changes, so it only finds out when it saves.
    await page.route(/\/eyebeam\/ai-activity$/, (route) => route.abort());
    await openMap(page);
    await page.getByRole('button', { name: 'Simulate', exact: true }).click();
    const scenarioIsSaved = waitForSave(page);
    await page.getByRole('button', { name: 'New scenario' }).click();
    await scenarioIsSaved;

    const { scenarios } = await page.evaluate(async () => (await fetch('/eyebeam/scenarios')).json());
    await saveFiles(page, {
        scenarios: { scenarios: [...scenarios, { id: 'ai-2', name: 'Saved by an AI tool', steps: [] }] },
        drafts: { ...emptyDrafts, models: [{ id: 'ai-1', modelClass: 'App\\Models\\Supplier', connectionName: 'sqlite', tableName: 'suppliers', fields: [] }] },
    });

    await page.getByRole('button', { name: 'New scenario' }).click();
    await expect.poll(async () => page.evaluate(async () => (await (await fetch('/eyebeam/scenarios')).json()).scenarios.length)).toBe(scenarios.length + 2);
    await expect(page.locator('option', { hasText: 'Saved by an AI tool' })).toHaveCount(1);

    const draftPanel = page.getByRole('complementary', { name: 'Draft' });
    await page.getByRole('button', { name: 'Add model' }).click();
    await draftPanel.getByRole('textbox', { name: 'Model name' }).fill('Warehouse');
    await draftPanel.getByRole('button', { name: 'Save draft' }).click();
    await expect(draftPanel.getByRole('alert')).toContainText('changed somewhere else');
    await draftPanel.getByRole('button', { name: 'Save draft' }).click();
    await expect(page.locator('.draft-list li')).toHaveCount(2);
});
