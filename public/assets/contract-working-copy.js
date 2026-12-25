document.addEventListener("DOMContentLoaded", () => {
    const form = document.querySelector("[data-working-copy-generate]");
    if (!form || !window.fetch) return;
    const status = document.querySelector("[data-working-copy-status]");
    const actions = document.querySelector("[data-document-actions]");
    const generate = form.querySelector("[data-generate-action]");
    const preview = document.querySelector("[data-view-pdf]");
    const download = document.querySelector("[data-download-docx]");
    const retry = document.querySelector("[data-retry-pdf]");
    const details = document.querySelector("[data-lease-warnings]");
    const warningTitle = details.querySelector("[data-lease-warning-title]");
    const warningList = details.querySelector("[data-lease-warning-list]");
    const correction = details.querySelector("[data-lease-correction]");
    let busy = false;
    let reviewRequest;
    let refreshTimer;

    function notify(message, tone) {
        status.classList.toggle("notice", Boolean(message));
        status.classList.toggle("mt-3", Boolean(message));
        status.classList.toggle("success", tone === "success");
        status.classList.toggle("error", tone === "error");
        status.textContent = message;
    }

    function updateWarnings(warnings) {
        if (details.hidden && warnings.length) details.open = true;
        details.hidden = !warnings.length;
        warningTitle.textContent = `Incomplete Contract Information (${warnings.length})`;
        warningList.replaceChildren(...warnings.map((warning) => {
            const item = document.createElement("li");
            item.textContent = warning;
            return item;
        }));
    }

    form.addEventListener("change", () => {
        generate.hidden = false;
        actions.hidden = true;
        notify("");
        clearTimeout(refreshTimer);
        reviewRequest?.abort();
        refreshTimer = window.setTimeout(async () => {
            reviewRequest = new AbortController();
            const url = new URL(form.dataset.leasePreview);
            const data = new FormData(form);
            for (const name of ["tenant_id", "assignment_id", "start_date", "end_date", "execution_date"]) {
                if (data.get(name)) url.searchParams.set(name, data.get(name));
            }
            try {
                const response = await fetch(url, {
                    headers: { Accept: "application/json" },
                    signal: reviewRequest.signal,
                });
                if (!response.ok) return;
                const review = await response.json();
                document.querySelectorAll("[data-lease-detail]").forEach((row) => {
                    const field = review.details[row.dataset.leaseDetail];
                    row.querySelector("dt").textContent = field.label;
                    row.querySelector("dd").textContent = field.value ?? "—";
                });
                updateWarnings(review.warnings);
                correction.hidden = !review.correctionUrl;
                const link = correction.querySelector("a");
                if (review.correctionUrl) {
                    link.href = review.correctionUrl;
                    link.textContent = "Review and Update Assignment Details";
                } else {
                    link.removeAttribute("href");
                    link.textContent = "";
                }
            } catch (_) {
                // The native Refresh details action can retry the selection.
            }
        }, 180);
    });

    async function submit(event) {
        if (event.submitter?.value === "review") return;
        event.preventDefault();
        event.stopPropagation();
        if (busy) return;
        const submitted = event.currentTarget;
        const data = new FormData(submitted);
        clearTimeout(refreshTimer);
        reviewRequest?.abort();
        const tab = form.dataset.mayPreview === "yes" ? window.open("", "_blank") : null;
        if (tab) {
            tab.opener = null;
            tab.document.title = "Preparing lease PDF";
            tab.document.body.textContent = "Preparing lease PDF…";
        }
        const controls = [...form.querySelectorAll("button, select, input[type=date]")];
        if (retry) controls.push(retry.querySelector("button"));
        busy = true;
        submitted.setAttribute("aria-busy", "true");
        controls.forEach((control) => { control.disabled = true; });
        const button = event.submitter;
        const label = button?.querySelector(".record-action-label") || button;
        const originalLabel = label?.textContent;
        if (label) label.textContent = submitted === retry ? "Converting…" : "Generating…";
        notify(submitted === retry ? "Converting the saved DOCX to PDF…" : "Generating the lease document…");
        try {
            const response = await fetch(submitted.action, {
                method: "POST",
                body: data,
                credentials: "same-origin",
                headers: { Accept: "application/json" },
            });
            const type = response.headers.get("Content-Type") || "";
            const result = type.includes("application/json") ? await response.json() : {};
            if (!response.ok || !result.downloadUrl) {
                const message = Object.values(result.errors || {})[0]?.[0] || result.message;
                throw new Error(message || "The lease document is unavailable. Check your session and try again.");
            }
            download.href = result.downloadUrl;
            preview.hidden = !result.previewUrl;
            if (result.previewUrl) preview.firstElementChild.href = result.previewUrl;
            if (retry) {
                retry.hidden = Boolean(result.previewUrl);
                retry.action = result.retryUrl;
            }
            actions.hidden = false;
            generate.hidden = true;
            form.elements.generation_key.value = result.nextGenerationKey;
            history.replaceState(null, "", result.resultUrl);
            updateWarnings(result.warnings);
            if (result.previewUrl && tab && !tab.closed) {
                tab.location.replace(result.previewUrl);
                notify("Lease PDF opened in a new tab.", "success");
            } else {
                if (tab && !tab.closed) tab.close();
                const message = result.previewUrl ? "Lease ready. Choose View PDF to open it." : result.message || "Lease DOCX ready.";
                notify(message, result.message ? "error" : "success");
            }
        } catch (error) {
            if (tab && !tab.closed) tab.close();
            notify(error.message || "The lease document could not be prepared. Try again.", "error");
        } finally {
            if (label) label.textContent = originalLabel;
            controls.forEach((control) => { control.disabled = false; });
            busy = false;
            submitted.removeAttribute("aria-busy");
        }
    }

    form.addEventListener("submit", submit);
    retry?.addEventListener("submit", submit);
});
