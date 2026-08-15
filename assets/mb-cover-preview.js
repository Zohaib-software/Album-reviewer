/**
 * MusicBrainz form cover: keep preview hidden until the image has loaded (same for album + track).
 * Avoids the dark .mb-form-preview-cover-wrap background showing through while the CAA image decodes.
 */
export function createMbCoverPreviewSetter(previewWrap, previewImg, altText) {
    return function setCoverPreview(url) {
        if (!previewWrap || !previewImg) {
            return;
        }
        previewImg.onload = null;
        previewImg.onerror = null;
        if (!url) {
            previewWrap.hidden = true;
            previewImg.removeAttribute('src');
            return;
        }
        previewImg.alt = altText;
        previewImg.loading = 'eager';
        previewImg.decoding = 'sync';
        previewImg.onload = function () {
            previewWrap.hidden = false;
        };
        previewImg.onerror = function () {
            previewWrap.hidden = true;
            previewImg.removeAttribute('src');
        };
        previewWrap.hidden = true;
        previewImg.src = url;
        if (previewImg.complete && previewImg.naturalWidth > 0) {
            previewWrap.hidden = false;
        }
    };
}
