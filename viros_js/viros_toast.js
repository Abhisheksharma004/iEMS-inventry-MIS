/**
 * iEMS - Global Toast Notification System
 * File: viros_js/viros_toast.js
 * Ultra-clean, compact, simple top-right notification
 * Usage:
 *   showToast('Incorrect password. Please try again.', 'error');
 *   showToast('Login successful!', 'success');
 */

(function () {
    let container = null;

    function getContainer() {
        if (!container || !document.body.contains(container)) {
            container = document.querySelector('.viros-toast-container');
            if (!container) {
                container = document.createElement('div');
                container.className = 'viros-toast-container';
                document.body.appendChild(container);
            }
        }
        return container;
    }

    const ICONS = {
        error: `
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                <circle cx="12" cy="12" r="10"></circle>
                <line x1="12" y1="8" x2="12" y2="12"></line>
                <line x1="12" y1="16" x2="12.01" y2="16"></line>
            </svg>`,
        success: `
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                <polyline points="20 6 9 17 4 12"></polyline>
            </svg>`,
        info: `
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                <circle cx="12" cy="12" r="10"></circle>
                <line x1="12" y1="16" x2="12" y2="12"></line>
                <line x1="12" y1="8" x2="12.01" y2="8"></line>
            </svg>`,
        warning: `
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path>
                <line x1="12" y1="9" x2="12" y2="13"></line>
                <line x1="12" y1="17" x2="12.01" y2="17"></line>
            </svg>`
    };

    function showToast(message, type = 'error', duration = 3000) {
        if (!message) return;

        const cont = getContainer();
        const safeType = ICONS[type] ? type : 'info';
        const toast = document.createElement('div');
        toast.className = `viros-toast toast-${safeType}`;

        const iconHtml = ICONS[safeType];

        toast.innerHTML = `
            <span class="viros-toast-icon">${iconHtml}</span>
            <span class="viros-toast-msg">${escapeHtml(message)}</span>
            <button type="button" class="viros-toast-close" title="Close" aria-label="Close">&times;</button>
        `;

        function removeToast() {
            if (toast.classList.contains('toast-hiding')) return;
            toast.classList.add('toast-hiding');
            setTimeout(() => {
                if (toast.parentNode) {
                    toast.parentNode.removeChild(toast);
                }
            }, 180);
        }

        const closeBtn = toast.querySelector('.viros-toast-close');
        if (closeBtn) {
            closeBtn.addEventListener('click', removeToast);
        }

        if (duration > 0) {
            setTimeout(removeToast, duration);
        }

        cont.appendChild(toast);
    }

    function escapeHtml(str) {
        const div = document.createElement('div');
        div.textContent = str;
        return div.innerHTML;
    }

    window.showToast = showToast;
    window.virosToast = { show: showToast };
})();
