/**
 * SciMUN live chamber client — lightweight poll (no SSE).
 * PHP built-in server cannot host long EventSource streams without freezing the kit.
 */
(function () {
  'use strict';

  const APP_BASE = (function () {
    const scripts = document.scripts;
    for (let i = scripts.length - 1; i >= 0; i--) {
      const src = scripts[i].src || '';
      const idx = src.lastIndexOf('/assets/');
      if (idx >= 0) return src.slice(0, idx + 1);
    }
    return '';
  })();

  const CSRF = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
  window.__scimunLiveActive = false;

  function $(s, ctx) { return (ctx || document).querySelector(s); }
  function $$(s, ctx) { return Array.from((ctx || document).querySelectorAll(s)); }

  function fmt(sec) {
    sec = Math.max(0, Math.floor(sec));
    return String(Math.floor(sec / 60)).padStart(2, '0') + ':' + String(sec % 60).padStart(2, '0');
  }

  function esc(s) {
    return String(s || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
  }

  function setText(el, text) {
    if (!el) return;
    const next = String(text ?? '');
    if (el.textContent !== next) el.textContent = next;
  }

  function showFloorFlash(payload) {
    let overlay = $('#floor-flash');
    if (!overlay) {
      overlay = document.createElement('div');
      overlay.id = 'floor-flash';
      overlay.className = 'floor-flash';
      overlay.innerHTML = '<div class="floor-flash-card"><p class="eyebrow">Recognized</p><h2></h2><p class="country"></p><p class="hint">You have the floor</p></div>';
      document.body.appendChild(overlay);
    }
    setText(overlay.querySelector('h2'), payload.full_name || payload.country || 'Delegate');
    setText(overlay.querySelector('.country'), payload.country || payload.title || '');
    overlay.classList.add('show');
    try { navigator.vibrate && navigator.vibrate([80, 40, 120]); } catch (e) {}
    clearTimeout(overlay._t);
    overlay._t = setTimeout(() => overlay.classList.remove('show'), 5000);
  }

  function renderPlacardQueue(queue, chairActions) {
    if (!queue.length) return '<p class="muted">No raised placards.</p>';
    return queue.map((p, i) => {
      let actions = '';
      if (chairActions) {
        actions =
          '<div class="row-gap">' +
          '<form method="post">' +
          '<input type="hidden" name="csrf" value="' + esc(CSRF) + '">' +
          '<input type="hidden" name="act" value="recognize_placard">' +
          '<input type="hidden" name="placard_id" value="' + esc(p.id) + '">' +
          '<button class="btn btn-green btn-sm"' + (i === 0 ? ' data-recognize-first' : '') + '>Recognize</button>' +
          '</form>' +
          '<form method="post">' +
          '<input type="hidden" name="csrf" value="' + esc(CSRF) + '">' +
          '<input type="hidden" name="act" value="decline_placard">' +
          '<input type="hidden" name="placard_id" value="' + esc(p.id) + '">' +
          '<button class="btn btn-danger btn-sm">×</button>' +
          '</form></div>';
      }
      return (
        '<div class="placard-card compact" data-placard-id="' + esc(p.id) + '">' +
        '<div class="placard-head"><strong>' + esc(p.full_name) + '</strong>' +
        '<small class="muted">' + esc(p.country || '') + ' · ' + esc(p.title || '') + '</small></div>' +
        actions + '</div>'
      );
    }).join('');
  }

  function statusPill(status) {
    if (status === 'speaking') return '<span class="status-pill tone-green live-dot">Speaking now</span>';
    if (status === 'done') return '<span class="status-pill tone-muted">Spoke</span>';
    return '<span class="status-pill tone-cyan">In queue</span>';
  }

  function updateGslLive(d) {
    const list = d.gsl_all || d.gsl_queue;
    if (!list) return;

    // Compact floor queue (waiting + speaking)
    const floor = $('[data-live-gsl]');
    if (floor) {
      const rows = (d.gsl_queue || list.filter(g => g.status !== 'done')).slice(0, 8);
      const sig = rows.map(g => g.id + ':' + g.status + ':' + g.position).join('|');
      if (floor.dataset.sig !== sig) {
        floor.dataset.sig = sig;
        if (!rows.length) {
          floor.innerHTML = '<p class="muted">List empty. Populate from the Speakers List page.</p>';
        } else {
          const dur = (d.session && d.session.speaker_seconds) || 90;
          floor.innerHTML = rows.map(g => {
            let action = '<span class="status-pill tone-muted">Done</span>';
            if (g.status === 'waiting') {
              action = '<form method="post"><input type="hidden" name="csrf" value="' + esc(CSRF) + '">' +
                '<input type="hidden" name="act" value="start_speaker">' +
                '<input type="hidden" name="entry_id" value="' + esc(g.id) + '">' +
                '<input type="hidden" name="duration" value="' + esc(dur) + '">' +
                '<button class="btn btn-primary btn-sm">Start</button></form>';
            } else if (g.status === 'speaking') {
              action = '<form method="post"><input type="hidden" name="csrf" value="' + esc(CSRF) + '">' +
                '<input type="hidden" name="act" value="finish_speaker">' +
                '<input type="hidden" name="entry_id" value="' + esc(g.id) + '">' +
                '<button class="btn btn-green btn-sm">Done</button></form>';
            }
            return '<div class="floor-gsl-row ' + (g.status === 'speaking' ? 'is-live' : '') + '">' +
              '<strong>#' + esc(g.position) + '</strong>' +
              '<div><span>' + esc(g.speaker_name) + '</span><small class="muted">' + esc(g.country || '—') + '</small></div>' +
              action + '</div>';
          }).join('');
        }
      }
    }

    // Delegate / chair table body
    const tbody = $('[data-gsl-live]');
    if (tbody) {
      const me = document.body.dataset.uid;
      const sig = list.map(g => g.id + ':' + g.status + ':' + g.position).join('|');
      if (tbody.dataset.sig !== sig) {
        tbody.dataset.sig = sig;
        if (!list.length) {
          tbody.innerHTML = '<tr><td colspan="4" class="muted">The Chair hasn\'t opened the speakers list yet.</td></tr>';
        } else {
          tbody.innerHTML = list.map(g => {
            const mine = me && String(g.delegate_id) === String(me);
            return '<tr class="' + (g.status === 'speaking' ? 'row-live' : '') + (mine ? ' row-me' : '') + '">' +
              '<td><strong>#' + esc(g.position) + '</strong></td>' +
              '<td>' + esc(g.speaker_name) + (mine ? ' <span class="chip chip-cyan">you</span>' : '') + '</td>' +
              '<td>' + esc(g.country || '—') + '</td>' +
              '<td>' + statusPill(g.status) + '</td></tr>';
          }).join('');
        }
      }
    }

    // Chair manage table: only refresh status cells / row class (keep action forms)
    $$('[data-gsl-row]').forEach(row => {
      const id = row.dataset.gslRow;
      const g = list.find(x => String(x.id) === String(id));
      if (!g) return;
      row.classList.toggle('row-live', g.status === 'speaking');
      const statusCell = row.querySelector('[data-gsl-status]');
      if (statusCell && statusCell.dataset.status !== g.status) {
        statusCell.dataset.status = g.status;
        statusCell.innerHTML = statusPill(g.status);
      }
    });
  }

  function updateChamberNow(d) {
    const strips = $$('[data-chamber-now]');
    if (!strips.length) return;

    let rem = d.timer ? d.timer.remaining : 0;
    if (d.timer && d.timer.running && window.__scimunTimerTs) {
      rem = Math.max(0, rem - Math.floor((Date.now() - window.__scimunTimerTs) / 1000));
    }

    const speaker = d.speaking
      ? ((d.speaking.speaker_name || 'Speaker') + (d.speaking.country ? ' · ' + d.speaking.country : ''))
      : 'Floor open';
    const phase = d.phase_label || d.phase || '—';
    const vote = d.active_vote ? d.active_vote.title : '';

    strips.forEach(strip => {
      setText(strip.querySelector('[data-now-phase]'), phase);
      setText(strip.querySelector('[data-now-timer]'), fmt(rem));
      setText(strip.querySelector('[data-now-speaker]'), speaker);
      const voteEl = strip.querySelector('[data-now-vote]');
      if (voteEl) {
        setText(voteEl, vote ? ('Vote open: ' + vote) : '');
        voteEl.hidden = !vote;
      }
      strip.classList.toggle('has-vote', !!vote);
      strip.classList.toggle('timer-live', !!(d.timer && d.timer.running));
    });
  }

  function updateMobileRaise(d) {
    const raise = $('[data-mobile-raise]');
    if (!raise) return;
    const status = raise.querySelector('[data-mobile-status]');
    if (status) {
      const phase = d.phase_label || '';
      let rem = d.timer ? d.timer.remaining : null;
      if (d.timer && d.timer.running && window.__scimunTimerTs) {
        rem = Math.max(0, rem - Math.floor((Date.now() - window.__scimunTimerTs) / 1000));
      }
      setText(status, [phase, rem != null ? fmt(rem) : ''].filter(Boolean).join(' · '));
    }
  }

  let lastRev = '';
  let lastFlashKey = '';

  function applySnapshot(d) {
    if (!d || !d.ok) return;

    if (d.timer) {
      window.__scimunTimer = d.timer;
      window.__scimunTimerTs = Date.now();
      $$('[data-timer-zone]').forEach(z => {
        const disp = z.querySelector('[data-timer-display]');
        if (disp) {
          let rem = d.timer.remaining;
          if (d.timer.running) rem = Math.max(0, rem - Math.floor((Date.now() - window.__scimunTimerTs) / 1000));
          setText(disp, fmt(rem));
        }
        const big = z.querySelector('.big-timer');
        if (big) big.classList.toggle('live', !!d.timer.running);
      });
      setText($('.display-timer'), d.timer ? fmt(d.timer.remaining) : null);
    }

    if (d.speaking) {
      setText($('[data-display-speaker]'), d.speaking.speaker_name || 'Floor open');
      setText($('[data-display-country]'), d.speaking.country || '');
      const label = $('[data-timer-label]');
      if (label && d.speaking.speaker_name) setText(label, d.speaking.speaker_name + ' has the floor');
    } else {
      const label = $('[data-timer-label]');
      if (label && label.closest('[data-timer-zone]')) {
        // keep existing unless empty
      }
    }

    const structuralChanged = d.rev && d.rev !== lastRev;
    if (structuralChanged) lastRev = d.rev;

    if (structuralChanged || !d.rev) {
      setText($('[data-phase-chip]'), d.phase_label || '');

      $$('.phase-pill').forEach(btn => {
        const form = btn.closest('form');
        const input = form && form.querySelector('input[name="phase"]');
        const on = input && d.phase && input.value === d.phase;
        btn.classList.toggle('on', !!on);
        if (on) btn.setAttribute('aria-current', 'true');
        else btn.removeAttribute('aria-current');
      });

      const pCount = $('[data-placard-count]');
      if (pCount && d.placard_count !== undefined) {
        setText(pCount, d.placard_count);
        pCount.style.display = d.placard_count ? 'grid' : 'none';
      }

      const queue = $('[data-live-placard-queue]');
      if (queue && d.placard_queue) {
        const chairActions = queue.dataset.chairActions === '1';
        const sig = d.placard_queue.map(p => p.id).join(',');
        if (queue.dataset.sig !== sig) {
          queue.dataset.sig = sig;
          queue.innerHTML = renderPlacardQueue(d.placard_queue, chairActions);
        }
      }

      const ticker = $('[data-placard-ticker]');
      if (ticker && d.placard_queue) {
        setText(ticker, d.placard_queue.length
          ? d.placard_queue.map(p => (p.country || p.full_name) + ': ' + (p.title || 'Placard')).join('  ·  ')
          : 'No placards raised');
      }

      if (d.active_vote && d.active_vote.counts) {
        const c = d.active_vote.counts;
        const countsEl = $('[data-vote-counts]');
        if (countsEl) {
          countsEl.innerHTML =
            '<span class="v-for">' + c.for + ' For</span>' +
            '<span class="v-neutral">' + c.neutral + ' Neutral</span>' +
            '<span class="v-against">' + c.against + ' Against</span>';
        }
      }

      updateGslLive(d);

      const badge = $('.badge-dot');
      if (badge && d.notif_count !== undefined) {
        setText(badge, Math.min(d.notif_count || 0, 99));
        badge.style.display = d.notif_count ? 'grid' : 'none';
      }

      const pStatus = $('[data-placard-status]');
      if (pStatus) {
        const pending = d.placard_pending || (d.my_placard && d.my_placard.status === 'pending' ? 1 : 0);
        setText(pStatus, pending ? '1' : '');
        pStatus.style.display = pending ? 'grid' : 'none';
      }
    }

    if (d.floor_flash && d.my_placard) {
      const key = String(d.my_placard.id) + ':' + (d.my_placard.handled_at || '');
      if (key !== lastFlashKey) {
        lastFlashKey = key;
        showFloorFlash({ full_name: 'You', country: d.my_placard.title, title: d.my_placard.title });
      }
    }

    updateChamberNow(d);
    updateMobileRaise(d);
  }

  function handleEvent(ev) {
    if (!ev || !ev.event_type) return;
    if (ev.event_type === 'recognized') {
      const me = document.body.dataset.uid;
      const payload = ev.payload || {};
      if (document.body.classList.contains('display-body') || document.body.dataset.liveRole === 'chair') {
        showFloorFlash(payload);
      }
      if (me && String(payload.delegate_id) === String(me)) showFloorFlash(payload);
    }
    if (ev.event_type === 'speaker') {
      // Force structural refresh on next tick by clearing rev
      lastRev = '';
    }
  }

  function committeeId() {
    return document.body.dataset.committee
      || ($('[data-timer-zone]') || {}).dataset?.committee
      || ($('[data-floor-zone]') || {}).dataset?.committee
      || ($('[data-live-committee]') || {}).dataset?.liveCommittee
      || '';
  }

  let afterId = 0;
  let polling = false;
  let timerId = null;

  function pollOnce() {
    const cid = committeeId();
    if (!cid || polling) return;
    polling = true;
    fetch(APP_BASE + 'api/live.php?committee_id=' + encodeURIComponent(cid) + '&after=' + afterId, { cache: 'no-store' })
      .then(r => r.json())
      .then(d => {
        applySnapshot(d);
        (d.events || []).forEach(ev => {
          afterId = Math.max(afterId, parseInt(ev.id, 10) || 0);
          handleEvent(ev);
        });
      })
      .catch(() => {})
      .finally(() => { polling = false; });
  }

  function startPoll() {
    const cid = committeeId();
    if (!cid) return;
    window.__scimunLiveActive = true;
    pollOnce();
    // 2s is enough; local timer handles smooth countdown between polls
    timerId = setInterval(pollOnce, 2000);
  }

  setInterval(() => {
    const t = window.__scimunTimer;
    const ts = window.__scimunTimerTs;
    if (!t || !t.running || !ts) return;
    const rem = Math.max(0, t.remaining - Math.floor((Date.now() - ts) / 1000));
    const text = fmt(rem);
    $$('[data-timer-display]').forEach(el => setText(el, text));
    $$('[data-now-timer]').forEach(el => setText(el, text));
  }, 500);

  if (committeeId()) startPoll();

  document.addEventListener('visibilitychange', () => {
    if (document.visibilityState === 'visible' && window.__scimunLiveActive) pollOnce();
  });
})();
