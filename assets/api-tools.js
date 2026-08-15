import {
    requestToken,
    clearTokens,
    getAccessToken,
    getAccessTokenExpiresAtMs
} from './oauth-api.js';

/**
 * Presets for the admin REST explorer (albums, tracks, reviews, genres).
 * Paths use numeric placeholders where a real ID is required.
 *
 * @type {{ label: string, method: string, path: string, body?: string }[]}
 */
const PRESETS = [
    { label: 'GET List albums', method: 'GET', path: '/api/v1/albums' },
    { label: 'GET Single album', method: 'GET', path: '/api/v1/albums/1' },
    { label: 'POST Create album', method: 'POST', path: '/api/v1/albums', body: '{\n  "title": "Example album",\n  "artist": "Example artist",\n  "genreId": 1\n}' },
    { label: 'PUT Update album', method: 'PUT', path: '/api/v1/albums/1', body: '{\n  "title": "Updated title",\n  "artist": "Updated artist",\n  "genreId": 1\n}' },
    { label: 'DELETE Album', method: 'DELETE', path: '/api/v1/albums/1' },

    { label: 'GET List tracks', method: 'GET', path: '/api/v1/tracks' },
    { label: 'GET Single track', method: 'GET', path: '/api/v1/tracks/1' },
    { label: 'POST Create track', method: 'POST', path: '/api/v1/tracks', body: '{\n  "title": "Example track",\n  "genreId": 1,\n  "albumId": 1,\n  "duration": "3:45"\n}' },
    { label: 'PUT Update track', method: 'PUT', path: '/api/v1/tracks/1', body: '{\n  "title": "Updated track",\n  "genreId": 1,\n  "albumId": 1,\n  "duration": "4:00"\n}' },
    { label: 'DELETE Track', method: 'DELETE', path: '/api/v1/tracks/1' },

    { label: 'GET List reviews', method: 'GET', path: '/api/v1/reviews' },
    { label: 'GET Single review', method: 'GET', path: '/api/v1/reviews/1' },
    { label: 'POST Create review', method: 'POST', path: '/api/v1/albums/1/reviews', body: '{\n  "rating": 4.5,\n  "reviewText": "Great listen."\n}' },
    { label: 'PUT Update review', method: 'PUT', path: '/api/v1/albums/1/reviews/1', body: '{\n  "rating": 5,\n  "reviewText": "Even better on second listen."\n}' },
    { label: 'DELETE Review', method: 'DELETE', path: '/api/v1/reviews/1' },

    { label: 'GET List genres', method: 'GET', path: '/api/v1/genres' },
    { label: 'GET Single genre', method: 'GET', path: '/api/v1/genres/1' },
    { label: 'POST Create genre', method: 'POST', path: '/api/v1/genres', body: '{\n  "name": "Example genre",\n  "slug": "example-genre"\n}' },
    { label: 'PUT Update genre', method: 'PUT', path: '/api/v1/genres/1', body: '{\n  "name": "Updated genre",\n  "slug": "updated-genre"\n}' },
    { label: 'DELETE Genre', method: 'DELETE', path: '/api/v1/genres/1' }
];

function escapeHtml(s) {
    return s
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;');
}

/**
 * Basic JSON syntax highlighting (safe after escapeHtml on the full string).
 *
 * @param {string} json
 * @returns {string}
 */
function highlightJsonString(json) {
    const escaped = escapeHtml(json);
    return escaped.replace(
        /("(\\u[a-fA-F0-9]{4}|\\[^u]|[^\\"])*"(\s*:)?|\b(true|false|null)\b|-?\d+(?:\.\d+)?(?:[eE][+\-]?\d+)?)/g,
        (match) => {
            let cls = 'api-tools-json-number';
            if (/^"/.test(match)) {
                cls = /:$/.test(match) ? 'api-tools-json-key' : 'api-tools-json-string';
            } else if (/true|false/.test(match)) {
                cls = 'api-tools-json-boolean';
            } else if (/null/.test(match)) {
                cls = 'api-tools-json-null';
            }
            return `<span class="${cls}">${match}</span>`;
        }
    );
}

function formatExpiryLine() {
    const expMs = getAccessTokenExpiresAtMs();
    const token = getAccessToken();
    if (!token) {
        return '';
    }
    if (expMs === null) {
        return 'Access token present; expiry time not provided by the server.';
    }
    const d = new Date(expMs);
    const local = d.toLocaleString(undefined, { dateStyle: 'short', timeStyle: 'short' });
    const remain = expMs - Date.now();
    let rel = '';
    if (remain <= 0) {
        rel = 'expired';
    } else {
        const m = Math.floor(remain / 60000);
        const s = Math.floor((remain % 60000) / 1000);
        rel = m > 0 ? `in ${m}m ${s}s` : `in ${s}s`;
    }
    return `Expires ${local} (${rel}).`;
}

function syncAuthFieldFromStorage() {
    const el = document.getElementById('api-tools-auth');
    if (!el) {
        return;
    }
    const t = getAccessToken();
    el.value = t || '';
}

function updateTokenStatus() {
    const statusWrap = document.getElementById('api-tools-token-status');
    const textEl = document.getElementById('api-tools-token-status-text');
    const dotEl = document.getElementById('api-tools-token-dot');
    const expStat = document.getElementById('api-tools-stat-expiry');
    const authStat = document.getElementById('api-tools-stat-auth');
    const token = getAccessToken();

    if (dotEl) {
        dotEl.classList.toggle('api-tools-token-dot--active', Boolean(token));
    }

    if (authStat) {
        authStat.textContent = token ? 'Active' : 'No token';
    }

    if (expStat) {
        if (!token) {
            expStat.textContent = '—';
        } else {
            const expMs = getAccessTokenExpiresAtMs();
            if (expMs === null) {
                expStat.textContent = 'Not provided';
            } else {
                const remainingMs = expMs - Date.now();
                if (remainingMs <= 0) {
                    expStat.textContent = 'Expired';
                } else {
                    const totalMinutes = Math.floor(remainingMs / 60000);
                    if (totalMinutes < 1) {
                        expStat.textContent = '<1m';
                    } else {
                        const hours = Math.floor(totalMinutes / 60);
                        const minutes = totalMinutes % 60;
                        if (hours > 0) {
                            expStat.textContent = `${hours}h ${minutes}m`;
                        } else {
                            expStat.textContent = `${minutes}m`;
                        }
                    }
                }
            }
        }
    }

    if (!statusWrap || !textEl) {
        return;
    }
    if (!token) {
        textEl.textContent = '';
        return;
    }
    const line = formatExpiryLine();
    textEl.textContent = line || 'Access token is stored in sessionStorage.';
}

function syncBodyVisibility() {
    const method = document.getElementById('api-tools-method')?.value || 'GET';
    const withBody = method === 'POST' || method === 'PUT';
    const bodyEl = document.getElementById('api-tools-body');
    const phEl = document.getElementById('api-tools-body-placeholder');
    if (bodyEl) {
        bodyEl.hidden = !withBody;
    }
    if (phEl) {
        phEl.hidden = withBody;
    }
}

function applyPreset(index) {
    const preset = PRESETS[index];
    if (!preset) {
        return;
    }
    const methodEl = document.getElementById('api-tools-method');
    const pathEl = document.getElementById('api-tools-path');
    const bodyEl = document.getElementById('api-tools-body');
    if (methodEl) {
        methodEl.value = preset.method;
    }
    if (pathEl) {
        pathEl.value = preset.path;
    }
    if (bodyEl) {
        bodyEl.value = preset.body !== undefined ? preset.body : '';
    }
    syncBodyVisibility();
}

function showTokenError(msg) {
    const el = document.getElementById('api-tools-token-error');
    if (!el) {
        return;
    }
    el.textContent = msg;
    el.hidden = !msg;
}

function renderResponse(status, bodyText, isJson) {
    const metaEl = document.getElementById('api-tools-response-meta');
    const preEl = document.getElementById('api-tools-response-pre');
    const codeEl = document.getElementById('api-tools-response-body');
    const emptyEl = document.getElementById('api-tools-response-empty');
    if (!metaEl || !preEl || !codeEl || !emptyEl) {
        return;
    }
    const statusClass =
        status >= 200 && status < 300
            ? 'api-tools-status-ok'
            : status >= 400
              ? 'api-tools-status-err'
              : 'api-tools-status-neutral';
    metaEl.innerHTML = `HTTP status: <strong class="${statusClass}">${status}</strong>`;
    emptyEl.hidden = true;
    preEl.hidden = false;

    if (isJson) {
        try {
            const obj = JSON.parse(bodyText);
            const pretty = JSON.stringify(obj, null, 2);
            codeEl.innerHTML = highlightJsonString(pretty);
        } catch {
            codeEl.innerHTML = highlightJsonString(bodyText);
        }
    } else {
        codeEl.textContent = bodyText;
    }
}

document.addEventListener('DOMContentLoaded', () => {
    const presetSelect = document.getElementById('api-tools-preset');
    const methodEl = document.getElementById('api-tools-method');
    const requestBtn = document.getElementById('api-tools-request-token');
    const clearBtn = document.getElementById('api-tools-clear-token');
    const usernameEl = document.getElementById('api-tools-username');
    const passwordEl = document.getElementById('api-tools-password');
    const sendBtn = document.getElementById('api-tools-send');

    if (!presetSelect || !methodEl) {
        return;
    }

    // --- Preset selector: populate options and handle change ---
    PRESETS.forEach((p, i) => {
        const opt = document.createElement('option');
        opt.value = String(i);
        opt.textContent = p.label;
        presetSelect.appendChild(opt);
    });

    if (PRESETS.length > 0) {
        presetSelect.value = '0';
        applyPreset(0);
    }

    presetSelect.addEventListener('change', () => {
        const i = parseInt(presetSelect.value, 10);
        if (Number.isNaN(i)) {
            return;
        }
        applyPreset(i);
    });

    // --- Body visibility: show/hide JSON editor based on selected method ---
    methodEl.addEventListener('change', syncBodyVisibility);

    // --- Initialise: sync auth field and token status from sessionStorage ---
    syncAuthFieldFromStorage();
    updateTokenStatus();
    syncBodyVisibility();
    setInterval(updateTokenStatus, 60_000);

    // --- Token request: handle Request Token button click ---
    requestBtn?.addEventListener('click', async () => {
        showTokenError('');
        const username = usernameEl?.value?.trim() || '';
        const password = passwordEl?.value || '';
        if (!username || !password) {
            showTokenError('Enter username and password.');
            return;
        }
        requestBtn.disabled = true;
        const result = await requestToken(username, password);
        requestBtn.disabled = false;
        if (result.success) {
            passwordEl.value = '';
            syncAuthFieldFromStorage();
            updateTokenStatus();
        } else {
            showTokenError(result.error || 'Token request failed.');
        }
    });

    // --- Token clear: handle Clear Token button click ---
    clearBtn?.addEventListener('click', () => {
        clearTokens();
        syncAuthFieldFromStorage();
        updateTokenStatus();
        showTokenError('');
    });

    // --- Send request: build and fire the API call ---
    sendBtn?.addEventListener('click', async () => {
        const pathInput = document.getElementById('api-tools-path')?.value?.trim() || '';
        const method = methodEl.value;
        const authRaw = document.getElementById('api-tools-auth')?.value?.trim() || '';
        const bodyEl = document.getElementById('api-tools-body');

        if (!pathInput.startsWith('/')) {
            renderResponse(0, 'Path must start with / (e.g. /api/v1/albums).', false);
            return;
        }

        const headers = { Accept: 'application/json' };
        if (authRaw) {
            headers.Authorization = /^bearer\s+/i.test(authRaw) ? authRaw : `Bearer ${authRaw}`;
        }

        /** @type {RequestInit} */
        const init = { method, headers, credentials: 'same-origin' };

        if (method === 'POST' || method === 'PUT') {
            headers['Content-Type'] = 'application/json';
            const raw = bodyEl?.value?.trim() || '';
            if (raw === '') {
                init.body = '{}';
            } else {
                try {
                    JSON.parse(raw);
                    init.body = raw;
                } catch {
                    renderResponse(0, 'Request body is not valid JSON.', false);
                    return;
                }
            }
        }

        sendBtn.disabled = true;
        let status = 0;
        let text = '';
        try {
            const res = await fetch(pathInput, init);
            status = res.status;
            text = await res.text();
        } catch (e) {
            sendBtn.disabled = false;
            renderResponse(0, String(e?.message || e || 'Network error'), false);
            return;
        }
        sendBtn.disabled = false;

        // --- Response rendering: display status, headers, and formatted JSON ---
        const ct = text.trim();
        let isJson = false;
        if (ct.startsWith('{') || ct.startsWith('[')) {
            try {
                JSON.parse(ct);
                isJson = true;
            } catch {
                isJson = false;
            }
        }
        renderResponse(status, text, isJson);
    });
});
