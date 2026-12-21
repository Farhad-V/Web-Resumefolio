const assert = require("node:assert/strict");
const fs = require("node:fs/promises");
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

async function verifyViewer(page, frame, context, mode) {
    const field = id => frame.locator(`#${id}`);
    const text = id => field(id).textContent();

    const errors = [];
    let checks = 0;

    page.on("pageerror", error => errors.push(error.message));

    function pass(label) {
        checks++;
        console.log(`PASS ${mode}: ${label}`);
    }

    await field("application-index").waitFor({
        state: "visible"
    });

    await field("show-documents").click();
    await field("document-index").waitFor({
        state: "visible"
    });

    await field("clear-document-filters").click();

    // 1. Verify independent historical document types.

    for (const [type, label] of [
        ["resume", "Resume"],
        ["cover-letter", "Cover letter"],
        ["attachment", "Attachment"]
    ]) {
        await field("document-type").selectOption(type);

        const row = frame.locator("#document-rows tr").first();

        const filename = await row
            .locator(".historical-document-open")
            .textContent();

        const application = await row
            .locator('td[data-label="Application"] button')
            .textContent();

        const submittedOn = await row
            .locator('td[data-label="Submitted on"]')
            .textContent();

        await row.locator(".historical-document-open").click();

        await field("historical-document-view").waitFor({
            state: "visible"
        });

        assert.equal(await text("historical-type"), label);
        assert.equal(await text("historical-document-heading"), filename);
        assert.equal(await text("historical-application"), application);
        assert.equal(await text("historical-submitted-on"), submittedOn);

        assert.ok(
            (await text("historical-document-content")).length > 0
        );

        assert.equal(
            await field("historical-document-heading").evaluate(
                element => document.activeElement === element
            ),
            true
        );

        assert.equal(
            await field("document-index").isVisible(),
            false
        );

        await field("back-to-documents").click();

        pass(`Independent ${label} viewer`);
    }

    // 2. Establish a non-trivial document list state.

    await field("clear-document-filters").click();
    await field("document-search").fill("Fictional_Resume_DE");
    await field("document-type").selectOption("resume");
    await field("document-scope").selectOption("active");
    await field("document-sort").selectOption("submittedOn");
    await field("document-direction").selectOption("asc");
    await field("document-page-size").selectOption("25");

    await field("document-next").click();
    await field("document-next").click();

    const pageBefore = await text("document-page-number");

    assert.match(pageBefore, /^Page 3 of /);

    const filterIds = [
        "document-search",
        "document-type",
        "document-scope",
        "document-channel",
        "document-from",
        "document-to",
        "document-sort",
        "document-direction",
        "document-page-size"
    ];

    async function readFilters() {
        const values = {};

        for (const id of filterIds) {
            values[id] = await field(id).inputValue();
        }

        return values;
    }

    const filtersBefore = await readFilters();

    const selected = frame
        .locator("#document-rows .historical-document-open")
        .nth(15);

    await selected.scrollIntoViewIfNeeded();
    await selected.focus();

    const documentId = await selected.getAttribute(
        "data-document-id"
    );

    assert.ok(documentId);

    const scrollBefore = await page.evaluate(
        () => window.scrollY
    );

    assert.ok(scrollBefore > 0);

    await selected.press("Enter");

    await field("historical-document-view").waitFor({
        state: "visible"
    });

    const content = await text("historical-document-content");
    const filename = await text("historical-filename");

    assert.ok(content.length > 0);
    assert.match(filename, /Fictional_Resume_DE/i);

    pass("German historical document selected");

    // 3. Verify real clipboard contents.

    await context.grantPermissions(
        ["clipboard-read", "clipboard-write"],
        { origin: new URL(base).origin }
    );

    await field("historical-copy-content").click();

    await field("historical-export-result")
        .getByText("Recorded document content copied.", {
            exact: true
        })
        .waitFor({ state: "visible" });

    const clipboard = await page.evaluate(
        () => navigator.clipboard.readText()
    );

    assert.equal(clipboard, content);

    pass("Exact clipboard content");

    // 4. Verify actual downloaded bytes.

    const downloadPromise = page.waitForEvent("download");

    await field("historical-download-content").click();

    const download = await downloadPromise;

    assert.equal(
        download.suggestedFilename(),
        filename.replace(/\.[^.]+$/, "") +
            ".recorded-content.txt"
    );

    assert.equal(await download.failure(), null);

    const downloadedPath = await download.path();
    const downloadedBytes = await fs.readFile(downloadedPath);

    assert.deepEqual(
        downloadedBytes,
        Buffer.from(content, "utf8")
    );

    await download.delete();

    pass(`Exact UTF-8 download: ${downloadedBytes.length} bytes`);

    // 5. Verify clipboard rejection handling.

    await field("historical-copy-content").evaluate(() => {
        const clipboard = navigator.clipboard;

        const descriptor = Object.getOwnPropertyDescriptor(
            clipboard,
            "writeText"
        );

        window.__restoreHistoricalClipboard = () => {
            if (descriptor) {
                Object.defineProperty(
                    clipboard, "writeText", descriptor
                );
            } else {
                delete clipboard.writeText;
            }

            delete window.__restoreHistoricalClipboard;
        };

        Object.defineProperty(clipboard, "writeText", {
            configurable: true,
            value: () => Promise.reject(
                new DOMException(
                    "Test permission denial",
                    "NotAllowedError"
                )
            )
        });
    });

    try {
        await field("historical-copy-content").click();

        await field("historical-export-result")
            .getByText(/Clipboard access was denied/)
            .waitFor({ state: "visible" });

        assert.equal(
            await text("historical-document-content"),
            content
        );

        pass("Clipboard rejection fallback");
    } finally {
        await field("historical-copy-content").evaluate(
            () => window.__restoreHistoricalClipboard()
        );
    }

    // 6. Verify responsive viewer dimensions.

    const dimensions = await field(
        "historical-document-view"
    ).evaluate(() => ({
        width: document.documentElement.clientWidth,
        scrollWidth: document.documentElement.scrollWidth
    }));

    assert.ok(
        dimensions.scrollWidth <= dimensions.width + 2,
        JSON.stringify(dimensions)
    );

    const outerDimensions = await page.evaluate(() => ({
        width: document.documentElement.clientWidth,
        scrollWidth: document.documentElement.scrollWidth
    }));

    assert.ok(
        outerDimensions.scrollWidth <= outerDimensions.width + 2
    );

    pass("Responsive viewer without horizontal overflow");

    // 7. Restore the exact list state.

    await field("back-to-documents").click();

    await field("document-index").waitFor({
        state: "visible"
    });

    assert.equal(
        await text("document-page-number"),
        pageBefore
    );

    assert.deepEqual(await readFilters(), filtersBefore);

    const restored = frame
        .locator("#document-rows .historical-document-open")
        .nth(15);

    assert.equal(
        await restored.getAttribute("data-document-id"),
        documentId
    );

    assert.equal(
        await restored.evaluate(
            element => document.activeElement === element
        ),
        true
    );

    await page.waitForFunction(
        expected => Math.abs(window.scrollY - expected) <= 2,
        scrollBefore,
        { timeout: 5000 }
    );

    const scrollAfter = await page.evaluate(
        () => window.scrollY
    );

    assert.ok(Math.abs(scrollAfter - scrollBefore) <= 2);

    pass(`List restoration: ${scrollBefore} -> ${scrollAfter}px`);

    // 8. Verify historical content remains unchanged.

    await restored.press("Enter");

    assert.equal(
        await text("historical-document-content"),
        content
    );

    pass("Historical content unchanged after export");

    // 9. Verify associated application navigation.

    const expectedApplicationId = JSON.parse(documentId)[0];

    await field("historical-open-application").click();

    await field("application-detail-view").waitFor({
        state: "visible"
    });

    assert.equal(
        await field("application-detail-view")
            .getAttribute("data-application-id"),
        expectedApplicationId
    );

    pass("Associated application identity");

    // 10. Verify archived document access.

    await field("show-documents").click();
    await field("clear-document-filters").click();
    await field("document-scope").selectOption("archive");

    await frame
        .locator("#document-rows .historical-document-open")
        .first()
        .click();

    assert.equal(await text("historical-scope"), "Archived");

    assert.ok(
        (await text("historical-document-content")).length > 0
    );

    assert.equal(
        await field("historical-download-content").isEnabled(),
        true
    );

    pass("Archived historical document access");

    assert.deepEqual(errors, []);

    pass("No uncaught JavaScript errors");

    console.log(`HISTORICAL DOCUMENTS ${mode}: ${checks} checks passed`);
}

(async () => {
    const browser = await chromium.launch({
        headless: true,
        executablePath: process.env.RF_CHROMIUM || undefined
    });

    try {
        for (const viewport of viewports) {
            for (const embedded of [false, true]) {
                const context = await browser.newContext({
                    viewport,
                    acceptDownloads: true
                });

                try {
                    const page = await context.newPage();

                    const mode =
                        `${embedded ? "Embedded" : "Standalone"} ` +
                        `${viewport.width}x${viewport.height}`;

                    await page.goto(
                        embedded
                            ? `${base}/#J11`
                            : `${base}/application-tracking/index.html`,
                        { waitUntil: "load" }
                    );

                    const frame = embedded
                        ? page.frameLocator(
                            'iframe[title="Applications interactive preview"]'
                        )
                        : page;

                    await verifyViewer(
                        page, frame, context, mode
                    );
                } finally {
                    await context.close();
                }
            }
        }

        console.log("ALL HISTORICAL DOCUMENT TESTS PASSED");
    } finally {
        await browser.close();
    }
})().catch(error => {
    console.error(error);
    process.exitCode = 1;
});
