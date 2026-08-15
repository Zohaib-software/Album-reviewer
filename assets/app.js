import { clearTokens } from './oauth-api.js';
import './delete-confirm-modal.js';
import './review-show-delete.js';
import './review-form-api.js';
import './resource-form-api.js';
import './resource-delete-api.js';
import './styles/app.css';
import './album-search.js';
import './review-search.js';
import './track-search.js';
import './genre-search.js';
import './password-strength.js';
import './album-form.js';
import './musicbrainz-search.js';
import './musicbrainz-track-search.js';
import './review-musicbrainz-pick.js';
import './filter-sidebar.js';
import './itunes-preview.js';

document.addEventListener('DOMContentLoaded', function() {
    document.querySelectorAll('a.logout-link, a.logout-link-inline').forEach(function (link) {
        link.addEventListener('click', function (e) {
            e.preventDefault();
            clearTokens();
            window.location.href = link.href;
        });
    });

    const flashMessages = document.querySelectorAll('.flash-message');
    
    flashMessages.forEach(function(flash) {
        const closeBtn = flash.querySelector('.flash-close');
        
        if (closeBtn) {
            closeBtn.addEventListener('click', function() {
                flash.style.animation = 'fadeOut 0.3s ease-in forwards';
                setTimeout(function() {
                    flash.remove();
                }, 300);
            });
        }
        
        setTimeout(function() {
            flash.style.animation = 'fadeOut 0.3s ease-in forwards';
            setTimeout(function() {
                flash.remove();
            }, 300);
        }, 5000);
    });

    document.querySelectorAll('.form-group').forEach(function(group) {
        const error = group.querySelector('.form-errors');
        if (error) {
            const input = group.querySelector('.form-control');
            if (input) {
                input.classList.add('is-invalid');
            }
        }
    });
});
