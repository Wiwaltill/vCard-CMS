(() => {
    const form = document.querySelector('form[data-portal-settings]');
    if (!form) return;
    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (form.dataset.saving) return;
        form.dataset.saving = '1';
        const button = form.querySelector('button[type="submit"], button:not([type])');
        if (button) button.disabled = true;
        form.setAttribute('aria-busy', 'true');
        let message, failed = false;
        try {
            const response = await fetch(form.action, {method: 'POST', headers: {Accept: 'application/json'}, body: new FormData(form)});
            if (response.redirected) throw new Error('Die Sitzung ist abgelaufen. Bitte offene Änderungen sichern und erneut anmelden.');
            if (!(response.headers.get('content-type') || '').includes('application/json')) throw new Error('Keine gültige Serverantwort. Bitte Verbindung und Anmeldung prüfen.');
            const result = await response.json();
            message = result.message;
            failed = !response.ok;
            if (response.ok) {
                form.querySelector('[name="portal_key"]').value = '';
                form.querySelector('[name="portal_enabled"]').checked = result.enabled === true;
            }
        } catch (error) {
            failed = true;
            message = error.message || 'Die Verbindung konnte nicht gespeichert werden. Bitte erneut versuchen.';
        } finally {
            delete form.dataset.saving;
            form.removeAttribute('aria-busy');
            if (button) button.disabled = false;
        }
        let container = document.getElementById('portal-settings-feedback');
        if (!container) {
            container = document.createElement('div');
            container.id = 'portal-settings-feedback';
            container.className = 'toast-container position-fixed top-0 end-0 p-3';
            container.style.zIndex = '1090';
            document.body.append(container);
        }
        container.replaceChildren();
        const toast = document.createElement('div');
        toast.className = `toast show ${failed ? 'text-bg-danger' : 'text-bg-success'}`;
        toast.setAttribute('role', failed ? 'alert' : 'status');
        const row = document.createElement('div');
        row.className = 'd-flex';
        const body = document.createElement('div');
        body.className = 'toast-body';
        body.textContent = message;
        const close = document.createElement('button');
        close.type = 'button';
        close.className = 'btn-close btn-close-white me-2 m-auto';
        close.setAttribute('aria-label', 'Schließen');
        close.addEventListener('click', () => toast.remove());
        row.append(body, close);
        toast.append(row);
        container.append(toast);
    });
})();
