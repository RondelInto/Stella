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

/*
 * SOP side panel (components/sop-panel): opened from the "Procedures" button in the header.
 * It has no backdrop, so the rest of the page stays usable. Its state (open + which SOP) is kept in
 * sessionStorage, so it re-opens on the next page and the user can follow the steps across modules.
 * The server checks every request with the same rules as the SOP Library.
 */
const SOP_PANEL_KEY = 'sc-sop-panel';

function sopPanelState() {
    try {
        return JSON.parse(sessionStorage.getItem(SOP_PANEL_KEY)) ?? {};
    } catch {
        return {};
    }
}

function saveSopPanelState(state) {
    try {
        sessionStorage.setItem(SOP_PANEL_KEY, JSON.stringify({ ...sopPanelState(), ...state }));
    } catch {
        // Private mode or storage full: the panel still works, it just won't re-open on the next page.
    }
}

document.addEventListener('DOMContentLoaded', () => {
    const panel = document.getElementById('sopPanel');
    if (!panel) return;

    const body = panel.querySelector('[data-sop-panel-body]');
    const heading = panel.querySelector('[data-sop-panel-heading]');
    const back = panel.querySelector('[data-sop-panel-back]');
    const offcanvas = bootstrap.Offcanvas.getOrCreateInstance(panel);
    const defaultHeading = heading.textContent;

    async function load(url) {
        body.innerHTML = '<div class="p-3 text-muted small">Loading…</div>';
        const response = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'text/html' } });
        if (!response.ok) throw new Error(String(response.status));
        body.innerHTML = await response.text();
        body.scrollTop = 0;
    }

    async function showList() {
        heading.textContent = defaultHeading;
        back.classList.add('d-none');
        saveSopPanelState({ sop: null });
        try {
            await load(panel.dataset.listUrl);
        } catch {
            body.innerHTML = '<div class="p-3 text-danger small">The procedures could not be loaded. Please try again.</div>';
        }
    }

    async function showSop(id) {
        back.classList.remove('d-none');
        saveSopPanelState({ sop: id });
        try {
            await load(panel.dataset.showUrl.replace('__ID__', encodeURIComponent(id)));
            heading.textContent = body.querySelector('[data-sop-panel-title]')?.dataset.sopPanelTitle ?? defaultHeading;
        } catch {
            // No longer visible to this user (archived, role changed) or deleted: go back to the list.
            await showList();
        }
    }

    function open(id = null) {
        offcanvas.show();
        if (id) showSop(id);
    }

    // Opening from the header button: show what was open last, or the list.
    panel.addEventListener('show.bs.offcanvas', () => {
        if (!body.dataset.loaded) {
            body.dataset.loaded = '1';
            const { sop } = sopPanelState();
            sop ? showSop(sop) : showList();
        }
    });
    panel.addEventListener('shown.bs.offcanvas', () => {
        document.body.classList.add('sop-panel-open');
        saveSopPanelState({ open: true });
    });
    panel.addEventListener('hidden.bs.offcanvas', () => {
        document.body.classList.remove('sop-panel-open');
        saveSopPanelState({ open: false });
    });

    back.addEventListener('click', showList);

    // Inside the panel: open an SOP in place, filter the list.
    body.addEventListener('click', (event) => {
        const link = event.target.closest('[data-sop-panel-open]');
        if (!link) return;
        event.preventDefault();
        showSop(link.dataset.sopPanelOpen);
    });
    body.addEventListener('input', (event) => {
        if (!event.target.matches('[data-sop-panel-filter]')) return;
        const term = event.target.value.trim().toLowerCase();
        let shown = 0;
        body.querySelectorAll('[data-sop-panel-group]').forEach((group) => {
            let groupShown = 0;
            group.querySelectorAll('[data-sop-panel-text]').forEach((item) => {
                const match = item.dataset.sopPanelText.includes(term);
                item.classList.toggle('d-none', !match);
                groupShown += match ? 1 : 0;
            });
            group.classList.toggle('d-none', groupShown === 0);
            shown += groupShown;
        });
        body.querySelector('[data-sop-panel-empty]')?.classList.toggle('d-none', shown > 0);
    });

    // Buttons elsewhere (e.g. on an SOP page) that open a procedure in the panel.
    document.addEventListener('click', (event) => {
        const button = event.target.closest('[data-sop-open]');
        if (!button) return;
        event.preventDefault();
        body.dataset.loaded = '1';
        open(button.dataset.sopOpen);
    });

    // Re-open on this page if it was open on the previous one, without the slide-in animation.
    if (sopPanelState().open) {
        panel.classList.add('sop-panel-instant');
        offcanvas.show();
        setTimeout(() => panel.classList.remove('sop-panel-instant'), 50);
    }
});
