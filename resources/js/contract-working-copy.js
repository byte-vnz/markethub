document.addEventListener("DOMContentLoaded", () => {
    const form = document.querySelector("[data-working-copy-download]");
    if (!form || !window.fetch || !window.URL?.createObjectURL) return;
    const status = form.querySelector("[data-working-copy-status]");
    const download = form.querySelector("[data-working-copy-file]");
    const details = document.querySelector("[data-lease-warnings]");
    const warningTitle = details.querySelector("[data-lease-warning-title]");
    const warningList = details.querySelector("[data-lease-warning-list]");
    const correction = details.querySelector("[data-lease-correction]");
    let lastDownload;
    let reviewRequest;
    let refreshTimer;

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

    form.addEventListener("submit", async (event) => {
        const intent = event.submitter?.value || "generate";
        if (intent === "review") return;
        event.preventDefault();
        event.stopPropagation();
        if (form.dataset.busy === "true") return;
        clearTimeout(refreshTimer);
        reviewRequest?.abort();
        const preview = intent === "preview" || intent === "print" ? window.open("", "_blank") : null;
        if (preview) preview.opener = null;
        const buttons = Array.from(form.querySelectorAll('button[type="submit"]'));
        const data = new FormData(form);
        data.set("intent", intent);
        download.hidden = true;
        download.classList.add("!hidden");
        if (lastDownload) URL.revokeObjectURL(lastDownload);
        form.dataset.busy = "true";
        form.setAttribute("aria-busy", "true");
        buttons.forEach((button) => { button.disabled = true; });
        status.hidden = false;
        status.textContent = "Preparing the unissued working copy…";

        try {
            const response = await fetch(form.action, {
                method: "POST",
                body: data,
                credentials: "same-origin",
                headers: { Accept: "application/json" },
            });
            if (!response.ok) {
                if (preview) preview.close();
                let message = response.status === 403
                    ? "You are not authorized to generate this working copy."
                    : "Document generation failed. Check the selection and try again.";
                if (response.status === 422 || response.status === 503) {
                    try {
                        const body = await response.json();
                        message = Object.values(body.errors || {})[0]?.[0] || body.message || message;
                    } catch (_) {
                        // Keep the readable fallback when the server cannot return JSON.
                    }
                }
                throw new Error(message);
            }
            const blob = await response.blob();
            if (!["application/pdf", "application/vnd.openxmlformats-officedocument.wordprocessingml.document"].includes(blob.type)) {
                throw new Error("No lease document was returned. Refresh the page and check your session.");
            }
            const warningHeader = response.headers.get("X-Lease-Warnings");
            if (warningHeader) updateWarnings(JSON.parse(atob(warningHeader)));
            const format = blob.type === "application/pdf" ? "pdf" : "docx";
            const url = URL.createObjectURL(blob);
            if (format === "pdf" && preview) {
                preview.location.href = url;
            } else {
                lastDownload = url;
                download.href = url;
                download.download = `UNISSUED-WORKING-COPY.${format}`;
                download.hidden = false;
                download.classList.remove("!hidden");
                download.click();
                if (preview) preview.close();
            }
            if (format === "pdf" && preview) window.setTimeout(() => URL.revokeObjectURL(url), 300000);
            status.textContent = format === "pdf" && preview
                ? "The printable PDF opened in a new tab. It remains unissued."
                : "Working copy downloaded. Open it to preview or print; it remains unissued.";
        } catch (error) {
            if (preview && !preview.closed) preview.close();
            status.textContent = error.message || "Document generation failed. Try again.";
        } finally {
            buttons.forEach((button) => { button.disabled = false; });
            form.dataset.busy = "false";
            form.removeAttribute("aria-busy");
        }
    });
});
