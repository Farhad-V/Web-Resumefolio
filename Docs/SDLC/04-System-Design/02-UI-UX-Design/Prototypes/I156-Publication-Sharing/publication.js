"use strict";

const fixtures = Object.freeze([
    Object.freeze({ language: "EN", revision: "en-4", content: "Built reporting tools for operational teams.", filename: "sample-en-4.pdf" }),
    Object.freeze({ language: "DE", revision: "de-2", content: "Berichtswerkzeuge fuer Fachabteilungen entwickelt.", filename: "sample-de-2.pdf" })
]);

function reviewRevision(language, revision, catalog = fixtures) {
    return catalog.find(item => item.language === language && item.revision === revision) ?? null;
}

function publish(reviewed, catalog = fixtures) {
    const saved = reviewRevision(reviewed?.language, reviewed?.revision, catalog);
    return saved ? { ...saved, enabled: false, protected: false, download: false, withdrawn: false } : null;
}

function publicationStep(operation, action, reviewed, catalog = fixtures) {
    if (!operation) {
        const snapshot = publish(reviewed, catalog);
        if (!snapshot || !['confirmed','unknown','unavailable'].includes(action)) return null;
        return { snapshot, state:action };
    }
    if (action === 'check' && operation.state === 'unknown') return {...operation, state:'confirmed'};
    if (action === 'retry' && operation.state === 'unavailable') return {...operation, state:'confirmed'};
    return operation;
}

function share(publication, options) {
    if (!publication || publication.withdrawn) return null;
    return { ...publication, enabled: options.enabled === true, protected: options.protected === true, download: options.download === true };
}

function recipient(publication, response) {
    if (!publication?.enabled || publication.withdrawn || (publication.protected && response !== "ok")) return null;
    return {
        language: publication.language, revision: publication.revision, ...(publication.label ? { label: publication.label } : {}),
        content: publication.content, download: publication.download ? publication.filename : null
    };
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

if (typeof module !== "undefined" && module.exports) module.exports = { reviewRevision, publish, share, recipient, fixtures, samplePdf, publicationStep };

if (typeof document !== "undefined") {
    const $ = id => document.getElementById(id);
    let revisionUnderReview = null;
    let publication = null;
    let publicationOperation = null;
    let accessUnderReview = null;
    let view = null;
    const label = item => item.label ?? (item.language + " · " + item.revision);
    const workspace = window.frameElement ? window.parent.resumeFolioPreview : null;
    function reportPublication() {
        workspace?.rememberPublication?.({ label:label(publication), enabled:publication.enabled, withdrawn:publication.withdrawn });
    }
    const catalog = () => [...(workspace?.resumes() ?? []), ...fixtures];
    const showOwnerStatus = message => {
        $("owner-status").textContent = message;
        $("owner-status").focus();
    };

    function syncRevisions() {
        const selection = $("revision").value;
        const items = catalog();
        $("revision").replaceChildren(new Option('Select a saved revision', ''), ...items.map(item => new Option(label(item), item.revision)));
        if (items.some(item => item.revision === selection)) $("revision").value = selection;
    }
    syncRevisions();
    window.addEventListener('workspace-preview-shown', syncRevisions);
    $("revision").addEventListener("change", () => {
        $('revision').removeAttribute('aria-invalid'); $('revision-error').hidden = true;
        revisionUnderReview = null;
        $("review").hidden = true;
    });
    $("review-publish").addEventListener("click", () => {
        const items = catalog();
        const sample = items.find(item => item.revision === $("revision").value);
        revisionUnderReview = reviewRevision(sample?.language, sample?.revision, items);
        if (!revisionUnderReview) {
            $('revision').setAttribute('aria-invalid','true');
            $('revision-error').textContent = 'Choose an available saved revision before reviewing publication.';
            $('revision-error').hidden = false; $('revision').focus(); return;
        }
        $("review-content").textContent = label(sample) + " · " + sample.content + " · " + sample.filename;
        $("review").hidden = false;
        $("review-title").focus();
    });
    $("cancel-publish").addEventListener("click", () => {
        $("review").hidden = true; revisionUnderReview = null; $("revision").focus();
    });
    function settlePublication() {
        if (publicationOperation?.state !== 'confirmed') return;
        publication = {...publicationOperation.snapshot};
        publicationOperation = null;
        $('check-publication').hidden = true;
        $('retry-publication').hidden = true;
        reportPublication();
        revisionUnderReview = null;
        $("review").hidden = true;
        $("publish-fields").disabled = true;
        $("share-controls").hidden = false;
        $("withdraw").hidden = false;
        $("withdraw-review").hidden = true;
        $("share-form").reset();
        showOwnerStatus("Sample publication saved: " + label(publication) + ". Recipient access is off until confirmed separately.");
    }
    $("confirm-publish").addEventListener("click", () => {
        if (!revisionUnderReview || publicationOperation || publication && !publication.withdrawn) return;
        publicationOperation = publicationStep(null, $('publish-outcome').value, revisionUnderReview, catalog());
        if (!publicationOperation) return;
        if (publicationOperation.state === 'confirmed') { settlePublication(); return; }
        $('review').hidden = true;
        $('publish-fields').disabled = true;
        $('check-publication').hidden = publicationOperation.state !== 'unknown';
        $('retry-publication').hidden = publicationOperation.state !== 'unavailable';
        showOwnerStatus(publicationOperation.state === 'unknown'
            ? 'Publication outcome unknown. Check the original operation before another publication. Recipient access remains off.'
            : 'Publication service unavailable. Nothing was accepted. Retry retains the exact reviewed revision.');
    });
    $('check-publication').addEventListener('click', () => { publicationOperation = publicationStep(publicationOperation,'check'); settlePublication(); });
    $('retry-publication').addEventListener('click', () => { publicationOperation = publicationStep(publicationOperation,'retry'); settlePublication(); });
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
        reportPublication();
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
        reportPublication();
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
        workspace?.showRecipient(true);
        $("visitor-title").focus();
        $("visitor-verify").hidden = !(publication?.enabled && !publication.withdrawn && publication.protected);
        renderRecipient("wrong");
    });
    $("verify-correct").addEventListener("click", () => renderRecipient("ok"));
    $("verify-wrong").addEventListener("click", () => renderRecipient("wrong"));
    $("leave-recipient").addEventListener("click", () => {
        view = null; $("visitor-copy").textContent = "";
        $("visitor").hidden = true; $("owner").hidden = false;
        workspace?.showRecipient(false);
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
        let pdf;
        try { pdf = samplePdf(view); }
        catch (error) {
            if (!(error instanceof RangeError)) throw error;
            $("visitor-status").textContent = error.message + " The original revision is unchanged.";
            return;
        }
        const url = URL.createObjectURL(new Blob([pdf], { type: "application/pdf" }));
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
        workspace?.themeChanged?.(dark ? 'dark' : 'light');
    });
}
