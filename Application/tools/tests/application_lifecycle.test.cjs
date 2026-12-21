const assert = require("node:assert/strict");
const { chromium } = require("playwright");

(async () => {
    const browser = await chromium.launch({
        executablePath: process.env.RF_CHROMIUM,
        headless: true
    });

    const scenarios = [
        { width: 1280, height: 800, theme: "light" },
        { width: 390, height: 844, theme: "dark" },
        { width: 320, height: 568, theme: "light" }
    ];

    try {
        for (const scenario of scenarios) {
            const context = await browser.newContext({
                viewport: {
                    width: scenario.width,
                    height: scenario.height
                },
                colorScheme: scenario.theme
            });

            const page = await context.newPage();
            const errors = [];

            page.on("pageerror", error => {
                errors.push(error.message);
            });

            console.log(
                `\n=== ${scenario.width}x${scenario.height} ` +
                `(${scenario.theme} preference) ===`
            );

            const nav = async view => {
                await page.locator(
                    `[data-detail-view="${view}"]`
                ).click();
            };

            const stage = name => page.locator(
                `.lifecycle-stage[data-stage="${name}"]`
            );

            const checkStage = async (name, state) => {
                assert.equal(
                    await stage(name).getAttribute("data-state"),
                    state,
                    `Unexpected lifecycle state for ${name}`
                );
            };

            const checkCurrent = async status => {
                assert.equal(
                    await page.locator(
                        "#lifecycle-current-status"
                    ).textContent(),
                    status
                );

                assert.equal(
                    await page.locator(
                        '.lifecycle-stage[aria-current="step"]'
                    ).count(),
                    1
                );

                await checkStage(status, "current");
            };

            const recordProgress = async (status, reason) => {
                await page.locator("#status").selectOption(status);
                await page.locator("#reason").fill(reason);

                await page.locator(
                    '#progress-form button[type="submit"]'
                ).click();

                await checkCurrent(status);
            };

            await page.goto(
                process.env.RF_PREVIEW_URL +
                "/application-tracking/index.html"
            );

            await page.locator("#application-search")
                .fill("Fictional Company 0003");

            await page.locator(
                '[data-application-id="fictional-0003"].application-open'
            ).click();

            await nav("lifecycle");

            assert.equal(
                await page.locator(".lifecycle-stage").count(),
                7
            );

            assert.equal(
                await page.locator(
                    "#lifecycle-main-stages > li"
                ).count(),
                5
            );

            assert.equal(
                await page.locator(
                    "#lifecycle-alternative-stages > li"
                ).count(),
                2
            );

            await checkCurrent("Submitted");

            console.log("PASS: seven lifecycle stages");

            await checkStage("Preparing", "recorded");
            await checkStage("Ready", "unrecorded");
            await checkStage("Interview", "possible");
            await checkStage("Offer", "possible");

            console.log("PASS: skipped milestones are not invented");

            const originalHistory = await page.locator(
                "#history > li"
            ).count();

            await recordProgress(
                "Interview",
                "Fictional interview invitation"
            );

            await checkStage("Submitted", "recorded");
            await checkStage("Ready", "unrecorded");
            await checkStage("Offer", "possible");

            assert.equal(
                await page.locator("#history > li").count(),
                originalHistory + 1
            );

            console.log("PASS: forward transition updates roadmap");

            await recordProgress(
                "Interview",
                "Fictional second interview"
            );

            assert.match(
                await stage("Interview").textContent(),
                /2 recorded entries/
            );

            const timestamp = await stage("Interview")
                .locator("time")
                .getAttribute("datetime");

            assert.ok(
                Number.isFinite(Date.parse(timestamp)),
                "Invalid lifecycle timestamp"
            );

            console.log("PASS: repeated events and timestamp metadata");

            await recordProgress(
                "Ready",
                "Fictional status correction"
            );

            await checkStage("Interview", "recorded");
            await checkStage("Submitted", "recorded");

            console.log("PASS: backward transition preserves history");

            await recordProgress(
                "Rejected",
                "Fictional rejection"
            );

            assert.ok(
                await page.locator(
                    "#lifecycle-closed-note"
                ).isVisible()
            );

            assert.equal(
                await page.locator(
                    '.lifecycle-stage[data-state="possible"]'
                ).count(),
                0
            );

            console.log("PASS: rejection represented as closed outcome");

            await recordProgress(
                "Withdrawn",
                "Fictional withdrawal correction"
            );

            await checkStage("Rejected", "recorded");

            assert.ok(
                await page.locator(
                    "#lifecycle-closed-note"
                ).isVisible()
            );

            console.log("PASS: withdrawal preserves previous outcomes");

            await recordProgress(
                "Interview",
                "Fictional reopened application"
            );

            assert.ok(
                await page.locator(
                    "#lifecycle-closed-note"
                ).isHidden()
            );

            await checkStage("Offer", "possible");

            console.log("PASS: reopened application");

            const savedHistory = await page.locator(
                "#history"
            ).textContent();

            assert.equal(
                await page.locator("#history > li").count(),
                originalHistory + 6
            );

            await nav("settings");

            await page.locator("#archive-application").click();
            await page.locator("#confirm-archive").click();

            await nav("lifecycle");

            assert.ok(
                await page.locator(
                    "#lifecycle-archive-note"
                ).isVisible()
            );

            assert.ok(
                await page.locator("#status").isDisabled()
            );

            assert.ok(
                await page.locator(
                    '#progress-form button[type="submit"]'
                ).isDisabled()
            );

            await checkCurrent("Interview");

            assert.equal(
                await page.locator("#history").textContent(),
                savedHistory
            );

            console.log("PASS: archived lifecycle remains read-only");

            await nav("settings");

            await page.locator("#archive-application").click();
            await page.locator("#confirm-archive").click();

            await nav("lifecycle");

            assert.ok(
                await page.locator(
                    "#lifecycle-archive-note"
                ).isHidden()
            );

            assert.ok(
                await page.locator("#status").isEnabled()
            );

            assert.equal(
                await page.locator("#history").textContent(),
                savedHistory
            );

            console.log("PASS: restoration preserves lifecycle history");

            const overflow = await page.evaluate(() =>
                document.documentElement.scrollWidth -
                document.documentElement.clientWidth
            );

            assert.ok(
                overflow <= 1,
                `Horizontal overflow: ${overflow}px`
            );

            console.log("PASS: no horizontal overflow");

            const themeTokens = await page.evaluate(() => {
                const root = getComputedStyle(
                    document.documentElement
                );

                return {
                    action: root.getPropertyValue("--action").trim(),
                    onAction: root.getPropertyValue("--on-action").trim()
                };
            });

            assert.ok(
                themeTokens.action,
                "Missing --action theme token"
            );

            assert.ok(
                themeTokens.onAction,
                "Missing --on-action theme token"
            );

            console.log("PASS: required theme tokens exist");

            assert.deepEqual(errors, []);

            console.log("PASS: no JavaScript runtime errors");

            await context.close();
        }

        console.log(
            "\nALL LIFECYCLE BROWSER SCENARIOS PASSED"
        );
    } finally {
        await browser.close();
    }
})().catch(error => {
    console.error(error);
    process.exitCode = 1;
});
