const assert = require("node:assert/strict");
const { chromium } = require("playwright");

(async () => {
    const browser = await chromium.launch({
        executablePath: process.env.RF_CHROMIUM,
        headless: true
    });

    const sizes = [
        { width: 1280, height: 800 },
        { width: 390, height: 844 },
        { width: 320, height: 568 }
    ];

    try {
        for (const viewport of sizes) {
            const context = await browser.newContext({
                viewport
            });

            const page = await context.newPage();
            const errors = [];

            page.on("pageerror", error => {
                errors.push(error.message);
            });

            const nav = async view => {
                await page.locator(
                    `[data-detail-view="${view}"]`
                ).click();
            };

            const openDetails = async () => {
                await nav("job-details");

                const details = page.locator(
                    '[data-detail-panel="job-details"] details'
                );

                if (!(await details.getAttribute("open") !== null)) {
                    await details.locator("summary").click();
                }
            };

            const role = page.locator("#application-role");
            const employer = page.locator("#application-employer");
            const location = page.locator("#application-location");
            const notes = page.locator("#application-notes");

            const saveDetails = page.locator(
                '#application-details button[type="submit"]'
            );

            const saveNotes = page.locator(
                '#application-notes-form button[type="submit"]'
            );

            console.log(
                `\n=== ${viewport.width}x${viewport.height} ===`
            );

            await page.goto(
                process.env.RF_PREVIEW_URL +
                "/application-tracking/index.html"
            );

            await page.locator("#application-search")
                .fill("Fictional Company 0003");

            await page.locator(
                '[data-application-id="fictional-0003"].application-open'
            ).click();

            await nav("submission-history");

            const originalHistory = await page.locator(
                "#capture-history"
            ).textContent();

            assert.ok(originalHistory.trim().length > 0);

            await openDetails();

            assert.equal(
                await employer.inputValue(),
                "Fictional Company 0003"
            );

            assert.ok((await role.inputValue()).length > 0);
            assert.ok((await location.inputValue()).length > 0);

            console.log("PASS: structured fields loaded");

            await role.fill("Senior Backend Developer");
            await employer.fill("Fictional QA Technologies");
            await location.fill("Nuremberg, Germany");

            assert.match(
                await page.locator(
                    "#application-save-state"
                ).textContent(),
                /Unsaved application edits/
            );

            await saveDetails.click();

            assert.match(
                await page.locator("#details-result").textContent(),
                /Sample details saved/
            );

            assert.equal(
                await page.locator("#job").textContent(),
                "Senior Backend Developer · Fictional QA Technologies"
            );

            console.log("PASS: structured details saved");

            await role.fill("   ");
            await saveDetails.click();

            assert.equal(
                await role.getAttribute("aria-invalid"),
                "true"
            );

            assert.match(
                await page.locator("#details-result").textContent(),
                /Enter a valid/
            );

            await page.locator("#cancel-details").click();

            assert.equal(
                await role.inputValue(),
                "Senior Backend Developer"
            );

            assert.equal(
                await role.getAttribute("aria-invalid"),
                null
            );

            console.log("PASS: validation and discard");

            await location.fill("Unsaved location");

            await nav("overview");

            assert.ok(
                await page.locator(
                    "#application-leave-review"
                ).isVisible()
            );

            await page.locator("#application-stay").click();

            assert.equal(
                await location.inputValue(),
                "Unsaved location"
            );

            await nav("overview");
            await page.locator("#application-discard").click();

            await openDetails();

            assert.equal(
                await location.inputValue(),
                "Nuremberg, Germany"
            );

            console.log("PASS: job details navigation guard");

            await nav("notes");

            assert.ok(await notes.isVisible());

            const savedNote =
                "Prepare for the technical interview.\nReview REST API design.";

            await notes.fill(savedNote);
            await saveNotes.click();

            assert.match(
                await page.locator("#notes-result").textContent(),
                /Sample notes saved/
            );

            await notes.fill("Unsaved replacement note");

            await nav("overview");

            assert.ok(
                await page.locator(
                    "#application-leave-review"
                ).isVisible()
            );

            await page.locator("#application-stay").click();

            assert.equal(
                await notes.inputValue(),
                "Unsaved replacement note"
            );

            await page.locator("#cancel-notes").click();

            assert.equal(
                await notes.inputValue(),
                savedNote
            );

            await notes.fill("Another unsaved note");

            await nav("overview");
            await page.locator("#application-discard").click();

            await nav("notes");

            assert.equal(
                await notes.inputValue(),
                savedNote
            );

            console.log("PASS: notes save, discard and navigation guard");

            await nav("submission-history");

            assert.equal(
                await page.locator(
                    "#capture-history"
                ).textContent(),
                originalHistory
            );

            console.log("PASS: exact submission history preserved");

            await page.locator("#back-to-applications").click();

            await page.locator("#application-search")
                .fill("Fictional QA Technologies");

            const record = page.locator(
                '[data-application-id="fictional-0003"].application-open'
            );

            assert.equal(await record.count(), 1);

            await record.click();

            await openDetails();

            assert.equal(
                await role.inputValue(),
                "Senior Backend Developer"
            );

            assert.equal(
                await employer.inputValue(),
                "Fictional QA Technologies"
            );

            assert.equal(
                await location.inputValue(),
                "Nuremberg, Germany"
            );

            await nav("notes");

            assert.equal(
                await notes.inputValue(),
                savedNote
            );

            console.log("PASS: record isolation and searchable updates");

            await nav("settings");

            await page.locator("#archive-application").click();
            await page.locator("#confirm-archive").click();

            await openDetails();

            assert.ok(await role.isDisabled());
            assert.ok(await employer.isDisabled());
            assert.ok(await location.isDisabled());
            assert.ok(await saveDetails.isDisabled());

            await nav("notes");

            assert.ok(await notes.isDisabled());
            assert.ok(await saveNotes.isDisabled());

            assert.equal(
                await notes.inputValue(),
                savedNote
            );

            await nav("submission-history");

            assert.equal(
                await page.locator(
                    "#capture-history"
                ).textContent(),
                originalHistory
            );

            console.log("PASS: archived records remain read-only");

            await nav("settings");

            await page.locator("#archive-application").click();
            await page.locator("#confirm-archive").click();

            await openDetails();

            assert.ok(await role.isEnabled());
            assert.ok(await employer.isEnabled());
            assert.ok(await location.isEnabled());

            await nav("notes");

            assert.ok(await notes.isEnabled());

            assert.equal(
                await notes.inputValue(),
                savedNote
            );

            console.log("PASS: restoration preserves saved data");

            for (const view of ["job-details", "notes"]) {
                await nav(view);

                const overflow = await page.evaluate(() =>
                    document.documentElement.scrollWidth -
                    document.documentElement.clientWidth
                );

                assert.ok(
                    overflow <= 1,
                    `Horizontal overflow in ${view}: ${overflow}px`
                );
            }

            assert.deepEqual(errors, []);

            console.log("PASS: responsive layout");
            console.log("PASS: no JavaScript runtime errors");

            await context.close();
        }

        console.log(
            "\nALL STRUCTURED APPLICATION DETAILS SCENARIOS PASSED"
        );
    } finally {
        await browser.close();
    }
})().catch(error => {
    console.error(error);
    process.exitCode = 1;
});
