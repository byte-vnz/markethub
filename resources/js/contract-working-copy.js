document.addEventListener("DOMContentLoaded", () => {
    const form = document.querySelector("[data-working-copy-download]");
    if (!form || !window.fetch || !window.URL?.createObjectURL) return;
    const status = form.querySelector("[data-working-copy-status]");

    form.addEventListener("submit", async (event) => {
        event.preventDefault();
        event.stopPropagation();
        if (form.dataset.busy === "true") return;
        const format = event.submitter?.value === "pdf" ? "pdf" : "docx";
        const preview = format === "pdf" ? window.open("", "_blank") : null;
        if (preview) preview.opener = null;
        const buttons = Array.from(form.querySelectorAll('button[type="submit"]'));
        const labels = buttons.map((button) => button.textContent);
        const data = new FormData(form);
        data.set("format", format);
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
                if (response.status === 422) {
                    try {
                        const body = await response.json();
                        message = Object.values(body.errors || {})[0]?.[0] || message;
                    } catch (_) {
                        // Keep the readable fallback when the server cannot return JSON.
                    }
                }
                throw new Error(message);
            }
            const url = URL.createObjectURL(await response.blob());
            if (format === "pdf" && preview) {
                preview.location.href = url;
            } else {
                const link = document.createElement("a");
                link.href = url;
                link.download = `UNISSUED-WORKING-COPY.${format}`;
                document.body.appendChild(link);
                link.click();
                link.remove();
                if (preview) preview.close();
            }
            window.setTimeout(() => URL.revokeObjectURL(url), 300000);
            status.textContent = format === "pdf" && preview
                ? "The printable PDF opened in a new tab. It remains unissued."
                : "Working copy downloaded. Open it to preview or print; it remains unissued.";
        } catch (error) {
            if (preview && !preview.closed) preview.close();
            status.textContent = error.message || "Document generation failed. Try again.";
        } finally {
            buttons.forEach((button, index) => {
                button.disabled = false;
                button.textContent = labels[index];
            });
            form.dataset.busy = "false";
            form.removeAttribute("aria-busy");
        }
    });
});
