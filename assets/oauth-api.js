/**
 * sessionStorage-backed OAuth2 access/refresh tokens. Sends Authorization: Bearer on /api/v1
 * requests; obtains tokens via password or refresh grant through POST /api/v1/auth/token.
 * Proactive refresh runs ~30s before access token expiry (from expires_in) and when the tab
 * becomes visible if the token is expired or within that window.
 */

const TOKEN_KEY = 'oauth_access_token';
const REFRESH_KEY = 'oauth_refresh_token';
const EXPIRY_KEY = 'oauth_token_expiry';

const PROACTIVE_BUFFER_MS = 30_000;

/** If the token JSON omits expires_in or sends it as a string, we still schedule refresh; matches typical OAuth2 default. */
const FALLBACK_ACCESS_TOKEN_LIFETIME_SEC = 3600;

/** @type {ReturnType<typeof setTimeout>|null} */
let proactiveRefreshTimerId = null;

function cancelProactiveRefresh() {
    if (proactiveRefreshTimerId !== null) {
        clearTimeout(proactiveRefreshTimerId);
        proactiveRefreshTimerId = null;
    }
}

/**
 * @param {object} data Parsed token endpoint JSON (RFC 6749 expires_in in seconds; may be absent or a string).
 */
function persistTokenExpiryFromResponse(data) {
    let sec = null;
    const raw = data && Object.prototype.hasOwnProperty.call(data, 'expires_in') ? data.expires_in : undefined;
    if (typeof raw === 'number' && Number.isFinite(raw) && raw > 0) {
        sec = Math.floor(raw);
    } else if (typeof raw === 'string' && raw.trim() !== '') {
        const n = parseInt(raw, 10);
        if (Number.isFinite(n) && n > 0) {
            sec = n;
        }
    }
    if (sec === null && data && data.access_token) {
        sec = FALLBACK_ACCESS_TOKEN_LIFETIME_SEC;
    }
    if (sec !== null && sec > 0) {
        sessionStorage.setItem(EXPIRY_KEY, String(Date.now() + sec * 1000));
    } else {
        sessionStorage.removeItem(EXPIRY_KEY);
    }
}

function scheduleProactiveRefresh() {
    cancelProactiveRefresh();
    const raw = sessionStorage.getItem(EXPIRY_KEY);
    if (raw === null) {
        return;
    }
    const expMs = parseInt(raw, 10);
    if (Number.isNaN(expMs)) {
        return;
    }
    const delay = expMs - Date.now() - PROACTIVE_BUFFER_MS;
    if (delay <= 0) {
        void refreshAccessToken();
        return;
    }
    proactiveRefreshTimerId = setTimeout(() => {
        proactiveRefreshTimerId = null;
        void refreshAccessToken();
    }, delay);
}

/**
 * @param {string} accessToken
 * @param {string} [refreshToken]
 * @param {object} [tokenResponse] Token endpoint body; when present, drives expiry and proactive scheduling.
 */
function applySuccessfulTokenResponse(accessToken, refreshToken, tokenResponse) {
    saveTokens(accessToken, refreshToken);
    if (tokenResponse) {
        persistTokenExpiryFromResponse(tokenResponse);
    } else {
        sessionStorage.removeItem(EXPIRY_KEY);
    }
    scheduleProactiveRefresh();
}

/**
 * @param {string} accessToken
 * @param {string} [refreshToken]
 */
function saveTokens(accessToken, refreshToken) {
    cancelProactiveRefresh();
    sessionStorage.removeItem(EXPIRY_KEY);
    sessionStorage.setItem(TOKEN_KEY, accessToken);
    sessionStorage.setItem(REFRESH_KEY, refreshToken);
}

/** @returns {string|null} */
function getAccessToken() {
    return sessionStorage.getItem(TOKEN_KEY);
}

/** @returns {string|null} */
function getRefreshToken() {
    return sessionStorage.getItem(REFRESH_KEY);
}

/** @returns {number|null} Epoch ms when the access token expires, from {@link EXPIRY_KEY}, or null if unknown. */
function getAccessTokenExpiresAtMs() {
    const raw = sessionStorage.getItem(EXPIRY_KEY);
    if (raw === null) {
        return null;
    }
    const expMs = parseInt(raw, 10);
    return Number.isNaN(expMs) ? null : expMs;
}

/** Removes tokens after logout or failed refresh. */
function clearTokens() {
    cancelProactiveRefresh();
    sessionStorage.removeItem(TOKEN_KEY);
    sessionStorage.removeItem(REFRESH_KEY);
    sessionStorage.removeItem(EXPIRY_KEY);
}

/** @returns {Promise<boolean>} */
async function refreshAccessToken() {
    const refreshToken = getRefreshToken();
    if (!refreshToken) {
        return false;
    }

    try {
        const response = await fetch('/api/v1/auth/token', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
            body: JSON.stringify({
                grant_type: 'refresh_token',
                refresh_token: refreshToken
            })
        });

        const data = await response.json();

        if (response.ok && data.access_token) {
            applySuccessfulTokenResponse(data.access_token, data.refresh_token ?? refreshToken, data);
            return true;
        }

        clearTokens();
        return false;
    } catch (e) {
        clearTokens();
        return false;
    }
}

/** JSON Content-Type plus Bearer when an access token exists. */
function authHeaders() {
    const token = getAccessToken();
    return {
        'Content-Type': 'application/json',
        'Authorization': token ? `Bearer ${token}` : ''
    };
}

/**
 * fetch() with Bearer header; on 401 runs refresh grant once then retries. On failed refresh,
 * clears storage and dispatches oauth:expired.
 *
 * @param {string} url
 * @param {string} [method]
 * @param {Object|null} [body]
 * @returns {Promise<Response>}
 */
async function apiRequest(url, method = 'GET', body = null) {
    const options = {
        method,
        headers: authHeaders()
    };

    if (body) {
        options.body = JSON.stringify(body);
    }

    let response = await fetch(url, options);

    if (response.status === 401) {
        const refreshed = await refreshAccessToken();
        if (refreshed) {
            const retryOptions = {
                method,
                headers: authHeaders()
            };
            if (body) {
                retryOptions.body = JSON.stringify(body);
            }
            response = await fetch(url, retryOptions);
        } else {
            clearTokens();
            document.dispatchEvent(new CustomEvent('oauth:expired'));
        }
    }

    return response;
}

/**
 * Resource owner password credentials against POST /api/v1/auth/token.
 * `username` may be the account username (User.username) or email (same as the login form).
 *
 * @param {string} username
 * @param {string} password
 * @returns {Promise<{success: boolean, error?: string}>}
 */
async function requestToken(username, password) {
    try {
        const response = await fetch('/api/v1/auth/token', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
            body: JSON.stringify({ username, password })
        });

        const data = await response.json();

        if (response.ok && data.access_token) {
            applySuccessfulTokenResponse(data.access_token, data.refresh_token, data);
            return { success: true };
        }

        return { success: false, error: data.error_description || 'Authentication failed.' };
    } catch (e) {
        return { success: false, error: 'Network error. Please try again.' };
    }
}

document.addEventListener('visibilitychange', () => {
    if (document.visibilityState !== 'visible') {
        return;
    }
    if (!getRefreshToken()) {
        return;
    }
    const raw = sessionStorage.getItem(EXPIRY_KEY);
    if (raw === null) {
        return;
    }
    const expMs = parseInt(raw, 10);
    if (Number.isNaN(expMs)) {
        return;
    }
    if (expMs <= Date.now() + PROACTIVE_BUFFER_MS) {
        void refreshAccessToken();
    }
});

if (typeof sessionStorage !== 'undefined' && getAccessToken() && sessionStorage.getItem(EXPIRY_KEY) !== null) {
    scheduleProactiveRefresh();
}

/** Fired when refresh fails after 401; clears client state in oauth-api before this runs. */
document.addEventListener('oauth:expired', () => {
    alert('Your API session has expired. Please log in again to make changes.');
    window.location.href = '/login';
});

export {
    saveTokens,
    getAccessToken,
    getRefreshToken,
    getAccessTokenExpiresAtMs,
    clearTokens,
    authHeaders,
    apiRequest,
    refreshAccessToken,
    requestToken
};
