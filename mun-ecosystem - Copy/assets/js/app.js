(function () {
  'use strict';

  const $ = (s, ctx) => (ctx || document).querySelector(s);
  const $$ = (s, ctx) => Array.from((ctx || document).querySelectorAll(s));

  /* App base URL — derived from this script's location so that API calls
     resolve correctly from any page (root or subfolder like /chair, /delegate). */
  const APP_BASE = (function () {
    const src = (document.currentScript || document.scripts[document.scripts.length - 1]).src || '';
    const idx = src.lastIndexOf('/assets/');
    return idx >= 0 ? src.slice(0, idx + 1) : '';
  })();

  const CSRF = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';

  /* Auto-inject CSRF into POST forms */
  $$('form').forEach(form => {
    const method = (form.getAttribute('method') || 'get').toLowerCase();
    if (method !== 'post' || !CSRF) return;
    if (!form.querySelector('input[name="csrf"]')) {
      const i = document.createElement('input');
      i.type = 'hidden'; i.name = 'csrf'; i.value = CSRF;
      form.prepend(i);
    }
  });

  function withCsrf(body) {
    if (body instanceof URLSearchParams) {
      if (!body.has('csrf') && CSRF) body.append('csrf', CSRF);
      return body;
    }
    if (body instanceof FormData) {
      if (!body.has('csrf') && CSRF) body.append('csrf', CSRF);
      return body;
    }
    return body;
  }

  function csrfHeaders(extra) {
    const h = Object.assign({}, extra || {});
    if (CSRF) h['X-CSRF-Token'] = CSRF;
    return h;
  }

  /* ---------- toasts ---------- */
  function toast(msg, type) {
    const root = $('#toast-root');
    if (!root) return;
    const el = document.createElement('div');
    el.className = 'toast toast-' + (type || 'success');
    const icon = type === 'error' ? 'x' : 'check';
    const svg = '<svg class="ic" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' +
      (icon === 'x' ? '<line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/>' : '<polyline points="20 6 9 17 4 12"/>') + '</svg>';
    el.innerHTML = svg + '<span>' + msg + '</span><button class="toast-x">×</button>';
    root.appendChild(el);
    el.querySelector('.toast-x').onclick = () => el.remove();
    setTimeout(() => el.remove(), 5200);
  }

  $$('.toast[data-toast-x], .toast').forEach(t => {
    setTimeout(() => t.remove(), 6000);
    const x = t.querySelector('.toast-x');
    if (x) x.onclick = () => t.remove();
  });

  /* ---------- sidebar ---------- */
  const menuBtn = $('[data-menu-toggle]');
  if (menuBtn) menuBtn.onclick = () => $('#sidebar').classList.toggle('open');
  document.addEventListener('click', (e) => {
    if (window.innerWidth < 860 && $('#sidebar').classList.contains('open') && !e.target.closest('.sidebar')) {
      $('#sidebar').classList.remove('open');
    }
  });

  /* ---------- auth tabs ---------- */
  $$('.auth-tab').forEach(tab => {
    tab.onclick = () => {
      $$('.auth-tab').forEach(t => t.classList.remove('active'));
      tab.classList.add('active');
      $('#tab-' + tab.dataset.tab).classList.remove('hidden');
      $('#tab-' + (tab.dataset.tab === 'login' ? 'register' : 'login')).classList.add('hidden');
    };
  });

  /* ---------- live wall clock ---------- */
  function tickClock() {
    const now = new Date();
    const pad = n => String(n).padStart(2, '0');
    $$('[data-wall-clock]').forEach(el => {
      el.textContent = pad(now.getHours()) + ':' + pad(now.getMinutes()) + ':' + pad(now.getSeconds());
    });
    $$('[data-wall-date]').forEach(el => {
      el.textContent = now.toLocaleDateString(undefined, { weekday: 'short', month: 'short', day: 'numeric' });
    });
  }
  tickClock();
  setInterval(tickClock, 1000);

  /* ---------- copy to clipboard ---------- */
  $$('[data-copy]').forEach(btn => {
    btn.onclick = (e) => {
      e.preventDefault();
      const val = btn.dataset.copy;
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(val).then(() => toast('Code ' + val + ' copied', 'success'));
      } else {
        toast('Code: ' + val, 'info');
      }
    };
  });

  /* ---------- confirm forms ---------- */
  $$('[data-confirm-form]').forEach(btn => {
    btn.onclick = (e) => {
      e.preventDefault();
      const form = document.getElementById(btn.dataset.confirmForm);
      const msg = btn.dataset.confirmMsg || 'Are you sure?';
      if (form && confirm(msg)) form.submit();
    };
  });

  /* ---------- count-up stat numbers ---------- */
  $$('.stat-card strong').forEach(el => {
    const raw = (el.textContent || '').trim();
    if (!/^\d+$/.test(raw)) return;
    const target = parseInt(raw, 10);
    if (target <= 0) return;
    const dur = 850;
    const t0 = performance.now();
    const tick = (now) => {
      const p = Math.min(1, (now - t0) / dur);
      const eased = 1 - Math.pow(1 - p, 3);
      el.textContent = String(Math.round(target * eased));
      if (p < 1) requestAnimationFrame(tick);
    };
    requestAnimationFrame(tick);
  });

  /* ---------- resolution editor ---------- */
  const zone = $('[data-clause-zone]');
  function letter(i) { return String.fromCharCode(65 + (i % 26)); }
  function renumber() {
    $$('[data-clause]', zone).forEach((c, i) => {
      c.dataset.idx = i;
      const n = c.querySelector('[data-clause-num]');
      if (n) n.textContent = letter(i) + '.';
    });
  }
  function makeClause(text) {
    const div = document.createElement('div');
    div.className = 'clause'; div.dataset.clause = '';
    div.innerHTML =
      '<span class="clause-num"></span>' +
      '<textarea name="clauses[]" rows="2" placeholder="Emphasizes / Requests / Calls upon…"></textarea>' +
      '<div class="clause-tools">' +
      '<button type="button" class="icon-btn" data-clause-up title="Move up">' + ic('chevron') + '</button>' +
      '<button type="button" class="icon-btn rot180" data-clause-down title="Move down">' + ic('chevron') + '</button>' +
      '<button type="button" class="icon-btn danger" data-clause-remove title="Remove">' + ic('x') + '</button>' +
      '</div>';
    div.querySelector('textarea').value = text || '';
    return div;
  }
  function ic(n) {
    const p = {
      chevron: '<polyline points="6 9 12 15 18 9"/>',
      x: '<line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/>',
      'thumbs-up': '<path d="M14 9V5a3 3 0 0 0-3-3l-4 9v11h11.28a2 2 0 0 0 2-1.7l1.38-9a2 2 0 0 0-2-2.3z"/><line x1="7" y1="22" x2="7" y2="11"/>',
      'thumbs-down': '<path d="M10 15v4a3 3 0 0 0 3 3l4-9V2H5.72a2 2 0 0 0-2 1.7l-1.38 9a2 2 0 0 0 2 2.3z"/><line x1="17" y1="2" x2="17" y2="13"/>',
      target: '<circle cx="12" cy="12" r="10"/><circle cx="12" cy="12" r="6"/><circle cx="12" cy="12" r="2"/>'
    };
    return '<svg class="ic" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' + (p[n] || p.x) + '</svg>';
  }
  if (zone) {
    const addBtn = $('[data-add-clause]', zone.closest('.doc-body') || document);
    if (addBtn) addBtn.onclick = () => { zone.appendChild(makeClause('')); renumber(); };
    zone.addEventListener('click', (e) => {
      const btn = e.target.closest('button');
      if (!btn) return;
      const clause = btn.closest('[data-clause]');
      if (btn.dataset.clauseRemove) { clause.remove(); renumber(); }
      else if (btn.dataset.clauseUp) { const p = clause.previousElementSibling; if (p && p.dataset.clause) zone.insertBefore(clause, p); renumber(); }
      else if (btn.dataset.clauseDown) { const n = clause.nextElementSibling; if (n && n.dataset.clause) zone.insertBefore(n, clause); renumber(); }
    });
    renumber();
  }

  /* ---------- doc preview & download ---------- */
  function buildDocHTML(form, title) {
    const preamble = (form.querySelector('[name="preamble"]') || {}).value || '';
    const clauses = $$('[name="clauses[]"]', form).map(t => t.value.trim()).filter(Boolean);
    const sponsors = (form.querySelector('[name="sponsors"]') || {}).value || '';
    const org = (form.querySelector('.doc-org') || {}).textContent || '';
    const t = title || ((form.querySelector('[name="title"]') || {}).value || 'Draft Resolution');
    let html = '<div style="font-family:Georgia,serif;line-height:1.7;color:#111;max-width:760px;margin:auto">';
    html += '<p style="font-size:11px;letter-spacing:2px;text-transform:uppercase;color:#888">' + esc(org.trim()) + '</p>';
    html += '<h1 style="font-size:26px">' + esc(t) + '</h1>';
    if (sponsors) html += '<p style="color:#555;font-size:13px">Sponsored by ' + esc(sponsors) + '</p>';
    if (preamble) html += '<h3 style="font-size:13px;color:#555;text-transform:uppercase">The General Assembly,</h3><p>' + esc(preamble).replace(/\n/g, '<br>') + '</p>';
    html += '<h3 style="font-size:13px;color:#555;text-transform:uppercase;margin-top:18px">Operative clauses</h3>';
    clauses.forEach((c, i) => { html += '<p><strong>' + letter(i) + '.</strong> ' + esc(c) + '</p>'; });
    html += '</div>';
    return '<html><head><meta charset="utf-8"></head><body>' + html + '</body></html>';
  }
  function esc(s) { return s.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;'); }
  function downloadDocFile(name, html) {
    const blob = new Blob([html], { type: 'application/msword' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url; a.download = name + '.doc';
    document.body.appendChild(a); a.click(); a.remove();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
    toast('Downloading ' + name + '.doc');
  }
  $$('[data-download-doc]').forEach(btn => {
    btn.onclick = (e) => {
      e.preventDefault();
      const paper = btn.closest('.doc-paper');
      if (paper) {
        downloadDocFile(btn.dataset.docTitle || 'resolution', paper.innerHTML);
      } else {
        const form = btn.closest('.res-editor') ? $('[data-res-form]') : null;
        if (form) downloadDocFile('resolution', buildDocHTML(form));
      }
    };
  });
  const previewBtn = $('[data-preview-toggle]');
  if (previewBtn) {
    previewBtn.onclick = () => {
      const form = $('[data-res-form]');
      const preview = $('[data-doc-preview]');
      const body = $('.doc-body');
      if (preview.classList.contains('hidden')) {
        preview.innerHTML = buildDocHTML(form);
        preview.classList.remove('hidden');
        body.classList.add('hidden');
        previewBtn.textContent = 'Edit';
      } else {
        preview.classList.add('hidden');
        body.classList.remove('hidden');
        previewBtn.textContent = 'Preview';
      }
    };
  }

  /* ---------- voting buttons ---------- */
  $$('[data-vote]').forEach(btn => {
    btn.onclick = () => {
      const form = $('[data-vote-form]');
      if (!form) return;
      form.querySelector('input[name="choice"]').value = btn.dataset.vote;
      form.submit();
    };
  });

  /* ---------- timers & polling ---------- */
  let lastPoll = 0;
  let timerCache = null;

  function fmt(sec) {
    sec = Math.max(0, Math.floor(sec));
    const m = String(Math.floor(sec / 60)).padStart(2, '0');
    const s = String(sec % 60).padStart(2, '0');
    return m + ':' + s;
  }
  function updateTimerDisplays(timer, ts) {
    let remaining = timer.remaining;
    if (timer.running) remaining = Math.max(0, remaining - Math.floor((Date.now() - ts) / 1000));
    $$('[data-timer-zone]').forEach(z => {
      const disp = z.querySelector('[data-timer-display]');
      if (disp) disp.textContent = fmt(remaining);
      const label = z.querySelector('[data-timer-label]');
      if (label) label.textContent = timer.running ? (timer.label || 'Timer running') : (timer.running === 0 && timer.duration > 0 ? 'Paused · ' + fmt(remaining) : 'No active timer');
    });
  }
  function updateVoteCounts(counts) {
    if (!counts) return;
    const zone = $('[data-vote-zone]');
    if (zone) {
      const n = zone.querySelector('.vote-nums');
      if (n) {
        const spans = $$('.v-for,.v-neutral,.v-against', zone);
        spans.forEach(s => {
          if (s.classList.contains('v-for')) s.textContent = counts.for + ' For';
          if (s.classList.contains('v-neutral')) s.textContent = counts.neutral + ' Neutral';
          if (s.classList.contains('v-against')) s.textContent = counts.against + ' Against';
        });
      }
      const bar = zone.querySelector('.vbar');
      if (bar) {
        const total = counts.for + counts.neutral + counts.against;
        bar.innerHTML = total ? '<span class="v-f" style="width:' + Math.round(counts.for / total * 100) + '%"></span><span class="v-n" style="width:' + Math.round(counts.neutral / total * 100) + '%"></span><span class="v-a" style="width:' + Math.round(counts.against / total * 100) + '%"></span>' : '';
      }
    }
    const countsEl = $('[data-vote-counts]');
    if (countsEl) {
      countsEl.innerHTML =
        '<span class="v-for">' + ic('thumbs-up') + ' ' + counts.for + ' For</span>' +
        '<span class="v-neutral">' + ic('target') + ' ' + counts.neutral + ' Neutral</span>' +
        '<span class="v-against">' + ic('thumbs-down') + ' ' + counts.against + ' Against</span>';
    }
  }

  function poll() {
    // live.js owns chamber pages — avoid double-hitting SQLite/php -S
    if (window.__scimunLiveActive) return;
    const params = {};
    const zone = $('[data-timer-zone]');
    if (zone && zone.dataset.committee) params.committee_id = zone.dataset.committee;
    const voteZone = $('[data-vote-zone]');
    if (voteZone && voteZone.dataset.res) params.res = voteZone.dataset.res;
    const qs = new URLSearchParams(params).toString();
    fetch(APP_BASE + 'api/state.php' + (qs ? '?' + qs : ''), { cache: 'no-store' })
      .then(r => r.json())
      .then(d => {
        const now = Date.now();
        if (d.timer) { timerCache = d.timer; lastPoll = now; updateTimerDisplays(d.timer, now); }
        if (d.speaking) {
          const sp = $('[data-display-speaker]');
          const co = $('[data-display-country]');
          if (sp) sp.textContent = d.speaking.speaker_name || 'Floor open';
          if (co) co.textContent = d.speaking.country || '';
        }
        if (d.active_vote && d.active_vote.counts) updateVoteCounts(d.active_vote.counts);
        if (d.res_counts) updateVoteCounts(d.res_counts);
        const badge = $('.badge-dot');
        if (badge) { badge.textContent = Math.min(d.notif_count || 0, 99); badge.style.display = d.notif_count ? 'grid' : 'none'; }
        const pCount = $('[data-placard-count]');
        if (pCount && d.placard_count !== undefined) { pCount.textContent = d.placard_count; pCount.style.display = d.placard_count ? 'grid' : 'none'; }
        const pStatus = $('[data-placard-status]');
        if (pStatus && d.placard_pending !== undefined) { pStatus.textContent = d.placard_pending; pStatus.style.display = d.placard_pending ? 'grid' : 'none'; }
      })
      .catch(() => {});
  }

  setInterval(() => {
    if (timerCache && timerCache.running && !window.__scimunLiveActive) {
      updateTimerDisplays(timerCache, lastPoll);
    }
    poll();
  }, 5000);
  setTimeout(poll, 800);

  /* ---------- timer controls (chair) ---------- */
  $$('[data-timer-action]').forEach(btn => {
    btn.onclick = (e) => {
      e.preventDefault();
      const zone = $('[data-timer-zone]');
      if (!zone || !zone.dataset.committee) { toast('Select a committee first', 'error'); return; }
      const body = new URLSearchParams({
        action: btn.dataset.timerAction,
        committee_id: zone.dataset.committee,
        key: zone.dataset.timerKey || 'gsl'
      });
      if (btn.dataset.add) body.append('seconds', btn.dataset.add);
      fetch(APP_BASE + 'api/timer.php', { method: 'POST', headers: csrfHeaders(), body: withCsrf(body) })
        .then(r => r.json())
        .then(d => { if (d.ok) poll(); else toast(d.error || 'Timer error', 'error'); });
    };
  });
  $$('[data-timer-set-duration]').forEach(sel => {
    sel.onchange = () => {
      const zone = $('[data-timer-zone]');
      if (!zone || !zone.dataset.committee) return;
      const body = new URLSearchParams({ action: 'set', committee_id: zone.dataset.committee, key: zone.dataset.timerKey || 'gsl', duration: sel.value });
      fetch(APP_BASE + 'api/timer.php', { method: 'POST', headers: csrfHeaders(), body: withCsrf(body) }).then(r => r.json()).then(d => { if (d.ok) poll(); });
    };
  });

  /* ── AI Chat Widget ── */
  (function initAI() {
    const fab = $('.ai-fab');
    const panel = $('.ai-chat-panel');
    const closeBtn = $('.ai-chat-close');
    const body = $('.ai-chat-body');
    const input = $('.ai-chat-input input');
    const sendBtn = $('.ai-chat-input button');
    const quickZone = $('.ai-chat-quick');
    if (!fab || !panel) return;

    let isOpen = false;
    let messages = [];
    let sending = false;

    function toggle() {
      isOpen = !isOpen;
      panel.classList.toggle('hidden', !isOpen);
      fab.classList.toggle('open', isOpen);
      if (isOpen && messages.length === 0) {
        addMsg('assistant', 'Welcome to **SciMUN AI** — your MUN co-pilot. I can help you:\n\n- Draft & review resolutions\n- Prepare speeches & opening statements\n- Look up your country\'s position on any topic\n- Advise on parliamentary procedure & strategy\n\nWhat do you need?');
      }
      if (isOpen && input) input.focus();
    }

    function addMsg(role, text) {
      messages.push({ role, content: text });
      const div = document.createElement('div');
      div.className = 'ai-msg ' + role;
      div.innerHTML = formatMd(text);
      body.appendChild(div);
      body.scrollTop = body.scrollHeight;
    }

    function addError(text) {
      const div = document.createElement('div');
      div.className = 'ai-msg error';
      div.textContent = text;
      body.appendChild(div);
      body.scrollTop = body.scrollHeight;
    }

    function addTyping() {
      const div = document.createElement('div');
      div.className = 'ai-typing';
      div.innerHTML = '<span></span><span></span><span></span>';
      body.appendChild(div);
      body.scrollTop = body.scrollHeight;
      return div;
    }

    function formatMd(text) {
      return text
        .replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>')
        .replace(/`(.+?)`/g, '<code>$1</code>')
        .replace(/\n- /g, '\n&#8226; ')
        .replace(/\n(\d+)\. /g, '\n<strong>$1.</strong> ')
        .replace(/\n/g, '<br>');
    }

    async function send(text, action) {
      if (sending || !text) return;
      sending = true;
      sendBtn.disabled = true;
      addMsg('user', text);
      const typing = addTyping();
      try {
        const body2 = new FormData();
        body2.append('message', text);
        if (action) body2.append('action', action);
        const res = await fetch(APP_BASE + 'api/ai.php', { method: 'POST', headers: csrfHeaders(), body: withCsrf(body2) });
        const data = await res.json();
        typing.remove();
        if (data.ok) addMsg('assistant', data.response);
        else addError(data.error || 'Something went wrong.');
      } catch (e) {
        typing.remove();
        addError('Network error. Please try again.');
      }
      sending = false;
      sendBtn.disabled = false;
      if (input) { input.value = ''; input.focus(); }
    }

    async function sendCustom(body2, userMsg) {
      if (sending) return;
      sending = true;
      sendBtn.disabled = true;
      addMsg('user', userMsg);
      const typing = addTyping();
      try {
        const res = await fetch(APP_BASE + 'api/ai.php', { method: 'POST', headers: csrfHeaders(), body: withCsrf(body2) });
        const data = await res.json();
        typing.remove();
        if (data.ok) addMsg('assistant', data.response);
        else addError(data.error || 'Something went wrong.');
      } catch (e) {
        typing.remove();
        addError('Network error. Please try again.');
      }
      sending = false;
      sendBtn.disabled = false;
    }

    if (fab) fab.onclick = toggle;
    if (closeBtn) closeBtn.onclick = toggle;

    if (sendBtn) {
      sendBtn.onclick = () => send(input.value.trim());
    }
    if (input) {
      input.onkeydown = (e) => {
        if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); send(input.value.trim()); }
      };
    }

    if (quickZone) {
      $$('.ai-chip', quickZone).forEach(chip => {
        chip.onclick = () => {
          const action = chip.dataset.aiAction || '';
          const text = chip.dataset.aiText || chip.textContent;
          send(text, action);
        };
      });
    }

    $$('[data-ai-review]').forEach(btn => {
      btn.onclick = () => {
        if (isOpen) return;
        toggle();
        const form = $('[data-res-form]');
        if (!form) return;
        const title = (form.querySelector('[name="title"]') || {}).value || '';
        const preamble = (form.querySelector('[name="preamble"]') || {}).value || '';
        const clauses = $$('[name="clauses[]"]', form).map(t => t.value.trim()).filter(Boolean);
        const sponsors = (form.querySelector('[name="sponsors"]') || {}).value || '';
        if (!title) { addError('Please enter a title before requesting an AI review.'); return; }
        const body2 = new FormData();
        body2.append('action', 'review_resolution');
        body2.append('title', title);
        body2.append('preamble', preamble);
        body2.append('sponsors', sponsors);
        clauses.forEach(c => body2.append('clauses[]', c));
        sendCustom(body2, 'Review my draft resolution: "' + title + '"');
      };
    });
  })();

  /* ---------- Chair floor cockpit shortcuts ---------- */
  (function initFloorShortcuts() {
    if (!$('[data-floor-cockpit]')) return;

    function typingTarget(el) {
      if (!el) return false;
      const tag = (el.tagName || '').toLowerCase();
      return tag === 'input' || tag === 'textarea' || tag === 'select' || el.isContentEditable;
    }

    document.addEventListener('keydown', (e) => {
      if (typingTarget(e.target) || e.metaKey || e.ctrlKey || e.altKey) return;
      const key = e.key;

      if (key === ' ' || key === 'Spacebar') {
        e.preventDefault();
        const running = !!(window.__scimunTimer && window.__scimunTimer.running);
        const btn = $(running ? '[data-shortcut-pause]' : '[data-shortcut-start]');
        if (btn) btn.click();
        return;
      }
      if (key === 'r' || key === 'R') {
        e.preventDefault();
        const first = $('[data-recognize-first]');
        if (first) first.click();
        return;
      }
      if (key === 'n' || key === 'N') {
        e.preventDefault();
        const next = $('[data-shortcut-next]');
        if (next) next.click();
        return;
      }
      if (key === '+' || key === '=') {
        e.preventDefault();
        const add = $('[data-shortcut-add]');
        if (add) add.click();
      }
    });
  })();
})();
