"use strict";

const statuses = ["Preparing", "Ready", "Submitted", "Interview", "Offer", "Rejected", "Withdrawn"];
const zones = ["Europe/Berlin", "Europe/London", "UTC"];

const materialSamples = [
    { id: "resume-en-v1", label: "English résumé · revision 1", content: "Built reporting tools for operational teams." },
    { id: "resume-en-v2", label: "English résumé · revision 2", content: "Built reporting tools and documented the data flow." },
    { id: "resume-de-v1", label: "German résumé · revision 1", content: "Berichtswerkzeuge für Fachabteilungen entwickelt." }
];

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
    const material = materialSamples.find(sample => sample.id === action.materialId);
    if (!material || !["confirmed", "unknown"].includes(action.outcome)) return application;
    const latest = history.at(-1);
    if (latest?.materialId === material.id) return application;
    const snapshot = {
        id: history.length + 1,
        materialId: material.id,
        label: material.label,
        content: material.content,
        recordedAt: action.recordedAt,
        corrects: latest?.id ?? null
    };
    return action.outcome === "unknown"
        ? { ...application, pendingCapture: snapshot }
        : { ...application, captures: [...history, snapshot] };
}

function saveFollowUp(application, followUp) {
    if (application.archived || !zones.includes(followUp.zone)) return application;
    return { ...application, followUp: { ...followUp, action: followUp.action.trim() } };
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
    module.exports = { saveFollowUp, recordProgress, createApplication, captureMaterial };
}

if (typeof document !== "undefined") {
    const byId = id => document.getElementById(id);
    const applications = {
        active: {
            title: "Product Designer · Studio North",
            status: "Submitted", archived: false,
            followUp: { action: "", date: "", zone: "Europe/Berlin" },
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
    const current = () => applications[selection.value];
    const status = byId("status");
    statuses.forEach(value => status.add(new Option(value)));
    const dateFormat = new Intl.DateTimeFormat("en-GB", {
        dateStyle: "medium", timeStyle: "short", timeZone: "UTC"
    });

    const materialSelect = byId("material-version");
    for (const sample of materialSamples) materialSelect.add(new Option(sample.label, sample.id));
    let nextApplicationId = 1;
    let reviewed = null;

    function clearReview() {
        reviewed = null;
        byId("material-review").hidden = true;
        for (const id of ["material-title", "material-copy", "material-correction"]) byId(id).textContent = "";
    }

    function renderCapture() {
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
            const body = document.createElement("p");
            body.textContent = entry.content;
            const time = document.createElement("p");
            time.textContent = 'Recorded ' + dateFormat.format(new Date(entry.recordedAt)) + ' UTC';
            detail.append(summary, body, time);
            row.append(detail);
            return row;
        }));
    }

    byId("create-application").addEventListener("submit", event => {
        event.preventDefault();
        const application = createApplication(byId("job-role").value, byId("employer").value);
        if (!application) {
            byId("create-result").textContent = "Enter both a job title and an employer.";
            return;
        }
        const id = "sample-" + nextApplicationId++;
        applications[id] = application;
        selection.add(new Option(application.title, id));
        selection.value = id;
        event.target.reset();
        loadApplication();
        byId("create-result").textContent = "Sample application created in Preparing. Nothing was sent.";
        selection.focus();
    });

    byId("capture-form").addEventListener("submit", event => {
        event.preventDefault();
        const application = current();
        if (application.archived || application.pendingCapture) return;
        const sample = materialSamples.find(item => item.id === materialSelect.value);
        if (!sample) { byId("capture-result").textContent = "Choose an exact résumé revision."; return; }
        reviewed = { applicationId: selection.value, materialId: sample.id, outcome: byId("capture-outcome").value };
        byId("material-title").textContent = sample.label;
        byId("material-copy").textContent = sample.content;
        byId("material-correction").textContent = application.captures?.length
            ? "This adds a correction. The previous confirmed copy will remain in history." : "This creates the first recorded copy.";
        byId("material-review").hidden = false;
        byId("material-title").focus();
    });
    for (const input of [materialSelect, byId("capture-outcome")]) input.addEventListener("change", clearReview);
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
        byId("follow-fields").disabled = application.archived;
        byId("progress-fields").disabled = application.archived;
        byId("action").value = application.followUp.action;
        byId("date").value = application.followUp.date;
        byId("zone").value = application.followUp.zone;
        status.value = application.status;
        byId("reason").value = "";
        byId("follow-result").textContent = "";
        byId("progress-result").textContent = "";
        byId("capture-result").textContent = application.pendingCapture
            ? "Outcome unknown. Check the original capture before retrying." : "";
        byId("capture-form").reset();
        clearReview();
        renderCapture();
        renderSummary();
        renderHistory();
    }

    byId("follow-form").addEventListener("submit", event => {
        event.preventDefault();
        const application = current();
        if (application.archived) return;
        applications[selection.value] = saveFollowUp(application, {
            action: byId("action").value, date: byId("date").value, zone: byId("zone").value
        });
        renderSummary();
        byId("follow-result").textContent = "Follow-up saved in this demo only. No reminder was scheduled.";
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
    });

    byId("theme").addEventListener("click", event => {
        const dark = document.documentElement.dataset.theme !== "dark";
        document.documentElement.dataset.theme = dark ? "dark" : "light";
        event.currentTarget.textContent = dark ? "Light mode" : "Dark mode";
        event.currentTarget.setAttribute("aria-pressed", String(dark));
    });

    selection.addEventListener("change", loadApplication);
    loadApplication();
}
