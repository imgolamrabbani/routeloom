(function () {
  const root = document.documentElement;
  const saved = localStorage.getItem('routeloom_theme');
  if (saved === 'light' || saved === 'dark') {
    root.setAttribute('data-theme', saved);
  }

  const toggleBtn = document.getElementById('theme-toggle');
  function syncLabel() {
    if (!toggleBtn) return;
    const current = root.getAttribute('data-theme') || 'dark';
    toggleBtn.textContent = current === 'light' ? 'Dark Mode' : 'Light Mode';
  }
  syncLabel();

  if (toggleBtn) {
    toggleBtn.addEventListener('click', function () {
      const next = root.getAttribute('data-theme') === 'light' ? 'dark' : 'light';
      root.setAttribute('data-theme', next);
      localStorage.setItem('routeloom_theme', next);
      syncLabel();
    });
  }

  const snippets = {
    rules: {
      code: `# Exact & Wildcard Redirects (Zero MySQL Table Bloat)
/old-pricing      ->  /pricing            [301 Permanent]
/blog/*           ->  /articles/$1        [301 Permanent]
/docs/v1/*        ->  /docs/v2/$1         [302 Temporary]
/legacy-promo     ->  (Gone)              [410 Gone]

# Auto-Slug Watcher:
# post_updated hook creates 301 automatically when a post slug changes.`,
      status: '4 rules active · 0 extra MySQL tables'
    },
    loop: {
      code: `# Pre-Save DFS Redirect Loop Guard
Attempted Rule:  /docs  ->  /documentation
Existing Rule:   /documentation  ->  /guides
Existing Rule:   /guides  ->  /docs

[BLOCKED] Cycle detected: /docs -> /documentation -> /guides -> /docs
Rule rejected before saving to prevent infinite 301 loops.`,
      status: 'Loop Guard: Cycle blocked before save'
    },
    export: {
      code: `# Pro: Apache .htaccess & Nginx Static Rule Export
# Run redirects at the web server layer before PHP boots!

<IfModule mod_rewrite.c>
  RewriteEngine On
  RewriteRule ^old-pricing/?$ /pricing [R=301,L]
  RewriteRule ^blog/(.*)$ /articles/$1 [R=301,L]
</IfModule>

# Nginx:
location = /old-pricing { return 301 /pricing; }
rewrite ^/blog/(.*)$ /articles/$1 permanent;`,
      status: 'Exported .htaccess & Nginx · 0ms PHP overhead'
    }
  };

  const tabs = document.querySelectorAll('[data-snippet]');
  const codeEl = document.getElementById('preview-code');
  const statusEl = document.getElementById('preview-status');

  tabs.forEach(function (tab) {
    tab.addEventListener('click', function () {
      tabs.forEach(function (t) { t.classList.remove('active'); });
      tab.classList.add('active');
      const item = snippets[tab.getAttribute('data-snippet')];
      if (item && codeEl && statusEl) {
        codeEl.textContent = item.code;
        statusEl.textContent = item.status;
      }
    });
  });
})();
