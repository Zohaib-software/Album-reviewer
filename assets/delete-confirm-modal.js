/**
 * In-app delete confirmation for .delete-form and #review-delete-form.
 * Intercepts submit-button clicks in capture phase (reliable with Turbo / odd submit targets),
 * plus submit capture for implicit submission. OAuth delete handlers run only after confirm.
 */
const FORM_SELECTOR = 'form.delete-form, form#review-delete-form';

const DEFAULT_MESSAGE = 'Are you sure you want to delete this item? This cannot be undone.';

const SUBMIT_ACTIVATOR_SELECTOR = 'button[type="submit"], input[type="submit"], input[type="image"]';

/**
 * @param {SubmitEvent|Event} e
 * @returns {HTMLFormElement|null}
 */
function getMatchedDeleteFormFromSubmitEvent(e) {
    const t = e.target;
    if (t instanceof HTMLFormElement && t.matches(FORM_SELECTOR)) {
        return t;
    }
    if ('submitter' in e && e.submitter) {
        const f = e.submitter.form;
        if (f && f.matches(FORM_SELECTOR)) {
            return f;
        }
    }
    if (t instanceof Element) {
        const f = t.closest('form');
        if (f && f.matches(FORM_SELECTOR)) {
            return f;
        }
    }
    return null;
}

/**
 * @param {Event} e
 * @returns {{ form: HTMLFormElement, submitter: HTMLElement } | null}
 */
function getDeleteFormFromSubmitActivatorClick(e) {
    if (e.type === 'click' && e.button !== 0) {
        return null;
    }
    const t = e.target;
    if (!(t instanceof Element)) {
        return null;
    }
    const activator = t.closest(SUBMIT_ACTIVATOR_SELECTOR);
    if (!activator) {
        return null;
    }
    const form = activator.form;
    if (!form || !form.matches(FORM_SELECTOR)) {
        return null;
    }
    return { form, submitter: activator };
}

export function ensureModal() {
    let root = document.getElementById('delete-confirm-modal');
    if (root && typeof root.open === 'function') {
        return root;
    }
    if (root) {
        root.remove();
    }
    root = document.createElement('div');
    root.id = 'delete-confirm-modal';
    root.className = 'confirm-modal';
    root.setAttribute('role', 'dialog');
    root.setAttribute('aria-modal', 'true');
    root.setAttribute('aria-labelledby', 'delete-confirm-modal-title');
    root.innerHTML = `
        <div class="confirm-modal-overlay" data-confirm-dismiss tabindex="-1"></div>
        <div class="confirm-modal-content">
            <div class="confirm-modal-header">
                <h2 id="delete-confirm-modal-title" class="confirm-modal-title">Confirm delete</h2>
                <button type="button" class="confirm-modal-close" aria-label="Close">&times;</button>
            </div>
            <div class="confirm-modal-body">
                <p class="confirm-modal-message"></p>
            </div>
            <div class="confirm-modal-footer">
                <button type="button" class="btn btn-secondary" data-confirm-cancel>Cancel</button>
                <button type="button" class="btn btn-danger" data-confirm-ok>Delete</button>
            </div>
        </div>
    `;
    document.body.appendChild(root);

    const titleEl = root.querySelector('.confirm-modal-title');
    const messageEl = root.querySelector('.confirm-modal-message');
    const okBtn = root.querySelector('[data-confirm-ok]');
    const cancelBtn = root.querySelector('[data-confirm-cancel]');
    const closeBtn = root.querySelector('.confirm-modal-close');
    const overlay = root.querySelector('[data-confirm-dismiss]');

    let resolvePromise = null;
    let previousActive = null;

    function close(result) {
        root.classList.remove('confirm-modal--open');
        root.style.display = 'none';
        document.removeEventListener('keydown', onKeydown);
        if (previousActive && typeof previousActive.focus === 'function') {
            previousActive.focus();
        }
        previousActive = null;
        const r = resolvePromise;
        resolvePromise = null;
        if (r) {
            r(result);
        }
    }

    function onKeydown(ev) {
        if (ev.key === 'Escape') {
            ev.preventDefault();
            close(false);
        }
    }

    function open(title, message) {
        return new Promise((resolve) => {
            resolvePromise = resolve;
            previousActive = document.activeElement;
            titleEl.textContent = title;
            messageEl.textContent = message;
            root.classList.add('confirm-modal--open');
            root.style.display = 'flex';
            document.addEventListener('keydown', onKeydown);
            okBtn.focus();
        });
    }

    okBtn.addEventListener('click', () => close(true));
    cancelBtn.addEventListener('click', () => close(false));
    closeBtn.addEventListener('click', () => close(false));
    overlay.addEventListener('click', () => close(false));

    root.open = open;
    return root;
}

/**
 * @param {HTMLFormElement} form
 * @param {HTMLElement|null} submitter
 */
function afterDeleteConfirmed(form, submitter) {
    form.dataset.deleteApiConfirmed = '1';
    form.dataset.deleteConfirmBypass = '1';
    if (submitter && submitter.isConnected && typeof form.requestSubmit === 'function') {
        form.requestSubmit(submitter);
    } else if (typeof form.requestSubmit === 'function') {
        form.requestSubmit();
    } else {
        form.submit();
    }
}

/**
 * @param {HTMLFormElement} form
 * @param {HTMLElement|null} submitter
 * @param {Event} ev
 */
function showDeleteConfirmThenSubmit(form, submitter, ev) {
    if (form.dataset.deleteConfirmBypass === '1') {
        return;
    }

    delete form.dataset.deleteApiConfirmed;

    ev.preventDefault();
    ev.stopImmediatePropagation();

    const modal = ensureModal();
    const message = form.dataset.confirmMessage || DEFAULT_MESSAGE;
    const title = form.dataset.confirmTitle || 'Confirm delete';

    modal.open(title, message).then((ok) => {
        if (!ok) {
            return;
        }
        afterDeleteConfirmed(form, submitter);
    });
}

function initDeleteConfirmModal() {
    if (window.__deleteConfirmModalBound) {
        return;
    }
    window.__deleteConfirmModalBound = true;

    window.addEventListener(
        'click',
        (e) => {
            const hit = getDeleteFormFromSubmitActivatorClick(e);
            if (!hit) {
                return;
            }
            const { form, submitter } = hit;
            if (form.dataset.deleteConfirmBypass === '1') {
                return;
            }
            showDeleteConfirmThenSubmit(form, submitter, e);
        },
        true,
    );

    window.addEventListener(
        'submit',
        (e) => {
            const form = getMatchedDeleteFormFromSubmitEvent(e);
            if (!form) {
                return;
            }

            if (form.dataset.deleteConfirmBypass === '1') {
                delete form.dataset.deleteConfirmBypass;
                return;
            }

            const submitter = 'submitter' in e ? e.submitter : null;
            showDeleteConfirmThenSubmit(form, submitter, e);
        },
        true,
    );
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initDeleteConfirmModal);
} else {
    initDeleteConfirmModal();
}
