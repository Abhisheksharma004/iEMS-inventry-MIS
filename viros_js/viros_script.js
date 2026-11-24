/**
 * iEMS - viros_script.js
 * Client-Side Authentication & Interactions
 */

document.addEventListener('DOMContentLoaded', function () {
    const loginForm = document.getElementById('loginForm');
    const usernameInput = document.getElementById('username');
    const passwordInput = document.getElementById('password');
    const rememberCheckbox = document.getElementById('remember');
    const togglePassword = document.getElementById('togglePassword');
    const eyeIcon = document.getElementById('eyeIcon');

    // 1. Remember Me: Autofill username if previously saved
    const savedUser = localStorage.getItem('iems_remember_user');
    if (savedUser && usernameInput) {
        usernameInput.value = savedUser;
        if (rememberCheckbox) rememberCheckbox.checked = true;
    }

    // 2. Password Visibility Eye Toggle
    if (togglePassword && passwordInput && eyeIcon) {
        togglePassword.addEventListener('click', function () {
            const isPassword = passwordInput.getAttribute('type') === 'password';
            passwordInput.setAttribute('type', isPassword ? 'text' : 'password');

            if (isPassword) {
                // Eye slash icon
                eyeIcon.innerHTML = `
                    <path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"></path>
                    <line x1="1" y1="1" x2="23" y2="23"></line>
                `;
            } else {
                // Normal eye icon
                eyeIcon.innerHTML = `
                    <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                    <circle cx="12" cy="12" r="3"></circle>
                `;
            }
        });
    }

    // 3. AJAX Login Form Submission to viros_api/viros_login.php
    if (loginForm) {
        loginForm.addEventListener('submit', function (e) {
            e.preventDefault();

            const username = usernameInput ? usernameInput.value.trim() : '';
            const password = passwordInput ? passwordInput.value.trim() : '';
            const remember = rememberCheckbox ? rememberCheckbox.checked : false;

            if (!username || !password) {
                showToast('Please enter both username/email and password.', 'error');
                return;
            }

            // Save or clear Remember Me
            if (remember) {
                localStorage.setItem('iems_remember_user', username);
            } else {
                localStorage.removeItem('iems_remember_user');
            }

            // Button loading state
            const submitBtn = loginForm.querySelector('.btn-login');
            const originalBtnText = submitBtn ? submitBtn.innerHTML : 'Log In';
            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.innerHTML = '<span class="spinner"></span> Signing in...';
            }

            // Call viros_api/viros_login.php
            fetch('viros_api/viros_login.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({
                    username: username,
                    password: password,
                    remember: remember
                })
            })
            .then(function (response) {
                return response.json();
            })
            .then(function (result) {
                if (result.status) {
                    if (submitBtn) {
                        submitBtn.innerHTML = 'Success! Redirecting...';
                    }
                    showToast('Login successful. Redirecting...', 'success');
                    setTimeout(function () {
                        window.location.href = (result.data && result.data.redirect_url) ? result.data.redirect_url : 'dashboard.php';
                    }, 400);
                } else {
                    if (submitBtn) {
                        submitBtn.disabled = false;
                        submitBtn.innerHTML = originalBtnText;
                    }
                    showToast(result.message || 'Invalid username or password.', 'error');
                }
            })
            .catch(function (error) {
                // If fetch fails (network error), fallback to regular form submit
                loginForm.submit();
            });
        });
    }
});
