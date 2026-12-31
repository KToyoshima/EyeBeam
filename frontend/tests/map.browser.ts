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

async function openMap(page: Page): Promise<void> {
    await page.goto('/eyebeam');
    await expect(page.locator('.table-card')).toHaveCount(11);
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

test.beforeEach(async ({ page }) => {
    await page.goto('/eyebeam');
    const statusCode = await page.evaluate(async (layout) => {
        const forgeryToken = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
        const response = await fetch('/eyebeam/layout', {
            method: 'PUT',
            headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': forgeryToken },
            body: JSON.stringify(layout),
        });

        return response.status;
    }, emptyLayout);

    expect(statusCode).toBe(200);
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
