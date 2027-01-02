"use strict";

const statuses = ["Preparing", "Ready", "Submitted", "Interview", "Offer", "Rejected", "Withdrawn"];
const zones = ["Europe/Berlin", "Europe/London", "UTC"];

const materialSamples = [
    { id: "resume-en-v1", filename: "Fictional_Resume_EN_v1.pdf", label: "English résumé · revision 1", content: "Built reporting tools for operational teams." },
    { id: "resume-en-v2", filename: "Fictional_Resume_EN_v2.pdf", label: "English résumé · revision 2", content: "Built reporting tools and documented the data flow." },
    { id: "resume-de-v1", filename: "Fictional_Resume_DE_v1.pdf", label: "German résumé · revision 1", content: "Berichtswerkzeuge für Fachabteilungen entwickelt." }
];

const coverLetters = [
    { id: "cover-en-v1", filename: "Fictional_Cover_EN_v1.pdf", label: "English cover letter · revision 1", content: "I would like to help the Studio North team design clearer public services." },
    { id: "cover-de-v1", filename: "Fictional_Cover_DE_v1.pdf", label: "German cover letter · revision 1", content: "Ich möchte Studio North dabei unterstützen, öffentliche Dienstleistungen verständlicher zu gestalten." }
];
const attachmentSamples = [
    { id: "work-v1", filename: "Work sample.pdf", label: "Work sample.pdf · revision 1", content: "A sample two-step appointment workflow and its usability findings." },
    { id: "certificate-v1", filename: "Training record.pdf", label: "Training record.pdf · revision 1", content: "Sample training record: accessible service design, 12 hours." }
];
const channels = { portal: "Employer portal", email: "Email", other: "Other recorded channel" };

function submissionSnapshot(application, action) {
    const availableResumes = action.availableResumes ?? materialSamples;
    const availableAttachments = action.availableAttachments ?? attachmentSamples;
    const resume = availableResumes.find(sample => sample.id === action.materialId);
    const coverLetter = coverLetters.find(sample => sample.id === action.coverId);
    const selected = action.attachmentIds ?? [];
    const submittedOn = action.submittedOn;
    const validDate = typeof submittedOn === "string" && /^\d{4}-\d{2}-\d{2}$/.test(submittedOn)
        && !Number.isNaN(Date.parse(submittedOn))
        && new Date(submittedOn).toISOString().slice(0, 10) === submittedOn;
    if (!resume || (action.coverId && !coverLetter) || !Array.isArray(selected)
        || new Set(selected).size !== selected.length
        || !selected.every(id => availableAttachments.some(sample => sample.id === id))
        || !Object.hasOwn(channels, action.channel) || !validDate) return null;
    return {
        materialId: resume.id, label: resume.label, content: resume.content,
        ...(typeof resume.filename === "string" && resume.filename.trim()
            ? { filename: resume.filename }
            : {}),
        coverLetter: coverLetter ? { ...coverLetter } : null,
        attachments: availableAttachments.filter(sample => selected.includes(sample.id)).map(sample => ({ ...sample })),
        context: { application: application.title, channel: channels[action.channel], submittedOn },
        historicalIdentity: {
            role: readApplicationDetails(application).role,
            employer: readApplicationDetails(application).employer
        }
    };
}

function sameSubmission(latest, snapshot) {
    return latest?.materialId === snapshot.materialId
        && latest.coverLetter?.id === snapshot.coverLetter?.id
        && latest.context?.submittedOn === snapshot.context.submittedOn
        && latest.context?.channel === snapshot.context.channel
        && latest.attachments.length === snapshot.attachments.length
        && latest.attachments.every((file, i) => file.id === snapshot.attachments[i].id);
}

/* Structured application details */

function readApplicationDetails(application) {
    const parts = application.title.split(" · ");
    const legacyRole = parts.shift() ?? "";
    const legacyEmployer = parts.join(" · ");

    return {
        role: application.role ?? legacyRole,
        employer: application.employer ?? legacyEmployer,
        location: application.location ?? "",
        notes: application.notes ?? ""
    };
}

function updateApplicationDetails(application, details) {
    if (
        application.archived ||
        !details ||
        typeof details !== "object"
    ) {
        return application;
    }

    const previous = readApplicationDetails(application);
    const next = { ...previous };

    const limits = {
        role: 100,
        employer: 100,
        location: 160,
        notes: 10000
    };

    for (const [key, limit] of Object.entries(limits)) {
        if (!Object.hasOwn(details, key)) continue;

        if (typeof details[key] !== "string") {
            return application;
        }

        const value = details[key].trim();

        if (value.length > limit) {
            return application;
        }

        next[key] = value;
    }

    if (!next.role || !next.employer) {
        return application;
    }

    return {
        ...application,
        ...next,
        title: next.role + " · " + next.employer
    };
}

function createApplication(role, employer) {
    role = role.trim();
    employer = employer.trim();
    if (!role || !employer || role.length > 100 || employer.length > 100) return null;
    return {
        title: role + " · " + employer,
        role,
        employer,
        location: "",
        notes: "",
        status: "Preparing", archived: false,
        followUp: { action: "", date: "", zone: "Europe/Berlin" },
        history: [], captures: []
    };
}

function captureMaterial(application, action) {
    if (application.archived) return application;
    const history = application.captures ?? [];
    const pending = application.pendingCapture;
    if (action.type === "check" && pending) {
        return { ...application, pendingCapture: null, captures: [...history, pending] };
    }
    if (action.type !== "confirm" || pending) return application;
    if (!["confirmed", "unknown"].includes(action.outcome)) return application;
    const bundle = submissionSnapshot(application, action);
    const latest = history.at(-1);
    if (!bundle || sameSubmission(latest, bundle)) return application;
    const snapshot = {
        ...bundle,
        id: history.length + 1,
        recordedAt: action.recordedAt,
        corrects: latest?.id ?? null
    };
    return action.outcome === "unknown"
        ? { ...application, pendingCapture: snapshot }
        : { ...application, captures: [...history, snapshot] };
}

function followUpFieldErrors(followUp) {
    const errors = {};

    const date = followUp?.date;
    const zone = followUp?.zone;
    const action = followUp?.action;

    if (typeof date !== "string" ||
        (date !== "" && (
            !/^\d{4}-\d{2}-\d{2}$/.test(date) ||
            Number.isNaN(Date.parse(date)) ||
            new Date(date).toISOString().slice(0, 10) !== date
        ))) {
        errors.date = "Enter a valid follow-up date.";
    }

    if (!zones.includes(zone)) {
        errors.zone = "Choose an available time zone.";
    }

    if (typeof action !== "string" || action.length > 160) {
        errors.action = "Enter a next action of up to 160 characters.";
    }

    return errors;
}

function saveFollowUp(application, followUp) {
    if (application.archived ||
        Object.keys(followUpFieldErrors(followUp)).length) {
        return application;
    }

    return {
        ...application,
        followUp: {
            ...followUp,
            action: followUp.action.trim()
        }
    };
}

function setArchived(application, archived) {
    // Unknown material outcomes must be reconciled before hiding an active record.
    if (typeof archived !== 'boolean' || application.pendingCapture) return application;
    return { ...application, archived };
}

function editApplication(application, title) {
    if (application.archived || typeof title !== 'string' || !title.trim() || title.trim().length > 203) return application;
    const updatedTitle = title.trim();
    const parts = updatedTitle.split(" · ");
    const role = parts.shift() ?? "";
    const employer = parts.join(" · ");

    return {
        ...application,
        title: updatedTitle,
        role,
        employer
    };
}

function recordProgress(application, nextStatus, reason, recordedAt) {
    if (application.archived || !statuses.includes(nextStatus)) return application;
    return {
        ...application,
        status: nextStatus,
        history: [...application.history, {
            from: application.status,
            to: nextStatus,
            reason: reason.trim(),
            actor: "Demo owner",
            effectiveAt: recordedAt,
            recordedAt
        }]
    };
}


/* Application lifecycle projection */

function projectLifecycle(application) {
    const mainStages = [
        "Preparing",
        "Ready",
        "Submitted",
        "Interview",
        "Offer"
    ];

    const alternativeStages = [
        "Rejected",
        "Withdrawn"
    ];

    const history = application.history ?? [];
    const currentStatus = application.status;
    const currentIndex = mainStages.indexOf(currentStatus);

    const closed = alternativeStages.includes(currentStatus);

    const stages = [...mainStages, ...alternativeStages].map(name => {
        const events = history.filter(event => event.to === name);

        const recorded = history.some(event =>
            event.from === name || event.to === name
        );

        const latestEvent = events.at(-1);
        const alternative = alternativeStages.includes(name);

        let state = "unrecorded";

        if (name === currentStatus) {
            state = "current";
        } else if (recorded) {
            state = "recorded";
        } else if (alternative) {
            state = "alternative";
        } else if (
            !closed &&
            currentIndex >= 0 &&
            mainStages.indexOf(name) > currentIndex
        ) {
            state = "possible";
        }

        return {
            name,
            state,
            alternative,
            recorded,
            eventCount: events.length,
            lastRecordedAt: latestEvent?.recordedAt ?? null
        };
    });

    return {
        currentStatus,
        archived: Boolean(application.archived),
        closed,
        eventCount: history.length,
        stages
    };
}

/* Historical document management */

function projectApplicationDocuments(applicationId, application) {
    const captures = application.captures ?? [];

    return captures.flatMap(capture => {
        const context = capture.context ?? {};

        const common = {
            applicationId,
            submissionId: capture.id,
            applicationTitle: context.application ?? "",
            submittedOn: context.submittedOn ?? "",
            channel: context.channel ?? "",
            recordedAt: capture.recordedAt ?? null,
            corrects: capture.corrects ?? null,
            archived: Boolean(application.archived)
        };

        function documentRecord(type, material, position) {
            return {
                ...common,
                id: JSON.stringify([
                    applicationId,
                    capture.id,
                    type,
                    position
                ]),
                type,
                materialId: material.id ?? null,
                label: material.label ?? "",
                filename:
                    typeof material.filename === "string" &&
                    material.filename.trim()
                        ? material.filename
                        : null,
                content:
                    typeof material.content === "string"
                        ? material.content
                        : null,
                binaryAvailable: false
            };
        }

        const documents = [
            documentRecord("resume", {
                id: capture.materialId,
                label: capture.label,
                filename: capture.filename,
                content: capture.content
            }, 0)
        ];

        if (capture.coverLetter) {
            documents.push(
                documentRecord(
                    "cover-letter",
                    capture.coverLetter,
                    0
                )
            );
        }

        for (const [index, attachment] of
            (capture.attachments ?? []).entries()) {
            documents.push(
                documentRecord(
                    "attachment",
                    attachment,
                    index
                )
            );
        }

        return documents;
    });
}

function projectDocumentInventory(applications) {
    return Object.entries(applications).flatMap(
        ([id, application]) =>
            projectApplicationDocuments(id, application)
    );
}

/* Historical submission folder management */

function readHistoricalSubmissionIdentity(capture) {
    const identity = capture.historicalIdentity;

    if (
        identity &&
        typeof identity.role === "string" &&
        typeof identity.employer === "string"
    ) {
        return {
            role: identity.role || null,
            employer: identity.employer || null,
            source: "structured"
        };
    }

    const title = capture.context?.application;

    if (typeof title !== "string" || !title.trim()) {
        return {
            role: null,
            employer: null,
            source: "unavailable"
        };
    }

    const parts = title.split(" · ");

    if (parts.length !== 2) {
        return {
            role: null,
            employer: null,
            source: "unresolved-legacy"
        };
    }

    return {
        role: parts[0].trim() || null,
        employer: parts[1].trim() || null,
        source: "legacy-title"
    };
}

function paginateFolderEntries(entries, options = {}) {
    const requestedSize = Number(options.pageSize);

    const pageSize = [25, 50, 100].includes(requestedSize)
        ? requestedSize
        : 25;

    const total = entries.length;

    const totalPages = Math.max(
        1,
        Math.ceil(total / pageSize)
    );

    const requestedPage = Number(options.page);

    const page = Math.min(
        totalPages,
        Math.max(
            1,
            Number.isFinite(requestedPage)
                ? Math.trunc(requestedPage)
                : 1
        )
    );

    const offset = (page - 1) * pageSize;

    return {
        items: entries.slice(offset, offset + pageSize),
        total,
        page,
        pageSize,
        totalPages,
        hasPrevious: page > 1,
        hasNext: page < totalPages
    };
}

function buildFolderEntries(submissions, path = []) {
    const matching = submissions.filter(item =>
        path.every((segment, index) =>
            item.path[index] === segment
        )
    );

    if (path.length === 5) {
        return matching.map(item => ({
            kind: "submission",
            id: item.id,
            label: `Submission #${item.submissionId}`,
            applicationId: item.applicationId,
            submission: item,
            submissionCount: 1,
            documentCount: item.documents.length
        }));
    }

    const groups = new Map();

    for (const item of matching) {
        const segment = item.path[path.length];
        const nextPath = [...path, segment];
        const id = JSON.stringify(nextPath);

        if (!groups.has(id)) {
            groups.set(id, {
                kind: "folder",
                id,
                path: nextPath,
                segment,
                submissionCount: 0,
                documentCount: 0
            });
        }

        const group = groups.get(id);

        group.submissionCount += 1;
        group.documentCount += item.documents.length;
    }

    const collator = new Intl.Collator("en", {
        numeric: true,
        sensitivity: "base"
    });

    return Array.from(groups.values()).sort((a, b) => {
        if (a.segment == null && b.segment != null) {
            return 1;
        }

        if (b.segment == null && a.segment != null) {
            return -1;
        }

        const order = collator.compare(
            String(a.segment ?? ""),
            String(b.segment ?? "")
        );

        return order * (path.length < 3 ? -1 : 1)
            || a.id.localeCompare(b.id);
    });
}

function projectSubmissionFolders(applications) {
    const submissions = [];

    for (const [applicationId, application] of
        Object.entries(applications ?? {})) {

        const documents = projectApplicationDocuments(
            applicationId,
            application
        );

        const documentsBySubmission = new Map();

        for (const document of documents) {
            if (!documentsBySubmission.has(document.submissionId)) {
                documentsBySubmission.set(document.submissionId, []);
            }

            documentsBySubmission
                .get(document.submissionId)
                .push({
                    id: document.id,
                    type: document.type,
                    filename: document.filename,
                    label: document.label,
                    materialId: document.materialId,
                    binaryAvailable: document.binaryAvailable
                });
        }

        for (const capture of application.captures ?? []) {
            const identity = readHistoricalSubmissionIdentity(capture);

            const date = capture.context?.submittedOn;

            const validDate =
                typeof date === "string" &&
                /^\d{4}-\d{2}-\d{2}$/.test(date) &&
                !Number.isNaN(Date.parse(date)) &&
                new Date(date).toISOString().slice(0, 10) === date;

            const [year, month, day] = validDate
                ? date.split("-")
                : [null, null, null];

            const path = [
                year,
                month,
                day,
                identity.employer,
                identity.role
            ];

            const id = JSON.stringify([
                applicationId,
                capture.id
            ]);

            submissions.push({
                id,
                applicationId,
                submissionId: capture.id,
                applicationTitle: capture.context?.application ?? "",
                employer: identity.employer,
                role: identity.role,
                identitySource: identity.source,
                submittedOn: validDate ? date : null,
                channel: capture.context?.channel ?? null,
                recordedAt: capture.recordedAt ?? null,
                corrects: capture.corrects ?? null,
                archived: Boolean(application.archived),
                year,
                month,
                day,
                path,
                folderId: JSON.stringify(path),
                documents: documentsBySubmission.get(capture.id) ?? []
            });
        }
    }

    return submissions.sort((a, b) => {
        const dateOrder = (b.submittedOn ?? "")
            .localeCompare(a.submittedOn ?? "");

        return dateOrder || a.id.localeCompare(b.id);
    });
}

function querySubmissionFolders(applications, options = {}) {
    const inventory = projectSubmissionFolders(applications);

    const terms = String(options.search ?? "")
        .trim()
        .toLowerCase()
        .split(/\s+/)
        .filter(Boolean);

    const scope = options.scope ?? "all";

    const filtered = inventory.filter(item => {
        if (scope === "active" && item.archived) {
            return false;
        }

        if (scope === "archive" && !item.archived) {
            return false;
        }

        for (const field of [
            "year", "month", "day",
            "employer", "role", "channel"
        ]) {
            if (
                options[field] &&
                options[field] !== "all" &&
                item[field] !== options[field]
            ) {
                return false;
            }
        }

        if (
            options.dateFrom &&
            (!item.submittedOn ||
                item.submittedOn < options.dateFrom)
        ) {
            return false;
        }

        if (
            options.dateTo &&
            (!item.submittedOn ||
                item.submittedOn > options.dateTo)
        ) {
            return false;
        }

        if (
            options.documentType &&
            options.documentType !== "all" &&
            !item.documents.some(
                document => document.type === options.documentType
            )
        ) {
            return false;
        }

        const searchable = [
            item.applicationId,
            item.applicationTitle,
            item.employer,
            item.role,
            item.submittedOn,
            item.channel,
            ...item.documents.flatMap(document => [
                document.filename,
                document.label,
                document.materialId,
                document.type
            ])
        ]
            .filter(value => value != null)
            .join(" ")
            .toLowerCase();

        return terms.every(
            term => searchable.includes(term)
        );
    });

    const sortable = [
        "submittedOn",
        "employer",
        "role",
        "recordedAt",
        "channel"
    ];

    const sort = sortable.includes(options.sort)
        ? options.sort
        : "submittedOn";

    const direction = options.direction === "asc"
        ? 1
        : -1;

    const collator = new Intl.Collator("en", {
        numeric: true,
        sensitivity: "base"
    });

    filtered.sort((a, b) => {
        const left = a[sort];
        const right = b[sort];

        const leftMissing = left == null || left === "";
        const rightMissing = right == null || right === "";

        if (leftMissing !== rightMissing) {
            return leftMissing ? 1 : -1;
        }

        const order = collator.compare(
            String(left ?? ""),
            String(right ?? "")
        );

        return order * direction ||
            a.id.localeCompare(b.id);
    });

    const requestedSize = Number(options.pageSize);

    const pageSize = [25, 50, 100].includes(requestedSize)
        ? requestedSize
        : 25;

    const total = filtered.length;

    const totalPages = Math.max(
        1,
        Math.ceil(total / pageSize)
    );

    const requestedPage = Number(options.page);

    const page = Math.min(
        totalPages,
        Math.max(
            1,
            Number.isFinite(requestedPage)
                ? Math.trunc(requestedPage)
                : 1
        )
    );

    const offset = (page - 1) * pageSize;

    return {
        items: options.unpaginated === true
            ? filtered
            : filtered.slice(offset, offset + pageSize),
        total,
        inventoryTotal: inventory.length,
        documentTotal: filtered.reduce(
            (sum, item) => sum + item.documents.length,
            0
        ),
        folderTotal: new Set(
            filtered.map(item => item.folderId)
        ).size,
        page,
        pageSize,
        totalPages,
        hasPrevious: page > 1,
        hasNext: page < totalPages
    };
}

/* Document search, filtering and pagination */

function queryDocuments(applications, options = {}) {
    const {
        search = "",
        type = "",
        scope = "all",
        applicationId = "",
        channel = "",
        dateFrom = "",
        dateTo = "",
        sortBy = "submittedOn",
        direction = "desc",
        page = 1,
        pageSize = 25
    } = options;

    const terms = String(search ?? "")
        .trim()
        .toLowerCase()
        .split(/\s+/)
        .filter(Boolean);

    const inventory = projectDocumentInventory(applications);

    const rows = inventory.filter(document => {
        if (scope === "active" && document.archived) {
            return false;
        }

        if (scope === "archive" && !document.archived) {
            return false;
        }

        if (type && document.type !== type) {
            return false;
        }

        if (applicationId &&
            document.applicationId !== applicationId) {
            return false;
        }

        if (channel && document.channel !== channel) {
            return false;
        }

        if ((dateFrom || dateTo) && !document.submittedOn) {
            return false;
        }

        if (dateFrom && document.submittedOn < dateFrom) {
            return false;
        }

        if (dateTo && document.submittedOn > dateTo) {
            return false;
        }

        const searchable = [
            document.filename,
            document.label,
            document.materialId,
            document.applicationTitle,
            document.applicationId,
            document.type,
            document.submittedOn,
            document.channel
        ].filter(value => value != null)
            .join(" ")
            .toLowerCase();

        return terms.every(term =>
            searchable.includes(term)
        );
    });

    const allowedSortFields = [
        "filename",
        "label",
        "type",
        "applicationTitle",
        "submittedOn",
        "channel",
        "recordedAt"
    ];

    const field = allowedSortFields.includes(sortBy)
        ? sortBy
        : "submittedOn";

    const multiplier = direction === "asc" ? 1 : -1;

    const collator = new Intl.Collator("en", {
        numeric: true,
        sensitivity: "base"
    });

    rows.sort((left, right) => {
        const a = left[field];
        const b = right[field];

        const missingA = a == null || a === "";
        const missingB = b == null || b === "";

        if (missingA !== missingB) {
            return missingA ? 1 : -1;
        }

        const comparison = collator.compare(
            String(a ?? ""),
            String(b ?? "")
        );

        return comparison * multiplier ||
            collator.compare(left.id, right.id);
    });

    const requestedSize = Number(pageSize);

    const size = [25, 50, 100].includes(requestedSize)
        ? requestedSize
        : 25;

    const total = rows.length;

    const totalPages = Math.max(
        1,
        Math.ceil(total / size)
    );

    const requestedPage = Number(page);

    const normalizedPage = Number.isFinite(requestedPage)
        ? Math.trunc(requestedPage)
        : 1;

    const currentPage = Math.min(
        totalPages,
        Math.max(1, normalizedPage)
    );

    const offset = (currentPage - 1) * size;

    return {
        items: rows.slice(offset, offset + size),
        total,
        inventoryTotal: inventory.length,
        page: currentPage,
        pageSize: size,
        totalPages,
        hasPrevious: currentPage > 1,
        hasNext: currentPage < totalPages
    };
}

/* Historical document access */

function findHistoricalDocument(applications, documentId) {
    if (
        !applications ||
        typeof applications !== "object" ||
        typeof documentId !== "string"
    ) {
        return null;
    }

    let identity;

    try {
        identity = JSON.parse(documentId);
    } catch {
        return null;
    }

    if (
        !Array.isArray(identity) ||
        identity.length !== 4 ||
        typeof identity[0] !== "string"
    ) {
        return null;
    }

    const applicationId = identity[0];

    if (!Object.hasOwn(applications, applicationId)) {
        return null;
    }

    const application = applications[applicationId];

    if (!application || typeof application !== "object") {
        return null;
    }

    return projectApplicationDocuments(
        applicationId,
        application
    ).find(item => item.id === documentId) ?? null;
}

function createHistoricalTextExport(document) {
    if (!document || typeof document.content !== "string") {
        return null;
    }

    const sourceName =
        document.filename ||
        document.label ||
        document.materialId ||
        "historical-document";

    let baseName = String(sourceName)
        .split(/[\\/]/)
        .pop()
        .replace(/\.[^.]+$/, "")
        .replace(/[<>:"/\\|?*\x00-\x1f\x7f]/g, "_")
        .replace(/[\u202a-\u202e\u2066-\u2069]/g, "")
        .replace(/^[.\s]+|[.\s]+$/g, "")
        .slice(0, 100)
        .trim();

    if (!baseName) {
        baseName = "historical-document";
    }

    if (/^(CON|PRN|AUX|NUL|COM[1-9]|LPT[1-9])(?:\.|$)/i.test(baseName)) {
        baseName = "_" + baseName;
    }

    return {
        filename: baseName + ".recorded-content.txt",
        mimeType: "text/plain;charset=utf-8",
        content: document.content,
        originalBinary: false
    };
}

/* Application record management */

function applicationRecord(id, application) {
    const captures = application.captures ?? [];
    const latest = captures.at(-1);
    const { role, employer } =
        readApplicationDetails(application);

    const documents = captures.flatMap(entry => [
        entry.label,
        entry.coverLetter?.label,
        ...(entry.attachments ?? []).map(file => file.label)
    ]).filter(Boolean);

    const filenames = captures.flatMap(entry => [
        entry.filename,
        entry.coverLetter?.filename,
        ...(entry.attachments ?? []).map(file => file.filename)
    ]).filter(value =>
        typeof value === "string" && value.trim()
    );

    const materialIds = captures.flatMap(entry => [
        entry.materialId,
        entry.coverLetter?.id,
        ...(entry.attachments ?? []).map(file => file.id)
    ]).filter(value =>
        typeof value === "string" && value.trim()
    );

    return {
        id,
        title: application.title,
        role,
        employer,
        location: application.location ?? "",
        status: application.status,
        archived: Boolean(application.archived),
        submittedOn: latest?.context?.submittedOn ?? "",
        submissionDates: [...new Set(
            captures.map(entry => entry.context?.submittedOn)
                .filter(Boolean)
        )],
        followUp: { ...application.followUp },
        captureCount: captures.length,
        pendingCapture: Boolean(application.pendingCapture),
        documents: [...new Set(documents)],
        filenames: [...new Set(filenames)],
        materialIds: [...new Set(materialIds)]
    };
}

/* Centralized follow-up projection */

function projectFollowUps(applications, options = {}) {
    const includeArchived = options.includeArchived === true;

    return Object.entries(applications).flatMap(
        ([applicationId, application]) => {
            const archived = Boolean(application.archived);

            if (archived && !includeArchived) {
                return [];
            }

            const followUp = application.followUp;

            if (!followUp ||
                Object.keys(followUpFieldErrors(followUp)).length) {
                return [];
            }

            const action = followUp.action.trim();
            const date = followUp.date;

            if (!action && !date) {
                return [];
            }

            const details = readApplicationDetails(application);

            return [{
                id: applicationId,
                applicationId,
                title: application.title,
                role: details.role,
                employer: details.employer,
                location: details.location,
                status: application.status,
                archived,
                action,
                date,
                zone: followUp.zone
            }];
        }
    );
}

/* Time-zone-aware follow-up classification */

function classifyFollowUp(record, referenceTime = new Date()) {
    return classifyFollowUpInternal(record, referenceTime, new Map());
}

function classifyFollowUpInternal(record, referenceTime, localDates) {
    if (!record || typeof record !== "object") {
        return null;
    }

    if (Object.keys(followUpFieldErrors(record)).length) {
        return null;
    }

    const reference = new Date(referenceTime);

    if (referenceTime === null ||
        Number.isNaN(reference.getTime())) {
        throw new RangeError("Invalid follow-up reference time.");
    }

    if (record.archived) {
        return {
            category: "archived",
            priority: 6,
            daysUntilDue: null
        };
    }

    if (!record.date) {
        return {
            category: "unscheduled",
            priority: 5,
            daysUntilDue: null
        };
    }

    let today = localDates.get(record.zone);

    if (today === undefined) {
        const parts = new Intl.DateTimeFormat("en-CA", {
            timeZone: record.zone,
            calendar: "gregory",
            numberingSystem: "latn",
            year: "numeric",
            month: "2-digit",
            day: "2-digit"
        }).formatToParts(reference);

        const fields = Object.fromEntries(
            parts
                .filter(part => part.type !== "literal")
                .map(part => [part.type, part.value])
        );

        today =
            fields.year.padStart(4, "0") + "-" +
            fields.month + "-" +
            fields.day;

        localDates.set(record.zone, today);
    }

    // Compare civil calendar dates, not elapsed local hours.
    // UTC is used only as a stable arithmetic representation.
    const millisecondsPerDay = 86400000;

    const daysUntilDue = Math.round(
        (
            Date.parse(record.date + "T00:00:00Z") -
            Date.parse(today + "T00:00:00Z")
        ) / millisecondsPerDay
    );

    let category;
    let priority;

    if (daysUntilDue < 0) {
        category = "overdue";
        priority = 1;
    } else if (daysUntilDue === 0) {
        category = "today";
        priority = 2;
    } else if (daysUntilDue <= 7) {
        category = "upcoming";
        priority = 3;
    } else {
        category = "later";
        priority = 4;
    }

    return {
        category,
        priority,
        daysUntilDue
    };
}

function classifyFollowUps(records, referenceTime = new Date()) {
    const localDates = new Map();

    return records.flatMap(record => {
        const classification = classifyFollowUpInternal(
            record,
            referenceTime,
            localDates
        );

        return classification
            ? [{ ...record, ...classification }]
            : [];
    });
}

/* Centralized follow-up query */

function queryFollowUps(applications, options = {}) {
    const referenceTime = options.referenceTime ?? new Date();

    const inventory = classifyFollowUps(
        projectFollowUps(applications, {
            includeArchived: true
        }),
        referenceTime
    );

    const metrics = {
        active: 0,
        overdue: 0,
        today: 0,
        upcoming: 0,
        later: 0,
        unscheduled: 0,
        archived: 0
    };

    for (const item of inventory) {
        metrics[item.category]++;

        if (!item.archived) {
            metrics.active++;
        }
    }

    const scope = options.scope ?? "active";

    const terms = String(options.search ?? "")
        .trim()
        .toLowerCase()
        .split(/\s+/)
        .filter(Boolean);

    const category = options.category ?? "all";
    const status = options.status ?? "all";
    const zone = options.zone ?? "all";

    const dateFrom = options.dateFrom ?? "";
    const dateTo = options.dateTo ?? "";

    const filtered = inventory.filter(item => {
        if (scope === "active" && item.archived) {
            return false;
        }

        if (scope === "archived" && !item.archived) {
            return false;
        }

        if (category !== "all" &&
            item.category !== category) {
            return false;
        }

        if (status !== "all" &&
            item.status !== status) {
            return false;
        }

        if (zone !== "all" &&
            item.zone !== zone) {
            return false;
        }

        if (dateFrom &&
            (!item.date || item.date < dateFrom)) {
            return false;
        }

        if (dateTo &&
            (!item.date || item.date > dateTo)) {
            return false;
        }

        const searchable = [
            item.applicationId,
            item.title,
            item.role,
            item.employer,
            item.location,
            item.status,
            item.action,
            item.date,
            item.zone,
            item.category
        ].join(" ").toLowerCase();

        return terms.every(term =>
            searchable.includes(term)
        );
    });

    const collator = new Intl.Collator("en", {
        numeric: true,
        sensitivity: "base"
    });

    const permittedSorts = [
        "priority",
        "date",
        "employer",
        "role",
        "status",
        "action"
    ];

    const sort = permittedSorts.includes(options.sort)
        ? options.sort
        : "priority";

    const direction = options.direction === "desc"
        ? -1
        : 1;

    function compareDates(a, b, order = 1) {
        if (!a.date && b.date) return 1;
        if (a.date && !b.date) return -1;

        return collator.compare(
            a.date,
            b.date
        ) * order;
    }

    filtered.sort((a, b) => {
        let comparison = 0;

        if (sort === "priority") {
            comparison =
                (a.priority - b.priority) * direction;

            if (!comparison) {
                comparison = compareDates(a, b);
            }
        } else if (sort === "date") {
            comparison = compareDates(a, b, direction);
        } else {
            comparison = collator.compare(
                a[sort] ?? "",
                b[sort] ?? ""
            ) * direction;
        }

        return comparison ||
            collator.compare(a.employer, b.employer) ||
            collator.compare(a.role, b.role) ||
            collator.compare(a.id, b.id) ||
            (a.id < b.id ? -1 : a.id > b.id ? 1 : 0);
    });

    const requestedSize = Number(options.pageSize);

    const pageSize = [25, 50, 100].includes(requestedSize)
        ? requestedSize
        : 25;

    const total = filtered.length;

    const totalPages = Math.max(
        1,
        Math.ceil(total / pageSize)
    );

    const requestedPage = Number(options.page ?? 1);

    const page = Math.min(
        totalPages,
        Math.max(
            1,
            Number.isFinite(requestedPage)
                ? Math.trunc(requestedPage)
                : 1
        )
    );

    const offset = (page - 1) * pageSize;

    return {
        items: filtered.slice(offset, offset + pageSize),
        metrics,
        inventoryTotal: inventory.length,
        total,
        page,
        pageSize,
        totalPages,
        hasPrevious: page > 1,
        hasNext: page < totalPages
    };
}

function queryApplications(applications, options = {}) {
    const query = String(options.search ?? "")
        .trim()
        .toLowerCase();

    const terms = query.split(/\s+/).filter(Boolean);

    const scope = options.scope ?? "active";

    const pageSize = [25, 50, 100].includes(options.pageSize)
        ? options.pageSize
        : 25;

    const sortFields = [
        "title",
        "role",
        "employer",
        "location",
        "status",
        "submittedOn"
    ];

    const sortBy = sortFields.includes(options.sortBy)
        ? options.sortBy
        : "submittedOn";

    const direction = options.direction === "asc" ? 1 : -1;

    const records = Object.entries(applications)
        .map(([id, application]) =>
            applicationRecord(id, application)
        )
        .filter(record => {
            if (scope === "active" && record.archived) return false;
            if (scope === "archive" && !record.archived) return false;

            if (options.status && record.status !== options.status) {
                return false;
            }

            if (options.employer &&
                !record.employer.toLowerCase().includes(
                    String(options.employer).toLowerCase()
                )) {
                return false;
            }

            if (options.from || options.to) {
                const matchesDateRange = record.submissionDates.some(date =>
                    (!options.from || date >= options.from) &&
                    (!options.to || date <= options.to)
                );

                if (!matchesDateRange) {
                    return false;
                }
            }

            const searchable = [
                record.title,
                record.location,
                record.status,
                ...record.submissionDates,
                ...record.documents,
                ...record.filenames,
                ...record.materialIds
            ].join(" ").toLowerCase();

            return terms.every(term => searchable.includes(term));
        });

    records.sort((a, b) => {
        const left = String(a[sortBy] ?? "");
        const right = String(b[sortBy] ?? "");

        if (!left && right) return 1;
        if (left && !right) return -1;

        return direction * left.localeCompare(right, "en", {
            numeric: true,
            sensitivity: "base"
        }) || a.id.localeCompare(b.id);
    });

    const total = records.length;
    const totalPages = Math.max(1, Math.ceil(total / pageSize));

    const requestedPage = Number.isSafeInteger(options.page)
        ? options.page
        : 1;

    const page = Math.min(totalPages, Math.max(1, requestedPage));
    const offset = (page - 1) * pageSize;

    return {
        records: records.slice(offset, offset + pageSize),
        total,
        page,
        pageSize,
        totalPages,
        from: total ? offset + 1 : 0,
        to: Math.min(offset + pageSize, total)
    };
}

if (typeof module !== "undefined" && module.exports) {
    module.exports = {
        projectFollowUps,
        classifyFollowUp,
        classifyFollowUps,
        queryFollowUps,
        readHistoricalSubmissionIdentity,
        paginateFolderEntries,
        buildFolderEntries,
        projectSubmissionFolders,
        querySubmissionFolders,
        findHistoricalDocument,
        createHistoricalTextExport, queryDocuments, projectApplicationDocuments, projectDocumentInventory, projectLifecycle, readApplicationDetails, updateApplicationDetails, applicationRecord, queryApplications, saveFollowUp, followUpFieldErrors, recordProgress, createApplication, captureMaterial, setArchived, editApplication };
}

if (typeof document !== "undefined") {
    const byId = id => document.getElementById(id);
    for (const [id, message] of [['job-role','Enter the job title, up to 100 characters.'],['employer','Enter the employer name, up to 100 characters.']]) {
        const field = byId(id);
        field.addEventListener('invalid', () => {
            field.setAttribute('aria-invalid','true');
            byId(id + '-error').textContent = message;
            byId(id + '-error').hidden = false;
        });
        field.addEventListener('input', () => {
            field.removeAttribute('aria-invalid'); byId(id + '-error').hidden = true;
        });
    }
    const applications = {
        active: {
            title: "Product Designer · Studio North",
            status: "Submitted", archived: false,
            followUp: { action: "Check the employer portal", date: "2026-12-18", zone: "Europe/Berlin" },
            history: []
        },
        archived: {
            title: "Web Developer · Example Studio",
            status: "Withdrawn", archived: true,
            followUp: { action: "", date: "", zone: "Europe/Berlin" },
            history: [{
                from: "Preparing", to: "Withdrawn", reason: "Synthetic example",
                actor: "Demo owner", effectiveAt: "2026-12-01T10:00:00.000Z",
                recordedAt: "2026-12-01T10:00:00.000Z"
            }]
        }
    };
    /* Deterministic fictional application dataset */

    function seedFictionalApplications(target, total = 1000) {
        const roles = [
            "Software Engineer",
            "Full-Stack Developer",
            "Backend Developer",
            "Frontend Developer",
            "PHP Developer",
            "Java Developer",
            "DevOps Engineer",
            "Data Engineer",
            "QA Engineer",
            "Web Application Developer"
        ];

        const locations = [
            "Berlin",
            "Munich",
            "Nuremberg",
            "Erlangen",
            "Hamburg",
            "Frankfurt",
            "Stuttgart",
            "Cologne",
            "Dusseldorf",
            "Remote - Germany"
        ];

        const sampleStatuses = [
            "Preparing",
            "Ready",
            "Submitted",
            "Interview",
            "Offer",
            "Rejected",
            "Withdrawn"
        ];

        const count = total - Object.keys(target).length;

        for (let n = 1; n <= count; n++) {
            const number = String(n).padStart(4, "0");
            const id = `fictional-${number}`;

            if (Object.hasOwn(target, id)) {
                throw new Error("Duplicate fictional application ID");
            }

            const role = roles[(n - 1) % roles.length];
            const employer = `Fictional Company ${number}`;
            const application = createApplication(role, employer);

            application.location =
                locations[Math.floor((n - 1) / roles.length) % locations.length];

            const nextStatus =
                sampleStatuses[(n - 1) % sampleStatuses.length];

            const submittedOn = new Date(
                Date.UTC(2026, 11, 20) -
                (n % 365) * 86400000
            ).toISOString().slice(0, 10);

            const recordedAt = submittedOn + "T10:00:00.000Z";

            let record = application;

            if (!["Preparing", "Ready"].includes(nextStatus)) {
                record = captureMaterial(application, {
                    type: "confirm",
                    outcome: "confirmed",
                    materialId: n % 2 === 0
                        ? "resume-de-v1"
                        : "resume-en-v1",
                    coverId: n % 2 === 0
                        ? "cover-de-v1"
                        : "cover-en-v1",
                    attachmentIds: ["certificate-v1"],
                    submittedOn,
                    channel: n % 2 === 0 ? "portal" : "email",
                    recordedAt
                });

                if (record.captures.length !== 1) {
                    throw new Error("Invalid fictional submission");
                }
            }

            record = {
                ...record,
                status: nextStatus,
                archived: n % 10 === 0 &&
                    ["Rejected", "Withdrawn"].includes(nextStatus),
                history: nextStatus === "Preparing" ? [] : [{
                    from: "Preparing",
                    to: nextStatus,
                    reason: "Fictional demonstration record",
                    actor: "Demo owner",
                    effectiveAt: recordedAt,
                    recordedAt
                }]
            };

            target[id] = record;
        }

        if (Object.keys(target).length !== total) {
            throw new Error("Unexpected fictional dataset size");
        }
    }

    function seedFictionalFollowUps(target, referenceTime = new Date()) {
        const offsets = [-3, 0, 3, 21, null];

        const actions = [
            "Review application progress",
            "Check the employer portal",
            "Prepare interview questions",
            "Send a follow-up email",
            "Review the job requirements"
        ];

        const formatters = new Map(
            zones.map(zone => [
                zone,
                new Intl.DateTimeFormat("en-CA", {
                    timeZone: zone,
                    year: "numeric",
                    month: "2-digit",
                    day: "2-digit"
                })
            ])
        );

        function relativeDate(zone, offset) {
            if (offset === null) return "";

            const parts = Object.fromEntries(
                formatters.get(zone)
                    .formatToParts(referenceTime)
                    .filter(part => part.type !== "literal")
                    .map(part => [part.type, part.value])
            );

            return new Date(
                Date.UTC(
                    Number(parts.year),
                    Number(parts.month) - 1,
                    Number(parts.day) + offset
                )
            ).toISOString().slice(0, 10);
        }

        for (const [id, record] of Object.entries(target)) {
            const match = /^fictional-(\d+)$/.exec(id);

            if (!match) continue;

            const n = Number(match[1]);

            if (n % 2 !== 0 && !record.archived) {
                continue;
            }

            const index = Math.floor(n / 2);
            const categoryIndex = index % offsets.length;
            const zone = zones[index % zones.length];

            const followUp = {
                action: actions[categoryIndex],
                date: relativeDate(
                    zone,
                    offsets[categoryIndex]
                ),
                zone
            };

            if (Object.keys(
                followUpFieldErrors(followUp)
            ).length) {
                throw new Error(
                    `Invalid fictional follow-up: ${id}`
                );
            }

            target[id] = {
                ...record,
                followUp
            };
        }
    }

    seedFictionalApplications(applications, 1000);

    seedFictionalFollowUps(applications);

    let selectedApplicationId = "active";
    let displayedApplication = selectedApplicationId;
    let pendingNavigation = null;
    let leaveOrigin = null;
    const current = () => applications[selectedApplicationId];
    const status = byId("status");
    statuses.forEach(value => status.add(new Option(value)));
    const dateFormat = new Intl.DateTimeFormat("en-GB", {
        dateStyle: "medium", timeStyle: "short", timeZone: "UTC"
    });

    const materialSelect = byId("material-version");
    const captureErrors = {
        'material-version':'Choose an available exact saved résumé revision.',
        'submission-date':'Enter a valid sample submission date.',
        'submission-channel':'Choose the recorded submission channel.'
    };
    function showCaptureError(id) {
        byId(id).setAttribute('aria-invalid','true');
        byId(id+'-error').textContent = captureErrors[id];
        byId(id+'-error').hidden = false;
    }
    for (const id of Object.keys(captureErrors)) {
        byId(id).addEventListener('invalid', () => showCaptureError(id));
        byId(id).addEventListener('input', () => { byId(id).removeAttribute('aria-invalid'); byId(id+'-error').hidden = true; });
        byId(id).addEventListener('change', () => { byId(id).removeAttribute('aria-invalid'); byId(id+'-error').hidden = true; });
    }
    const workspace = window.frameElement ? window.parent.resumeFolioPreview : null;
    const coverSelect = byId("cover-version");
    for (const sample of coverLetters) coverSelect.add(new Option(sample.label, sample.id));
    let resumes = materialSamples;
    let attachments = attachmentSamples;
    let attachmentControls = [];
    function syncMaterials() {
        const nextResumes = [...(workspace?.resumes() ?? []), ...materialSamples];
        const selectedFile = workspace?.attachment();
        const nextAttachments = selectedFile ? [...attachmentSamples, selectedFile] : attachmentSamples;
        const material = materialSelect.value;
        const checked = new Set(attachmentControls.filter(input => input.checked).map(input => input.value));
        if (JSON.stringify(attachments.map(item => item.id)) !== JSON.stringify(nextAttachments.map(item => item.id))) clearReview();
        resumes = nextResumes;
        attachments = nextAttachments;
        materialSelect.replaceChildren(new Option('Choose an exact revision', ''), ...resumes.map(sample => new Option(sample.label, sample.id)));
        if (resumes.some(sample => sample.id === material)) materialSelect.value = material;
        byId("attachment-choices").replaceChildren();
        attachmentControls = attachments.map(sample => {
        const label = document.createElement("label");
        const input = document.createElement("input");
        input.type = "checkbox";
        input.value = sample.id;
        input.checked = checked.has(sample.id);
        label.append(input, document.createTextNode(sample.label));
        byId("attachment-choices").append(label);
        return input;
        });
    }
    let nextApplicationId = 1;
    let reviewed = null;

    function clearReview() {
        reviewed = null;
        byId("material-review").hidden = true;
        for (const id of ["material-title", "material-copy", "material-correction"]) byId(id).replaceChildren();
    }

    syncMaterials();
    window.addEventListener('workspace-preview-shown', syncMaterials);
    window.addEventListener('workspace-preview-shown', event => {
        const intent = event.detail;
        if (intent?.applicationId && Object.hasOwn(applications, intent.applicationId)) {
            openApplication(intent.applicationId);
        } else if (intent?.create) {
            navigateApplicationView("create");
        } else if (intent?.list) {
            window.applicationPreviewNavigate(() => {
                applicationListReturn = null;

                byId("clear-application-filters").click();

                showApplicationView("list");
            });
        }
    });

    function reportDashboard() {
        if (typeof indexPage === "number") {
            renderApplicationIndex();
        }
        workspace?.rememberApplications?.(Object.entries(applications).map(([id, application]) => ({
            id, title:application.title, status:application.status, archived:application.archived,
            followUp:{ ...application.followUp }, captureCount:application.captures?.length ?? 0,
            pendingCapture:Boolean(application.pendingCapture)
        })));
    }

    function renderBundle(container, bundle) {
        const context = document.createElement("p");
        context.textContent = bundle.context.application + " · " + bundle.context.channel + " · " + bundle.context.submittedOn;
        const materials = document.createElement("dl");
        for (const [label, content] of [
            [bundle.label, bundle.content],
            [bundle.coverLetter?.label ?? "Cover letter", bundle.coverLetter?.content ?? "None recorded"],
            ...(bundle.attachments.length
                ? bundle.attachments.map(file => [file.label, file.content])
                : [["Attachments", "None recorded"]])
        ]) {
            const term = document.createElement("dt");
            term.textContent = label;
            const description = document.createElement("dd");
            description.textContent = content;
            materials.append(term, description);
        }
        container.replaceChildren(context, materials);
    }

    function renderCapture() {
        reportDashboard();
        const application = current();
        const history = application.captures ?? [];
        const pending = Boolean(application.pendingCapture);
        byId("capture-fields").disabled = application.archived || pending;
        byId("check-capture").hidden = application.archived || !pending;
        byId("capture-empty").hidden = history.length > 0;
        byId("material").textContent = pending
            ? "Latest copy: outcome unknown. Check before trying again."
            : history.length ? "Latest recorded copy: " + history.at(-1).label
                : "Submitted material: not recorded. A status change does not capture material or prove receipt.";
        byId("capture-history").replaceChildren(...history.toReversed().map(entry => {
            const row = document.createElement("li");
            const detail = document.createElement("details");
            const summary = document.createElement("summary");
            summary.textContent = '#' + entry.id + ' ' + entry.label +
                (entry.corrects ? ' · Corrects #' + entry.corrects : '');
            const body = document.createElement("div");
            renderBundle(body, entry);
            const time = document.createElement("p");
            time.textContent = 'Recorded ' + dateFormat.format(new Date(entry.recordedAt)) + ' UTC';
            detail.append(summary, body, time);
            row.append(detail);
            return row;
        }));
    }

    byId("create-application").addEventListener("submit", event => {
        event.preventDefault();
        window.applicationPreviewNavigate(() => {
        const application = createApplication(byId("job-role").value, byId("employer").value);
        if (!application) {
            byId("create-result").textContent = "Enter both a job title and an employer.";
            for (const id of ['job-role','employer']) {
                const invalid = !byId(id).value.trim();
                byId(id).setAttribute('aria-invalid',String(invalid));
                byId(id+'-error').hidden = !invalid;
                byId(id+'-error').textContent = id === 'job-role' ? 'Enter a job title, not only spaces.' : 'Enter an employer name, not only spaces.';
            }
            (!byId('job-role').value.trim() ? byId('job-role') : byId('employer')).focus();
            return;
        }
        const id = "sample-" + nextApplicationId++;
        applications[id] = application;

        selectedApplicationId = id;
        event.target.reset();
        byId('new-application-panel').open = false;
        loadApplication();
        byId("create-result").textContent = "Sample application created in Preparing. Nothing was sent.";
        showApplicationView("detail");
        });
    });

    byId("capture-form").addEventListener("submit", event => {
        event.preventDefault();
        const application = current();
        if (application.archived || application.pendingCapture) return;
        const options = {
            availableResumes: resumes, availableAttachments: attachments,
            materialId: materialSelect.value, coverId: coverSelect.value,
            attachmentIds: attachmentControls.filter(input => input.checked).map(input => input.value),
            submittedOn: byId("submission-date").value, channel: byId("submission-channel").value,
            outcome: byId("capture-outcome").value
        };
        const bundle = submissionSnapshot(application, options);
        if (!bundle) {
            const invalid = !resumes.some(item => item.id === materialSelect.value) ? 'material-version'
                : !byId('submission-date').value || !byId('submission-date').validity.valid ? 'submission-date'
                : 'submission-channel';
            showCaptureError(invalid); byId(invalid).focus();
            byId("capture-result").textContent = "Review the highlighted field. Your other selections are retained."; return;
        }
        reviewed = { ...options, applicationId: selectedApplicationId };
        byId("material-title").textContent = "Review this submission record";
        renderBundle(byId("material-copy"), bundle);
        byId("material-correction").textContent = application.captures?.length
            ? "This adds a correction. The previous confirmed copy will remain in history." : "This creates the first recorded copy.";
        byId("material-review").hidden = false;
        byId("material-title").focus();
    });
    byId("capture-form").addEventListener("input", clearReview);
    byId("cancel-capture").addEventListener("click", () => { clearReview(); materialSelect.focus(); });
    byId("confirm-capture").addEventListener("click", () => {
        if (!reviewed || reviewed.applicationId !== selectedApplicationId) return;
        const application = current();
        const next = captureMaterial(application, { ...reviewed, type: "confirm", recordedAt: new Date().toISOString() });
        applications[selectedApplicationId] = next;
        clearReview();
        renderCapture();
        byId("capture-result").textContent = next === application ? "No duplicate copy was added."
            : next.pendingCapture ? "Outcome unknown. Check the original capture before retrying."
                : "Exact sample copy recorded. No submission was sent.";
        (next.pendingCapture ? byId("check-capture") : byId("capture-result")).focus();
    });
    byId("check-capture").addEventListener("click", () => {
        const application = current();
        const next = captureMaterial(application, { type: "check" });
        if (next === application) return;
        applications[selectedApplicationId] = next;
        renderCapture();
        byId("capture-result").textContent = "The original copy was recorded. No duplicate record was added.";
        byId("capture-result").focus();
    });


    var indexPage = 1;
    let applicationListReturn = null;
    let navigationRevision = 0;

    function applicationScrollWindow() {
        try {
            if (window.frameElement && window.parent !== window) {
                return window.parent;
            }
        } catch {
            // Standalone or inaccessible parent context.
        }

        return window;
    }

    function rememberApplicationListPosition(id) {
        const owner = applicationScrollWindow();

        applicationListReturn = {
            applicationId: id,
            scrollX: owner.scrollX,
            scrollY: owner.scrollY
        };
    }

    function restoreApplicationListPosition() {
        const saved = applicationListReturn;
        applicationListReturn = null;

        if (!saved) {
            byId("index-heading").focus();
            return;
        }

        const target = Array.from(
            byId("application-rows")
                .querySelectorAll(".application-open")
        ).find(button =>
            button.dataset.applicationId === saved.applicationId
        );

        if (!target) {
            byId("index-heading").focus();
            return;
        }

        target.focus({ preventScroll: true });

        const owner = applicationScrollWindow();
        const revision = navigationRevision;

        // Allow the parent iframe sizing observer to settle.
        let remainingFrames = 3;

        function restore() {
            if (
                revision !== navigationRevision ||
                byId("application-index").hidden
            ) {
                return;
            }

            if (--remainingFrames > 0) {
                owner.requestAnimationFrame(restore);
                return;
            }

            if (document.activeElement !== target) {
                return;
            }

            owner.scrollTo({
                left: saved.scrollX,
                top: saved.scrollY,
                behavior: "instant"
            });
        }

        owner.requestAnimationFrame(restore);
    }

    function createStatusChip(status) {
        const chip = document.createElement("span");
        chip.className = "tracking-status";
        chip.dataset.status = String(status || "").toLowerCase();
        const dot = document.createElement("span");
        dot.className = "tracking-status-dot";
        dot.setAttribute("aria-hidden", "true");
        const text = document.createElement("span");
        text.textContent = status || "—";
        chip.append(dot, text);
        return chip;
    }

    function renderApplicationIndex() {
        const statusFilter = byId("filter-status");
        const selectedStatus = statusFilter.value;

        const statuses = [...new Set(
            Object.values(applications).map(item => item.status)
        )].sort();

        statusFilter.replaceChildren(
            new Option("All statuses", ""),
            ...statuses.map(status => new Option(status, status))
        );

        statusFilter.value = statuses.includes(selectedStatus)
            ? selectedStatus : "";

        const result = queryApplications(applications, {
            scope: byId("application-scope").value,
            sortBy: byId("application-sort").value,
            direction: byId("application-direction").value,
            search: byId("application-search").value,
            status: statusFilter.value,
            employer: byId("filter-employer").value,
            from: byId("filter-from").value,
            to: byId("filter-to").value,
            pageSize: Number(byId("application-page-size").value),
            page: indexPage
        });

        indexPage = result.page;

        const rows = result.records.map(record => {
            const row = document.createElement("tr");

            function cell(label, value) {
                const td = document.createElement("td");
                td.dataset.label = label;
                td.textContent = value || "—";
                row.append(td);
                return td;
            }

            const company = cell("Company / Role", "");

            const open = document.createElement("button");
            open.type = "button";
            const identity = readApplicationDetails(record);
            const employer = document.createElement("strong");
            employer.textContent = identity.employer || record.title;
            const role = document.createElement("span");
            role.textContent = identity.role;
            open.append(employer, role);
            open.setAttribute("aria-label", record.title);
            open.className = "application-open tracking-company";
            open.dataset.applicationId = record.id;

            open.addEventListener("click", () => {
                openApplication(record.id, true);
            });

            company.replaceChildren(open);

            cell("Location", record.location);
            cell("Status", "").replaceChildren(createStatusChip(record.status));
            cell("Submission date", record.submittedOn);
            cell("Documents", record.documents.join(", "));
            cell("Next action", record.followUp.action);

            return row;
        });

        byId("application-rows").replaceChildren(...rows);

        byId("application-list-result").textContent =
            result.total
                ? `${result.total} matching applications`
                : "No matching applications.";

        byId("application-page-summary").textContent =
            `${result.from}–${result.to} of ${result.total}`;

        byId("application-page-number").textContent =
            `Page ${result.page} of ${result.totalPages}`;

        byId("application-prev").disabled = result.page <= 1;
        byId("application-next").disabled =
            result.page >= result.totalPages;


    }

    const indexFilters = [
        "application-scope",
        "application-sort",
        "application-direction",
        "application-search",
        "filter-status",
        "filter-employer",
        "filter-from",
        "filter-to",
        "application-page-size"
    ];

    for (const id of indexFilters) {
        const control = byId(id);

        control.addEventListener(
            control.tagName === "SELECT" ? "change" : "input",
            () => {
                indexPage = 1;
                renderApplicationIndex();
            }
        );
    }

    byId("clear-application-filters").addEventListener("click", () => {
        const defaults = {
            "application-page-size": "25",
            "application-scope": "active",
            "application-sort": "submittedOn",
            "application-direction": "desc"
        };

        for (const id of indexFilters) {
            byId(id).value = defaults[id] ?? "";
        }

        indexPage = 1;
        renderApplicationIndex();
    });

    byId("application-prev").addEventListener("click", () => {
        indexPage--;
        renderApplicationIndex();
    });

    byId("application-next").addEventListener("click", () => {
        indexPage++;
        renderApplicationIndex();
    });

    /* Independent document workspace */

    let documentPage = 1;

    const documentFilters = [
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

    /* Independent historical document viewer */

    let selectedHistoricalDocumentId = null;

    let documentListReturn = null;
    let historicalDocumentOrigin = "documents";

    function rememberDocumentListPosition(
        documentId,
        origin = "documents"
    ) {
        const owner = applicationScrollWindow();

        documentListReturn = {
            origin,
            documentId,
            scrollX: owner.scrollX,
            scrollY: owner.scrollY
        };
    }

    function restoreDocumentListPosition(origin = "documents") {
        const saved = documentListReturn;

        documentListReturn = null;

        if (!saved || saved.origin !== origin) {
            return false;
        }

        const workspace = byId(
            origin === "folders"
                ? "folder-index"
                : "document-index"
        );

        const button = Array.from(
            workspace.querySelectorAll(
                ".historical-document-open"
            )
        ).find(
            item => item.dataset.documentId === saved.documentId
        );

        if (!button) {
            return false;
        }

        const revision = navigationRevision;
        const owner = applicationScrollWindow();

        button.focus({ preventScroll: true });

        requestAnimationFrame(() => {
            requestAnimationFrame(() => {
                requestAnimationFrame(() => {
                    if (
                        revision !== navigationRevision ||
                        workspace.hidden ||
                        document.activeElement !== button
                    ) {
                        return;
                    }

                    owner.scrollTo({
                        left: saved.scrollX,
                        top: saved.scrollY,
                        behavior: "instant"
                    });
                });
            });
        });

        return true;
    }


    function renderHistoricalDocument() {
        const item = findHistoricalDocument(
            applications,
            selectedHistoricalDocumentId
        );

        const body = byId("historical-document-body");
        const heading = byId("historical-document-heading");
        const result = byId("historical-document-result");

        body.hidden = !item;

        byId("historical-export-result").textContent = "";

        byId("historical-document-actions").hidden =
            !item || typeof item.content !== "string";

        if (!item) {
            heading.textContent = "Document unavailable";
            result.textContent =
                "The historical document could not be found.";
            return;
        }

        const labels = {
            "resume": "Resume",
            "cover-letter": "Cover letter",
            "attachment": "Attachment"
        };

        heading.textContent =
            item.filename ||
            item.label ||
            "Historical document";

        result.textContent = "";

        const fields = {
            "historical-filename": item.filename,
            "historical-type": labels[item.type] || item.type,
            "historical-application": item.applicationTitle,
            "historical-submitted-on": item.submittedOn,
            "historical-channel": item.channel,
            "historical-material-id": item.materialId,
            "historical-submission-id": item.submissionId,
            "historical-recorded-at": item.recordedAt,
            "historical-corrects": item.corrects,
            "historical-scope": item.archived
                ? "Archived"
                : "Active"
        };

        for (const [id, value] of Object.entries(fields)) {
            byId(id).textContent =
                value == null || value === ""
                    ? "Not recorded"
                    : String(value);
        }

        byId("historical-document-content").textContent =
            typeof item.content === "string"
                ? item.content
                : "Recorded text is unavailable.";
    }

    function currentHistoricalTextExport() {
        const item = findHistoricalDocument(
            applications,
            selectedHistoricalDocumentId
        );

        return createHistoricalTextExport(item);
    }

    async function copyHistoricalContent() {
        const identity = selectedHistoricalDocumentId;
        const result = byId("historical-export-result");
        const exported = currentHistoricalTextExport();

        if (!exported) {
            result.textContent = "Recorded text is unavailable.";
            return;
        }

        if (!navigator.clipboard ||
            typeof navigator.clipboard.writeText !== "function") {

            result.textContent =
                "Clipboard access is unavailable. Select the recorded text and copy it manually.";
            return;
        }

        try {
            await navigator.clipboard.writeText(exported.content);

            if (selectedHistoricalDocumentId === identity) {
                result.textContent =
                    "Recorded document content copied.";
            }
        } catch {
            if (selectedHistoricalDocumentId === identity) {
                result.textContent =
                    "Clipboard access was denied. Select the recorded text and copy it manually.";
            }
        }
    }

    function downloadHistoricalContent() {
        const result = byId("historical-export-result");
        const exported = currentHistoricalTextExport();

        if (!exported) {
            result.textContent = "Recorded text is unavailable.";
            return;
        }

        let url = null;
        let link = null;

        try {
            const blob = new Blob(
                [exported.content],
                {
                    type: exported.mimeType,
                    endings: "transparent"
                }
            );

            url = URL.createObjectURL(blob);

            link = document.createElement("a");
            link.href = url;
            link.download = exported.filename;
            link.hidden = true;

            document.body.append(link);
            link.click();

            result.textContent =
                "Text download requested: " + exported.filename;

        } catch {
            result.textContent =
                "The recorded text could not be exported.";

        } finally {
            if (link) {
                link.remove();
            }

            if (url) {
                const temporaryUrl = url;

                setTimeout(() => {
                    URL.revokeObjectURL(temporaryUrl);
                }, 1000);
            }
        }
    }

    byId("historical-copy-content").addEventListener(
        "click",
        copyHistoricalContent
    );

    byId("historical-download-content").addEventListener(
        "click",
        downloadHistoricalContent
    );

    function openHistoricalDocument(documentId) {
        window.applicationPreviewNavigate(() => {
            historicalDocumentOrigin =
                !byId("folder-index").hidden
                    ? "folders"
                    : "documents";

            const originWorkspace = byId(
                historicalDocumentOrigin === "folders"
                    ? "folder-index"
                    : "document-index"
            );

            if (!originWorkspace.hidden) {
                rememberDocumentListPosition(
                    documentId,
                    historicalDocumentOrigin
                );
            } else {
                documentListReturn = null;
            }

            selectedHistoricalDocumentId = documentId;
            showApplicationView("historical-document");
        });
    }

    byId("back-to-documents").addEventListener("click", () => {
        navigateApplicationView(historicalDocumentOrigin);
    });

    byId("historical-open-application").addEventListener(
        "click",
        () => {
            const item = findHistoricalDocument(
                applications,
                selectedHistoricalDocumentId
            );

            if (item) {
                openApplication(item.applicationId);
            }
        }
    );


    let activeFolderPath = [];
    let activeFolderSubmission = null;
    let folderPage = 1;

    function folderSegmentLabel(segment, depth) {
        if (segment == null || segment === "") {
            return [
                "Unknown year",
                "Unknown month",
                "Unknown day",
                "Unknown employer",
                "Unknown position"
            ][depth] ?? "Not recorded";
        }

        if (depth === 1) {
            const month = Number(segment);

            if (month >= 1 && month <= 12) {
                const label = new Intl.DateTimeFormat("en", {
                    month: "long",
                    timeZone: "UTC"
                }).format(
                    new Date(Date.UTC(2026, month - 1, 1))
                );

                return `${segment} - ${label}`;
            }
        }

        return String(segment);
    }

    function folderButton(label, action, className = "") {
        const button = document.createElement("button");

        button.type = "button";
        button.textContent = label;
        button.className = className;

        button.addEventListener("click", action);

        return button;
    }

    function navigateFolderPath(path, submissionId = null) {
        activeFolderPath = [...path];
        activeFolderSubmission = submissionId;
        folderPage = 1;

        renderFolderIndex();

        byId("folder-heading").focus();
    }

    function renderFolderBreadcrumb() {
        const breadcrumb = byId("folder-breadcrumb");

        const root = folderButton(
            "Submission folders",
            () => navigateFolderPath([]),
            "folder-crumb"
        );

        root.id = "folder-root";

        if (
            activeFolderPath.length === 0 &&
            activeFolderSubmission === null
        ) {
            root.setAttribute("aria-current", "location");
        }

        breadcrumb.replaceChildren(root);

        activeFolderPath.forEach((segment, index) => {
            const button = folderButton(
                folderSegmentLabel(segment, index),
                () => navigateFolderPath(
                    activeFolderPath.slice(0, index + 1)
                ),
                "folder-crumb"
            );

            if (
                index === activeFolderPath.length - 1 &&
                activeFolderSubmission === null
            ) {
                button.setAttribute(
                    "aria-current", "location"
                );
            }

            breadcrumb.append(button);
        });

        if (activeFolderSubmission !== null) {
            const current = document.createElement("span");

            current.textContent = "Recorded submission";
            current.setAttribute("aria-current", "location");

            breadcrumb.append(current);
        }

        byId("folder-parent").hidden =
            activeFolderPath.length === 0 &&
            activeFolderSubmission === null;
    }

    function readFolderFilters() {
        return {
            search: byId("folder-search").value,
            scope: byId("folder-scope").value,
            documentType: byId("folder-document-type").value,
            channel: byId("folder-channel").value,
            dateFrom: byId("folder-from").value,
            dateTo: byId("folder-to").value,
            unpaginated: true
        };
    }

    function refreshFolderChannels() {
        const select = byId("folder-channel");
        const previous = select.value;

        const inventory = projectSubmissionFolders(
            applications
        );

        const channels = [...new Set(
            inventory
                .map(item => item.channel)
                .filter(Boolean)
        )].sort((a, b) => a.localeCompare(b));

        select.replaceChildren(
            new Option("All channels", "all")
        );

        for (const channel of channels) {
            select.append(
                new Option(channel, channel)
            );
        }

        select.value = channels.includes(previous)
            ? previous
            : "all";
    }

    function resetFolderLocation() {
        activeFolderPath = [];
        activeFolderSubmission = null;
        folderPage = 1;

        renderFolderIndex();
    }

    let followUpPage = 1;
    let followUpListReturn = null;

    function rememberFollowUpListPosition(applicationId) {
        const owner = applicationScrollWindow();

        followUpListReturn = {
            applicationId,
            scrollX: owner.scrollX,
            scrollY: owner.scrollY
        };
    }

    function restoreFollowUpListPosition() {
        const saved = followUpListReturn;

        followUpListReturn = null;

        const workspace = byId("followup-index");

        const target = saved
            ? Array.from(
                workspace.querySelectorAll(".followup-open")
            ).find(button =>
                button.dataset.applicationId === saved.applicationId
            )
            : null;

        if (!target) {
            byId("followup-heading").focus();
            return;
        }

        const owner = applicationScrollWindow();
        const revision = navigationRevision;

        target.focus({ preventScroll: true });

        let remainingFrames = 3;

        function restore() {
            if (
                revision !== navigationRevision ||
                workspace.hidden ||
                document.activeElement !== target
            ) {
                return;
            }

            if (--remainingFrames > 0) {
                owner.requestAnimationFrame(restore);
                return;
            }

            owner.scrollTo({
                left: saved.scrollX,
                top: saved.scrollY,
                behavior: "instant"
            });
        }

        owner.requestAnimationFrame(restore);
    }

    const followUpCategoryLabels = {
        overdue: "Overdue",
        today: "Due today",
        upcoming: "Next 7 days",
        later: "Later",
        unscheduled: "Unscheduled",
        archived: "Archived"
    };

    const followUpFilterDefaults = {
        "followup-search": "",
        "followup-scope": "active",
        "followup-category": "all",
        "followup-status": "all",
        "followup-zone": "all",
        "followup-from": "",
        "followup-to": "",
        "followup-sort": "priority",
        "followup-direction": "asc"
    };

    function readFollowUpFilters() {
        return {
            search: byId("followup-search").value,
            scope: byId("followup-scope").value,
            category: byId("followup-category").value,
            status: byId("followup-status").value,
            zone: byId("followup-zone").value,
            dateFrom: byId("followup-from").value,
            dateTo: byId("followup-to").value,
            sort: byId("followup-sort").value,
            direction: byId("followup-direction").value,
            page: followUpPage,
            pageSize: Number(byId("followup-page-size").value)
        };
    }

    function appendFollowUpCell(row, label, content) {
        const cell = document.createElement("td");

        cell.dataset.label = label;

        if (typeof content === "string") {
            cell.textContent = content;
        } else {
            cell.append(content);
        }

        row.append(cell);

        return cell;
    }

    function renderFollowUpIndex() {
        const filters = readFollowUpFilters();

        const invalidRange = Boolean(
            filters.dateFrom &&
            filters.dateTo &&
            filters.dateFrom > filters.dateTo
        );

        for (const id of ["followup-from", "followup-to"]) {
            if (invalidRange) {
                byId(id).setAttribute("aria-invalid", "true");
            } else {
                byId(id).removeAttribute("aria-invalid");
            }
        }

        const result = queryFollowUps(applications, filters);

        followUpPage = result.page;

        for (const key of [
            "active",
            "overdue",
            "today",
            "upcoming",
            "later",
            "unscheduled"
        ]) {
            byId(`followup-${key}-total`).textContent =
                String(result.metrics[key]);
        }

        const rows = byId("followup-rows");

        rows.replaceChildren();

        for (const item of result.items) {
            const row = document.createElement("tr");

            row.dataset.applicationId = item.applicationId;
            row.dataset.category = item.category;

            const application = document.createElement("div");

            const title = document.createElement("strong");

            title.textContent = item.role || item.title;

            const employer = document.createElement("div");

            employer.textContent = item.employer || "Unknown employer";

            application.append(title, employer);

            appendFollowUpCell(row, "Application", application);

            appendFollowUpCell(
                row,
                "Next action",
                item.action || "No action specified"
            );

            const due = document.createElement("div");

            const date = document.createElement("div");

            date.textContent = item.date || "Not scheduled";

            const zone = document.createElement("small");

            zone.textContent = item.zone || "";

            due.append(date, zone);

            appendFollowUpCell(row, "Due date", due);

            const priority = document.createElement("span");

            priority.className = "followup-priority";
            priority.dataset.priority = item.category;

            priority.textContent =
                followUpCategoryLabels[item.category] || item.category;

            appendFollowUpCell(row, "Priority", priority);

            appendFollowUpCell(
                row,
                "Status",
                createStatusChip(item.status)
            );

            const open = document.createElement("button");

            open.type = "button";
            open.className = "followup-open application-open";
            open.dataset.applicationId = item.applicationId;

            open.textContent = item.archived
                ? "View application"
                : "Open application";

            open.setAttribute(
                "aria-label",
                `${open.textContent}: ${item.title}`
            );

            open.addEventListener("click", () => {
                openApplication(item.applicationId, false, true);
            });

            appendFollowUpCell(row, "Actions", open);

            rows.append(row);
        }

        if (!result.items.length) {
            const row = document.createElement("tr");

            const cell = document.createElement("td");

            cell.colSpan = 6;
            cell.className = "followup-empty";

            cell.textContent = invalidRange
                ? "The start date must not be after the end date."
                : "No follow-ups match the selected filters.";

            row.append(cell);
            rows.append(row);
        }

        byId("followup-list-result").textContent = invalidRange
            ? "Invalid due-date range."
            : `${result.total} matching follow-ups.`;

        const first = result.total
            ? (result.page - 1) * result.pageSize + 1
            : 0;

        const last = result.total
            ? first + result.items.length - 1
            : 0;

        byId("followup-page-summary").textContent =
            `Showing ${first}-${last} of ${result.total}`;

        byId("followup-page-number").textContent =
            `${result.page} / ${result.totalPages}`;

        byId("followup-prev").disabled =
            !result.hasPrevious;

        byId("followup-next").disabled =
            !result.hasNext;
    }

    for (const id of Object.keys(followUpFilterDefaults)) {
        const control = byId(id);

        control.addEventListener(
            id === "followup-search" ? "input" : "change",
            () => {
                followUpPage = 1;
                renderFollowUpIndex();
            }
        );
    }

    byId("clear-followup-filters").addEventListener("click", () => {
        for (const [id, value] of Object.entries(followUpFilterDefaults)) {
            byId(id).value = value;
        }

        followUpPage = 1;

        renderFollowUpIndex();

        byId("followup-search").focus();
    });

    byId("followup-page-size").addEventListener("change", () => {
        followUpPage = 1;
        renderFollowUpIndex();
    });

    byId("followup-prev").addEventListener("click", () => {
        followUpPage--;
        renderFollowUpIndex();
    });

    byId("followup-next").addEventListener("click", () => {
        followUpPage++;
        renderFollowUpIndex();
    });

    function renderFolderIndex() {
        refreshFolderChannels();

        const filters = readFolderFilters();

        const invalidRange = Boolean(
            filters.dateFrom &&
            filters.dateTo &&
            filters.dateFrom > filters.dateTo
        );

        for (const id of ["folder-from", "folder-to"]) {
            byId(id).setAttribute(
                "aria-invalid",
                String(invalidRange)
            );
        }

        const result = querySubmissionFolders(
            applications,
            filters
        );

        byId("folder-submission-total").textContent =
            String(result.total);

        byId("folder-path-total").textContent =
            String(new Set(
                result.items.map(item => item.folderId)
            ).size);

        byId("folder-document-total").textContent =
            String(result.items.reduce(
                (total, item) => total + item.documents.length,
                0
            ));

        const selected = result.items.find(
            item => item.id === activeFolderSubmission
        );

        if (activeFolderSubmission !== null && !selected) {
            activeFolderSubmission = null;
        }

        const entries = selected
            ? selected.documents.map(item => ({
                kind: "document",
                id: item.id,
                document: item
            }))
            : buildFolderEntries(
                result.items,
                activeFolderPath
            );

        const page = paginateFolderEntries(entries, {
            page: folderPage,
            pageSize: byId("folder-page-size").value
        });

        folderPage = page.page;

        renderFolderBreadcrumb();

        const container = byId("folder-entries");

        container.replaceChildren();

        for (const entry of page.items) {
            const row = document.createElement("article");

            row.className = "folder-entry";
            row.dataset.entryId = entry.id;
            row.dataset.entryKind = entry.kind;

            const metadata = document.createElement("p");

            if (entry.kind === "folder") {
                row.append(folderButton(
                    folderSegmentLabel(
                        entry.segment,
                        activeFolderPath.length
                    ),
                    () => navigateFolderPath(entry.path),
                    "folder-entry-open"
                ));

                metadata.textContent =
                    `${entry.submissionCount} submissions | ` +
                    `${entry.documentCount} documents`;

            } else if (entry.kind === "submission") {
                const submission = entry.submission;

                row.append(folderButton(
                    `${entry.label} - ${submission.applicationId}`,
                    () => navigateFolderPath(
                        activeFolderPath,
                        entry.id
                    ),
                    "folder-entry-open"
                ));

                metadata.textContent = [
                    submission.submittedOn ?? "Date not recorded",
                    submission.channel ?? "Channel not recorded",
                    submission.archived ? "Archived" : "Active",
                    `${entry.documentCount} documents`,
                    submission.corrects == null
                        ? ""
                        : `Corrects #${submission.corrects}`
                ].filter(Boolean).join(" | ");

            } else {
                const item = entry.document;

                const filename = document.createElement("button");

                filename.type = "button";
                filename.className =
                    "folder-entry-open historical-document-open";

                filename.dataset.documentId = item.id;

                filename.textContent =
                    item.filename ||
                    item.label ||
                    "Historical document";

                filename.addEventListener("click", () => {
                    openHistoricalDocument(item.id);
                });

                row.append(filename);

                metadata.textContent =
                    `${item.type} | Recorded document`;
            }

            row.append(metadata);
            container.append(row);
        }

        if (page.total === 0) {
            const empty = document.createElement("p");

            empty.textContent =
                "No recorded entries in this folder.";

            container.append(empty);
        }

        byId("folder-result").textContent = invalidRange
            ? "The starting date must not exceed the ending date."
            : `${page.total} entries in the current folder. ` +
              `${result.total} matching submissions.`;

        const first = page.total === 0
            ? 0
            : (page.page - 1) * page.pageSize + 1;

        const last = Math.min(
            page.page * page.pageSize,
            page.total
        );

        byId("folder-page-summary").textContent =
            `${first}-${last} of ${page.total} entries`;

        byId("folder-page-number").textContent =
            `${page.page} / ${page.totalPages}`;

        byId("folder-prev").disabled = !page.hasPrevious;
        byId("folder-next").disabled = !page.hasNext;
    }

    byId("folder-search").addEventListener(
        "input",
        resetFolderLocation
    );

    for (const id of [
        "folder-scope",
        "folder-document-type",
        "folder-channel",
        "folder-from",
        "folder-to"
    ]) {
        byId(id).addEventListener(
            "change",
            resetFolderLocation
        );
    }

    byId("clear-folder-filters").addEventListener(
        "click",
        () => {
            byId("folder-search").value = "";
            byId("folder-scope").value = "all";
            byId("folder-document-type").value = "all";
            byId("folder-channel").value = "all";
            byId("folder-from").value = "";
            byId("folder-to").value = "";

            resetFolderLocation();

            byId("folder-search").focus();
        }
    );

    byId("folder-parent").addEventListener("click", () => {
        if (activeFolderSubmission !== null) {
            navigateFolderPath(activeFolderPath);
        } else {
            navigateFolderPath(
                activeFolderPath.slice(0, -1)
            );
        }
    });

    byId("folder-page-size").addEventListener("change", () => {
        folderPage = 1;
        renderFolderIndex();
    });

    byId("folder-prev").addEventListener("click", () => {
        folderPage -= 1;
        renderFolderIndex();
    });

    byId("folder-next").addEventListener("click", () => {
        folderPage += 1;
        renderFolderIndex();
    });


    function renderDocumentIndex() {
        const inventory = projectDocumentInventory(applications);

        const archivedCount = inventory.filter(
            item => item.archived
        ).length;

        byId("document-total").textContent =
            String(inventory.length);

        byId("document-active-total").textContent =
            String(inventory.length - archivedCount);

        byId("document-archive-total").textContent =
            String(archivedCount);

        const channelFilter = byId("document-channel");
        const selectedChannel = channelFilter.value;

        const channels = [...new Set(
            inventory.map(item => item.channel).filter(Boolean)
        )].sort();

        channelFilter.replaceChildren(
            new Option("All channels", ""),
            ...channels.map(value => new Option(value, value))
        );

        channelFilter.value = channels.includes(selectedChannel)
            ? selectedChannel
            : "";

        const result = queryDocuments(applications, {
            search: byId("document-search").value,
            type: byId("document-type").value,
            scope: byId("document-scope").value,
            channel: channelFilter.value,
            dateFrom: byId("document-from").value,
            dateTo: byId("document-to").value,
            sortBy: byId("document-sort").value,
            direction: byId("document-direction").value,
            pageSize: Number(byId("document-page-size").value),
            page: documentPage
        });

        documentPage = result.page;

        const typeLabels = {
            "resume": "Resume",
            "cover-letter": "Cover letter",
            "attachment": "Attachment"
        };

        const rows = result.items.map(item => {
            const row = document.createElement("tr");

            row.dataset.documentId = item.id;

            function cell(label, value) {
                const td = document.createElement("td");
                td.dataset.label = label;
                td.textContent = value || "Not recorded";
                row.append(td);
                return td;
            }

            const documentCell = cell("Document", "");

            const documentOpen = document.createElement("button");

            documentOpen.type = "button";
            documentOpen.className = "application-open historical-document-open";
            documentOpen.dataset.documentId = item.id;

            documentOpen.textContent =
                item.filename ||
                item.label ||
                item.materialId ||
                "Historical document";

            documentOpen.addEventListener("click", () => {
                openHistoricalDocument(item.id);
            });

            documentCell.replaceChildren(documentOpen);

            cell("Type", typeLabels[item.type] || item.type);

            const applicationCell = cell("Application", "");

            const open = document.createElement("button");

            open.type = "button";
            open.className = "application-open";
            open.textContent =
                item.applicationTitle || item.applicationId;

            open.addEventListener("click", () => {
                openApplication(item.applicationId);
            });

            applicationCell.replaceChildren(open);

            cell("Submitted on", item.submittedOn);
            cell("Channel", item.channel);
            cell("Scope", item.archived ? "Archived" : "Active");

            return row;
        });

        byId("document-rows").replaceChildren(...rows);

        byId("document-list-result").textContent =
            result.total
                ? `${result.total} matching documents`
                : "No matching documents.";

        const first = result.total
            ? (result.page - 1) * result.pageSize + 1
            : 0;

        const last = Math.min(
            result.total,
            result.page * result.pageSize
        );

        byId("document-page-summary").textContent =
            `${first}-${last} of ${result.total}`;

        byId("document-page-number").textContent =
            `Page ${result.page} of ${result.totalPages}`;

        byId("document-prev").disabled = !result.hasPrevious;
        byId("document-next").disabled = !result.hasNext;
    }

    for (const id of documentFilters) {
        const control = byId(id);

        control.addEventListener(
            control.tagName === "SELECT" ? "change" : "input",
            () => {
                documentPage = 1;
                renderDocumentIndex();
            }
        );
    }

    byId("clear-document-filters").addEventListener("click", () => {
        const defaults = {
            "document-scope": "all",
            "document-sort": "submittedOn",
            "document-direction": "desc",
            "document-page-size": "25"
        };

        for (const id of documentFilters) {
            byId(id).value = defaults[id] ?? "";
        }

        documentPage = 1;
        renderDocumentIndex();
    });

    byId("document-prev").addEventListener("click", () => {
        documentPage--;
        renderDocumentIndex();
    });

    byId("document-next").addEventListener("click", () => {
        documentPage++;
        renderDocumentIndex();
    });

    function renderSummary() {
        const application = current();
        const { action, date, zone } = application.followUp;
        const followUp = [action, date ? `${date} (${zone})` : ""].filter(Boolean).join(" · ");
        byId("job").textContent = application.title;
        byId("snapshot").textContent = `Status: ${application.status} · Next: ${followUp || "None recorded"}`;
        byId("archive-note").hidden = !application.archived;
        reportDashboard();
    }

    function renderLifecycle() {
        const projection = projectLifecycle(current());

        byId("lifecycle-current-status").textContent =
            projection.currentStatus;

        byId("lifecycle-event-count").textContent =
            `${projection.eventCount} recorded progress ` +
            (projection.eventCount === 1 ? "event" : "events");

        byId("lifecycle-archive-note").hidden =
            !projection.archived;

        byId("lifecycle-closed-note").hidden =
            !projection.closed;

        const descriptions = {
            current: "Current status",
            recorded: "Previously recorded",
            possible: "Possible stage",
            unrecorded: "Not recorded",
            alternative: projection.closed
                ? "Other outcome"
                : "Alternative outcome"
        };

        const symbols = {
            current: "●",
            recorded: "✓",
            possible: "○",
            unrecorded: "–",
            alternative: "◇"
        };

        function createStage(stage) {
            const item = document.createElement("li");

            item.className = "lifecycle-stage";
            item.dataset.stage = stage.name;
            item.dataset.state = stage.state;

            if (stage.state === "current") {
                item.setAttribute("aria-current", "step");
            }

            const marker = document.createElement("span");

            marker.className = "lifecycle-marker";
            marker.setAttribute("aria-hidden", "true");
            marker.textContent = symbols[stage.state];

            const content = document.createElement("div");
            content.className = "lifecycle-stage-content";

            const title = document.createElement("strong");
            title.textContent = stage.name;

            const description = document.createElement("span");
            description.className = "lifecycle-stage-description";
            description.textContent = descriptions[stage.state];

            content.append(title, description);

            if (stage.eventCount > 0) {
                const metadata = document.createElement("small");

                metadata.className = "lifecycle-stage-metadata";

                metadata.textContent =
                    `${stage.eventCount} recorded ` +
                    (stage.eventCount === 1 ? "entry" : "entries");

                content.append(metadata);
            }

            if (stage.lastRecordedAt) {
                const time = document.createElement("time");

                time.className = "lifecycle-stage-metadata";
                time.dateTime = stage.lastRecordedAt;

                time.textContent =
                    "Last entry: " +
                    dateFormat.format(new Date(stage.lastRecordedAt)) +
                    " UTC";

                content.append(time);
            }

            item.append(marker, content);

            return item;
        }

        byId("lifecycle-main-stages").replaceChildren(
            ...projection.stages
                .filter(stage => !stage.alternative)
                .map(createStage)
        );

        byId("lifecycle-alternative-stages").replaceChildren(
            ...projection.stages
                .filter(stage => stage.alternative)
                .map(createStage)
        );
    }

    function renderHistory() {
        renderLifecycle();
        const history = current().history;
        byId("history-empty").hidden = history.length > 0;
        byId("history").replaceChildren(...history.toReversed().map(event => {
            const row = document.createElement("li");
            const when = dateFormat.format(new Date(event.recordedAt));
            row.textContent = `${event.from} → ${event.to} · ${when} UTC · ${event.actor}`
                + (event.reason ? ` · ${event.reason}` : "");
            return row;
        }));
    }

    function loadApplication() {
        const application = current();
        displayedApplication = selectedApplicationId;
        byId('archive-review').hidden = true;
        byId('archive-result').textContent = '';
        byId('archive-application').textContent = application.archived ? 'Review restore' : 'Review archive';
        byId('details-fields').disabled = application.archived;
        byId('application-notes-fields').disabled = application.archived;
        populateJobDetails(application);
        populateApplicationNotes(application);
        byId('details-result').textContent = '';
        byId('notes-result').textContent = '';
        byId("follow-fields").disabled = application.archived;
        byId("progress-fields").disabled = application.archived;
        byId("action").value = application.followUp.action;
        byId("date").value = application.followUp.date;
        byId("zone").value = application.followUp.zone;
        status.value = application.status;
        byId("reason").value = "";
        byId("follow-result").textContent = "";
        clearFollowUpErrors();
        byId("progress-result").textContent = "";
        byId("capture-result").textContent = application.pendingCapture
            ? "Outcome unknown. Check the original capture before retrying." : "";
        byId("capture-form").reset();
        clearReview();
        renderCapture();
        renderSummary();
        renderHistory();
        updateSaveState();
    }

    function readFollowUp() {
        return {
            action: byId("action").value,
            date: byId("date").value,
            zone: byId("zone").value
        };
    }

    function currentFollowUpErrors() {
        const errors = followUpFieldErrors(readFollowUp());

        if (!byId("date").validity.valid) {
            errors.date = "Enter a valid follow-up date.";
        }

        return errors;
    }

    function renderFollowUpFieldError(key, message) {
        const field = byId(key);
        const error = byId("follow-" + key + "-error");

        if (message) {
            field.setAttribute("aria-invalid", "true");
            error.textContent = message;
            error.hidden = false;
        } else {
            field.removeAttribute("aria-invalid");
            error.textContent = "";
            error.hidden = true;
        }
    }

    function clearFollowUpErrors() {
        for (const key of ["date", "zone"]) {
            renderFollowUpFieldError(key);
        }
        byId("action").removeAttribute("aria-invalid");
    }

    function refreshFollowUpError(key) {
        const error = byId("follow-" + key + "-error");

        if (error.hidden) return;

        const errors = currentFollowUpErrors();

        renderFollowUpFieldError(key, errors[key]);
    }

    for (const key of ["date", "zone"]) {
        for (const eventName of ["input", "change"]) {
            byId(key).addEventListener(eventName, () => {
                refreshFollowUpError(key);
                byId("follow-result").textContent = "";
            });
        }
    }

    byId("action").addEventListener("input", () => {
        byId("follow-result").textContent = "";

        if (byId("action").hasAttribute("aria-invalid")) {
            const message = currentFollowUpErrors().action;

            if (message) {
                byId("follow-result").textContent = message;
            } else {
                byId("action").removeAttribute("aria-invalid");
            }
        }
    });

    byId("follow-form").noValidate = true;

    byId("follow-form").addEventListener("submit", event => {
        event.preventDefault();

        const application = current();

        if (application.archived) return;

        byId("follow-result").textContent = "";

        const errors = currentFollowUpErrors();

        for (const key of ["date", "zone"]) {
            renderFollowUpFieldError(key, errors[key]);
        }

        if (errors.action) {
            byId("action").setAttribute("aria-invalid", "true");
            byId("follow-result").textContent = errors.action;
        } else {
            byId("action").removeAttribute("aria-invalid");
        }

        const firstInvalid = ["action", "date", "zone"]
            .find(key => errors[key]);

        if (firstInvalid) {
            byId(firstInvalid).focus();
            return;
        }

        const next = saveFollowUp(application, readFollowUp());

        if (next === application) {
            byId("follow-result").textContent =
                "Follow-up was not saved. Review the entered values.";
            return;
        }

        applications[selectedApplicationId] = next;

        renderSummary();

        byId("follow-result").textContent =
            "Follow-up saved in this demo only. No reminder was scheduled.";

        updateSaveState();
    });

    byId("progress-form").addEventListener("submit", event => {
        event.preventDefault();
        const application = current();
        const next = recordProgress(application, status.value, byId("reason").value, new Date().toISOString());
        if (next === application) return;
        applications[selectedApplicationId] = next;
        byId("reason").value = "";
        renderSummary();
        renderHistory();
        byId("progress-result").textContent = "Status recorded in this demo only. No application was sent.";
        updateSaveState();
    });

    byId("theme").addEventListener("click", event => {
        const dark = document.documentElement.dataset.theme !== "dark";
        document.documentElement.dataset.theme = dark ? "dark" : "light";
        event.currentTarget.textContent = dark ? "Light mode" : "Dark mode";
        event.currentTarget.setAttribute("aria-pressed", String(dark));
        workspace?.themeChanged?.(dark ? 'dark' : 'light');
    });

    let archiveReview = null;
    function hasUnsavedApplicationEdits() {
        const application = applications[displayedApplication];
        const savedDetails = readApplicationDetails(application);
        const editedDetails = readJobDetailsForm();

        return editedDetails.role.trim() !== savedDetails.role
            || editedDetails.employer.trim() !== savedDetails.employer
            || editedDetails.location.trim() !== savedDetails.location
            || byId('application-notes').value.trim() !== savedDetails.notes
            || byId('action').value.trim() !== application.followUp.action
            || byId('date').value !== application.followUp.date
            || byId('zone').value !== application.followUp.zone
            || status.value !== application.status
            || byId('reason').value.trim() !== '';
    }
    function updateSaveState() {
        byId('application-save-state').textContent = hasUnsavedApplicationEdits()
            ? 'Unsaved application edits. Save each changed section before leaving.'
            : 'All application edits saved in this demo.';
    }
    for (const id of ['application-role','application-employer','application-location','application-notes','action','date','zone','status','reason']) {
        byId(id).addEventListener('input', updateSaveState);
        byId(id).addEventListener('change', updateSaveState);
    }
    window.applicationPreviewNavigate = action => {
        if (!hasUnsavedApplicationEdits()) { action(); return; }
        pendingNavigation = action;
        leaveOrigin = document.activeElement;
        byId('application-leave-review').hidden = false;
        byId('application-stay').focus();
    };
    byId('application-stay').addEventListener('click', () => {
        pendingNavigation = null; byId('application-leave-review').hidden = true;
        leaveOrigin?.focus();
    });
    byId('application-discard').addEventListener('click', () => {
        const action = pendingNavigation; pendingNavigation = null;
        byId('application-leave-review').hidden = true;
        selectedApplicationId = displayedApplication;
        loadApplication();
        action?.();
    });
    function readJobDetailsForm() {
        return {
            role: byId('application-role').value,
            employer: byId('application-employer').value,
            location: byId('application-location').value
        };
    }

    function populateJobDetails(application) {
        const details = readApplicationDetails(application);

        for (const key of ['role', 'employer', 'location']) {
            const field = byId('application-' + key);
            field.value = details[key];
            field.removeAttribute('aria-invalid');
        }
    }

    function populateApplicationNotes(application) {
        const field = byId('application-notes');
        field.value = readApplicationDetails(application).notes;
        field.removeAttribute('aria-invalid');
    }

    byId('cancel-details').addEventListener('click', () => {
        populateJobDetails(current());
        byId('details-result').textContent =
            'Unsaved detail edits discarded.';
        byId('application-role').focus();
        updateSaveState();
    });

    byId('application-details').addEventListener('submit', event => {
        event.preventDefault();

        const previous = current();
        const details = readJobDetailsForm();
        const limits = {
            role: 100,
            employer: 100,
            location: 160
        };

        const errors = [];

        for (const [key, limit] of Object.entries(limits)) {
            const field = byId('application-' + key);
            const value = details[key].trim();

            field.removeAttribute('aria-invalid');

            if (
                (key !== 'location' && !value) ||
                value.length > limit
            ) {
                field.setAttribute('aria-invalid', 'true');
                errors.push(field);
            }
        }

        if (errors.length) {
            byId('details-result').textContent =
                'Enter a valid job title, company and optional location.';
            errors[0].focus();
            return;
        }

        const next = updateApplicationDetails(previous, details);

        if (next === previous) {
            byId('details-result').textContent =
                'Application details could not be saved. Archived applications cannot be edited.';
            return;
        }

        applications[selectedApplicationId] = next;

        populateJobDetails(next);
        clearReview();
        renderSummary();

        byId('details-result').textContent =
            'Sample details saved. Earlier submitted-material records keep their original context.';

        updateSaveState();
    });

    byId('cancel-notes').addEventListener('click', () => {
        populateApplicationNotes(current());

        byId('notes-result').textContent =
            'Unsaved note edits discarded.';

        byId('application-notes').focus();
        updateSaveState();
    });

    byId('application-notes-form').addEventListener('submit', event => {
        event.preventDefault();

        const previous = current();
        const field = byId('application-notes');

        field.removeAttribute('aria-invalid');

        if (field.value.trim().length > 10000) {
            field.setAttribute('aria-invalid', 'true');

            byId('notes-result').textContent =
                'Notes must not exceed 10,000 characters.';

            field.focus();
            return;
        }

        const next = updateApplicationDetails(previous, {
            notes: field.value
        });

        if (next === previous) {
            byId('notes-result').textContent =
                'Notes could not be saved. Archived applications cannot be edited.';
            return;
        }

        applications[selectedApplicationId] = next;
        populateApplicationNotes(next);

        byId('notes-result').textContent =
            'Sample notes saved.';

        updateSaveState();
    });

    function reviewArchive() {
        const application = current();
        if (application.pendingCapture) {
            byId('archive-result').textContent = 'Check the unknown material capture before archiving this application.';
            byId('archive-result').focus();
            return;
        }
        archiveReview = { id:selectedApplicationId, archived:!application.archived };
        byId('archive-consequence').textContent = application.archived
            ? 'Restore ' + application.title + ' to active tracking. All earlier material and progress history is retained.'
            : 'Archive ' + application.title + '. Editing becomes unavailable, but exact material and progress history remain readable. Nothing is deleted or sent.';
        byId('archive-review').hidden = false;
        byId('confirm-archive').focus();
    }
    byId('archive-application').addEventListener('click', () => window.applicationPreviewNavigate(reviewArchive));
    byId('cancel-archive').addEventListener('click', () => {
        archiveReview = null; byId('archive-review').hidden = true; byId('archive-application').focus();
    });
    byId('confirm-archive').addEventListener('click', () => {
        if (!archiveReview || archiveReview.id !== selectedApplicationId) return;
        const review = archiveReview; archiveReview = null;
        const previous = current();
        applications[selectedApplicationId] = setArchived(previous, review.archived);
        loadApplication();
        byId('archive-result').textContent = applications[selectedApplicationId] === previous
            ? 'The record could not change. Check pending material capture first.'
            : review.archived ? 'Sample application archived. History is retained.' : 'Sample application restored to active tracking.';
        byId('archive-result').focus();
    });
    /* Independent application detail navigation */

    let activeDetailPanel = "overview";

    function showApplicationDetailPanel(view, focus = true) {
        const panels = Array.from(
            document.querySelectorAll("[data-detail-panel]")
        );

        const links = Array.from(
            document.querySelectorAll("[data-detail-view]")
        );

        const destination = links.find(
            link => link.dataset.detailView === view && !link.hidden
        );

        if (!destination) {
            return false;
        }

        activeDetailPanel = view;

        for (const panel of panels) {
            panel.hidden = panel.dataset.detailPanel !== view;
        }

        for (const link of links) {
            if (link.dataset.detailView === view) {
                link.setAttribute("aria-current", "page");
            } else {
                link.removeAttribute("aria-current");
            }
        }

        byId("application-detail-view").dataset.activePanel = view;

        if (focus) {
            const heading = byId(
                destination.getAttribute("href").slice(1)
            );

            if (heading) {
                heading.setAttribute("tabindex", "-1");
                heading.focus();
            }
        }

        return true;
    }

    function navigateApplicationDetailPanel(view) {
        if (view === activeDetailPanel) {
            return;
        }

        window.applicationPreviewNavigate(() => {
            showApplicationDetailPanel(view);
        });
    }

    document.querySelectorAll("[data-detail-view]").forEach(link => {
        link.addEventListener("click", event => {
            event.preventDefault();

            navigateApplicationDetailPanel(
                link.dataset.detailView
            );
        });
    });

    function showApplicationView(view, focus = true) {

        if (view === "detail") {
            showApplicationDetailPanel("overview", false);
        }
        navigationRevision++;
        byId("application-index").hidden = view !== "list";
        byId("document-index").hidden = view !== "documents";
        byId("folder-index").hidden = view !== "folders";
        byId("followup-index").hidden = view !== "followups";

        if (view !== "detail" && view !== "followups") {
            followUpListReturn = null;
        }
        byId("historical-document-view").hidden = view !== "historical-document";

        if (
            view !== "documents" &&
            view !== "folders" &&
            view !== "historical-document"
        ) {
            documentListReturn = null;
        }
        byId("application-create-view").hidden = view !== "create";
        byId("application-detail-view").hidden = view !== "detail";

        byId("show-applications").removeAttribute("aria-current");
        byId("show-new-application").removeAttribute("aria-current");
        byId("show-documents").removeAttribute("aria-current");
        byId("show-folders").removeAttribute("aria-current");
        byId("show-followups").removeAttribute("aria-current");

        if (view === "followups") {
            applicationListReturn = null;

            byId("show-followups").setAttribute(
                "aria-current", "page"
            );

            renderFollowUpIndex();

            if (focus) {
                restoreFollowUpListPosition();
            } else {
                followUpListReturn = null;
            }
        }

        if (view === "list") {
            byId("show-applications").setAttribute("aria-current", "page");
            renderApplicationIndex();

            if (focus) {
                restoreApplicationListPosition();
            }
        }

        if (view === "historical-document") {
            applicationListReturn = null;

            const fromFolders =
                historicalDocumentOrigin === "folders";

            byId(
                fromFolders ? "show-folders" : "show-documents"
            ).setAttribute("aria-current", "page");

            byId("back-to-documents").textContent =
                fromFolders
                    ? "Back to submission folders"
                    : "Back to documents";

            renderHistoricalDocument();

            if (focus) {
                byId("historical-document-heading").focus();
            }
        }

        if (view === "folders") {
            applicationListReturn = null;

            byId("show-folders").setAttribute(
                "aria-current", "page"
            );

            renderFolderIndex();

            if (focus) {
                if (!restoreDocumentListPosition("folders")) {
                    byId("folder-heading").focus();
                }
            } else {
                documentListReturn = null;
            }
        }

        if (view === "documents") {
            applicationListReturn = null;

            byId("show-documents").setAttribute(
                "aria-current", "page"
            );

            renderDocumentIndex();

            if (focus) {
                if (!restoreDocumentListPosition()) {
                    byId("document-heading").focus();
                }
            } else {
                documentListReturn = null;
            }
        }

        if (view === "create") {
            applicationListReturn = null;
            byId("show-new-application").setAttribute("aria-current", "page");
            byId("new-application-panel").open = true;

            if (focus) byId("job-role").focus();
        }

        if (view === "detail") {
            const fromFollowUps = Boolean(followUpListReturn);

            byId("back-to-applications").textContent =
                fromFollowUps
                    ? "Back to follow-ups"
                    : "Back to applications";

            if (fromFollowUps) {
                byId("show-followups").setAttribute(
                    "aria-current", "page"
                );
            }

            byId("application-detail-view").dataset.applicationId =
                selectedApplicationId;

            byId("job").tabIndex = -1;

            if (focus) byId("job").focus();
        }
    }

    function navigateApplicationView(view) {
        window.applicationPreviewNavigate(() => {
            showApplicationView(view);
        });
    }

    byId("show-applications").addEventListener("click", () => {
        navigateApplicationView("list");
    });

    byId("back-to-applications").addEventListener("click", () => {
        navigateApplicationView(
            followUpListReturn ? "followups" : "list"
        );
    });

    byId("show-followups").addEventListener("click", () => {
        navigateApplicationView("followups");
    });

    byId("show-folders").addEventListener("click", () => {
        navigateApplicationView("folders");
    });

    byId("show-documents").addEventListener("click", () => {
        navigateApplicationView("documents");
    });

    byId("show-new-application").addEventListener("click", () => {
        navigateApplicationView("create");
    });

    function openApplication(
        id,
        fromList = false,
        fromFollowUps = false
    ) {
        if (!Object.hasOwn(applications, id)) return;

        window.applicationPreviewNavigate(() => {
            followUpListReturn = null;

            if (
                fromFollowUps &&
                !byId("followup-index").hidden
            ) {
                rememberFollowUpListPosition(id);
            }

            if (fromList && !byId("application-index").hidden) {
                rememberApplicationListPosition(id);
            } else {
                applicationListReturn = null;
            }

            selectedApplicationId = id;
            archiveReview = null;
            loadApplication();

            const returningToFollowUps =
                Boolean(followUpListReturn);

            showApplicationView(
                "detail",
                !returningToFollowUps
            );

            if (returningToFollowUps) {
                showApplicationDetailPanel("follow-ups");
            }
        });
    }
    loadApplication();
    showApplicationView("list", false);
}
