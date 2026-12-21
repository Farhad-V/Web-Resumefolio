const assert = require("node:assert/strict");
const { chromium } = require("playwright");

const baseURL = process.env.RF_PREVIEW_URL;
const executablePath = process.env.RF_CHROMIUM;

if (!baseURL) {
    throw new Error("RF_PREVIEW_URL is required.");
}

const viewports = [
    { width: 1280, height: 800 },
    { width: 390, height: 844 },
    { width: 320, height: 568 }
];

async function verifyNavigation(page, frame, mode) {
    await frame.locator("#application-index").waitFor({
        state: "visible"
    });

    await frame.locator("#clear-application-filters").click();

    await frame.locator("#application-scope")
        .selectOption("all");

    await frame.locator("#application-search")
        .fill("Fictional Company");

    await frame.locator("#application-sort")
        .selectOption("employer");

    await frame.locator("#application-direction")
        .selectOption("asc");

    await frame.locator("#application-page-size")
        .selectOption("25");

    await frame.locator("#application-next").click();
    await frame.locator("#application-next").click();

    const pageNumber = await frame
        .locator("#application-page-number")
        .textContent();

    assert.match(pageNumber, /Page 3 of /);

    const filterIds = [
        "application-scope",
        "application-search",
        "application-sort",
        "application-direction",
        "application-page-size",
        "filter-status",
        "filter-employer",
        "filter-from",
        "filter-to"
    ];

    const readFilters = async () => {
        const values = {};

        for (const id of filterIds) {
            values[id] = await frame
                .locator(`#${id}`)
                .inputValue();
        }

        return values;
    };

    const filtersBefore = await readFilters();

    const selected = frame
        .locator("#application-rows .application-open")
        .nth(15);

    await selected.scrollIntoViewIfNeeded();
    await selected.focus();

    const applicationId = await selected
        .getAttribute("data-application-id");

    assert.ok(applicationId);

    const scrollBefore = await page.evaluate(
        () => window.scrollY
    );

    assert.ok(
        scrollBefore > 0,
        "Test must start from a non-zero scroll position"
    );

    await selected.press("Enter");

    await frame.locator("#application-detail-view")
        .waitFor({ state: "visible" });

    assert.equal(
        await frame.locator("#application-detail-view")
            .getAttribute("data-application-id"),
        applicationId
    );

    await frame.locator("#back-to-applications").click();

    await frame.locator("#application-index")
        .waitFor({ state: "visible" });

    assert.equal(
        await frame.locator("#application-page-number")
            .textContent(),
        pageNumber
    );

    assert.deepEqual(
        await readFilters(),
        filtersBefore
    );

    const restored = frame.locator(
        `.application-open[data-application-id="${applicationId}"]`
    );

    assert.equal(await restored.count(), 1);

    assert.equal(
        await restored.evaluate(
            element => element === document.activeElement
        ),
        true,
        "Keyboard focus must return to the selected application"
    );

    await page.waitForFunction(
        expected => Math.abs(window.scrollY - expected) <= 5,
        scrollBefore,
        { timeout: 5000 }
    );

    const scrollAfter = await page.evaluate(
        () => window.scrollY
    );

    assert.ok(
        Math.abs(scrollAfter - scrollBefore) <= 5
    );

    console.log(
        `${mode}: navigation PASS; ${pageNumber}; ` +
        `scroll ${scrollBefore} -> ${scrollAfter}; ` +
        `focus ${applicationId}`
    );
}

(async () => {
    const browser = await chromium.launch({
        headless: true,
        ...(executablePath ? { executablePath } : {})
    });

    try {
        for (const viewport of viewports) {
            const context = await browser.newContext({
                viewport
            });

            try {
                const page = await context.newPage();
                const errors = [];

                page.on("pageerror", error => {
                    errors.push(error.message);
                });

                const size =
                    `${viewport.width}x${viewport.height}`;

                await page.goto(
                    `${baseURL}/application-tracking/index.html`
                );

                await verifyNavigation(
                    page,
                    page,
                    `Standalone ${size}`
                );

                await page.goto(`${baseURL}/#J11`);

                const frame = page.frameLocator(
                    'iframe[title="Applications interactive preview"]'
                );

                await verifyNavigation(
                    page,
                    frame,
                    `Embedded ${size}`
                );

                assert.deepEqual(errors, []);
            } finally {
                await context.close();
            }
        }

        console.log("ALL NAVIGATION TESTS PASSED");
    } finally {
        await browser.close();
    }
})().catch(error => {
    console.error(error);
    process.exitCode = 1;
});
