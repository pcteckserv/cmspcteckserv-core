<script>
(() => {
    const root = document.documentElement;
    const valid = value => ['light', 'dark', 'system'].includes(value);
    let preference = 'system';
    try { const saved = localStorage.getItem('cms-admin-theme'); if (valid(saved)) preference = saved; } catch {}
    const media = typeof window.matchMedia === 'function' ? window.matchMedia('(prefers-color-scheme: dark)') : null;
    const apply = () => {
        root.setAttribute('data-bs-theme', preference === 'system' ? (media?.matches ? 'dark' : 'light') : preference);
        root.setAttribute('data-cms-theme-preference', preference);
        document.querySelectorAll('[data-cms-theme-choice]').forEach(button => {
            const selected = button.dataset.cmsThemeChoice === preference;
            button.classList.toggle('active', selected);
            button.setAttribute('aria-pressed', String(selected));
        });
    };
    apply();
    document.addEventListener('DOMContentLoaded', apply, {once: true});
    document.addEventListener('click', event => {
        const button = event.target.closest?.('[data-cms-theme-choice]');
        if (!button || !valid(button.dataset.cmsThemeChoice)) return;
        preference = button.dataset.cmsThemeChoice;
        try { localStorage.setItem('cms-admin-theme', preference); } catch {}
        apply();
    });
    const changed = () => { if (preference === 'system') apply(); };
    if (media?.addEventListener) media.addEventListener('change', changed);
    else media?.addListener?.(changed);
    window.addEventListener('storage', event => {
        if (event.key !== 'cms-admin-theme' && event.key !== null) return;
        preference = valid(event.newValue) ? event.newValue : 'system';
        apply();
    });
})();
</script>
