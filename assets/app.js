import './styles/app.css';
import './album-search.js';
import './review-search.js';
import './track-search.js';
import './genre-search.js';
import './password-strength.js';
import './album-form.js';
import './filter-sidebar.js';

document.addEventListener('DOMContentLoaded', function() {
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
