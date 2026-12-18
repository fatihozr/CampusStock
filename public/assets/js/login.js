/**
 * Giriş sayfası: parolayı göster/gizle ve gönderim sırasında düğmeyi kilitleme.
 */

const toggleButton = document.getElementById('btnTogglePassword');
const passwordInput = document.getElementById('password');
const toggleIcon = document.getElementById('toggleIcon');

if (toggleButton && passwordInput && toggleIcon) {
    toggleButton.addEventListener('click', () => {
        const isHidden = passwordInput.type === 'password';
        passwordInput.type = isHidden ? 'text' : 'password';
        toggleIcon.className = isHidden ? 'icon icon-eye' : 'icon icon-eye-slash';
    });
}

const loginForm = document.getElementById('loginForm');
const submitButton = document.getElementById('btnSubmit');
const submitText = document.getElementById('btnText');
const submitIcon = document.getElementById('btnIcon');

if (loginForm && submitButton) {
    loginForm.addEventListener('submit', () => {
        if (!loginForm.checkValidity()) return;
        submitButton.disabled = true;
        if (submitText) submitText.textContent = 'Giriş Yapılıyor...';
        if (submitIcon) submitIcon.className = 'spinner-border spinner-border-sm ms-2';
    });
}
