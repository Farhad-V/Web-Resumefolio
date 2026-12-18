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
                fixture.locale,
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

            switchTo(locale) {
                if (!drafts.has(locale)) {
                    return false;
                }

                active = drafts.get(locale);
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
