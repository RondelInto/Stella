{{--
    Applies the saved colour theme before the page paints, so dark mode never flashes white.
    Choices: 'light', 'dark' or 'auto' (follow the device setting). Saved in localStorage per browser.
    Kept inline (not in app.js) because it has to run before the stylesheet renders the page.
--}}
<script>
    (() => {
        const stored = (() => { try { return localStorage.getItem('sc-theme'); } catch (e) { return null; } })();
        const choice = ['light', 'dark', 'auto'].includes(stored) ? stored : 'auto';
        const dark = choice === 'dark' || (choice === 'auto' && window.matchMedia('(prefers-color-scheme: dark)').matches);
        document.documentElement.setAttribute('data-bs-theme', dark ? 'dark' : 'light');
        document.documentElement.dataset.themeChoice = choice;
    })();
</script>
