const assert = require("node:assert/strict");
const { chromium } = require("playwright");

const base = process.env.RF_PREVIEW_URL;
assert.ok(base, "RF_PREVIEW_URL is required");

const viewports = [
    { width: 1280, height: 800 },
    { width: 390, height: 844 },
    { width: 320, height: 568 }
];

const categories = [
    "overdue",
    "today",
    "upcoming",
    "later",
    "unscheduled"
];

async function verifyFollowUps(browser, viewport, embedded) {
    const context = await browser.newContext({ viewport });
    const page = await context.newPage();
    const errors = [];

    page.on("pageerror", error => errors.push(error.message));

    const label =
        `${embedded ? "Embedded" : "Standalone"} ` +
        `${viewport.width}x${viewport.height}`;

    let checks = 0;

    function pass(message) {
        checks++;
        console.log(`PASS ${label}: ${message}`);
    }

    try {
        await page.goto(base + (
            embedded
                ? "/#J11"
                : "/application-tracking/index.html"
        ));

        const scope = embedded
            ? page.frameLocator(
                'iframe[title="Applications interactive preview"]'
            )
            : page;

        const el = selector => scope.locator(selector);

        const rows = el(
            "#followup-rows tr[data-application-id]"
        );

        const ids = () => rows.evaluateAll(items =>
            items.map(row => row.dataset.applicationId)
        );

        const metric = async key => Number(
            await el(`#followup-${key}-total`).textContent()
        );

        const total = async () => {
            const text = await el(
                "#followup-list-result"
            ).textContent();

            const match = text.match(/^(\d+) matching follow-ups\.$/);

            assert.ok(match, `Unexpected result: ${text}`);

            return Number(match[1]);
        };

        const clear = async () => {
            await el("#clear-followup-filters").click();
            await el("#followup-page-size").selectOption("25");
        };

        await el("#show-followups").click();

        assert.ok(await el("#followup-index").isVisible());

        assert.equal(
            await el("#show-followups").getAttribute("aria-current"),
            "page"
        );

        pass("Independent Follow-ups navigation");

        const active = await metric("active");

        assert.equal(active, 472);
        assert.equal(await total(), active);

        let categoryTotal = 0;

        for (const category of categories) {
            categoryTotal += await metric(category);
        }

        assert.equal(categoryTotal, active);

        pass("Complete active inventory and priority metrics");

        await el("#followup-scope").selectOption("archived");

        const archived = await total();

        assert.ok(archived > 0);

        assert.ok(await rows.evaluateAll(items =>
            items.every(row =>
                row.dataset.category === "archived"
            )
        ));

        await el("#followup-scope").selectOption("all");

        assert.equal(await total(), active + archived);

        pass("Active and archived isolation");

        await clear();

        for (const category of categories) {
            await el("#followup-category").selectOption(category);

            assert.equal(await total(), await metric(category));
            assert.ok(await rows.count() > 0);

            assert.ok(await rows.evaluateAll((items, expected) =>
                items.every(row =>
                    row.dataset.category === expected &&
                    row.querySelector(".followup-priority")
                        ?.dataset.priority === expected
                ), category
            ));
        }

        pass("All five priority filters and rendered attributes");

        await clear();

        await el("#followup-search").fill(
            "FICTIONAL COMPANY"
        );

        assert.ok(await total() > 0);

        const uppercaseTotal = await total();

        await el("#followup-search").fill(
            "fictional company"
        );

        assert.equal(await total(), uppercaseTotal);

        pass("Case-insensitive employer search");

        await el("#followup-status").selectOption("Submitted");
        await el("#followup-zone").selectOption("Europe/Berlin");

        assert.ok(await total() > 0);

        assert.ok(await rows.evaluateAll(items =>
            items.every(row =>
                row.querySelector('[data-label="Status"]')
                    ?.textContent === "Submitted" &&
                row.querySelector('[data-label="Due date"] small')
                    ?.textContent === "Europe/Berlin"
            )
        ));

        pass("Combined search, status and time zone filters");

        await clear();

        await el("#followup-from").fill("2030-12-31");
        await el("#followup-to").fill("2030-01-01");

        assert.equal(
            await el("#followup-from").getAttribute("aria-invalid"),
            "true"
        );

        assert.equal(
            await el("#followup-to").getAttribute("aria-invalid"),
            "true"
        );

        assert.equal(await rows.count(), 0);

        assert.match(
            await el("#followup-list-result").textContent(),
            /Invalid due-date range/
        );

        pass("Invalid date-range validation");

        await clear();

        await el("#followup-search").fill(
            "nonexistent-followup-7e901"
        );

        assert.equal(await total(), 0);
        assert.equal(await rows.count(), 0);
        assert.ok(await el("#followup-prev").isDisabled());
        assert.ok(await el("#followup-next").isDisabled());

        pass("Empty results and pagination boundaries");

        await clear();

        assert.equal(await total(), active);

        assert.equal(
            await el("#followup-from").getAttribute("aria-invalid"),
            null
        );

        pass("Reset restores complete active inventory");

        for (const size of [25, 50, 100]) {
            await el("#followup-page-size").selectOption(
                String(size)
            );

            assert.equal(await rows.count(), size);
        }

        pass("All supported page sizes");

        const seen = new Set();

        while (true) {
            for (const id of await ids()) {
                assert.ok(!seen.has(id), `Duplicate ID: ${id}`);
                seen.add(id);
            }

            if (await el("#followup-next").isDisabled()) {
                break;
            }

            await el("#followup-next").click();
        }

        assert.equal(seen.size, active);

        pass("Complete pagination without duplicate identities");

        await clear();

        await el("#followup-sort").selectOption("employer");

        const employers = () => rows.evaluateAll(items =>
            items.map(row =>
                row.querySelector(
                    '[data-label="Application"] > div > div'
                ).textContent
            )
        );

        const ascending = await employers();

        const collator = new Intl.Collator("en", {
            numeric: true,
            sensitivity: "base"
        });

        assert.deepEqual(
            ascending,
            [...ascending].sort(collator.compare)
        );

        await el("#followup-direction").selectOption("desc");

        const descending = await employers();

        assert.deepEqual(
            descending,
            [...descending].sort((a, b) => collator.compare(b, a))
        );

        pass("Ascending and descending employer sorting");

        await clear();

        await el("#followup-search").fill("Fictional Company");
        await el("#followup-sort").selectOption("employer");
        await el("#followup-next").click();

        const originalIds = await ids();

        const originalPage = await el(
            "#followup-page-number"
        ).textContent();

        const button = el(".followup-open").nth(15);

        const applicationId = await button.getAttribute(
            "data-application-id"
        );

        await button.scrollIntoViewIfNeeded();
        await button.focus();

        const scrollBefore = await page.evaluate(() => window.scrollY);

        await button.press("Enter");

        assert.ok(
            await el('[data-detail-panel="follow-ups"]').isVisible()
        );

        assert.equal(
            await el("#back-to-applications").textContent(),
            "Back to follow-ups"
        );

        pass("Keyboard navigation to application follow-up details");

        await el("#back-to-applications").click();

        assert.ok(await el("#followup-index").isVisible());

        assert.equal(
            await el("#followup-search").inputValue(),
            "Fictional Company"
        );

        assert.equal(
            await el("#followup-sort").inputValue(),
            "employer"
        );

        assert.equal(
            await el("#followup-page-number").textContent(),
            originalPage
        );

        assert.deepEqual(await ids(), originalIds);

        pass("Filter, page and record restoration");

        const restored = el(
            `.followup-open[data-application-id="${applicationId}"]`
        );

        assert.ok(await restored.evaluate(
            node => node.ownerDocument.activeElement === node
        ));

        await page.waitForFunction(
            expected => Math.abs(window.scrollY - expected) <= 2,
            scrollBefore,
            { timeout: 5000 }
        );

        pass("Keyboard focus and scroll restoration");

        await clear();

        await el("#followup-scope").selectOption("archived");

        await el(".followup-open").first().click();

        assert.ok(await el("#action").isDisabled());
        assert.ok(await el("#date").isDisabled());
        assert.ok(await el("#zone").isDisabled());

        pass("Archived follow-ups remain read-only");

        await el("#back-to-applications").click();
        await clear();

        await el("#followup-search").fill("Studio North");

        assert.equal(await total(), 1);

        const target = el(".followup-open").first();

        const targetId = await target.getAttribute(
            "data-application-id"
        );

        assert.equal(targetId, "active");

        await target.click();

        const updatedAction = "QA follow-up synchronization";
        const updatedDate = "2000-01-02";

        await el("#action").fill(updatedAction);
        await el("#date").fill(updatedDate);
        await el("#zone").selectOption("Europe/London");

        await el('#follow-form button[type="submit"]').click();

        assert.match(
            await el("#follow-result").textContent(),
            /Follow-up saved/
        );

        await el("#back-to-applications").click();

        const updatedRow = el(
            '#followup-rows tr[data-application-id="active"]'
        );

        assert.equal(await updatedRow.count(), 1);

        assert.equal(
            await updatedRow.locator(
                '[data-label="Next action"]'
            ).textContent(),
            updatedAction
        );

        assert.equal(
            await updatedRow.locator(
                '[data-label="Due date"] > div > div'
            ).textContent(),
            updatedDate
        );

        assert.equal(
            await updatedRow.locator(
                '[data-label="Due date"] small'
            ).textContent(),
            "Europe/London"
        );

        pass("Saved follow-up synchronizes with central workspace");

        assert.equal(
            await updatedRow.getAttribute("data-category"),
            "overdue"
        );

        assert.equal(
            await updatedRow.locator(
                ".followup-priority"
            ).textContent(),
            "Overdue"
        );

        pass("Priority recalculated after saved update");

        await el("#followup-from").fill(updatedDate);
        await el("#followup-to").fill(updatedDate);

        assert.equal(await total(), 1);
        assert.equal(await updatedRow.count(), 1);

        await el("#followup-to").fill("2000-01-01");
        await el("#followup-from").fill("2000-01-01");

        assert.equal(await total(), 0);

        await el("#followup-to").fill("2000-01-03");
        await el("#followup-from").fill("2000-01-03");

        assert.equal(await total(), 0);

        pass("Inclusive date boundaries and exclusion outside range");

        await clear();

        await el("#followup-search").fill("Studio North");

        await el(".followup-open").first().click();

        assert.equal(
            await el("#action").inputValue(),
            updatedAction
        );

        assert.equal(
            await el("#date").inputValue(),
            updatedDate
        );

        assert.equal(
            await el("#zone").inputValue(),
            "Europe/London"
        );

        await el("#action").fill("");
        await el("#date").fill("");

        await el('#follow-form button[type="submit"]').click();

        assert.match(
            await el("#follow-result").textContent(),
            /Follow-up saved/
        );

        await el("#back-to-applications").click();

        assert.equal(await total(), 0);
        assert.equal(await metric("active"), active - 1);

        assert.ok(await el("#followup-heading").evaluate(
            node => node.ownerDocument.activeElement === node
        ));

        pass("Cleared follow-up removed and fallback focus restored");

        await clear();

        assert.ok(await el("#followup-index").evaluate(node => {
            const root = node.ownerDocument.documentElement;

            return root.scrollWidth <= root.clientWidth + 2;
        }));

        assert.ok(await page.evaluate(() =>
            document.documentElement.scrollWidth <=
            document.documentElement.clientWidth + 2
        ));

        pass("Responsive layout without horizontal overflow");

        if (embedded) {
            await page.waitForFunction(() => {
                const iframe = document.querySelector(
                    'iframe[title="Applications interactive preview"]'
                );

                const root = iframe?.contentDocument?.documentElement;

                return root &&
                    root.scrollHeight <= root.clientHeight + 2;
            }, null, { timeout: 5000 });

            pass("Embedded single-scroll layout");
        }

        assert.deepEqual(errors, []);

        pass("No uncaught JavaScript errors");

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
                totalChecks += await verifyFollowUps(
                    browser, viewport, embedded
                );
            }
        }

        console.log(
            `ALL FOLLOW-UP TESTS PASSED: ${totalChecks} checks`
        );

    } finally {
        await browser.close();
    }
})().catch(error => {
    console.error(error);
    process.exitCode = 1;
});
