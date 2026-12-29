const assert = require("node:assert/strict");
const { chromium } = require("playwright");

const base = process.env.RF_PREVIEW_URL;

assert.ok(base, "RF_PREVIEW_URL is required");

const viewports = [
    { width: 1280, height: 800 },
    { width: 390, height: 844 },
    { width: 320, height: 568 }
];

async function verifyFolders(browser, viewport, embedded) {
    const context = await browser.newContext({ viewport });

    const page = await context.newPage();

    const errors = [];

    page.on("pageerror", error => {
        errors.push(error.message);
    });

    const label =
        `${embedded ? "Embedded" : "Standalone"} ` +
        `${viewport.width}x${viewport.height}`;

    let checks = 0;

    function pass(message) {
        checks++;
        console.log(`PASS ${label}: ${message}`);
    }

    try {
        await page.goto(
            base + (
                embedded
                    ? "/#J11"
                    : "/application-tracking/index.html"
            )
        );

        const scope = embedded
            ? page.frameLocator(
                'iframe[title="Applications interactive preview"]'
            )
            : page;

        const el = selector => scope.locator(selector);

        await el("#show-folders").click();

        assert.ok(await el("#folder-index").isVisible());

        assert.equal(
            await el("#show-folders").getAttribute("aria-current"),
            "page"
        );

        pass("Folder navigation");

        const total = Number(
            await el("#folder-submission-total").textContent()
        );

        const documents = Number(
            await el("#folder-document-total").textContent()
        );

        assert.equal(total, 712);
        assert.equal(documents, 2136);

        pass("Complete submission and document inventory");

        await el("#folder-scope").selectOption("active");

        const active = Number(
            await el("#folder-submission-total").textContent()
        );

        await el("#folder-scope").selectOption("archive");

        const archived = Number(
            await el("#folder-submission-total").textContent()
        );

        assert.ok(active > 0);
        assert.ok(archived > 0);
        assert.equal(active + archived, total);

        pass("Active and archived submission isolation");

        await el("#clear-folder-filters").click();

        await el("#folder-search").fill(
            "Fictional_Resume_DE_v1.pdf"
        );

        const german = Number(
            await el("#folder-submission-total").textContent()
        );

        assert.ok(german > 0 && german < total);

        pass("Historical filename search");

        await el("#folder-scope").selectOption("active");

        await el("#folder-document-type").selectOption("resume");

        const combined = Number(
            await el("#folder-submission-total").textContent()
        );

        assert.ok(combined > 0 && combined <= german);

        pass("Combined search and filters");

        await el("#clear-folder-filters").click();

        await el("#folder-from").fill("2026-12-20");
        await el("#folder-to").fill("2026-12-01");

        assert.equal(
            await el("#folder-from").getAttribute("aria-invalid"),
            "true"
        );

        assert.equal(
            await el("#folder-to").getAttribute("aria-invalid"),
            "true"
        );

        pass("Invalid date range feedback");

        await el("#clear-folder-filters").click();

        await el("#folder-search").fill(
            "nonexistent-folder-987654"
        );

        assert.equal(
            await el("#folder-entries .folder-entry").count(),
            0
        );

        assert.equal(
            await el("#folder-submission-total").textContent(),
            "0"
        );

        pass("Empty search");

        await el("#clear-folder-filters").click();

        assert.equal(
            await el("#folder-submission-total").textContent(),
            String(total)
        );

        pass("Clear filters restores inventory");

        for (const size of ["25", "50", "100"]) {
            await el("#folder-page-size").selectOption(size);

            assert.equal(
                await el("#folder-page-size").inputValue(),
                size
            );
        }

        await el("#folder-page-size").selectOption("25");

        pass("Page size controls");

        for (let depth = 0; depth < 5; depth++) {
            await el(
                '#folder-entries ' +
                '[data-entry-kind="folder"] ' +
                'button.folder-entry-open'
            ).first().click();
        }

        pass("All five hierarchy levels");

        await el(
            '#folder-entries ' +
            '[data-entry-kind="submission"] ' +
            'button.folder-entry-open'
        ).first().click();

        const documentButtons = el(
            "#folder-entries .historical-document-open"
        );

        assert.equal(await documentButtons.count(), 3);

        pass("Complete recorded submission bundle");

        const breadcrumb = await el(
            "#folder-breadcrumb"
        ).innerText();

        const pageNumber = await el(
            "#folder-page-number"
        ).innerText();

        const button = documentButtons.last();

        const documentId = await button.getAttribute(
            "data-document-id"
        );

        await button.scrollIntoViewIfNeeded();
        await button.focus();

        const beforeScroll = await page.evaluate(
            () => window.scrollY
        );

        await button.press("Enter");

        assert.ok(
            await el("#historical-document-view").isVisible()
        );

        assert.equal(
            await el("#back-to-documents").innerText(),
            "Back to submission folders"
        );

        assert.equal(
            await el("#show-folders").getAttribute("aria-current"),
            "page"
        );

        const content = await el(
            "#historical-document-content"
        ).textContent();

        assert.ok(content.length > 0);

        pass("Keyboard document access");

        await el("#back-to-documents").click();

        assert.ok(await el("#folder-index").isVisible());

        assert.equal(
            await el("#folder-breadcrumb").innerText(),
            breadcrumb
        );

        assert.equal(
            await el("#folder-page-number").innerText(),
            pageNumber
        );

        assert.equal(
            await el("#folder-page-size").inputValue(),
            "25"
        );

        const focusedId = await el("#folder-index").evaluate(
            node => node.ownerDocument.activeElement.dataset.documentId
        );

        assert.equal(focusedId, documentId);

        await page.waitForFunction(
            expected => Math.abs(window.scrollY - expected) <= 2,
            beforeScroll,
            { timeout: 5000 }
        );

        pass("Folder path, pagination, focus and scroll restored");

        await documentButtons.last().click();

        assert.equal(
            await el("#historical-document-content").textContent(),
            content
        );

        await el("#back-to-documents").click();

        pass("Historical content remains unchanged");

        await el("#folder-parent").click();

        assert.ok(
            await el(
                '#folder-entries [data-entry-kind="submission"]'
            ).count() > 0
        );

        pass("Parent folder navigation");

        await el("#folder-root").click();

        assert.equal(
            await el("#folder-parent").isVisible(),
            false
        );

        pass("Root breadcrumb navigation");

        await el("#show-documents").click();

        await el(
            "#document-rows .historical-document-open"
        ).first().click();

        assert.equal(
            await el("#back-to-documents").innerText(),
            "Back to documents"
        );

        await el("#back-to-documents").click();

        assert.ok(await el("#document-index").isVisible());

        pass("Independent Documents return navigation");

        await el("#show-folders").click();

        const dimensions = await el("html").evaluate(root => ({
            width: root.clientWidth,
            scrollWidth: root.scrollWidth
        }));

        assert.ok(
            dimensions.scrollWidth <= dimensions.width + 2
        );

        const outer = await page.evaluate(() => ({
            width: document.documentElement.clientWidth,
            scrollWidth: document.documentElement.scrollWidth
        }));

        assert.ok(outer.scrollWidth <= outer.width + 2);

        pass("No horizontal overflow");

        if (embedded) {
            await el("html").evaluate(root => {
                if (!root.ownerDocument.body) {
                    throw new Error("Missing iframe body");
                }
            });

            const frame = page.locator(
                'iframe[title="Applications interactive preview"]'
            );

            await page.waitForFunction(() => {
                const iframe = document.querySelector(
                    'iframe[title="Applications interactive preview"]'
                );

                const doc = iframe?.contentDocument;

                if (!doc?.body) return false;

                return (
                    doc.documentElement.scrollHeight <=
                    doc.documentElement.clientHeight + 2
                );
            }, null, { timeout: 5000 });

            assert.ok(await frame.isVisible());

            pass("Embedded single-scroll layout");
        }

        assert.deepEqual(errors, []);

        pass("No uncaught JavaScript errors");

        console.log(
            `FOLDERS ${label}: ${checks} checks passed`
        );

        return checks;

    } finally {
        await context.close();
    }
}

(async () => {
    const browser = await chromium.launch({
        executablePath: process.env.RF_CHROMIUM,
        headless: true
    });

    let totalChecks = 0;

    try {
        for (const viewport of viewports) {
            for (const embedded of [false, true]) {
                totalChecks += await verifyFolders(
                    browser, viewport, embedded
                );
            }
        }

        console.log(
            `ALL FOLDER TESTS PASSED: ${totalChecks} checks`
        );

    } finally {
        await browser.close();
    }
})().catch(error => {
    console.error(error);
    process.exitCode = 1;
});
