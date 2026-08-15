/**
 * Album, track, and genre DELETE via Bearer apiRequest when a token exists and data-delete-api-url is set.
 * Confirms in-app when the capture-phase handler did not run; after delete-confirm-modal, data-delete-api-confirmed skips a second prompt.
 */
import { ensureModal } from './delete-confirm-modal.js';
import { apiRequest, getAccessToken } from './oauth-api.js';

document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('form.delete-form[data-api-resource][data-delete-api-url]').forEach((form) => {
        form.addEventListener('submit', async (e) => {
            if (!getAccessToken()) {
                return;
            }

            e.preventDefault();

            const apiUrl = form.dataset.deleteApiUrl;
            const redirectUrl = form.dataset.afterDeleteUrl || '/';
            if (!apiUrl) {
                form.submit();
                return;
            }

            if (form.dataset.deleteApiConfirmed !== '1') {
                const modal = ensureModal();
                const message =
                    form.dataset.confirmMessage ||
                    'Are you sure you want to delete this item? This cannot be undone.';
                const title = form.dataset.confirmTitle || 'Confirm delete';
                const ok = await modal.open(title, message);
                if (!ok) {
                    return;
                }
            } else {
                delete form.dataset.deleteApiConfirmed;
            }

            const response = await apiRequest(apiUrl, 'DELETE');
            if (response.ok || response.status === 204) {
                window.location.href = redirectUrl;
                return;
            }

            let message = 'Could not delete the resource via the API.';
            try {
                const data = await response.json();
                if (data && (data.message || data.error)) {
                    message = data.message || data.error;
                }
            } catch {
                /* empty or non-JSON */
            }
            alert(message);
            form.submit();
        });
    });
});
