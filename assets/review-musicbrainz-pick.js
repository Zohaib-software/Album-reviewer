/* MusicBrainz search on /reviews/suggestions — album vs track */
import { unwrapMbApiData } from './mb-api-envelope.js';

function escapeHtml(text) {
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}

function initMusicBrainzAlbumPick() {
    const root = document.getElementById('review-pick-album');
    if (!root) {
        return;
    }

    const searchUrl = root.dataset.searchUrl;
    const input = root.querySelector('.mb-query-album');
    const btn = root.querySelector('.mb-search-album');
    const resultsEl = root.querySelector('.mb-results-album');
    const form = document.getElementById('review-pick-album-form');
    const mbidInput = document.getElementById('review-pick-album-mbid');

    async function runSearch() {
        const q = (input && input.value) ? input.value.trim() : '';
        if (q.length < 2) {
            resultsEl.setAttribute('aria-busy', 'false');
            resultsEl.innerHTML = '<p class="mb-empty">Enter at least 2 characters.</p>';
            return;
        }
        resultsEl.setAttribute('aria-busy', 'true');
        resultsEl.innerHTML = '<p class="mb-loading">Searching MusicBrainz…</p>';
        try {
            const r = await fetch(searchUrl + '?q=' + encodeURIComponent(q), {
                headers: { Accept: 'application/json' },
            });
            const data = unwrapMbApiData(await r.json());
            const albums = data.albums || [];
            if (!albums.length) {
                resultsEl.setAttribute('aria-busy', 'false');
                resultsEl.innerHTML = '<p class="mb-empty">No results found.</p>';
                return;
            }
            const items = albums.map((a) => {
                const mbid = a.mbid || '';
                if (!mbid) {
                    return '';
                }
                const title = escapeHtml(a.title || '');
                const artist = escapeHtml(a.artist || '');
                return '<li class="mb-result-item">' +
                    '<button type="button" class="btn btn-secondary mb-pick mb-pick-album" data-mbid="' + escapeHtml(mbid) + '">' +
                    'Review this album</button> ' +
                    '<span class="mb-result-title"><strong>' + title + '</strong></span>' +
                    '<span class="mb-result-artist"> — ' + artist + '</span>' +
                    '</li>';
            }).join('');
            resultsEl.setAttribute('aria-busy', 'false');
            resultsEl.innerHTML = '<ul class="mb-result-list">' + items + '</ul>';
        } catch (e) {
            resultsEl.setAttribute('aria-busy', 'false');
            resultsEl.innerHTML = '<p class="mb-error">Could not reach MusicBrainz. Try again later.</p>';
        }
    }

    if (btn) {
        btn.addEventListener('click', runSearch);
    }
    if (input) {
        input.addEventListener('keydown', (e) => {
            if (e.key === 'Enter') {
                e.preventDefault();
                runSearch();
            }
        });
    }

    resultsEl.addEventListener('click', (e) => {
        const pick = e.target.closest('.mb-pick-album');
        if (!pick || !form || !mbidInput) {
            return;
        }
        const mbid = pick.dataset.mbid;
        if (!mbid) {
            return;
        }
        mbidInput.value = mbid;
        form.submit();
    });
}

function initMusicBrainzTrackPick() {
    const root = document.getElementById('review-pick-track');
    if (!root) {
        return;
    }

    const searchUrl = root.dataset.searchUrl;
    const input = root.querySelector('.mb-query-track');
    const btn = root.querySelector('.mb-search-track');
    const resultsEl = root.querySelector('.mb-results-track');
    const form = document.getElementById('review-pick-track-form');
    const mbidInput = document.getElementById('review-pick-track-mbid');

    async function runSearch() {
        const q = (input && input.value) ? input.value.trim() : '';
        if (q.length < 2) {
            resultsEl.setAttribute('aria-busy', 'false');
            resultsEl.innerHTML = '<p class="mb-empty">Enter at least 2 characters.</p>';
            return;
        }
        resultsEl.setAttribute('aria-busy', 'true');
        resultsEl.innerHTML = '<p class="mb-loading">Searching MusicBrainz…</p>';
        try {
            const r = await fetch(searchUrl + '?q=' + encodeURIComponent(q), {
                headers: { Accept: 'application/json' },
            });
            const data = unwrapMbApiData(await r.json());
            const recordings = data.recordings || [];
            if (!recordings.length) {
                resultsEl.setAttribute('aria-busy', 'false');
                resultsEl.innerHTML = '<p class="mb-empty">No results found.</p>';
                return;
            }
            const items = recordings.map((rec) => {
                const mbid = rec.mbid || '';
                if (!mbid) {
                    return '';
                }
                const title = escapeHtml(rec.title || '');
                const artist = escapeHtml(rec.artist || '');
                return '<li class="mb-result-item">' +
                    '<button type="button" class="btn btn-secondary mb-pick mb-pick-track" data-mbid="' + escapeHtml(mbid) + '">' +
                    'Review this track</button> ' +
                    '<span class="mb-result-title"><strong>' + title + '</strong></span>' +
                    '<span class="mb-result-artist"> — ' + artist + '</span>' +
                    '</li>';
            }).join('');
            resultsEl.setAttribute('aria-busy', 'false');
            resultsEl.innerHTML = '<ul class="mb-result-list">' + items + '</ul>';
        } catch (e) {
            resultsEl.setAttribute('aria-busy', 'false');
            resultsEl.innerHTML = '<p class="mb-error">Could not reach MusicBrainz. Try again later.</p>';
        }
    }

    if (btn) {
        btn.addEventListener('click', runSearch);
    }
    if (input) {
        input.addEventListener('keydown', (e) => {
            if (e.key === 'Enter') {
                e.preventDefault();
                runSearch();
            }
        });
    }

    resultsEl.addEventListener('click', (e) => {
        const pick = e.target.closest('.mb-pick-track');
        if (!pick || !form || !mbidInput) {
            return;
        }
        const mbid = pick.dataset.mbid;
        if (!mbid) {
            return;
        }
        mbidInput.value = mbid;
        form.submit();
    });
}

document.addEventListener('DOMContentLoaded', () => {
    initMusicBrainzAlbumPick();
    initMusicBrainzTrackPick();
});
