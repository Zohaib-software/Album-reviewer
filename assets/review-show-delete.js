/**
 * #review-delete-form: if sessionStorage has OAuth tokens and data-delete-api-url is set, sends
 * DELETE via apiRequest; otherwise the form posts through the server as usual.
 */
import { ensureModal } from './delete-confirm-modal.js';
import { apiRequest, getAccessToken } from './oauth-api.js';

document.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('review-delete-form');
    if (!form) {
        return;
    }

    form.addEventListener('submit', async (e) => {
        if (!getAccessToken()) {
            return;
        }

        e.preventDefault();

        const apiUrl = form.dataset.deleteApiUrl;
        const redirectUrl = form.dataset.afterDeleteUrl || '/reviews';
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
        if (response.ok) {
            window.location.href = redirectUrl;
            return;
        }

        let message = 'Could not delete the review via the API.';
        try {
            const data = await response.json();
            if (data && (data.message || data.error)) {
                message = data.message || data.error;
            }
        } catch (err) {
            /* empty error body or non-JSON */
        }
        alert(message);
    });
});
