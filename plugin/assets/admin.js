(() => {
  'use strict';

  const cfg = window.RouteLoomConfig || { restUrl: '/wp-json/routeloom/v1/', nonce: '', checkoutUrl: '' };
  const root = document.getElementById('routeloom-app');
  if (!root) return;

  const state = {
    tab: 'rules',
    rules: [],
    ring404: [],
    license: { tier: 'free', offlineGraceActive: false },
    audit: null,
    serverExport: '',
    testResult: null,
    message: '',
  };

  async function api(endpoint, options = {}) {
    const res = await fetch(cfg.restUrl + endpoint, {
      ...options,
      headers: {
        'Content-Type': 'application/json',
        'X-WP-Nonce': cfg.nonce,
        ...(options.headers || {}),
      },
    });
    const data = await res.json();
    if (!res.ok) {
      throw new Error(data.message || data.error || `HTTP ${res.status}`);
    }
    return data;
  }

  function esc(str) {
    return String(str ?? '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');
  }

  async function loadAll() {
    const data = await api('state');
    state.rules = data.rules || [];
    state.ring404 = data.ring404 || [];
    state.license = data.license || { tier: 'free', offlineGraceActive: false };
    render();
  }

  function render() {
    const isPro = state.license.tier === 'pro';
    root.innerHTML = `
      <div class="rl-header">
        <span class="rl-badge ${isPro ? 'rl-badge-pro' : ''}">${isPro ? 'PRO' : 'FREE'}</span>
        <span class="rl-muted">${state.rules.length} active redirect rule(s) · Zero MySQL log bloat</span>
      </div>
      ${state.message ? `<div class="notice notice-info"><p>${esc(state.message)}</p></div>` : ''}
      <nav class="nav-tab-wrapper">
        <a href="#rules" data-tab="rules" class="nav-tab ${state.tab === 'rules' ? 'nav-tab-active' : ''}">Redirects</a>
        <a href="#404" data-tab="404" class="nav-tab ${state.tab === '404' ? 'nav-tab-active' : ''}">404 Ring Monitor (Pro)</a>
        <a href="#export" data-tab="export" class="nav-tab ${state.tab === 'export' ? 'nav-tab-active' : ''}">.htaccess / Nginx (Pro)</a>
        <a href="#audit" data-tab="audit" class="nav-tab ${state.tab === 'audit' ? 'nav-tab-active' : ''}">Chain Audit (Pro)</a>
        <a href="#license" data-tab="license" class="nav-tab ${state.tab === 'license' ? 'nav-tab-active' : ''}">License</a>
      </nav>
      <div class="rl-panel" id="rl-panel"></div>
    `;

    root.querySelectorAll('[data-tab]').forEach((el) => {
      el.addEventListener('click', (e) => {
        e.preventDefault();
        state.tab = el.getAttribute('data-tab') || 'rules';
        render();
      });
    });

    const panel = document.getElementById('rl-panel');
    if (!panel) return;

    if (state.tab === 'rules') {
      panel.innerHTML = `
        <form id="rl-add-form" class="rl-form">
          <input name="source" placeholder="/old-path or /blog/*" required />
          <input name="target" placeholder="/new-path or https://..." />
          <select name="statusCode">
            <option value="301">301 Permanent</option>
            <option value="302">302 Temporary</option>
            <option value="307">307 Temporary Strict</option>
            <option value="410">410 Gone</option>
          </select>
          <select name="matchType">
            <option value="exact">Exact</option>
            <option value="wildcard">Wildcard (*)</option>
            <option value="regex">Regex (Pro)</option>
          </select>
          <button type="submit" class="button button-primary">Add Redirect</button>
          <button type="button" id="rl-migrate-301" class="button">Import Simple 301 Redirects</button>
          <button type="button" id="rl-import-auto" class="button">Auto-Import CSV (Redirection / Yoast / RankMath)</button>
          <button type="button" id="rl-export-csv" class="button">Export CSV</button>
        </form>
        <table class="widefat striped">
          <thead><tr><th>Source</th><th>Target</th><th>Status</th><th>Type</th><th>Hits</th><th>Action</th></tr></thead>
          <tbody>
            ${state.rules.map((r) => `
              <tr>
                <td><code>${esc(r.source)}</code></td>
                <td><code>${esc(r.target || '(410 Gone)')}</code></td>
                <td>${esc(r.statusCode)}</td>
                <td>${esc(r.matchType)}</td>
                <td>${esc(r.hits)}</td>
                <td><button class="button button-small rl-del" data-id="${esc(r.id)}">Delete</button></td>
              </tr>
            `).join('') || '<tr><td colspan="6">No redirect rules yet.</td></tr>'}
          </tbody>
        </table>
      `;

      document.getElementById('rl-add-form')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const fd = new FormData(e.target);
        try {
          await api('rules', {
            method: 'POST',
            body: JSON.stringify({
              source: fd.get('source'),
              target: fd.get('target'),
              statusCode: Number(fd.get('statusCode')),
              matchType: fd.get('matchType'),
            }),
          });
          state.message = 'Redirect rule saved.';
          await loadAll();
        } catch (err) {
          state.message = err.message;
          render();
        }
      });

      document.getElementById('rl-migrate-301')?.addEventListener('click', async () => {
        try {
          const res = await api('migrate/simple-301', { method: 'POST' });
          state.message = `Imported ${res.imported} rule(s) from Simple 301 Redirects.`;
          await loadAll();
        } catch (err) {
          state.message = err.message;
          render();
        }
      });

      document.getElementById('rl-import-auto')?.addEventListener('click', async () => {
        const csv = window.prompt('Paste CSV from Redirection, Yoast SEO, RankMath, or Simple 301 Redirects:');
        if (!csv) return;
        try {
          const res = await api('import/auto', {
            method: 'POST',
            body: JSON.stringify({ csv }),
          });
          state.message = `Auto-detected ${res.format}: imported ${res.imported} rule(s) (${res.skipped} skipped).`;
          await loadAll();
        } catch (err) {
          state.message = err.message;
          render();
        }
      });

      document.getElementById('rl-export-csv')?.addEventListener('click', async () => {
        const res = await api('export/csv');
        const blob = new Blob([res.csv], { type: 'text/csv;charset=utf-8' });
        const a = document.createElement('a');
        a.href = URL.createObjectURL(blob);
        a.download = 'routeloom-redirects.csv';
        a.click();
      });

      panel.querySelectorAll('.rl-del').forEach((btn) => {
        btn.addEventListener('click', async () => {
          const id = btn.getAttribute('data-id');
          await api(`rules/${encodeURIComponent(id)}`, { method: 'DELETE' });
          state.message = 'Redirect deleted.';
          await loadAll();
        });
      });
    } else if (state.tab === '404') {
      panel.innerHTML = `
        <p class="rl-muted">Bounded 500-entry IP-less ring buffer. Zero MySQL bloat.</p>
        <table class="widefat striped">
          <thead><tr><th>404 Path</th><th>Hits</th><th>Last Seen</th><th>Action</th></tr></thead>
          <tbody>
            ${state.ring404.map((e) => `
              <tr>
                <td><code>${esc(e.path)}</code></td>
                <td>${esc(e.hits)}</td>
                <td>${esc(e.lastSeenIso)}</td>
                <td><button class="button button-small rl-convert" data-path="${esc(e.path)}">Convert to 301</button></td>
              </tr>
            `).join('') || '<tr><td colspan="4">No 404 entries recorded yet.</td></tr>'}
          </tbody>
        </table>
      `;
      panel.querySelectorAll('.rl-convert').forEach((btn) => {
        btn.addEventListener('click', async () => {
          const path = btn.getAttribute('data-path');
          const target = window.prompt(`Redirect ${path} to:`, '/');
          if (!target) return;
          await api('rules', {
            method: 'POST',
            body: JSON.stringify({ source: path, target, statusCode: 301, matchType: 'exact' }),
          });
          state.message = `Converted ${path} -> ${target}`;
          await loadAll();
        });
      });
    } else if (state.tab === 'export') {
      panel.innerHTML = `
        <div class="rl-form">
          <button id="rl-exp-htaccess" class="button button-primary">Generate Apache .htaccess</button>
          <button id="rl-exp-nginx" class="button">Generate Nginx Config</button>
        </div>
        <textarea class="rl-code" readonly>${esc(state.serverExport)}</textarea>
      `;
      document.getElementById('rl-exp-htaccess')?.addEventListener('click', async () => {
        try {
          const res = await api('export/server?format=htaccess');
          state.serverExport = res.config;
          render();
        } catch (err) {
          state.message = err.message;
          render();
        }
      });
      document.getElementById('rl-exp-nginx')?.addEventListener('click', async () => {
        try {
          const res = await api('export/server?format=nginx');
          state.serverExport = res.config;
          render();
        } catch (err) {
          state.message = err.message;
          render();
        }
      });
    } else if (state.tab === 'audit') {
      panel.innerHTML = `
        <button id="rl-run-audit" class="button button-primary">Run Local Chain &amp; Loop Audit</button>
        ${state.audit ? `<pre class="rl-code">${esc(JSON.stringify(state.audit, null, 2))}</pre>` : ''}
      `;
      document.getElementById('rl-run-audit')?.addEventListener('click', async () => {
        try {
          state.audit = await api('audit');
          render();
        } catch (err) {
          state.message = err.message;
          render();
        }
      });
    } else if (state.tab === 'license') {
      panel.innerHTML = isPro
        ? `<p><strong>RouteLoom Pro Active</strong> (${esc(state.license.keyMask || 'Pro')})</p>
           <button id="rl-deact" class="button">Deactivate License</button>`
        : `<form id="rl-lic-form" class="rl-form">
             <input name="key" placeholder="ROUTELOOM-XXXX-XXXX-XXXX" required />
             <button type="submit" class="button button-primary">Activate Pro Key</button>
             <a class="button" href="${esc(cfg.checkoutUrl)}" target="_blank" rel="noreferrer">Get RouteLoom Pro</a>
           </form>`;

      document.getElementById('rl-lic-form')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const key = new FormData(e.target).get('key');
        try {
          await api('license/activate', { method: 'POST', body: JSON.stringify({ key }) });
          state.message = 'RouteLoom Pro activated!';
          await loadAll();
        } catch (err) {
          state.message = err.message;
          render();
        }
      });
      document.getElementById('rl-deact')?.addEventListener('click', async () => {
        await api('license/deactivate', { method: 'POST' });
        state.message = 'License deactivated.';
        await loadAll();
      });
    }
  }

  loadAll().catch((err) => {
    root.innerHTML = `<div class="notice notice-error"><p>${esc(err.message)}</p></div>`;
  });
})();
