(() => {
  const html = document.documentElement;
  const key = 'vcard-admin-theme-mode';
  const modes = ['auto', 'light', 'dark'];
  const system = matchMedia('(prefers-color-scheme: dark)');
  const fallback = modes.includes(html.dataset.bsThemeMode) ? html.dataset.bsThemeMode : 'auto';
  const stored = () => { try { return localStorage.getItem(key); } catch (_) { return null; } };
  let selected = modes.includes(stored()) ? stored() : fallback;
  function apply(mode, persist = false) {
    selected = modes.includes(mode) ? mode : fallback;
    html.dataset.bsThemeMode = selected;
    html.dataset.bsTheme = selected === 'auto' ? (system.matches ? 'dark' : 'light') : selected;
    const choice = document.querySelector(`[data-theme-value="${selected}"]`);
    const label = document.querySelector('[data-theme-mode-label]');
    if (label) label.textContent = choice?.textContent.trim() || selected;
    const icon = document.querySelector('[data-theme-current-icon]');
    if (icon) icon.className = `bi bi-${{auto:'circle-half',light:'sun',dark:'moon-stars'}[selected]}`;
    document.querySelectorAll('[data-theme-value]').forEach(item => {
      const active = item.dataset.themeValue === selected;
      item.classList.toggle('active', active);
      item.setAttribute('aria-pressed', String(active));
    });
    if (persist) { try { localStorage.setItem(key, selected); } catch (_) { /* Session-only choice. */ } }
  }
  apply(selected);
  system.addEventListener('change', () => { if (selected === 'auto') apply('auto'); });
  const bind = () => {
    document.querySelectorAll('[data-theme-value]').forEach(item => item.addEventListener('click', () => apply(item.dataset.themeValue, true)));
    apply(selected);
  };
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', bind, {once:true});
  else bind();
})();
