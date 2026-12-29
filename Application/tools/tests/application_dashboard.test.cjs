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

async function verifyDashboard(page) {
    await page.goto(baseURL + "/");

    const dashboard = page.locator("#dashboard-applications");

    const reviews = dashboard.getByRole("button", {
        name: /^Review application:/
    });

    await dashboard.locator(
        'button[aria-label^="Review application:"]'
    ).first().waitFor();

    assert.equal(
        await dashboard.getAttribute("aria-busy"),
        "false"
    );

    assert.equal(
        await reviews.count(),
        10,
        "Dashboard must render exactly ten application records"
    );

    const summary = await dashboard
        .locator(".dashboard-message")
        .textContent();

    const match = summary.match(
        /Showing 10 of (\d+) matching applications/
    );

    assert.ok(match, "Missing Dashboard record count");

    const activeCount = Number(match[1]);

    assert.ok(activeCount > 900);
    assert.ok(activeCount < 1000);

    const reviewNames = await reviews.evaluateAll(
        buttons => buttons.map(
            button => button.getAttribute("aria-label")
        )
    );

    assert.equal(new Set(reviewNames).size, 10);

    assert.ok(
        !reviewNames.some(name =>
            name.includes("Web Developer · Example Studio")
        ),
        "Archived application must not appear"
    );

    console.log(
        `Dashboard limit PASS: 10 of ${activeCount}`
    );

    // Follow-up filtering.

    await page.locator("#dashboard-planned").click();

    assert.equal(
        await page.locator("#dashboard-planned")
            .getAttribute("aria-pressed"),
        "true"
    );

    assert.equal(
        await reviews.count(),
        10,
        "Planned dashboard must retain the ten-record limit"
    );

    const plannedSummary = await dashboard
        .locator(".dashboard-message")
        .textContent();

    assert.match(
        plannedSummary,
        /Showing 10 of 472 matching applications/,
        "Planned dashboard must report the complete active follow-up inventory"
    );

    const plannedNames = await reviews.evaluateAll(
        buttons => buttons.map(
            button => button.getAttribute("aria-label")
        )
    );

    assert.equal(
        new Set(plannedNames).size,
        10,
        "Planned dashboard must not duplicate applications"
    );

    assert.ok(
        !plannedNames.some(name =>
            name.includes("Web Developer · Example Studio")
        ),
        "Archived application must not appear in planned dashboard"
    );

    console.log("Dashboard follow-up filter PASS");

    await page.locator("#dashboard-all").click();

    assert.equal(await reviews.count(), 10);

    const openAll = dashboard.getByRole("button", {
        name: "View all applications",
        exact: true
    });

    await openAll.click();

    const frame = page.frameLocator(
        'iframe[title="Applications interactive preview"]'
    );

    await frame.locator("#application-index")
        .waitFor({ state: "visible" });

    assert.equal(
        await frame.locator("#application-scope").inputValue(),
        "active"
    );

    assert.equal(
        await frame.locator("#application-list-result")
            .textContent(),
        `${activeCount} matching applications`
    );

    assert.equal(
        await frame.locator("#application-rows tr").count(),
        25
    );

    // Establish a non-default list state.

    await frame.locator("#application-scope")
        .selectOption("all");

    await frame.locator("#application-search")
        .fill("Fictional Company");

    await frame.locator("#application-sort")
        .selectOption("employer");

    await frame.locator("#application-direction")
        .selectOption("asc");

    await frame.locator("#application-page-size")
        .selectOption("50");

    await frame.locator("#application-next").click();

    assert.match(
        await frame.locator("#application-page-number")
            .textContent(),
        /Page 2 of /
    );

    await page.locator("#workspace-return").click();

    await openAll.click();

    await frame.locator("#application-index")
        .waitFor({ state: "visible" });

    const expectedDefaults = {
        "application-scope": "active",
        "application-search": "",
        "application-sort": "submittedOn",
        "application-direction": "desc",
        "application-page-size": "25",
        "filter-status": "",
        "filter-employer": "",
        "filter-from": "",
        "filter-to": ""
    };

    for (const [id, expected] of Object.entries(
        expectedDefaults
    )) {
        assert.equal(
            await frame.locator(`#${id}`).inputValue(),
            expected,
            `Incorrect reset value: ${id}`
        );
    }

    assert.match(
        await frame.locator("#application-page-number")
            .textContent(),
        /Page 1 of /
    );

    assert.equal(
        await frame.locator("#application-list-result")
            .textContent(),
        `${activeCount} matching applications`
    );

    assert.equal(
        await frame.locator("#application-rows tr").count(),
        25
    );

    console.log("Dashboard View all navigation reset PASS");

    // Verify complete dataset accessibility.

    await frame.locator("#application-scope")
        .selectOption("all");

    assert.equal(
        await frame.locator("#application-list-result")
            .textContent(),
        "1000 matching applications"
    );

    await frame.locator("#application-scope")
        .selectOption("archive");

    assert.equal(
        await frame.locator("#application-list-result")
            .textContent(),
        `${1000 - activeCount} matching applications`
    );

    console.log("Dashboard dataset consistency PASS");

    // Verify direct application navigation.

    await page.locator("#workspace-return").click();

    await dashboard.getByRole("button", {
        name: "Review application: Product Designer · Studio North",
        exact: true
    }).click();

    await frame.locator("#application-detail-view")
        .waitFor({ state: "visible" });

    assert.equal(
        await frame.locator("#application-detail-view")
            .getAttribute("data-application-id"),
        "active"
    );

    console.log("Dashboard direct record navigation PASS");

    // Verify the separate header-level View all control.

    await page.locator("#workspace-return").click();

    await page.locator(
        '[data-demo="Application list"]'
    ).click();

    await frame.locator("#application-index")
        .waitFor({ state: "visible", timeout: 5000 });

    assert.equal(
        await frame.locator("#application-scope").inputValue(),
        "active",
        "Header View all must reset the archive scope"
    );

    console.log("Dashboard header View all PASS");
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

                console.log(
                    `\n=== ${viewport.width}x${viewport.height} ===`
                );

                await verifyDashboard(page);

                assert.deepEqual(errors, []);

                console.log("DASHBOARD SCENARIO PASSED");
            } finally {
                await context.close();
            }
        }

        console.log("\nALL DASHBOARD TESTS PASSED");
    } finally {
        await browser.close();
    }
})().catch(error => {
    console.error(error);
    process.exitCode = 1;
});
