const assert = require("node:assert/strict");
const { chromium } = require("playwright");

const base = process.env.RF_PREVIEW_URL;

if (!base) {
    throw new Error("RF_PREVIEW_URL is required.");
}

const viewports = [
    { width: 1280, height: 800 },
    { width: 390, height: 844 },
    { width: 320, height: 568 }
];

async function run(browser, viewport) {
    const page = await browser.newPage({ viewport });
    const errors = [];
    let checks = 0;

    page.on("pageerror", error => errors.push(error.message));

    function pass(label) {
        checks++;
        console.log(`PASS ${viewport.width}x${viewport.height}: ${label}`);
    }

    const field = id => page.locator(`#${id}`);
    const text = async id => (await field(id).innerText()).trim();
    const rows = page.locator("#document-rows tr");

    const total = async () =>
        Number((await text("document-list-result")).match(/^\d+/)?.[0] ?? 0);

    const rowIds = async () =>
        rows.evaluateAll(items =>
            items.map(item => item.dataset.documentId)
        );

    const column = async label =>
        rows.locator(`td[data-label="${label}"]`).allTextContents();

    async function clear() {
        await field("clear-document-filters").click();
    }

    async function checkOverflow() {
        const dimensions = await page.evaluate(() => ({
            width: document.documentElement.clientWidth,
            scrollWidth: document.documentElement.scrollWidth
        }));

        assert.ok(
            dimensions.scrollWidth <= dimensions.width + 2,
            JSON.stringify(dimensions)
        );
    }

    try {
        await page.goto(
            `${base}/application-tracking/index.html`,
            { waitUntil: "load" }
        );

        await field("application-index").waitFor({
            state: "visible"
        });

        await field("show-documents").click();

        await field("document-index").waitFor({
            state: "visible"
        });

        assert.equal(
            await field("show-documents").getAttribute("aria-current"),
            "page"
        );

        assert.equal(
            await field("application-index").isVisible(),
            false
        );

        assert.equal(
            await page.evaluate(() => document.activeElement.id),
            "document-heading"
        );

        pass("Independent navigation and heading focus");

        const inventory = Number(await text("document-total"));
        const active = Number(await text("document-active-total"));
        const archived = Number(await text("document-archive-total"));

        assert.ok(inventory > 1000);
        assert.ok(active > 0);
        assert.ok(archived > 0);
        assert.equal(active + archived, inventory);
        assert.equal(await total(), inventory);

        pass(`Inventory metrics: ${inventory} documents`);

        assert.equal(await rows.count(), 25);
        assert.equal(await field("document-prev").isDisabled(), true);
        assert.equal(await field("document-next").isEnabled(), true);

        const firstPage = await rowIds();

        await field("document-next").click();

        assert.match(
            await text("document-page-number"),
            /^Page 2 of /
        );

        const secondPage = await rowIds();

        assert.equal(
            secondPage.some(id => firstPage.includes(id)),
            false
        );

        await field("document-prev").click();
        assert.deepEqual(await rowIds(), firstPage);

        pass("Previous and next pagination");

        for (const size of [25, 50, 100]) {
            await field("document-page-size").selectOption(String(size));

            assert.equal(await rows.count(), size);
            assert.equal(new Set(await rowIds()).size, size);
            assert.match(
                await text("document-page-number"),
                /^Page 1 of /
            );

            await checkOverflow();
        }

        pass("Page sizes 25, 50 and 100");

        await clear();

        await field("document-search").fill("fictional_resume_de_v1.pdf");

        assert.ok(await total() > 0);

        assert.ok(
            (await column("Document")).every(value =>
                value.toLowerCase().includes("fictional_resume_de_v1.pdf")
            )
        );

        pass("Case-insensitive filename search");

        await clear();

        for (const [type, label] of [
            ["resume", "Resume"],
            ["cover-letter", "Cover letter"],
            ["attachment", "Attachment"]
        ]) {
            await field("document-type").selectOption(type);

            assert.ok(await total() > 0);
            assert.ok(
                (await column("Type")).every(value => value === label)
            );
        }

        pass("All document-type filters");

        await clear();

        await field("document-scope").selectOption("archive");

        assert.equal(await total(), archived);
        assert.ok(
            (await column("Scope")).every(value => value === "Archived")
        );

        await field("document-scope").selectOption("active");

        assert.equal(await total(), active);
        assert.ok(
            (await column("Scope")).every(value => value === "Active")
        );

        pass("Active and archived document isolation");

        await clear();

        const channels = await field("document-channel")
            .locator("option")
            .evaluateAll(options =>
                options.map(option => option.value).filter(Boolean)
            );

        assert.ok(channels.length >= 2);

        for (const channel of channels) {
            await field("document-channel").selectOption(channel);

            assert.ok(await total() > 0);
            assert.ok(
                (await column("Channel")).every(value => value === channel)
            );
        }

        pass("Submission-channel filtering");

        await clear();

        await field("document-from").fill("2026-12-01");
        await field("document-to").fill("2026-12-20");

        assert.ok(await total() > 0);
        assert.ok(await total() < inventory);

        assert.ok(
            (await column("Submitted on")).every(date =>
                date >= "2026-12-01" && date <= "2026-12-20"
            )
        );

        pass("Inclusive submission-date filtering");

        await field("document-type").selectOption("resume");
        await field("document-scope").selectOption("active");
        await field("document-search").fill("Fictional_Resume");

        assert.ok(await total() > 0);
        assert.ok(
            (await column("Type")).every(value => value === "Resume")
        );
        assert.ok(
            (await column("Scope")).every(value => value === "Active")
        );
        assert.ok(
            (await column("Submitted on")).every(date =>
                date >= "2026-12-01" && date <= "2026-12-20"
            )
        );

        pass("Combined search, type, scope and date filters");

        await clear();

        await field("document-sort").selectOption("submittedOn");

        for (const direction of ["asc", "desc"]) {
            await field("document-direction").selectOption(direction);

            const dates = await column("Submitted on");
            const expected = [...dates].sort();

            if (direction === "desc") expected.reverse();

            assert.deepEqual(dates, expected);
        }

        pass("Ascending and descending submission-date sorting");

        await field("document-search").fill(
            "nonexistent-document-qa-999999"
        );

        assert.equal(await rows.count(), 0);
        assert.equal(await total(), 0);
        assert.equal(await field("document-prev").isDisabled(), true);
        assert.equal(await field("document-next").isDisabled(), true);

        pass("Empty results and pagination boundaries");

        await clear();

        assert.equal(await total(), inventory);
        assert.equal(await rows.count(), 25);

        pass("Reset filters");

        await field("document-search").fill("Fictional Company");
        await field("document-type").selectOption("resume");
        await field("document-next").click();

        const savedPage = await text("document-page-number");
        const savedIds = await rowIds();

        await rows.first().locator('td[data-label="Application"] button').click();

        await field("application-detail-view").waitFor({
            state: "visible"
        });

        assert.equal(
            await field("document-index").isVisible(),
            false
        );

        await field("show-documents").click();

        assert.equal(
            await field("document-search").inputValue(),
            "Fictional Company"
        );

        assert.equal(
            await field("document-type").inputValue(),
            "resume"
        );

        assert.equal(await text("document-page-number"), savedPage);
        assert.deepEqual(await rowIds(), savedIds);

        pass("Application navigation and document-state retention");

        await field("show-applications").click();

        assert.equal(
            await field("application-index").isVisible(),
            true
        );

        assert.equal(
            await field("document-index").isVisible(),
            false
        );

        await field("show-documents").click();

        await clear();
        await checkOverflow();

        pass("Workspace navigation and responsive layout");

        assert.deepEqual(errors, []);

        pass("No uncaught JavaScript errors");

        console.log(
            `DOCUMENT WORKSPACE ${viewport.width}x${viewport.height}: ${checks} checks passed`
        );

    } finally {
        await page.close();
    }
}

(async () => {
    const browser = await chromium.launch({
        headless: true,
        executablePath: process.env.RF_CHROMIUM || undefined
    });

    try {
        for (const viewport of viewports) {
            await run(browser, viewport);
        }

        console.log("ALL DOCUMENT WORKSPACE SCENARIOS PASSED");

    } finally {
        await browser.close();
    }
})().catch(error => {
    console.error(error);
    process.exitCode = 1;
});
