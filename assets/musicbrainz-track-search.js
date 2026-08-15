/**
 * Track form: calls GET /api/v1/recordings (search + recording detail). Response text is passed through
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

/** Binds #musicbrainz-track-search: query search, then detail fetch by MBID to populate track_* fields. */
function initMusicBrainzTrackSearch() {
    const root = document.getElementById('musicbrainz-track-search');
    if (!root) {
        return;
    }

    const searchUrl = root.dataset.searchUrl;
    const detailTemplate = root.dataset.detailUrl || '';
    const input = root.querySelector('.mb-query');
    const btn = root.querySelector('.mb-search-btn');
    const resultsEl = root.querySelector('.mb-results');
    const titleEl = document.getElementById('track_title');
    const durationEl = document.getElementById('track_duration');
    const mbidEl = document.getElementById('track_musicbrainzRecordingId');
    const artistDisplayEl = document.getElementById('track_artistDisplay');
    const previewWrap = document.getElementById('mb-track-form-preview');
    const previewImg = document.getElementById('mb-track-form-cover-preview-img');
    const setCoverPreview = createMbCoverPreviewSetter(previewWrap, previewImg, 'Cover preview');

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
            const items = recordings.map((a) => {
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
        resultsEl.innerHTML = '<p class="mb-loading">Loading recording details…</p>';
        try {
            const r = await fetch(detailUrl, { headers: { Accept: 'application/json' } });
            const data = unwrapMbApiData(await r.json());
            const det = data.details || {};
            if (titleEl && det.title) {
                titleEl.value = det.title;
            }
            if (durationEl && det.duration) {
                durationEl.value = det.duration;
            }
            if (artistDisplayEl && det.artist) {
                artistDisplayEl.value = det.artist;
            }
            if (mbidEl) {
                mbidEl.value = det.mbid || mbid;
            }
            setCoverPreview(data.coverFrontUrl || '');

            let extra = '<p class="mb-picked">✓ Filled from MusicBrainz.</p>';
            resultsEl.setAttribute('aria-busy', 'false');
            resultsEl.innerHTML = extra;
        } catch (err) {
            setCoverPreview('');
            resultsEl.setAttribute('aria-busy', 'false');
            resultsEl.innerHTML = '<p class="mb-error">Could not load full details. You can still save the track and MBID manually.</p>';
            if (mbidEl) {
                mbidEl.value = mbid;
            }
        }
    });
}

document.addEventListener('DOMContentLoaded', initMusicBrainzTrackSearch);
