/**
 * Web-Resumefolio
 * TECH-0156 / Issue #156
 *
 * Independent prototype domain logic.
 * No DOM, network or persistent storage dependencies.
 */

"use strict";

const ResumeDomain = (() => {

    function createDraftWorkspace(fixtures) {
        const drafts = new Map(
            fixtures.map(fixture => [
                fixture.resumeId + ":" + fixture.locale,
                {
                    draft: structuredClone(fixture),
                    savedDraft: structuredClone(fixture),
                    selectedId: fixture.entries[0]?.id ?? null
                }
            ])
        );

        let active = drafts.values().next().value;

        return {
            get current() {
                return active;
            },

            list() { return Array.from(drafts.values(), item => item.draft); },

            add(fixture) {
                const key = fixture.resumeId + ":" + fixture.locale;
                if (drafts.has(key)) return false;
                active = { draft: structuredClone(fixture), savedDraft: structuredClone(fixture), selectedId: fixture.entries[0]?.id ?? null };
                drafts.set(key, active);
                return true;
            },

            switchTo(locale, resumeId) {
                const key = resumeId ? resumeId + ":" + locale : Array.from(drafts.keys()).find(key => key.endsWith(":" + locale));
                if (!drafts.has(key)) {
                    return false;
                }

                active = drafts.get(key);
                return true;
            }
        };
    }

    function createPreviewReceipt(savedDraft) {
        return {
            id: `${savedDraft.resumeId}:${savedDraft.locale}:${savedDraft.version}`,
            resumeId: savedDraft.resumeId,
            locale: savedDraft.locale,
            version: savedDraft.version,
            snapshot: structuredClone(savedDraft)
        };
    }

    function reviewSourceUpdate(draft, update, currentRevision) {
        if (!update || update.locale !== draft.locale) {
            return { status: "unavailable", entry: null };
        }

        const entry = draft.entries.find(item => item.id === update.entryId);
        if (!entry) {
            return { status: "omitted", entry: null };
        }

        if (update.revision !== currentRevision) {
            return { status: "stale", entry };
        }

        if (entry.text === update.newText) {
            return { status: "applied", entry };
        }

        if (entry.text !== update.originalText && entry.text !== update.priorText) {
            return { status: "protected", entry };
        }

        return { status: "available", entry };
    }

    function applySourceUpdate(draft, update, currentRevision) {
        if (reviewSourceUpdate(draft, update, currentRevision).status !== "available") {
            return draft;
        }

        return {
            ...draft,
            entries: draft.entries.map(entry => entry.id === update.entryId
                ? { ...entry, text: update.newText }
                : entry
            )
        };
    }

    function associatePdf(saved, kind, language, status) {
        if (!['generated', 'uploaded'].includes(kind)
            || language !== saved.locale
            || !['ready', 'processing', 'invalid', 'unavailable'].includes(status)) {
            return null;
        }
        return {
            ...createPreviewReceipt(saved), kind, status,
            artifactId: saved.resumeId + ':' + saved.locale + ':' + saved.version + ':' + kind
        };
    }

    function selectPdf(items, id, saved) {
        const item = items.find(item => item.artifactId === id);
        const eligible = item?.status === 'ready'
            && item.resumeId === saved.resumeId
            && item.locale === saved.locale
            && item.version === saved.version;
        return eligible ? structuredClone(item) : null;
    }

const winAnsiExtras = new Map(Array.from("€‚ƒ„…†‡ˆ‰Š‹ŒŽ‘’“”•–—˜™š›œžŸ").map((ch, index) =>
    [ch, [128,130,131,132,133,134,135,136,137,138,139,140,142,145,146,147,148,149,150,151,152,153,154,155,156,158,159][index]]
));

function pdfText(text) {
    return Array.from(text, ch => {
        const code = ch.codePointAt(0);
        const byte = (code >= 32 && code <= 126) || (code >= 160 && code <= 255)
            ? code : winAnsiExtras.get(ch);
        if (byte === undefined) throw new RangeError("The sample PDF supports English and German Latin text only.");
        return byte >= 128 || "\\()".includes(ch) ? "\\" + byte.toString(8).padStart(3, '0') : ch;
    }).join('');
}

function samplePdf(view) {
    const paragraphs = ["Fictional " + view.language + " revision " + view.revision, "", ...view.content.split(/\r?\n/)];
    const lines = paragraphs.flatMap(line => line.match(/.{1,78}(?:\s|$)|.{1,78}/gu) ?? [""]);
    const objects = [
        "<< /Type /Catalog /Pages 2 0 R >>", "",
        "<< /Type /Font /Subtype /Type1 /BaseFont /Courier /Encoding /WinAnsiEncoding >>"
    ];
    const pages = [];
    for (let offset = 0; offset < lines.length; offset += 53) {
        const pageId = objects.length + 1;
        const stream = "BT /F1 10 Tf 14 TL 36 796 Td\n" +
            lines.slice(offset, offset + 53).map(line => "(" + pdfText(line) + ") Tj T*").join("\n") + "\nET\n";
        pages.push(pageId + " 0 R");
        objects.push(
            "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R >> >> /Contents " + (pageId + 1) + " 0 R >>",
            "<< /Length " + stream.length + " >>\nstream\n" + stream + "endstream"
        );
    }
    objects[1] = "<< /Type /Pages /Kids [" + pages.join(" ") + "] /Count " + pages.length + " >>";
    let result = "%PDF-1.4\n";
    const offsets = [];
    objects.forEach((value, i) => { offsets.push(result.length); result += (i + 1) + " 0 obj\n" + value + "\nendobj\n"; });
    const tail = result.length;
    return result + "xref\n0 " + (objects.length + 1) + "\n0000000000 65535 f \n" +
        offsets.map(offset => String(offset).padStart(10, "0") + " 00000 n \n").join("") +
        "trailer\n<< /Size " + (objects.length + 1) + " /Root 1 0 R >>\nstartxref\n" + tail + "\n%%EOF\n";
}


    function hasValidUniqueIds(ids) {
        return Array.from(ids).every(
            id => typeof id === "string" && id.trim().length > 0
        ) && new Set(ids).size === ids.length;
    }

    function hasConsistentSectionOrder(draft) {
        const entries = draft?.entries;
        const sections = draft?.presentation?.sections;

        if (
            !Array.isArray(entries) ||
            !Array.isArray(sections) ||
            entries.length !== sections.length
        ) {
            return false;
        }

        const entryIds = entries.map(
            entry => entry?.id
        );

        const presentationIds = sections.map(
            section => section?.entryId
        );

        return (
            hasValidUniqueIds(entryIds) &&
            hasValidUniqueIds(presentationIds) &&
            entryIds.every(
                (id, index) => id === presentationIds[index]
            )
        );
    }

    function reorderSections(draft, entryId, direction) {
        if (!hasConsistentSectionOrder(draft)) {
            return draft;
        }

        if (direction !== -1 && direction !== 1) {
            return draft;
        }

        const index = draft.entries.findIndex(
            entry => entry.id === entryId
        );

        const destination = index + direction;

        if (
            index < 0 ||
            destination < 0 ||
            destination >= draft.entries.length
        ) {
            return draft;
        }

        const entries = [...draft.entries];

        [
            entries[index],
            entries[destination]
        ] = [
            entries[destination],
            entries[index]
        ];

        const sectionsByEntryId = new Map(
            draft.presentation.sections.map(
                section => [section.entryId, section]
            )
        );

        return {
            ...draft,
            entries,
            presentation: {
                ...draft.presentation,
                sections: entries.map(
                    entry => sectionsByEntryId.get(entry.id)
                )
            }
        };
    }

    function addSection(draft, entryId, maxEntries) {
        if (!hasConsistentSectionOrder(draft)) {
            return draft;
        }

        if (
            !hasValidUniqueIds([entryId]) ||
            !Number.isSafeInteger(maxEntries) ||
            maxEntries <= 0 ||
            draft.entries.length >= maxEntries ||
            draft.entries.some(entry => entry.id === entryId)
        ) {
            return draft;
        }

        return {
            ...draft,
            entries: [
                ...draft.entries,
                {
                    id: entryId,
                    text: ""
                }
            ],
            presentation: {
                ...draft.presentation,
                sections: [
                    ...draft.presentation.sections,
                    {
                        entryId,
                        heading: "",
                        kind: "custom",
                        artifactIds: [],
                        youtubeIds: []
                    }
                ]
            }
        };
    }

    function removeSection(draft, entryId) {
        if (!hasConsistentSectionOrder(draft)) {
            return draft;
        }

        if (!draft.entries.some(
            entry => entry.id === entryId
        )) {
            return draft;
        }

        return {
            ...draft,
            entries: draft.entries.filter(
                entry => entry.id !== entryId
            ),
            presentation: {
                ...draft.presentation,
                sections: draft.presentation.sections.filter(
                    section => section.entryId !== entryId
                )
            }
        };
    }

    function validateDraft(draft, limits) {
        if (!hasConsistentSectionOrder(draft)) {
            return { valid: false, code: "inconsistent-draft" };
        }

        const limitNames = [
            "maxEntries",
            "maxContentLength",
            "maxHeadingLength"
        ];

        if (!limitNames.every(name =>
            Number.isSafeInteger(limits?.[name]) &&
            limits[name] > 0
        )) {
            return { valid: false, code: "invalid-limits" };
        }

        if (draft.entries.length > limits.maxEntries) {
            return { valid: false, code: "too-many-sections" };
        }

        if (
            !Number.isSafeInteger(draft.version) ||
            draft.version < 1 ||
            draft.version >= Number.MAX_SAFE_INTEGER
        ) {
            return { valid: false, code: "invalid-version" };
        }

        for (const entry of draft.entries) {
            if (
                typeof entry.text !== "string" ||
                !entry.text.trim()
            ) {
                return {
                    valid: false,
                    code: "invalid-content",
                    entryId: entry.id
                };
            }

            if (entry.text.length > limits.maxContentLength) {
                return {
                    valid: false,
                    code: "content-too-long",
                    entryId: entry.id
                };
            }
        }

        for (const section of draft.presentation.sections) {
            if (typeof section.heading !== "string") {
                return {
                    valid: false,
                    code: "invalid-heading",
                    entryId: section.entryId
                };
            }

            if (section.heading.length > limits.maxHeadingLength) {
                return {
                    valid: false,
                    code: "heading-too-long",
                    entryId: section.entryId
                };
            }
        }

        return { valid: true };
    }

    function hasUnsavedChanges(draft, savedDraft) {
        return JSON.stringify(draft)
            !== JSON.stringify(savedDraft);
    }

    function saveDraft(draft, savedDraft, limits) {
        const validation = validateDraft(draft, limits);

        if (!validation.valid) {
            return {
                status: "invalid",
                draft,
                savedDraft,
                validation
            };
        }

        if (!hasUnsavedChanges(draft, savedDraft)) {
            return {
                status: "unchanged",
                draft,
                savedDraft
            };
        }

        const nextDraft = {
            ...draft,
            version: draft.version + 1
        };

        return {
            status: "saved",
            draft: nextDraft,
            savedDraft: JSON.parse(
                JSON.stringify(nextDraft)
            )
        };
    }

    return Object.freeze({
        associatePdf, selectPdf, samplePdf,
        createDraftWorkspace,
        createPreviewReceipt,
        reviewSourceUpdate,
        applySourceUpdate,
        hasConsistentSectionOrder,
        reorderSections,
        addSection,
        removeSection,
        validateDraft,
        hasUnsavedChanges,
        saveDraft
    });

})();

// Support the Node.js test runner without requiring a browser.
if (
    typeof module !== "undefined" &&
    module.exports
) {
    module.exports = ResumeDomain;
}
