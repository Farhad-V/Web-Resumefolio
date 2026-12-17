"use strict";

const statuses = ["Preparing", "Ready", "Submitted", "Interview", "Offer", "Rejected", "Withdrawn"];
const zones = ["Europe/Berlin", "Europe/London", "UTC"];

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
    module.exports = { saveFollowUp, recordProgress };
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
