/**
 * Album form: calls GET /api/v1/releases (search + release detail). Response text is passed through
 * escapeHtml before innerHTML to avoid injecting API content as markup.
 */
import { unwrapMbApiData } from './mb-api-envelope.js';
import { createMbCoverPreviewSetter } from './mb-cover-preview.js';

/** @param {string} text */
function escapeHtml(text) {
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}

/** Binds #musicbrainz-search: query search, then detail fetch by MBID to populate album_* fields. */
function initMusicBrainzSearch() {
    const root = document.getElementById('musicbrainz-search');
    if (!root) {
        return;
    }

    const searchUrl = root.dataset.searchUrl;
    const detailTemplate = root.dataset.detailUrl || '';
    const input = root.querySelector('.mb-query');
    const btn = root.querySelector('.mb-search-btn');
    const resultsEl = root.querySelector('.mb-results');
    const titleEl = document.getElementById('album_title');
    const artistEl = document.getElementById('album_artist');
    const mbidEl = document.getElementById('album_musicbrainzReleaseGroupId');
    const dateEl = document.getElementById('album_musicbrainzFirstReleaseDate');
    const previewWrap = document.getElementById('mb-form-preview');
    const previewImg = document.getElementById('mb-form-cover-preview-img');
    const setCoverPreview = createMbCoverPreviewSetter(previewWrap, previewImg, 'Album cover preview');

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
                    '<button type="button" class="btn btn-secondary mb-pick" data-mbid="' + escapeHtml(mbid) + '">' +
                    'Use this</button> ' +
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

    resultsEl.addEventListener('click', async (e) => {
        const pick = e.target.closest('.mb-pick');
        if (!pick || detailTemplate.indexOf('__MBID__') === -1) {
            return;
        }
        const mbid = pick.dataset.mbid;
        if (!mbid) {
            return;
        }
        const detailUrl = detailTemplate.replace('__MBID__', encodeURIComponent(mbid));
        resultsEl.setAttribute('aria-busy', 'true');
        resultsEl.innerHTML = '<p class="mb-loading">Loading release details…</p>';
        try {
            const r = await fetch(detailUrl, { headers: { Accept: 'application/json' } });
            const data = unwrapMbApiData(await r.json());
            const det = data.details || {};
            if (titleEl && det.title) {
                titleEl.value = det.title;
            }
            if (artistEl && det.artist) {
                artistEl.value = det.artist;
            }
            if (mbidEl) {
                mbidEl.value = det.mbid || mbid;
            }
            if (dateEl && det.first_release_date) {
                dateEl.value = det.first_release_date;
            }
            setCoverPreview(data.coverFrontUrl || '');

            const mbTracks = Array.isArray(data.tracks) ? data.tracks : [];
            if (mbTracks.length && typeof window.applyMusicBrainzTracklist === 'function') {
                window.applyMusicBrainzTracklist(mbTracks);
            }

            const rels = data.releases || [];
            let extra = '<p class="mb-picked">✓ Filled from MusicBrainz.';
            if (rels.length) {
                extra += ' ' + rels.length + ' release(s) in this group.';
            }
            if (mbTracks.length) {
                extra += ' ' + mbTracks.length + ' track(s) loaded below.';
            }
            extra += '</p>';
            resultsEl.setAttribute('aria-busy', 'false');
            resultsEl.innerHTML = extra;
        } catch (err) {
            setCoverPreview('');
            resultsEl.setAttribute('aria-busy', 'false');
            resultsEl.innerHTML = '<p class="mb-error">Could not load full details. You can still save the album and MBID manually.</p>';
            if (mbidEl) {
                mbidEl.value = mbid;
            }
        }
    });
}

document.addEventListener('DOMContentLoaded', initMusicBrainzSearch);
