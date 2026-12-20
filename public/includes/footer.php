</div>
</main>

<?php require_once __DIR__.'/portal-updater/footer.php'; PortalSuiteUi\footer('vCard CMS','Wiwaltill/vCard-CMS',is_logged_in()?'/admin/update':null); ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"></script>

<script>
  (function() {
    const key = 'vcard-admin-theme-mode';
    const html = document.documentElement;
    const system = window.matchMedia('(prefers-color-scheme: dark)');
    const defaultMode = html.getAttribute('data-bs-theme-mode') || 'auto';
    const label = document.querySelector('[data-theme-mode-label]');

    function resolvedTheme(mode) {
      return mode === 'auto' ? (system.matches ? 'dark' : 'light') : mode;
    }

    function apply(mode, persist) {
      html.setAttribute('data-bs-theme-mode', mode);
      html.setAttribute('data-bs-theme', resolvedTheme(mode));
      if (label) label.textContent = mode.charAt(0).toUpperCase() + mode.slice(1);
      document.querySelectorAll('[data-theme-value]').forEach(function(item) {
        item.classList.toggle('active', item.dataset.themeValue === mode);
      });
      if (persist) localStorage.setItem(key, mode);
    }

    apply(localStorage.getItem(key) || defaultMode, false);
    system.addEventListener('change', function() {
      if ((localStorage.getItem(key) || defaultMode) === 'auto') apply('auto', false);
    });
    document.querySelectorAll('[data-theme-value]').forEach(function(item) {
      item.addEventListener('click', function() {
        apply(item.dataset.themeValue, true);
      });
    });
  })();
</script>
<script src="/assets/js/browser-images.js" defer></script>
<script src="/assets/js/unsaved-changes.js" defer></script>
</body>

</html>
