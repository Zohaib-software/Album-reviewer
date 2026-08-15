document.addEventListener('DOMContentLoaded', function() {
    const passwordInput = document.querySelector('[data-password-field]') || document.getElementById('registration_form_plainPassword');
    const confirmInput = document.querySelector('[data-password-confirm]') || document.getElementById('registration_form_confirmPassword');
    const strengthFill = document.getElementById('password-strength-fill');
    const strengthText = document.getElementById('password-strength-text');
    const strengthBar = document.querySelector('.password-strength');

    if (!passwordInput || !strengthFill || !strengthText) {
        return;
    }

    function calculateStrength(password) {
        let strength = 0;
        
        if (password.length >= 8) strength++;
        if (/[a-z]/.test(password)) strength++;
        if (/[A-Z]/.test(password)) strength++;
        if (/\d/.test(password)) strength++;
        if (/[@$!%*?&]/.test(password)) strength++;

        return strength;
    }

    function updateStrengthIndicator(password) {
        if (!password) {
            strengthBar.style.display = 'none';
            return;
        }

        strengthBar.style.display = 'block';
        const strength = calculateStrength(password);
        const percentage = (strength / 5) * 100;

        strengthFill.style.width = percentage + '%';

        if (strength <= 2) {
            strengthFill.className = 'password-strength-fill weak';
            strengthText.textContent = 'Weak';
        } else if (strength <= 3) {
            strengthFill.className = 'password-strength-fill fair';
            strengthText.textContent = 'Fair';
        } else if (strength <= 4) {
            strengthFill.className = 'password-strength-fill good';
            strengthText.textContent = 'Good';
        } else {
            strengthFill.className = 'password-strength-fill strong';
            strengthText.textContent = 'Strong';
        }
    }

    function validateMatch() {
        if (!confirmInput) return;

        const password = passwordInput.value;
        const confirm = confirmInput.value;

        if (confirm && password !== confirm) {
            confirmInput.setCustomValidity('Passwords do not match');
        } else {
            confirmInput.setCustomValidity('');
        }
    }

    passwordInput.addEventListener('input', function() {
        updateStrengthIndicator(this.value);
        validateMatch();
    });

    if (confirmInput) {
        confirmInput.addEventListener('input', validateMatch);
    }
});
