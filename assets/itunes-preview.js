/**
 * Lazy-load iTunes 30s preview URLs via cached JSON API; pause other preview players when one plays.
 */
function pauseOtherItunesPreviews(current) {
    document.querySelectorAll('.itunes-preview-audio').forEach((el) => {
        if (el !== current) {
            el.pause();
        }
    });
}

function syncItunesPreviewButton(audio, btn) {
    const playing = !audio.paused;
    btn.classList.toggle('is-playing', playing);
    btn.setAttribute('aria-label', playing ? 'Pause preview' : 'Play preview');
}

function attachItunesPreviewButtonSync(audio, btn) {
    if (audio.dataset.previewUiBound === '1') {
        return;
    }
    audio.dataset.previewUiBound = '1';
    const sync = () => syncItunesPreviewButton(audio, btn);
    audio.addEventListener('play', sync);
    audio.addEventListener('pause', sync);
    audio.addEventListener('ended', sync);
}

document.addEventListener('DOMContentLoaded', () => {
    /** Album track row: left play icon delegates to the lazy preview control in the same row */
    document.body.addEventListener('click', (e) => {
        const decoy = e.target.closest('.track-number-preview-btn');
        if (!decoy) {
            return;
        }
        const row = decoy.closest('.track-item-row');
        const real = row?.querySelector('.track-item-preview-slot .btn-itunes-preview');
        if (real) {
            e.preventDefault();
            e.stopPropagation();
            real.click();
        }
    });

    document.body.addEventListener('play', (e) => {
        const t = e.target;
        if (t instanceof HTMLAudioElement && t.classList.contains('itunes-preview-audio')) {
            pauseOtherItunesPreviews(t);
        }
    }, true);

    document.body.addEventListener('click', async (e) => {
        const btn = e.target.closest('.btn-itunes-preview');
        if (!btn) {
            return;
        }
        const wrap = btn.closest('[data-itunes-preview]');
        if (!wrap) {
            return;
        }
        e.preventDefault();
        e.stopPropagation();

        const endpoint = wrap.dataset.previewUrl;
        const audio = wrap.querySelector('.itunes-preview-audio');
        const status = wrap.querySelector('.itunes-preview-status');

        if (!endpoint || !audio) {
            return;
        }

        if (audio.dataset.loaded === '1' && audio.src) {
            if (audio.paused) {
                try {
                    await audio.play();
                } catch {
                    /* user gesture / autoplay policy */
                }
            } else {
                audio.pause();
            }
            return;
        }

        btn.disabled = true;
        if (status) {
            status.textContent = '';
            status.classList.add('visually-hidden');
        }

        try {
            const res = await fetch(endpoint, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            });
            const data = await res.json().catch(() => ({}));
            if (!res.ok) {
                throw new Error(data.message || data.error || res.statusText || 'Request failed');
            }
            const payload = (data && typeof data === 'object' && data.data && typeof data.data === 'object')
                ? data.data
                : data;
            const previewUrl = payload && typeof payload === 'object' ? payload.previewUrl : null;

            if (!previewUrl || typeof previewUrl !== 'string') {
                if (status) {
                    status.textContent = 'No preview available for this track.';
                    status.classList.remove('visually-hidden');
                }
                btn.disabled = false;
                return;
            }
            audio.src = previewUrl;
            audio.hidden = true;
            audio.removeAttribute('controls');
            audio.dataset.loaded = '1';
            btn.classList.add('is-loaded');
            attachItunesPreviewButtonSync(audio, btn);
            try {
                await audio.play();
            } catch {
                /* user gesture may be required */
            }
            syncItunesPreviewButton(audio, btn);
        } catch {
            if (status) {
                status.textContent = 'Could not load preview. Try again later.';
                status.classList.remove('visually-hidden');
            }
        } finally {
            btn.disabled = false;
        }
    });
});
