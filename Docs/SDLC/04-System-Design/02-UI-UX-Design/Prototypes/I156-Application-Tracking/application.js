"use strict";

const statuses = ["Preparing", "Ready", "Submitted", "Interview", "Offer", "Rejected", "Withdrawn"];
const zones = ["Europe/Berlin", "Europe/London", "UTC"];

const materialSamples = [
    { id: "resume-en-v1", label: "English résumé · revision 1", content: "Built reporting tools for operational teams." },
    { id: "resume-en-v2", label: "English résumé · revision 2", content: "Built reporting tools and documented the data flow." },
    { id: "resume-de-v1", label: "German résumé · revision 1", content: "Berichtswerkzeuge für Fachabteilungen entwickelt." }
];

const coverLetters = [
    { id: "cover-en-v1", label: "English cover letter · revision 1", content: "I would like to help the Studio North team design clearer public services." },
    { id: "cover-de-v1", label: "German cover letter · revision 1", content: "Ich möchte Studio North dabei unterstützen, öffentliche Dienstleistungen verständlicher zu gestalten." }
];
const attachmentSamples = [
    { id: "work-v1", label: "Work sample.pdf · revision 1", content: "A sample two-step appointment workflow and its usability findings." },
    { id: "certificate-v1", label: "Training record.pdf · revision 1", content: "Sample training record: accessible service design, 12 hours." }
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
        coverLetter: coverLetter ? { ...coverLetter } : null,
        attachments: availableAttachments.filter(sample => selected.includes(sample.id)).map(sample => ({ ...sample })),
        context: { application: application.title, channel: channels[action.channel], submittedOn }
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

function createApplication(role, employer) {
    role = role.trim();
    employer = employer.trim();
    if (!role || !employer || role.length > 100 || employer.length > 100) return null;
    return {
        title: role + " · " + employer,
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
    return { ...application, title:title.trim() };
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

if (typeof module !== "undefined" && module.exports) {
    module.exports = { saveFollowUp, followUpFieldErrors, recordProgress, createApplication, captureMaterial, setArchived, editApplication };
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
    const selection = byId("application");
    let displayedApplication = selection.value;
    let pendingNavigation = null;
    let leaveOrigin = null;
    const current = () => applications[selection.value];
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
            selection.value = intent.applicationId;
            loadApplication();
            byId('job').tabIndex = -1;
            byId('job').focus();
        } else if (intent?.create) { byId('new-application-panel').open = true; byId('job-role').focus(); }
    });

    function reportDashboard() {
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
        selection.add(new Option(application.title, id));
        selection.value = id;
        event.target.reset();
        byId('new-application-panel').open = false;
        loadApplication();
        byId("create-result").textContent = "Sample application created in Preparing. Nothing was sent.";
        selection.focus();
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
        reviewed = { ...options, applicationId: selection.value };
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
        if (!reviewed || reviewed.applicationId !== selection.value) return;
        const application = current();
        const next = captureMaterial(application, { ...reviewed, type: "confirm", recordedAt: new Date().toISOString() });
        applications[selection.value] = next;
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
        applications[selection.value] = next;
        renderCapture();
        byId("capture-result").textContent = "The original copy was recorded. No duplicate record was added.";
        byId("capture-result").focus();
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

    function renderHistory() {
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
        displayedApplication = selection.value;
        byId('archive-review').hidden = true;
        byId('archive-result').textContent = '';
        byId('archive-application').textContent = application.archived ? 'Review restore' : 'Review archive';
        byId('details-fields').disabled = application.archived;
        byId('application-title').value = application.title;
        byId('details-result').textContent = '';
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

        applications[selection.value] = next;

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
        applications[selection.value] = next;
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
        return byId('application-title').value.trim() !== application.title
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
    for (const id of ['application-title','action','date','zone','status','reason']) {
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
        selection.value = displayedApplication;
        loadApplication();
        action?.();
    });
    byId('cancel-details').addEventListener('click', () => {
        byId('application-title').value = current().title;
        byId('application-title').removeAttribute('aria-invalid');
        byId('details-result').textContent = 'Unsaved detail edits discarded.';
        byId('application-title').focus();
        updateSaveState();
    });
    byId('application-details').addEventListener('submit', event => {
        event.preventDefault();
        const previous = current();
        const next = editApplication(previous, byId('application-title').value);
        applications[selection.value] = next;
        if (next === previous) {
            byId('application-title').setAttribute('aria-invalid','true');
            byId('details-result').textContent = 'Enter a role and employer, up to 203 characters. Archived applications cannot be edited.';
            byId('application-title').focus();
            return;
        }
        byId('application-title').removeAttribute('aria-invalid');
        selection.selectedOptions[0].textContent = next.title;
        clearReview();
        renderSummary();
        byId('details-result').textContent = 'Sample details saved. Earlier submitted-material records keep their original context.';
        updateSaveState();
    });
    function reviewArchive() {
        const application = current();
        if (application.pendingCapture) {
            byId('archive-result').textContent = 'Check the unknown material capture before archiving this application.';
            byId('archive-result').focus();
            return;
        }
        archiveReview = { id:selection.value, archived:!application.archived };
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
        if (!archiveReview || archiveReview.id !== selection.value) return;
        const review = archiveReview; archiveReview = null;
        const previous = current();
        applications[selection.value] = setArchived(previous, review.archived);
        loadApplication();
        byId('archive-result').textContent = applications[selection.value] === previous
            ? 'The record could not change. Check pending material capture first.'
            : review.archived ? 'Sample application archived. History is retained.' : 'Sample application restored to active tracking.';
        byId('archive-result').focus();
    });
    selection.addEventListener("change", () => {
        const destination = selection.value;
        selection.value = displayedApplication;
        window.applicationPreviewNavigate(() => { selection.value = destination; archiveReview = null; loadApplication(); });
    });
    loadApplication();
}
