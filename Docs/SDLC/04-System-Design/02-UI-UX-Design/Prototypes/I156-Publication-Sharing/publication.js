"use strict";

const fixtures = Object.freeze([
    Object.freeze({ language: "EN", revision: "en-4", content: "Built reporting tools for operational teams.", filename: "sample-en-4.pdf" }),
    Object.freeze({ language: "DE", revision: "de-2", content: "Berichtswerkzeuge fuer Fachabteilungen entwickelt.", filename: "sample-de-2.pdf" })
]);

function reviewRevision(language, revision) {
    return fixtures.find(item => item.language === language && item.revision === revision) ?? null;
}

function publish(reviewed) {
    const saved = reviewRevision(reviewed?.language, reviewed?.revision);
    return saved ? { ...saved, enabled: false, protected: false, download: false, withdrawn: false } : null;
}

function share(publication, options) {
    if (!publication || publication.withdrawn) return null;
    return { ...publication, enabled: options.enabled === true, protected: options.protected === true, download: options.download === true };
}

function recipient(publication, response) {
    if (!publication?.enabled || publication.withdrawn || (publication.protected && response !== "ok")) return null;
    return {
        language: publication.language, revision: publication.revision,
        content: publication.content, download: publication.download ? publication.filename : null
    };
}

function samplePdf(view) {
    const line = ("Fictional " + view.language + " revision " + view.revision + ": " + view.content)
        .replace(/[\\()]/g, "\\$&");
    const stream = "BT /F1 11 Tf 36 770 Td (" + line + ") Tj ET\n";
    const objects = [
        "<< /Type /Catalog /Pages 2 0 R >>",
        "<< /Type /Pages /Kids [3 0 R] /Count 1 >>",
        "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>",
        "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>",
        "<< /Length " + stream.length + " >>\nstream\n" + stream + "endstream"
    ];
    let result = "%PDF-1.4\n";
    const offsets = [];
    objects.forEach((value, i) => { offsets.push(result.length); result += (i + 1) + " 0 obj\n" + value + "\nendobj\n"; });
    const tail = result.length;
    return result + "xref\n0 6\n0000000000 65535 f \n" +
        offsets.map(offset => String(offset).padStart(10, "0") + " 00000 n \n").join("") +
        "trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n" + tail + "\n%%EOF\n";
}

if (typeof module !== "undefined" && module.exports) module.exports = { reviewRevision, publish, share, recipient, fixtures, samplePdf };

if (typeof document !== "undefined") {
    const $ = id => document.getElementById(id);
    let revisionUnderReview = null;
    let publication = null;
    let accessUnderReview = null;
    let view = null;
    const label = item => item.language + " · " + item.revision;
    const showOwnerStatus = message => {
        $("owner-status").textContent = message;
        $("owner-status").focus();
    };

    for (const item of fixtures) $("revision").add(new Option(label(item), item.revision));
    $("revision").addEventListener("change", () => {
        revisionUnderReview = null;
        $("review").hidden = true;
    });
    $("review-publish").addEventListener("click", () => {
        const sample = fixtures.find(item => item.revision === $("revision").value);
        revisionUnderReview = reviewRevision(sample?.language, sample?.revision);
        if (!revisionUnderReview) { showOwnerStatus("Select an exact saved revision first."); return; }
        $("review-content").textContent = label(sample) + " · " + sample.content + " · " + sample.filename;
        $("review").hidden = false;
        $("review-title").focus();
    });
    $("cancel-publish").addEventListener("click", () => {
        $("review").hidden = true; revisionUnderReview = null; $("revision").focus();
    });
    $("confirm-publish").addEventListener("click", () => {
        if (!revisionUnderReview || publication && !publication.withdrawn) return;
        publication = publish(revisionUnderReview);
        revisionUnderReview = null;
        $("review").hidden = true;
        $("publish-fields").disabled = true;
        $("share-controls").hidden = false;
        $("withdraw").hidden = false;
        $("withdraw-review").hidden = true;
        $("share-form").reset();
        showOwnerStatus("Sample publication saved: " + label(publication) + ". Recipient access is off until confirmed separately.");
    });
    $("share-form").addEventListener("change", () => {
        accessUnderReview = null;
        $("share-review").hidden = true;
    });
    $("share-form").addEventListener("submit", event => {
        event.preventDefault();
        if (!publication || publication.withdrawn) return;
        accessUnderReview = { enabled: $("access").checked, protected: $("protection").checked, download: $("download").checked };
        $("access-review").textContent = [
            accessUnderReview.enabled ? "Link enabled" : "Link disabled",
            accessUnderReview.protected ? "Demo password required" : "No password requirement",
            accessUnderReview.download ? "Only " + publication.filename + " can be downloaded" : "Downloads off"
        ].join(" · ");
        $("share-review").hidden = false;
        $("share-review-title").focus();
    });
    $("cancel-share").addEventListener("click", () => {
        accessUnderReview = null; $("share-review").hidden = true; $("review-sharing").focus();
    });
    $("confirm-share").addEventListener("click", () => {
        if (!accessUnderReview) return;
        publication = share(publication, accessUnderReview);
        accessUnderReview = null;
        $("share-review").hidden = true;
        showOwnerStatus(publication?.enabled ? "Recipient access enabled for " + label(publication) : "Recipient access disabled.");
    });
    $("withdraw").addEventListener("click", () => {
        $("withdraw-review").hidden = false;
        $("confirm-withdraw").focus();
    });
    $("cancel-withdraw").addEventListener("click", () => {
        $("withdraw-review").hidden = true; $("withdraw").focus();
    });
    $("confirm-withdraw").addEventListener("click", () => {
        if (!publication || publication.withdrawn || $("withdraw-review").hidden) return;
        publication = { ...publication, enabled: false, withdrawn: true };
        accessUnderReview = null;
        $("share-controls").hidden = true;
        $("share-review").hidden = true;
        $("withdraw-review").hidden = true;
        $("withdraw").hidden = true;
        $("publish-fields").disabled = false;
        showOwnerStatus("Sample publication withdrawn. The previous recipient entry is unavailable.");
    });

    $("enter-recipient").addEventListener("click", () => {
        $("owner").hidden = true;
        $("sheet-link").hidden = true;
        $("visitor").hidden = false;
        $("visitor-title").focus();
        $("visitor-verify").hidden = !(publication?.enabled && !publication.withdrawn && publication.protected);
        renderRecipient("wrong");
    });
    $("verify-correct").addEventListener("click", () => renderRecipient("ok"));
    $("verify-wrong").addEventListener("click", () => renderRecipient("wrong"));
    $("leave-recipient").addEventListener("click", () => {
        view = null; $("visitor-copy").textContent = "";
        $("visitor").hidden = true; $("owner").hidden = false;
        $("sheet-link").hidden = false;
        $("enter-recipient").focus();
    });
    function renderRecipient(response) {
        view = recipient(publication, response);
        $("visitor-status").textContent = view ? label(view) :
            $("visitor-verify").hidden ? "Access unavailable. Ask the sender for a valid link." :
                "This sample requires a valid password. No résumé content is shown.";
        $("visitor-copy").textContent = view?.content ?? "";
        $("visitor-download").hidden = !view?.download;
        $("visitor-download").textContent = view?.download ? "Download " + view.download : "";
    }
    $("visitor-download").addEventListener("click", () => {
        if (!view?.download) return;
        const url = URL.createObjectURL(new Blob([samplePdf(view)], { type: "application/pdf" }));
        const link = document.createElement("a");
        link.href = url; link.download = view.download;
        link.click();
        setTimeout(() => URL.revokeObjectURL(url), 1000);
    });
    $("theme").addEventListener("click", event => {
        const dark = document.documentElement.dataset.theme !== "dark";
        document.documentElement.dataset.theme = dark ? "dark" : "light";
        event.currentTarget.textContent = dark ? "Light mode" : "Dark mode";
        event.currentTarget.setAttribute("aria-pressed", String(dark));
    });
}
