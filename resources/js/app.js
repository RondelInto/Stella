import './bootstrap';

// Bootstrap 5 JavaScript (dropdowns, modals, offcanvas sidebar, alerts, etc.)
import * as bootstrap from 'bootstrap';
window.bootstrap = bootstrap;

/*
 * Colour theme (light / dark / same as device). The first paint is handled by the inline script in
 * layouts/partials/theme-script; this keeps it in sync afterwards. Other scripts (e.g. charts) can
 * listen for the 'sc:themechange' event to redraw.
 */
const THEME_KEY = 'sc-theme';
const darkQuery = window.matchMedia('(prefers-color-scheme: dark)');

function themeChoice() {
    try {
        const stored = localStorage.getItem(THEME_KEY);
        return ['light', 'dark', 'auto'].includes(stored) ? stored : 'auto';
    } catch {
        return 'auto';
    }
}

function applyTheme(choice) {
    const theme = choice === 'auto' ? (darkQuery.matches ? 'dark' : 'light') : choice;
    const root = document.documentElement;
    const changed = root.getAttribute('data-bs-theme') !== theme;

    root.setAttribute('data-bs-theme', theme);
    root.dataset.themeChoice = choice;
    document.querySelectorAll('[data-theme-value]').forEach((button) => {
        const active = button.dataset.themeValue === choice;
        button.classList.toggle('active', active);
        button.setAttribute('aria-pressed', active ? 'true' : 'false');
    });

    if (changed) {
        document.dispatchEvent(new CustomEvent('sc:themechange', { detail: { theme } }));
    }
}

darkQuery.addEventListener('change', () => {
    if (themeChoice() === 'auto') applyTheme('auto');
});

// Reports are printed on white paper whatever theme is on screen.
let themeBeforePrint = null;
window.addEventListener('beforeprint', () => {
    themeBeforePrint = document.documentElement.getAttribute('data-bs-theme');
    document.documentElement.setAttribute('data-bs-theme', 'light');
});
window.addEventListener('afterprint', () => {
    if (themeBeforePrint) document.documentElement.setAttribute('data-bs-theme', themeBeforePrint);
});

document.addEventListener('DOMContentLoaded', () => {
    applyTheme(themeChoice());
    document.querySelectorAll('[data-theme-value]').forEach((button) => {
        button.addEventListener('click', () => {
            try {
                localStorage.setItem(THEME_KEY, button.dataset.themeValue);
            } catch {
                // Storage blocked (private window): the choice still applies until the page is left.
            }
            applyTheme(button.dataset.themeValue);
        });
    });

    // Ctrl+K (Cmd+K on Mac) jumps to the header search; on small screens it opens the search page.
    document.addEventListener('keydown', (event) => {
        if (!(event.ctrlKey || event.metaKey) || event.key.toLowerCase() !== 'k') return;
        const input = document.getElementById('header-search');
        if (input && input.offsetParent !== null) {
            event.preventDefault();
            input.focus();
            input.select();
            return;
        }
        const link = document.querySelector('[data-search-link]');
        if (link) {
            event.preventDefault();
            window.location.href = link.href;
        }
    });

    // Re-open a modal after a failed form submission (e.g. wrong password on "Delete Account").
    document.querySelectorAll('.modal[data-show-on-load="true"]').forEach((el) => {
        bootstrap.Modal.getOrCreateInstance(el).show();
    });

    // Show/hide password: <button type="button" data-password-toggle="#password"><i class="bi bi-eye"></i></button>
    document.querySelectorAll('[data-password-toggle]').forEach((button) => {
        const input = document.querySelector(button.dataset.passwordToggle);
        const icon = button.querySelector('i');
        if (!input) return;

        button.addEventListener('click', () => {
            const show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            icon?.classList.toggle('bi-eye', !show);
            icon?.classList.toggle('bi-eye-slash', show);
            const label = show ? button.dataset.labelHide : button.dataset.labelShow;
            if (label) {
                button.setAttribute('aria-label', label);
                button.title = label;
            }
            button.setAttribute('aria-pressed', show ? 'true' : 'false');
            input.focus();
        });
    });

    // Confirmation dialog for important actions:
    // <form data-confirm="Are you sure?"> ... </form>
    document.querySelectorAll('form[data-confirm]').forEach((form) => {
        form.addEventListener('submit', (event) => {
            if (!window.confirm(form.dataset.confirm)) {
                event.preventDefault();
            }
        });
    });
});
