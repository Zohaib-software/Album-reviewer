/**
 * .album-form with data-album-id or data-track-id: with OAuth tokens in sessionStorage, POST/PUT
 * nested POST /api/v1/albums|tracks/{id}/reviews and follow Location on 201;
 * PUT uses data-update-api-url (nested album/track review URL from Twig).
 * Without tokens, unmodified submit (Symfony).
 */
import { apiRequest, getAccessToken } from './oauth-api.js';

document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('form.album-form[data-album-id], form.album-form[data-track-id]').forEach((form) => {
        form.addEventListener('submit', async (e) => {
            if (!getAccessToken()) {
                return;
            }

            e.preventDefault();

            const albumId = form.dataset.albumId;
            const trackId = form.dataset.trackId;
            const reviewId = form.dataset.reviewId;
            const afterSave = form.dataset.afterSaveUrl || '/reviews';

            const ratingEl = form.querySelector('[name="review[rating]"]');
            const textEl = form.querySelector('[name="review[reviewText]"]');
            const rating = ratingEl ? parseFloat(ratingEl.value, 10) : NaN;
            const reviewText = textEl ? textEl.value : '';

            const body = { rating, reviewText };

            let url;
            let method;
            if (reviewId) {
                method = 'PUT';
                url = form.dataset.updateApiUrl;
                if (!url || url.trim() === '') {
                    alert(
                        'Cannot submit review update: missing API URL. Ensure the review is linked to an album or track.',
                    );
                    return;
                }
            } else {
                method = 'POST';
                url =
                    form.dataset.createApiUrl ||
                    (albumId
                        ? `/api/v1/albums/${albumId}/reviews`
                        : trackId
                          ? `/api/v1/tracks/${trackId}/reviews`
                          : '');
                if (!url) {
                    alert(
                        'Cannot submit review: album or track context is missing. Open the review form from an album or track page.',
                    );
                    return;
                }
            }

            const response = await apiRequest(url, method, body);

            if (!reviewId && response.status === 201) {
                const loc = response.headers.get('Location');
                window.location.href = loc || afterSave;
                return;
            }

            if (reviewId && response.ok) {
                window.location.href = afterSave;
                return;
            }

            let message = 'Request failed.';
            try {
                const data = await response.json();
                if (data && (data.message || data.error)) {
                    message = data.message || data.error;
                }
            } catch (err) {
                /* non-JSON error response */
            }
            alert(message);
            form.submit();
        });
    });
});
