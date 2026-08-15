/**
 * Album, track, and genre create/update via JSON API when an OAuth access token exists in sessionStorage.
 * Without a token, submits behave as normal Symfony forms. Album: new file cover uploads and embedded track
 * UI are not represented on the API payload (use session submit for those). Errors use the same alert +
 * native-submit fallback pattern as review-form-api.js.
 */
import { apiRequest, getAccessToken } from './oauth-api.js';

function fieldValue(form, name) {
    const el = form.querySelector(`[name="${name}"]`);
    if (!el) {
        return '';
    }
    return typeof el.value === 'string' ? el.value.trim() : '';
}

function parseGenreId(form, fieldName) {
    const el = form.querySelector(`[name="${fieldName}"]`);
    if (!el || el.value === '') {
        return null;
    }
    const n = parseInt(el.value, 10);
    return Number.isFinite(n) ? n : null;
}

function parseOptionalAlbumId(form) {
    const el = form.querySelector('[name="track[album]"]');
    if (!el || el.value === '' || el.value === '0') {
        return null;
    }
    const n = parseInt(el.value, 10);
    return Number.isFinite(n) ? n : null;
}

/**
 * @param {string} locationHeader
 * @param {string} segment albums|tracks|genres
 * @returns {string|null}
 */
function idFromApiLocation(locationHeader, segment) {
    if (!locationHeader) {
        return null;
    }
    try {
        const u = new URL(locationHeader, window.location.origin);
        const re = new RegExp(`/api/v1/${segment}/(\\d+)/?$`);
        const m = u.pathname.match(re);
        return m ? m[1] : null;
    } catch {
        return null;
    }
}

/**
 * @param {Response} response
 * @param {string} segment
 * @returns {Promise<string|null>}
 */
async function resolveCreatedId(response, segment) {
    const fromLoc = idFromApiLocation(response.headers.get('Location'), segment);
    if (fromLoc) {
        return fromLoc;
    }
    try {
        const j = await response.json();
        if (j && j.data && typeof j.data.id === 'number') {
            return String(j.data.id);
        }
    } catch {
        /* empty or non-JSON */
    }
    return null;
}

function albumCoverFileSelected(form) {
    const input = form.querySelector('input[name="album[coverUpload]"]');
    return Boolean(input && input.files && input.files.length > 0);
}

function buildAlbumBody(form) {
    const title = fieldValue(form, 'album[title]');
    const artist = fieldValue(form, 'album[artist]');
    const genreId = parseGenreId(form, 'album[genre]');
    const body = {
        title,
        artist,
        genreId,
    };
    const mb = fieldValue(form, 'album[musicbrainzReleaseGroupId]');
    const mbDate = fieldValue(form, 'album[musicbrainzFirstReleaseDate]');
    const cover = fieldValue(form, 'album[currentCoverImage]');
    if (mb !== '') {
        body.musicbrainzReleaseGroupId = mb;
    }
    if (mbDate !== '') {
        body.musicbrainzFirstReleaseDate = mbDate;
    }
    if (cover !== '') {
        body.coverImage = cover;
    }
    return body;
}

function buildTrackBody(form, isCreate) {
    const title = fieldValue(form, 'track[title]');
    const duration = fieldValue(form, 'track[duration]');
    const musicbrainzRecordingId = fieldValue(form, 'track[musicbrainzRecordingId]');
    const artistDisplay = fieldValue(form, 'track[artistDisplay]');
    const genreId = parseGenreId(form, 'track[genre]');
    const albumId = parseOptionalAlbumId(form);
    const body = {
        title,
        genreId,
    };
    if (duration !== '') {
        body.duration = duration;
    }
    if (musicbrainzRecordingId !== '') {
        body.musicbrainzRecordingId = musicbrainzRecordingId;
    }
    if (artistDisplay !== '') {
        body.artistDisplay = artistDisplay;
    }
    if (isCreate) {
        if (albumId !== null) {
            body.albumId = albumId;
        }
    } else {
        body.albumId = albumId;
    }
    return body;
}

function slugifyGenreName(name) {
    const s = name
        .trim()
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '');
    return s || 'genre';
}

function buildGenreBody(form) {
    const name = fieldValue(form, 'genre[name]');
    let slug = fieldValue(form, 'genre[slug]');
    if (slug === '') {
        slug = slugifyGenreName(name);
    }
    return { name, slug };
}

async function errorMessageFromResponse(response) {
    let message = 'Request failed.';
    try {
        const data = await response.json();
        if (data && (data.message || data.error)) {
            message = data.message || data.error;
        }
    } catch {
        /* non-JSON */
    }
    return message;
}

document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('form.album-form[data-api-resource]').forEach((form) => {
        const resource = form.dataset.apiResource;
        if (!resource || !['album', 'track', 'genre'].includes(resource)) {
            return;
        }

        form.addEventListener('submit', async (e) => {
            if (!getAccessToken()) {
                return;
            }

            if (resource === 'album' && albumCoverFileSelected(form)) {
                return;
            }

            e.preventDefault();

            let url;
            let method;
            let body;
            let segment;

            if (resource === 'album') {
                segment = 'albums';
                body = buildAlbumBody(form);
                const id = form.dataset.entityId;
                if (id) {
                    method = 'PUT';
                    url = `/api/v1/albums/${id}`;
                } else {
                    method = 'POST';
                    url = '/api/v1/albums';
                }
            } else if (resource === 'track') {
                segment = 'tracks';
                const id = form.dataset.entityId;
                if (id) {
                    method = 'PUT';
                    url = `/api/v1/tracks/${id}`;
                    body = buildTrackBody(form, false);
                } else {
                    method = 'POST';
                    url = '/api/v1/tracks';
                    body = buildTrackBody(form, true);
                }
            } else {
                segment = 'genres';
                body = buildGenreBody(form);
                const id = form.dataset.entityId;
                if (id) {
                    method = 'PUT';
                    url = `/api/v1/genres/${id}`;
                } else {
                    method = 'POST';
                    url = '/api/v1/genres';
                }
            }

            const response = await apiRequest(url, method, body);

            if (method === 'POST' && response.status === 201) {
                const newId = await resolveCreatedId(response, segment);
                const template = form.dataset.afterCreateUrlTemplate || '';
                if (newId && template) {
                    const href = template.includes('__ID__')
                        ? template.split('__ID__').join(newId)
                        : template.replace(/\/0(?=\?|#|$)/, `/${newId}`);
                    window.location.href = href;
                    return;
                }
                const loc = response.headers.get('Location');
                if (loc) {
                    window.location.href = loc;
                    return;
                }
                alert('Created, but could not determine redirect URL.');
                form.submit();
                return;
            }

            // PUT/PATCH/DELETE: 204 No Content is success; some stacks return 200 with empty JSON.
            const updateSucceeded =
                method !== 'POST' &&
                (response.status === 204 ||
                    response.status === 200 ||
                    (response.ok && response.status >= 200 && response.status < 300));
            if (updateSucceeded) {
                const after =
                    form.dataset.afterSaveUrl ||
                    form.getAttribute('data-after-save-url') ||
                    '';
                if (after !== '') {
                    window.location.assign(after);
                    return;
                }
                form.submit();
                return;
            }

            const message = await errorMessageFromResponse(response);
            alert(message);
            form.submit();
        });
    });
});
