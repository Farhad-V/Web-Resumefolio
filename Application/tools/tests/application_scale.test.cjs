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

async function verifyScale(browser, viewport) {
    const context = await browser.newContext({ viewport });

    try {
        const page = await context.newPage();
        const errors = [];

        page.on("pageerror", error => {
            errors.push(error.message);
        });

        await page.goto(
            new URL("/application-tracking/index.html", baseURL).href
        );

        await page.locator("#application-index").waitFor({
            state: "visible"
        });

        const rows = page.locator("#application-rows tr");
        const buttons = page.locator(
            "#application-rows .application-open"
        );

        const scope = page.locator("#application-scope");
        const search = page.locator("#application-search");
        const size = page.locator("#application-page-size");
        const previous = page.locator("#application-prev");
        const next = page.locator("#application-next");
        const number = page.locator("#application-page-number");

        const clear = async () => {
            await page.locator(
                "#clear-application-filters"
            ).click();

            await scope.selectOption("all");
        };

        await clear();

        assert.match(
            await page.locator(
                "#application-list-result"
            ).innerText(),
            /1000 matching applications/
        );

        console.log("Dataset size PASS: 1000");

        for (const pageSize of [25, 50, 100]) {
            await size.selectOption(String(pageSize));

            assert.equal(await rows.count(), pageSize);

            assert.equal(
                await number.innerText(),
                `Page 1 of ${1000 / pageSize}`
            );

            assert.ok(await previous.isDisabled());

            console.log(`Page size ${pageSize} PASS`);
        }

        const visited = new Set();

        for (let currentPage = 1; currentPage <= 10; currentPage++) {
            assert.equal(
                await number.innerText(),
                `Page ${currentPage} of 10`
            );

            const ids = await buttons.evaluateAll(elements =>
                elements.map(element =>
                    element.dataset.applicationId
                )
            );

            assert.equal(ids.length, 100);

            for (const id of ids) {
                assert.ok(id);
                assert.ok(
                    !visited.has(id),
                    `Duplicate application: ${id}`
                );

                visited.add(id);
            }

            if (currentPage < 10) {
                await next.click();
            }
        }

        assert.equal(visited.size, 1000);
        assert.ok(await next.isDisabled());

        assert.ok(visited.has("active"));
        assert.ok(visited.has("archived"));

        for (let n = 1; n <= 998; n++) {
            const id = `fictional-${String(n).padStart(4, "0")}`;

            assert.ok(
                visited.has(id),
                `Missing application: ${id}`
            );
        }

        console.log("Complete pagination PASS: 1000 unique IDs");

        await clear();

        await search.fill("Fictional Company 0003");

        assert.equal(await buttons.count(), 1);

        assert.equal(
            await buttons.first().getAttribute(
                "data-application-id"
            ),
            "fictional-0003"
        );

        await page.locator("#filter-status")
            .selectOption("Submitted");

        assert.equal(await buttons.count(), 1);

        await page.locator("#filter-status")
            .selectOption("Rejected");

        assert.equal(await buttons.count(), 0);

        console.log("Combined search and status filter PASS");

        await clear();

        await search.fill(
            "Fictional_Resume_DE_v1.pdf"
        );

        const germanResult = await page.locator(
            "#application-list-result"
        ).innerText();

        assert.ok(await buttons.count() > 0);

        await search.fill(
            "fictional_resume_de_v1.PDF"
        );

        assert.equal(
            await page.locator(
                "#application-list-result"
            ).innerText(),
            germanResult
        );

        console.log("Case-insensitive filename search PASS");

        for (const filename of [
            "Fictional_Resume_EN_v1.pdf",
            "Fictional_Cover_DE_v1.pdf",
            "Fictional_Cover_EN_v1.pdf",
            "Training record.pdf",
            "resume-de-v1"
        ]) {
            await search.fill(filename);

            assert.ok(
                await buttons.count() > 0,
                `No matching records for ${filename}`
            );
        }

        console.log("Document and material identifier search PASS");

        await search.fill(
            "nonexistent_document_987654321.pdf"
        );

        assert.equal(await buttons.count(), 0);

        console.log("Empty filename search result PASS");

        await clear();

        await page.locator("#application-sort")
            .selectOption("employer");

        await page.locator("#application-direction")
            .selectOption("asc");

        const firstAscending = await buttons.first()
            .getAttribute("data-application-id");

        await page.locator("#application-direction")
            .selectOption("desc");

        const firstDescending = await buttons.first()
            .getAttribute("data-application-id");

        assert.notEqual(firstAscending, firstDescending);

        console.log("Ascending and descending sorting PASS");

        await clear();

        await scope.selectOption("archive");

        assert.match(
            await page.locator(
                "#application-list-result"
            ).innerText(),
            /29 matching applications/
        );

        await scope.selectOption("active");

        assert.match(
            await page.locator(
                "#application-list-result"
            ).innerText(),
            /971 matching applications/
        );

        console.log("Archive isolation PASS");

        assert.deepEqual(errors, []);

        console.log(
            `SCALE SCENARIO PASSED: ${viewport.width}x${viewport.height}`
        );
    } finally {
        await context.close();
    }
}

(async () => {
    const browser = await chromium.launch({
        headless: true,
        ...(executablePath ? { executablePath } : {})
    });

    try {
        for (const viewport of viewports) {
            console.log(
                `\n=== ${viewport.width}x${viewport.height} ===`
            );

            await verifyScale(browser, viewport);
        }

        console.log("\nALL SCALABILITY TESTS PASSED");
    } finally {
        await browser.close();
    }
})().catch(error => {
    console.error(error);
    process.exitCode = 1;
});
