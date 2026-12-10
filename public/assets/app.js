/*!
 * AFTERTONE front-end — persistent audio engine + in-app navigation.
 * No build step: plain modern JavaScript.
 *
 * The <audio id="audio"> element lives in the application shell and is never
 * re-created. Internal links and forms are fetched with the
 * "X-Aftertone-Partial" header and only #page is swapped, so music keeps
 * playing while the user moves around the app.
 */
(() => {
  'use strict';

  /* ───────────────────────── helpers ───────────────────────── */
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));
  const clamp = (v, a, b) => Math.min(b, Math.max(a, v));
  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const icon = (name, cls = '') => `<svg class="ico ${cls}" aria-hidden="true"><use href="#i-${name}"/></svg>`;
  const fmt = (s) => {
    s = Math.max(0, Math.floor(Number(s) || 0));
    const h = Math.floor(s / 3600), m = Math.floor((s % 3600) / 60), sec = s % 60;
    return h ? `${h}:${String(m).padStart(2, '0')}:${String(sec).padStart(2, '0')}` : `${m}:${String(sec).padStart(2, '0')}`;
  };
  const debounce = (fn, ms) => { let t; return (...a) => { clearTimeout(t); t = setTimeout(() => fn(...a), ms); }; };
  const uid = () => (window.crypto && crypto.randomUUID ? crypto.randomUUID() : Date.now().toString(36) + '-' + Math.random().toString(36).slice(2, 12));
  const isTyping = (el) => el && (el.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(el.tagName));
  const mobile = () => window.matchMedia('(max-width: 900px)').matches;
  const coarse = () => window.matchMedia('(pointer: coarse)').matches;
  const parseJSON = (s, fallback = null) => { try { return s ? JSON.parse(s) : fallback; } catch { return fallback; } };

  const bootEl = $('#boot');
  if (!bootEl) return;
  const boot = JSON.parse(bootEl.textContent);
  const R = boot.routes;
  const route = (tpl, map) => tpl.replace(/__([A-Z]+)__/g, (_, k) => encodeURIComponent(map[k.toLowerCase()]));
  const csrf = () => $('meta[name="csrf-token"]').content;
  const liked = new Set(boot.liked.map(Number));
  let prefs = boot.prefs;

  /* ───────────────────────── API ───────────────────────── */
  async function api(method, href, body) {
    const opts = {
      method,
      credentials: 'same-origin',
      headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
    };
    if (body !== undefined) { opts.headers['Content-Type'] = 'application/json'; opts.body = JSON.stringify(body); }
    const res = await fetch(href, opts);
    if (res.status === 419) { toast('Your session expired — reloading…', 'error'); setTimeout(() => location.reload(), 1200); throw new Error('Session expired'); }
    if (res.status === 401) { location.href = '/login'; throw new Error('Signed out'); }
    let data = null;
    try { data = await res.json(); } catch { /* empty body */ }
    if (!res.ok) {
      const first = data && data.errors ? Object.values(data.errors)[0] : null;
      const err = new Error((first && first[0]) || (data && data.message) || `Request failed (${res.status})`);
      err.status = res.status;
      throw err;
    }
    return data;
  }

  /* ───────────────────────── toasts ───────────────────────── */
  const toastsEl = $('#toasts');
  function toast(message, type = 'ok', action = null) {
    const el = document.createElement('div');
    el.className = `toast ${type === 'error' ? 'toast--error' : ''}`;
    el.innerHTML = icon(type === 'error' ? 'alert' : 'check') + `<span>${esc(message)}</span>`;
    if (action) {
      const b = document.createElement('button');
      b.className = 'toast__action'; b.textContent = action.label;
      b.style.cssText = 'margin-left:8px;font-weight:700;text-decoration:underline';
      b.addEventListener('click', () => { action.run(); remove(); });
      el.appendChild(b);
    }
    toastsEl.appendChild(el);
    while (toastsEl.children.length > 3) toastsEl.firstElementChild.remove();
    const remove = () => { el.classList.add('is-leaving'); setTimeout(() => el.remove(), 260); };
    setTimeout(remove, action ? 6000 : 3400);
  }

  /* ───────────────────────── confirm dialog ───────────────────────── */
  function confirmDialog(message, okLabel = 'Confirm') {
    return new Promise((resolve) => {
      const d = document.createElement('dialog');
      d.className = 'dialog';
      d.innerHTML = `<form method="dialog" class="dialog__card"><p style="margin:0;font-size:15px">${esc(message)}</p>
        <footer class="dialog__foot"><button class="btn btn--ghost" value="no">Cancel</button><button class="btn btn--danger" value="yes">${esc(okLabel)}</button></footer></form>`;
      document.body.appendChild(d);
      d.addEventListener('close', () => { resolve(d.returnValue === 'yes'); d.remove(); });
      d.showModal();
    });
  }

  /* ───────────────────────── elements ───────────────────────── */
  const audio = $('#audio');
  const main = $('#main');
  const playerEl = $('#player');
  const npEl = $('#np');
  const queuePanel = $('#queue-panel');
  const ctxMenu = $('#ctx-menu');
  const topbar = $('#topbar');
  let page = $('#page');

  /* ═════════════════════════ PLAYER ENGINE ═════════════════════════ */
  const P = {
    queue: [],          // tracks in playback order
    original: null,     // original order while shuffled
    index: -1,
    shuffle: false,
    repeat: 'off',      // off | all | one
    volume: 0.8,
    muted: false,
    context: '',
    contextKey: '',
    token: 0,
    pendingSeek: null,
    errors: 0,
    retried: false,
    session: null,
    seeking: false,
  };
  const current = () => P.queue[P.index] || null;
  const isYT = (t = current()) => !!(t && t.source === 'youtube');

  /* ───── YouTube engine: official IFrame Player API, always visible while playing ───── */
  const Yt = {
    api: null, ready: null, player: null, state: -1, want: false, time: 0, dur: 0, loaded: 0, timer: 0, id: null, startCheck: 0,
    loadApi() {
      if (this.api) return this.api;
      this.api = new Promise((resolve, reject) => {
        if (window.YT && window.YT.Player) { resolve(); return; }
        const prev = window.onYouTubeIframeAPIReady;
        window.onYouTubeIframeAPIReady = () => { if (typeof prev === 'function') prev(); resolve(); };
        const s = document.createElement('script');
        s.src = 'https://www.youtube.com/iframe_api';
        s.async = true;
        s.onerror = () => { this.api = null; reject(new Error('YouTube could not be loaded — check your connection.')); };
        document.head.appendChild(s);
        setTimeout(() => reject(new Error('YouTube is taking too long to load.')), 20000);
      });
      return this.api;
    },
    ensure() {
      if (this.ready) return this.ready;
      this.ready = this.loadApi().then(() => new Promise((resolve) => {
        this.player = new window.YT.Player('yt-player', {
          host: 'https://www.youtube-nocookie.com',
          width: '100%', height: '100%',
          playerVars: { playsinline: 1, rel: 0, controls: coarse() ? 1 : 0, disablekb: 1, iv_load_policy: 3, modestbranding: 1, enablejsapi: 1, origin: location.origin },
          events: {
            onReady: () => { this.volume(); resolve(this.player); },
            onStateChange: (e) => this.onState(e.data),
            onError: (e) => this.onError(e.data),
          },
        });
      })).catch((e) => { this.ready = null; throw e; });
      return this.ready;
    },
    load(id, start, autoplay) {
      this.id = id; this.want = autoplay; this.time = start || 0; this.loaded = 0;
      const opts = { videoId: id, startSeconds: Math.floor(start || 0) };
      try { if (autoplay) this.player.loadVideoById(opts); else this.player.cueVideoById(opts); } catch { /* player not ready */ }
      this.volume();
      clearInterval(this.timer);
      this.timer = setInterval(() => this.poll(), 250);
      clearTimeout(this.startCheck);
      if (autoplay) {
        const tok = P.token;
        this.startCheck = setTimeout(() => {
          if (tok === P.token && this.want && this.state !== 1 && this.state !== 3 && isYT()) {
            this.want = false; setLoading(false); renderPlaying();
            toast('Tap play to start the YouTube video');
          }
        }, 7000);
      }
    },
    play() { this.want = true; try { this.player.playVideo(); } catch { /* ignore */ } },
    pause() { this.want = false; try { if (this.player && this.id) this.player.pauseVideo(); } catch { /* ignore */ } },
    stop() {
      this.want = false; this.id = null; this.time = 0; this.dur = 0;
      clearInterval(this.timer); this.timer = 0; clearTimeout(this.startCheck);
      try { if (this.player) this.player.stopVideo(); } catch { /* ignore */ }
    },
    seek(t) { this.time = t; try { if (this.player && this.id) this.player.seekTo(t, true); } catch { /* ignore */ } },
    volume() {
      if (!this.player || !this.player.setVolume) return;
      try { this.player.setVolume(Math.round(P.volume * 100)); if (P.muted) this.player.mute(); else this.player.unMute(); } catch { /* ignore */ }
    },
    poll() {
      if (!this.player || !this.id || !isYT() || !this.player.getCurrentTime) return;
      try {
        const t = this.player.getCurrentTime(), d = this.player.getDuration();
        if (Number.isFinite(t)) this.time = t;
        if (d > 0) this.dur = d;
        this.loaded = this.player.getVideoLoadedFraction ? this.player.getVideoLoadedFraction() || 0 : 0;
      } catch { return; }
      if (this.want) trackListening();
      renderTime(); renderBuffer(); Lyrics.sync();
    },
    onState(st) {
      this.state = st;
      if (!isYT() || !this.id) return;
      if (st === 1) {
        this.want = true; setLoading(false); P.errors = 0;
        if (P.session) P.session.last = this.time;
        renderPlaying(); Dock.update();
      } else if (st === 3) {
        if (this.want) setLoading(true);
      } else if (st === 2) {
        this.want = false; setLoading(false); renderPlaying(); saveStateSoon();
        if (P.session) sendListen(false);
      } else if (st === 0) {
        this.want = false; renderPlaying(); onEnded();
      } else if (st === 5) {
        setLoading(false); renderPlaying();
      }
    },
    onError(code) {
      if (!isYT()) return;
      this.want = false;
      setLoading(false);
      const t = current();
      const why = [101, 150, 152, 153].includes(code) ? 'the owner doesn’t allow playback outside YouTube'
        : code === 100 ? 'the video was removed or is private' : code === 2 ? 'invalid video' : 'YouTube playback error';
      P.errors++;
      toast(`Can't play “${t ? t.title : 'this video'}” — ${why}`, 'error');
      skipAfterError();
    },
  };

  /* The floating YouTube player (moves over the artwork in Now Playing). */
  const Dock = {
    el: $('#yt-dock'),
    closed: false,
    update() {
      if (!this.el) return;
      const show = isYT() && !!Yt.id && !(this.closed && isPaused());
      if (!show) { this.el.hidden = true; this.el.classList.remove('is-stage'); this.el.removeAttribute('style'); return; }
      if (!isPaused()) this.closed = false;
      this.el.hidden = false;
      const npOpen = !npEl.hidden && !npEl.classList.contains('is-closing');
      const sideOver = npEl.classList.contains('show-side') && window.innerWidth < 1100;
      const art = $('.np__art', npEl);
      if (npOpen && !sideOver && art) {
        const r = art.getBoundingClientRect();
        if (r.width > 0) {
          const w = Math.max(356, r.width), h = Math.max(200, Math.round(w * 9 / 16));
          this.el.classList.add('is-stage');
          Object.assign(this.el.style, { left: `${Math.round(r.left + (r.width - w) / 2)}px`, top: `${Math.round(r.top + (r.height - h) / 2)}px`, width: `${w}px`, height: `${h}px` });
          return;
        }
      }
      this.el.classList.remove('is-stage');
      this.el.removeAttribute('style');
    },
  };
  window.addEventListener('resize', debounce(() => Dock.update(), 80));

  const isPaused = () => (isYT() ? !Yt.want : audio.paused);
  const nowTime = () => (isYT() ? Yt.time : audio.currentTime);
  function pausePlayback() {
    if (isYT()) { Yt.pause(); renderPlaying(); saveStateSoon(); if (P.session) sendListen(false); }
    else audio.pause();
  }

  function setVolume(v, save = true) {
    P.volume = clamp(v, 0, 1);
    audio.volume = P.volume;
    if (P.volume > 0 && P.muted && save) { P.muted = false; audio.muted = false; }
    Yt.volume();
    renderVolume();
    if (save) saveStateSoon();
  }
  function toggleMute() { P.muted = !P.muted; audio.muted = P.muted; Yt.volume(); renderVolume(); saveStateSoon(); }

  function playList(tracks, start = 0, opts = {}) {
    tracks = (tracks || []).filter(Boolean);
    if (!tracks.length) { toast('Nothing to play here yet', 'error'); return; }
    P.context = opts.context || '';
    P.contextKey = opts.key || '';
    P.queue = tracks.slice();
    P.original = null;
    P.errors = 0;
    let index = clamp(start, 0, tracks.length - 1);
    if (opts.shuffle) {
      if (start === null || start === undefined || opts.randomStart) index = Math.floor(Math.random() * tracks.length);
      P.index = index;
      applyShuffle(true);
      index = 0;
    } else if (P.shuffle) {
      // Keep shuffle mode on: the chosen track first, the rest shuffled.
      P.index = index;
      applyShuffle(true);
      index = 0;
    }
    load(index, true);
  }

  function applyShuffle(on) {
    const cur = current();
    if (on) {
      if (!P.original) P.original = P.queue.slice();
      const rest = P.queue.filter((_, i) => i !== P.index);
      for (let i = rest.length - 1; i > 0; i--) { const j = Math.floor(Math.random() * (i + 1)); [rest[i], rest[j]] = [rest[j], rest[i]]; }
      P.queue = cur ? [cur, ...rest] : rest;
      P.index = cur ? 0 : -1;
      P.shuffle = true;
    } else {
      if (P.original) {
        const ids = new Set(P.queue.map((t) => t.id));
        // keep tracks that were added while shuffled
        const extra = P.queue.filter((t) => !P.original.some((o) => o.id === t.id));
        P.queue = P.original.filter((t) => ids.has(t.id)).concat(extra);
        P.index = cur ? Math.max(0, P.queue.findIndex((t) => t.id === cur.id)) : -1;
      }
      P.original = null;
      P.shuffle = false;
    }
    renderModes(); renderQueue(); saveStateSoon();
  }

  function load(i, autoplay = true, startAt = 0) {
    if (!P.queue.length) return stop();
    P.index = clamp(i, 0, P.queue.length - 1);
    const t = current();
    const token = ++P.token;
    finishSession();
    P.session = { key: uid(), trackId: t.id, listened: 0, sent: 0, last: startAt || 0, completed: false };
    P.retried = false;
    if (isYT(t)) {
      // Release the audio element, hand playback to the YouTube player.
      audio.pause();
      if (audio.getAttribute('src')) { audio.removeAttribute('src'); audio.load(); }
      P.pendingSeek = null;
      Yt.stop();
      Yt.time = startAt || 0;
      Yt.dur = Number(t.duration) || 0;
      if (autoplay) {
        setLoading(true);
        Dock.closed = false;
        Yt.ensure().then(() => {
          if (token !== P.token) return;
          Yt.load(t.youtube_id, startAt || 0, true);
          Dock.update();
        }).catch((err) => {
          if (token !== P.token) return;
          setLoading(false); renderPlaying();
          toast(err.message || 'YouTube could not be loaded', 'error');
        });
      }
      Dock.update();
    } else {
      Yt.stop();
      Dock.update();
      P.pendingSeek = startAt > 0 ? startAt : null;
      setLoading(true);
      audio.src = t.stream;
      audio.load();
    }
    renderTrack();
    markRows();
    renderQueue();
    updateMediaSession();
    saveStateSoon();
    if (!isYT(t)) { if (autoplay) playSafe(token); else setLoading(false); }
    if (npEl && !npEl.hidden) { loadLyrics(); renderInfo(); }
  }

  function playSafe(token = P.token) {
    if (isYT()) {
      const t = current();
      Dock.closed = false;
      if (!Yt.player || Yt.id !== t.youtube_id) { load(P.index, true, Yt.time || 0); return; }
      Yt.play(); setLoading(true); Dock.update();
      return;
    }
    if (!audio.src) { if (P.queue.length) load(Math.max(0, P.index), true); return; }
    if (Viz.ctx && Viz.ctx.state === 'suspended') Viz.ctx.resume().catch(() => {});
    const p = audio.play();
    if (p && p.catch) {
      p.catch((err) => {
        if (token !== P.token || err.name === 'AbortError') return;
        setLoading(false);
        renderPlaying();
        if (err.name === 'NotAllowedError') toast('Press play to start listening');
        else if (err.name === 'NotSupportedError') handleError();
      });
    }
  }
  function toggle() {
    if (!current()) { if (P.queue.length) load(0, true); return; }
    if (isPaused()) playSafe(); else pausePlayback();
  }
  function stop() {
    audio.pause();
    Yt.pause();
    finishSession();
    renderTrack(); renderPlaying(); markRows();
  }
  function next(auto = false) {
    if (!P.queue.length) return;
    if (P.index < P.queue.length - 1) return load(P.index + 1, true);
    if (P.repeat === 'all') return load(0, true);
    if (auto) {
      if (isYT()) { Yt.pause(); Yt.seek(0); } else { audio.pause(); audio.currentTime = 0; }
      finishSession();
      renderPlaying();
      return;
    }
    toast('End of the queue');
  }
  function prev() {
    if (!current()) return;
    if (nowTime() > 3 || (P.index === 0 && P.repeat !== 'all')) { seek(0); if (isPaused()) playSafe(); return; }
    load(P.index > 0 ? P.index - 1 : P.queue.length - 1, true);
  }
  function seek(t) {
    const d = duration();
    if (!current()) return;
    t = clamp(t, 0, d || t);
    if (isYT()) { Yt.seek(t); if (P.session) P.session.last = t; renderTime(); Lyrics.sync(true); return; }
    if (audio.readyState < 1) { P.pendingSeek = t; return; }
    try { audio.currentTime = t; } catch { P.pendingSeek = t; }
    if (P.session) P.session.last = t;
    renderTime();
  }
  function duration() {
    if (isYT()) return Yt.dur > 0 ? Yt.dur : (current() ? Number(current().duration) || 0 : 0);
    const d = audio.duration;
    if (Number.isFinite(d) && d > 0) return d;
    return current() ? Number(current().duration) || 0 : 0;
  }
  function cycleRepeat() {
    P.repeat = P.repeat === 'off' ? 'all' : P.repeat === 'all' ? 'one' : 'off';
    renderModes(); saveStateSoon();
    toast(P.repeat === 'off' ? 'Repeat off' : P.repeat === 'all' ? 'Repeating the queue' : 'Repeating this song');
  }

  /* queue editing */
  function addToQueue(tracks, playNext = false) {
    tracks = tracks.filter(Boolean);
    if (!tracks.length) return;
    if (!P.queue.length) { playList(tracks, 0); return; }
    const at = playNext ? P.index + 1 : P.queue.length;
    P.queue.splice(at, 0, ...tracks);
    if (P.original) {
      const cur = current();
      const oAt = playNext && cur ? P.original.findIndex((t) => t.id === cur.id) + 1 : P.original.length;
      P.original.splice(oAt, 0, ...tracks);
    }
    renderQueue(); saveStateSoon();
    toast(playNext ? (tracks.length > 1 ? `${tracks.length} songs will play next` : `“${tracks[0].title}” plays next`) : (tracks.length > 1 ? `Added ${tracks.length} songs to the queue` : `Added “${tracks[0].title}” to the queue`));
  }
  function removeFromQueue(i) {
    if (i < 0 || i >= P.queue.length) return;
    const [t] = P.queue.splice(i, 1);
    if (P.original) { const oi = P.original.findIndex((o) => o.id === t.id); if (oi > -1) P.original.splice(oi, 1); }
    if (i < P.index) P.index--;
    else if (i === P.index) {
      if (P.queue.length) load(Math.min(P.index, P.queue.length - 1), !isPaused());
      else { P.index = -1; Yt.stop(); audio.removeAttribute('src'); audio.load(); stop(); Dock.update(); }
    }
    renderQueue(); saveStateSoon();
  }
  function moveInQueue(from, to) {
    if (from === to || from < 0 || to < 0 || from >= P.queue.length || to >= P.queue.length) return;
    const cur = current();
    const [t] = P.queue.splice(from, 1);
    P.queue.splice(to, 0, t);
    P.index = cur ? P.queue.findIndex((x) => x === cur) : -1;
    renderQueue(); saveStateSoon();
  }
  function clearQueue() {
    const cur = current();
    P.queue = cur ? [cur] : [];
    P.original = P.original && cur ? [cur] : null;
    P.index = cur ? 0 : -1;
    renderQueue(); saveStateSoon();
    toast('Queue cleared');
  }

  /* error handling */
  function skipAfterError() {
    if (P.errors < P.queue.length && P.queue.length > 1) {
      const tok = P.token;
      setTimeout(() => { if (tok === P.token) next(true); }, 900);
    } else {
      P.errors = 0;
      renderPlaying();
    }
  }
  function handleError() {
    const t = current();
    if (!t || isYT(t) || !audio.getAttribute('src')) return;
    const code = audio.error ? audio.error.code : 0;
    setLoading(false);
    // Network hiccup: retry once from the same position.
    if (code === 2 && !P.retried) {
      P.retried = true;
      const pos = audio.currentTime || (P.session ? P.session.last : 0);
      toast('Connection interrupted — retrying…', 'error');
      const tok = P.token;
      setTimeout(() => {
        if (tok !== P.token) return;
        P.pendingSeek = pos;
        audio.src = t.stream; audio.load(); playSafe(tok);
      }, navigator.onLine ? 1500 : 4000);
      return;
    }
    P.errors++;
    toast(`Can't play “${t.title}” — ${code === 4 ? 'file missing or format unsupported' : 'playback error'}`, 'error');
    skipAfterError();
  }

  /* listening sessions — real seconds heard, seeks excluded */
  function trackListening() {
    const s = P.session;
    if (!s || isPaused() || P.seeking) return;
    const now = nowTime();
    const delta = now - s.last;
    if (delta > 0 && delta < 2.5) s.listened += delta * (isYT() ? 1 : (audio.playbackRate || 1));
    s.last = now;
    if (s.listened - s.sent >= 20) sendListen(false);
  }
  function sendListen(final, beacon = false) {
    const s = P.session;
    if (!s || s.listened < 2 || (s.listened - s.sent < 0.5 && !(final && s.completed))) return;
    s.sent = s.listened;
    const payload = { session_key: s.key, track_id: s.trackId, listened: Math.round(s.listened * 100) / 100, completed: !!s.completed };
    const d = duration();
    if (d > 0 && current() && current().id === s.trackId) payload.duration = Math.round(d * 100) / 100;
    if (beacon && navigator.sendBeacon) {
      const fd = new FormData();
      fd.append('_token', csrf());
      Object.entries(payload).forEach(([k, v]) => fd.append(k, typeof v === 'boolean' ? (v ? '1' : '0') : v));
      navigator.sendBeacon(R.listen, fd);
    } else {
      api('POST', R.listen, payload).catch(() => { s.sent = 0; });
    }
  }
  function finishSession(beacon = false) {
    if (P.session) sendListen(true, beacon);
    P.session = null;
  }

  /* persistence */
  function statePayload() {
    const t = current();
    return {
      track_id: t ? t.id : null,
      position: Math.round((nowTime() || P.pendingSeek || 0) * 100) / 100,
      queue: P.queue.slice(0, 500).map((x) => x.id),
      shuffle: P.shuffle,
      repeat: P.repeat,
      volume: Math.round(P.volume * 100),
      muted: P.muted,
    };
  }
  const saveStateSoon = debounce(() => { api('POST', R.state, statePayload()).catch(() => {}); }, 1500);
  function saveStateBeacon() {
    if (!navigator.sendBeacon) return;
    const s = statePayload();
    const fd = new FormData();
    fd.append('_token', csrf());
    if (s.track_id) fd.append('track_id', s.track_id);
    fd.append('position', s.position);
    s.queue.forEach((id) => fd.append('queue[]', id));
    fd.append('shuffle', s.shuffle ? '1' : '0');
    fd.append('repeat', s.repeat);
    fd.append('volume', s.volume);
    fd.append('muted', s.muted ? '1' : '0');
    navigator.sendBeacon(R.state, fd);
  }
  setInterval(() => { if (!isPaused()) saveStateSoon(); }, 15000);
  window.addEventListener('pagehide', () => { saveStateBeacon(); finishSession(true); });
  document.addEventListener('visibilitychange', () => {
    if (document.visibilityState === 'hidden') { saveStateBeacon(); if (P.session) sendListen(false, true); }
    Bg.visibility();
  });

  /* audio events (ignored while a YouTube track is current) */
  const onAudio = (ev, fn) => audio.addEventListener(ev, (e) => { if (!isYT()) fn(e); });
  onAudio('loadedmetadata', () => {
    if (P.pendingSeek != null) {
      const t = Math.min(P.pendingSeek, Math.max(0, duration() - 0.5));
      P.pendingSeek = null;
      try { audio.currentTime = t; } catch { /* ignore */ }
      if (P.session) P.session.last = t;
    }
    renderTime();
    updatePositionState();
  });
  onAudio('playing', () => { setLoading(false); P.errors = 0; renderPlaying(); if (P.session) P.session.last = audio.currentTime; });
  onAudio('play', renderPlaying);
  onAudio('pause', () => { renderPlaying(); saveStateSoon(); if (P.session) sendListen(false); });
  onAudio('waiting', () => setLoading(true));
  onAudio('stalled', () => { if (!audio.paused) setLoading(true); });
  onAudio('canplay', () => setLoading(false));
  onAudio('seeking', () => { P.seeking = true; });
  onAudio('seeked', () => { P.seeking = false; if (P.session) P.session.last = audio.currentTime; Lyrics.sync(true); updatePositionState(); });
  onAudio('timeupdate', () => { trackListening(); renderTime(); Lyrics.sync(); });
  onAudio('progress', renderBuffer);
  onAudio('durationchange', renderTime);
  onAudio('error', handleError);
  function onEnded() {
    if (P.session) { P.session.completed = true; finishSession(); }
    if (P.repeat === 'one') {
      const t = current();
      P.session = { key: uid(), trackId: t.id, listened: 0, sent: 0, last: 0, completed: false };
      seek(0); playSafe(); return;
    }
    if (prefs.autoplay_next === false) { renderPlaying(); return; }
    next(true);
  }
  onAudio('ended', onEnded);
  window.addEventListener('online', () => { if (current() && audio.error) { P.retried = false; handleError(); } });

  /* ───────────── player rendering ───────────── */
  const seekSliders = () => $$('[data-slider="seek"]');
  const volSliders = () => $$('[data-slider="volume"]');

  function setLoading(on) { $$('[data-action="toggle"]').forEach((b) => b.classList.toggle('is-loading', on && !!current())); }
  function renderPlaying() {
    const playing = !isPaused() && !!current();
    playerEl.classList.toggle('is-playing', playing);
    npEl.classList.toggle('is-playing', playing);
    $$('[data-action="toggle"]').forEach((b) => {
      b.classList.toggle('is-playing', playing);
      b.setAttribute('aria-label', playing ? 'Pause' : 'Play');
    });
    markRows();
    if ('mediaSession' in navigator) navigator.mediaSession.playbackState = current() ? (playing ? 'playing' : 'paused') : 'none';
    Viz.update();
  }
  function artistLinks(t) {
    return (t.artists || []).map((a) => `<a href="${esc(a.url)}">${esc(a.name)}</a>`).join(', ') || 'Unknown Artist';
  }
  function renderTrack() {
    const t = current();
    playerEl.classList.toggle('is-empty', !t);
    const img = $('[data-cover]', playerEl);
    const ph = $('.player__art-ph', playerEl);
    const title = $('[data-title]', playerEl);
    const artists = $('[data-artists]', playerEl);
    if (!t) {
      img.hidden = true; ph.hidden = false;
      title.textContent = 'Nothing playing'; title.removeAttribute('href');
      artists.textContent = 'Pick a song to start listening';
      document.title = page.dataset.title || 'AFTERTONE';
      renderTime(); renderLikes();
      return;
    }
    if (t.cover) { img.src = t.cover; img.hidden = false; ph.hidden = true; } else { img.hidden = true; img.removeAttribute('src'); ph.hidden = false; }
    title.textContent = t.title;
    title.href = t.album ? t.album.url : '#';
    artists.innerHTML = artistLinks(t);
    // Now Playing
    $('[data-np-title]', npEl).textContent = t.title;
    $('[data-np-artists]', npEl).innerHTML = artistLinks(t) + (t.album ? ` · <a href="${esc(t.album.url)}">${esc(t.album.title)}</a>` : '');
    $('[data-np-context]', npEl).textContent = P.context || (t.album ? t.album.title : 'Your queue');
    const art = $('[data-np-art]', npEl);
    const blur = $('[data-np-blur]', npEl);
    if (t.cover) { art.src = t.cover; blur.src = t.cover; blur.hidden = false; } else { art.removeAttribute('src'); blur.hidden = true; }
    npEl.classList.toggle('np--yt', isYT(t));
    playerEl.classList.toggle('is-yt', isYT(t));
    applyAccent(t);
    renderTime(); renderLikes();
  }
  function applyAccent(t) {
    const set = (c) => {
      npEl.style.setProperty('--np', c || 'var(--accent)');
      playerEl.style.setProperty('--np-accent', c || '#2B2838');
      Viz.color = c || getComputedStyle(document.documentElement).getPropertyValue('--accent').trim() || '#9B5CFF';
    };
    if (t.accent) return set(t.accent);
    set(null);
    if (!t.cover) return;
    // Derive a colour from the artwork (same-origin image, so canvas is readable).
    const img = new Image();
    img.onload = () => {
      try {
        const c = document.createElement('canvas'); c.width = c.height = 16;
        const g = c.getContext('2d'); g.drawImage(img, 0, 0, 16, 16);
        const d = g.getImageData(0, 0, 16, 16).data;
        let best = null, score = -1;
        for (let i = 0; i < d.length; i += 4) {
          const r = d[i], gg = d[i + 1], b = d[i + 2];
          const mx = Math.max(r, gg, b), mn = Math.min(r, gg, b);
          const sat = mx ? (mx - mn) / mx : 0, val = mx / 255;
          const sc = sat * (1 - Math.abs(val - 0.65));
          if (sc > score) { score = sc; best = [r, gg, b]; }
        }
        if (best && current() === t) set(`rgb(${best.join(',')})`);
      } catch { /* ignore */ }
    };
    img.src = t.cover;
  }
  let dragFrac = null;
  function renderTime() {
    const d = duration();
    const c = dragFrac != null ? dragFrac * d : (P.pendingSeek != null && !isYT() ? P.pendingSeek : nowTime() || 0);
    const frac = d ? clamp(c / d, 0, 1) : 0;
    $$('[data-current]').forEach((el) => { el.textContent = fmt(c); });
    $$('[data-duration]').forEach((el) => { el.textContent = fmt(d); });
    if (dragFrac == null) seekSliders().forEach((s) => { s.style.setProperty('--p', frac); s.setAttribute('aria-valuenow', Math.round(c)); s.setAttribute('aria-valuemax', Math.round(d)); s.setAttribute('aria-valuetext', `${fmt(c)} of ${fmt(d)}`); });
    playerEl.style.setProperty('--p', frac);
  }
  function renderBuffer() {
    if (isYT()) { seekSliders().forEach((s) => s.style.setProperty('--b', clamp(Yt.loaded, 0, 1))); return; }
    const d = duration();
    if (!d || !audio.buffered.length) return;
    let end = 0;
    for (let i = 0; i < audio.buffered.length; i++) if (audio.buffered.start(i) <= audio.currentTime + 0.5) end = Math.max(end, audio.buffered.end(i));
    seekSliders().forEach((s) => s.style.setProperty('--b', clamp(end / d, 0, 1)));
  }
  function renderVolume() {
    const v = P.muted ? 0 : P.volume;
    volSliders().forEach((s) => { s.style.setProperty('--p', v); s.setAttribute('aria-valuenow', Math.round(v * 100)); });
    $$('[data-action="mute"]').forEach((b) => {
      b.dataset.vol = v === 0 ? 'mute' : v < 0.5 ? 'low' : 'high';
      b.setAttribute('aria-label', P.muted ? 'Unmute' : 'Mute');
    });
  }
  function renderModes() {
    $$('[data-action="shuffle"]').forEach((b) => b.setAttribute('aria-pressed', P.shuffle ? 'true' : 'false'));
    $$('[data-action="repeat"]').forEach((b) => {
      b.dataset.repeat = P.repeat;
      b.setAttribute('aria-label', `Repeat: ${P.repeat}`);
    });
  }
  function renderLikes() {
    const t = current();
    $$('[data-action="like-current"]').forEach((b) => {
      const on = !!t && liked.has(t.id);
      b.setAttribute('aria-pressed', on ? 'true' : 'false');
      b.setAttribute('aria-label', on ? 'Remove from Liked Songs' : 'Save to Liked Songs');
    });
    $$('[data-like]').forEach((b) => {
      const on = liked.has(Number(b.dataset.like));
      b.setAttribute('aria-pressed', on ? 'true' : 'false');
    });
  }
  function markRows() {
    const t = current();
    const playing = !isPaused() && !!t;
    $$('.track.is-current').forEach((r) => r.classList.remove('is-current', 'is-playing'));
    if (!t) return;
    $$(`.track[data-id="${t.id}"]`).forEach((r) => { r.classList.add('is-current'); r.classList.toggle('is-playing', playing); });
  }

  /* queue view */
  function queueItem(t, i, isCurrent) {
    const cover = t.cover ? `<img src="${esc(t.cover)}" alt="" loading="lazy">` : `<div class="cover__ph"><span>${esc((t.title || '♪').slice(0, 1))}</span></div>`;
    return `<div class="q-item ${isCurrent ? 'is-current' : ''}" data-q="${i}" role="button" tabindex="0" aria-label="Play ${esc(t.title)}">
      <div class="cover" style="--h:${(t.id * 47) % 360}">${cover}</div>
      <div class="q-item__text"><span class="q-item__title">${esc(t.title)}</span><span class="q-item__artist">${esc((t.artists || []).map((a) => a.name).join(', '))}</span></div>
      <div class="q-item__tools">${isCurrent ? '' : `<button class="icon-btn icon-btn--sm" data-q-remove="${i}" aria-label="Remove from queue">${icon('x')}</button><span class="q-item__grip" data-grip aria-hidden="true">${icon('grip')}</span>`}</div>
    </div>`;
  }
  function renderQueue() {
    const views = $$('[data-queue-view]');
    if (!views.length) return;
    let html = '';
    const t = current();
    if (!t) {
      html = `<div class="q-empty">${icon('queue')}<p>Your queue is empty.<br>Play an album, playlist or song to fill it.</p></div>`;
    } else {
      html += `<p class="q-label">Now playing</p>${queueItem(t, P.index, true)}`;
      const upcoming = P.queue.slice(P.index + 1);
      html += `<p class="q-label">Next up${P.context ? ' · ' + esc(P.context) : ''}${P.shuffle ? ' · shuffled' : ''}</p>`;
      if (!upcoming.length) html += `<div class="q-empty">${P.repeat === 'all' ? 'The queue will start again from the top.' : 'Nothing after this song.'}</div>`;
      html += `<div data-q-list>${upcoming.map((x, k) => queueItem(x, P.index + 1 + k, false)).join('')}</div>`;
    }
    views.forEach((v) => {
      v.innerHTML = html;
      const list = $('[data-q-list]', v);
      if (list) sortable(list, '.q-item', (from, to) => {
        const base = P.index + 1;
        moveInQueue(base + from, base + to);
      });
    });
    $$('[data-action="toggle-queue"]').forEach((b) => b.setAttribute('aria-pressed', queuePanel.hidden ? 'false' : 'true'));
  }

  /* media session */
  function updateMediaSession() {
    if (!('mediaSession' in navigator)) return;
    const t = current();
    if (!t) { navigator.mediaSession.metadata = null; return; }
    try {
      navigator.mediaSession.metadata = new MediaMetadata({
        title: t.title,
        artist: (t.artists || []).map((a) => a.name).join(', '),
        album: t.album ? t.album.title : '',
        artwork: t.cover ? [{ src: t.cover, sizes: '512x512', type: 'image/jpeg' }] : [],
      });
    } catch { /* ignore */ }
  }
  let lastPos = 0;
  function updatePositionState() {
    if (!('mediaSession' in navigator) || !navigator.mediaSession.setPositionState) return;
    const d = duration();
    if (!d || !Number.isFinite(d)) return;
    try { navigator.mediaSession.setPositionState({ duration: d, playbackRate: isYT() ? 1 : (audio.playbackRate || 1), position: clamp(nowTime(), 0, d) }); } catch { /* ignore */ }
  }
  onAudio('timeupdate', () => { const n = Date.now(); if (n - lastPos > 5000) { lastPos = n; updatePositionState(); } });
  if ('mediaSession' in navigator) {
    const h = (a, fn) => { try { navigator.mediaSession.setActionHandler(a, fn); } catch { /* unsupported */ } };
    h('play', () => playSafe());
    h('pause', pausePlayback);
    h('previoustrack', prev);
    h('nexttrack', () => next(false));
    h('seekbackward', (e) => seek(nowTime() - (e.seekOffset || 10)));
    h('seekforward', (e) => seek(nowTime() + (e.seekOffset || 10)));
    h('seekto', (e) => { if (!isYT() && e.fastSeek && audio.fastSeek) audio.fastSeek(e.seekTime); else seek(e.seekTime); });
    h('stop', pausePlayback);
  }

  /* ═════════════════════════ SLIDERS ═════════════════════════ */
  function bindSlider(el, { onInput, onCommit, step = 0.05, label }) {
    const fracAt = (x) => { const r = el.getBoundingClientRect(); return clamp((x - r.left) / r.width, 0, 1); };
    let dragging = false;
    el.addEventListener('pointerdown', (e) => {
      if (e.button !== 0) return;
      dragging = true; el.classList.add('is-dragging');
      el.setPointerCapture(e.pointerId);
      const f = fracAt(e.clientX); el.style.setProperty('--p', f); onInput(f);
      e.preventDefault();
    });
    el.addEventListener('pointermove', (e) => {
      const f = fracAt(e.clientX);
      el.style.setProperty('--tip', f);
      const tip = $('[data-tip]', el); if (tip && label) tip.textContent = label(f);
      if (!dragging) return;
      el.style.setProperty('--p', f); onInput(f);
    });
    const end = (e) => {
      if (!dragging) return;
      dragging = false; el.classList.remove('is-dragging');
      onCommit(fracAt(e.clientX));
    };
    el.addEventListener('pointerup', end);
    el.addEventListener('pointercancel', (e) => { if (dragging) { dragging = false; el.classList.remove('is-dragging'); onCommit(parseFloat(el.style.getPropertyValue('--p')) || 0); } });
    el.addEventListener('keydown', (e) => {
      const cur = parseFloat(getComputedStyle(el).getPropertyValue('--p')) || 0;
      let f = null;
      if (e.key === 'ArrowRight' || e.key === 'ArrowUp') f = cur + step;
      else if (e.key === 'ArrowLeft' || e.key === 'ArrowDown') f = cur - step;
      else if (e.key === 'Home') f = 0;
      else if (e.key === 'End') f = 1;
      if (f === null) return;
      e.preventDefault(); e.stopPropagation();
      f = clamp(f, 0, 1); el.style.setProperty('--p', f); onCommit(f);
    });
  }
  seekSliders().forEach((s) => bindSlider(s, {
    step: 0.02,
    label: (f) => fmt(f * duration()),
    onInput: (f) => { dragFrac = f; seekSliders().forEach((x) => x.style.setProperty('--p', f)); renderTime(); },
    onCommit: (f) => { dragFrac = null; seek(f * duration()); },
  }));
  volSliders().forEach((s) => bindSlider(s, {
    step: 0.05,
    onInput: (f) => setVolume(f, false),
    onCommit: (f) => setVolume(f, true),
  }));

  /* ═════════════════════════ SORTABLE (pointer-based, works on touch) ═════════════════════════ */
  function sortable(container, itemSel, onDrop) {
    if (container.dataset.sortableBound) return;
    container.dataset.sortableBound = '1';
    container.addEventListener('pointerdown', (e) => {
      const grip = e.target.closest('[data-grip]');
      if (!grip || e.button !== 0) return;
      const item = grip.closest(itemSel);
      if (!item || !container.contains(item)) return;
      e.preventDefault();
      const items = () => $$(itemSel, container).filter((x) => x.parentElement === container);
      const from = items().indexOf(item);
      let target = null, after = false;
      item.classList.add('is-dragging');
      grip.setPointerCapture(e.pointerId);
      const scroller = container.closest('.main, .queue-panel__body, .np__panel');
      let autoScroll = 0, raf = 0;
      const tick = () => { if (autoScroll && scroller) scroller.scrollTop += autoScroll; raf = requestAnimationFrame(tick); };
      raf = requestAnimationFrame(tick);
      const move = (ev) => {
        const list = items();
        list.forEach((x) => x.classList.remove('is-drop-before', 'is-drop-after'));
        target = null;
        for (const x of list) {
          const r = x.getBoundingClientRect();
          if (ev.clientY < r.bottom) { target = x; after = ev.clientY > r.top + r.height / 2; break; }
        }
        if (!target) { target = list[list.length - 1]; after = true; }
        if (target && target !== item) target.classList.add(after ? 'is-drop-after' : 'is-drop-before');
        if (scroller) {
          const sr = scroller.getBoundingClientRect();
          autoScroll = ev.clientY < sr.top + 50 ? -8 : ev.clientY > sr.bottom - 50 ? 8 : 0;
        }
      };
      const up = () => {
        cancelAnimationFrame(raf);
        grip.removeEventListener('pointermove', move);
        grip.removeEventListener('pointerup', up);
        grip.removeEventListener('pointercancel', up);
        item.classList.remove('is-dragging');
        $$(itemSel, container).forEach((x) => x.classList.remove('is-drop-before', 'is-drop-after'));
        if (!target || target === item) return;
        if (after) target.after(item); else target.before(item);
        const to = items().indexOf(item);
        if (to !== from) onDrop(from, to, item);
      };
      grip.addEventListener('pointermove', move);
      grip.addEventListener('pointerup', up);
      grip.addEventListener('pointercancel', up);
    });
  }

  /* ═════════════════════════ LIKES & LIBRARY TOGGLES ═════════════════════════ */
  async function toggleLike(id, btn) {
    id = Number(id);
    const want = !liked.has(id);
    want ? liked.add(id) : liked.delete(id);
    P.queue.forEach((t) => { if (t.id === id) t.liked = want; });
    renderLikes();
    if (btn && want) { btn.classList.remove('pop'); void btn.offsetWidth; btn.classList.add('pop'); }
    try {
      await api('POST', route(R.like, { id }), { liked: want });
      toast(want ? 'Added to Liked Songs' : 'Removed from Liked Songs');
    } catch (e) {
      want ? liked.delete(id) : liked.add(id);
      renderLikes();
      toast(e.message || 'Could not update Liked Songs', 'error');
    }
  }
  async function toggleButtonState(btn, href, key, msgs) {
    const was = btn.getAttribute('aria-pressed') === 'true';
    btn.setAttribute('aria-pressed', was ? 'false' : 'true');
    try {
      const data = await api('POST', href);
      btn.setAttribute('aria-pressed', data[key] ? 'true' : 'false');
      toast(data[key] ? msgs[0] : msgs[1]);
      return data;
    } catch (e) {
      btn.setAttribute('aria-pressed', was ? 'true' : 'false');
      toast(e.message, 'error');
      return null;
    }
  }

  /* ═════════════════════════ COLLECTIONS ═════════════════════════ */
  async function fetchCollection(spec) {
    const [type, id] = spec.split(':');
    const data = await api('GET', route(R.collection, { type, id }));
    return data.tracks || [];
  }
  async function playCollection(spec, shuffle, label) {
    if (!shuffle && P.contextKey === spec && current()) { toggle(); return; }
    try {
      const tracks = await fetchCollection(spec);
      playList(tracks, shuffle ? null : 0, { shuffle, randomStart: shuffle, context: label, key: spec });
    } catch (e) { toast(e.message, 'error'); }
  }
  /* YouTube search rows become catalog tracks only when you interact with them. */
  const ytCache = new Map();
  async function resolveRow(row) {
    if (row.dataset.track) return parseJSON(row.dataset.track);
    const vid = row.dataset.yt;
    if (!vid) return null;
    if (!ytCache.has(vid)) {
      row.classList.add('is-resolving');
      ytCache.set(vid, api('POST', R.ytResolve, { video: vid }).then((d) => d.track).finally(() => row.classList.remove('is-resolving')));
    }
    try {
      const t = await ytCache.get(vid);
      row.dataset.track = JSON.stringify(t);
      row.dataset.id = t.id;
      const lb = $('[data-like-yt]', row);
      if (lb) { lb.removeAttribute('data-like-yt'); lb.dataset.like = t.id; }
      markRows(); renderLikes();
      return t;
    } catch (e) {
      ytCache.delete(vid);
      toast(e.message, 'error');
      return null;
    }
  }
  function rowsOf(list) { return $$('.track', list).map((r) => parseJSON(r.dataset.track)).filter(Boolean); }
  async function playRow(row) {
    const list = row.closest('[data-tracklist]');
    if (row.dataset.yt) {
      const t = await resolveRow(row);
      if (!t) return;
      if (current() && current().id === t.id) { toggle(); return; }
      playList([t], 0, { context: list.dataset.context || 'YouTube', key: '' });
      return;
    }
    const rows = $$('.track', list);
    const idx = rows.indexOf(row);
    const t = parseJSON(row.dataset.track);
    if (current() && t && current().id === t.id) { toggle(); return; }
    playList(rowsOf(list), idx, { context: list.dataset.context || '', key: '' });
  }
  function contextLabelFor(el) {
    const section = el.closest('section');
    const h = section && $('.section-head__title', section);
    return h ? h.textContent.trim() : '';
  }

  /* ═════════════════════════ PLAYLIST HELPERS ═════════════════════════ */
  const dlg = $('#dlg-playlist');
  let pendingTrackIds = null;
  function openNewPlaylist(trackIds = null) {
    pendingTrackIds = trackIds;
    const form = $('form', dlg);
    form.reset();
    $('[data-error]', dlg).hidden = true;
    dlg.showModal();
    setTimeout(() => $('input[name="name"]', dlg).focus(), 30);
  }
  $('form', dlg).addEventListener('submit', async (e) => {
    const submitter = e.submitter;
    if (submitter && submitter.value === 'cancel') return; // closes dialog
    e.preventDefault();
    const form = e.currentTarget;
    const f = (n) => form.elements.namedItem(n);
    const body = {
      name: f('name').value.trim(),
      description: f('description').value.trim() || null,
      is_public: f('is_public').checked,
      track_ids: pendingTrackIds || [],
    };
    try {
      const data = await api('POST', R.playlistCreate, body);
      dlg.close();
      boot.playlists.push({ id: data.playlist.id, name: data.playlist.name });
      renderSidebarPlaylists();
      if (pendingTrackIds && pendingTrackIds.length) {
        toast(`Created “${data.playlist.name}”`, 'ok', { label: 'Open', run: () => Router.go(data.playlist.url) });
      } else {
        Router.go(data.playlist.url);
      }
    } catch (err) {
      const el = $('[data-error]', dlg); el.textContent = err.message; el.hidden = false;
    }
  });
  async function addToPlaylist(playlistId, trackIds) {
    try {
      const data = await api('POST', route(R.playlistAdd, { id: playlistId }), { track_ids: trackIds });
      toast(data.message);
    } catch (e) { toast(e.message, 'error'); }
  }
  function renderSidebarPlaylists(list) {
    if (list) boot.playlists = list;
    const ul = $('#sidebar-playlists');
    if (!ul) return;
    ul.innerHTML = boot.playlists.map((p) => `<li><a href="/playlist/${p.id}" class="pl-list__link" data-playlist-link="${p.id}">${icon(p.is_public ? 'globe' : 'lock', 'ico--xs')}<span>${esc(p.name)}</span></a></li>`).join('');
    markNav();
  }

  /* ═════════════════════════ CONTEXT MENU ═════════════════════════ */
  let menuAnchor = null;
  function closeMenus() {
    ctxMenu.hidden = true;
    ctxMenu.innerHTML = '';
    if (menuAnchor) { menuAnchor.classList.remove('is-menu'); menuAnchor = null; }
    const um = $('#user-menu');
    if (um && !um.hidden) { um.hidden = true; $('[data-action="user-menu"]').setAttribute('aria-expanded', 'false'); }
  }
  function placeMenu(x, y) {
    ctxMenu.hidden = false;
    ctxMenu.style.left = '0px'; ctxMenu.style.top = '0px';
    const r = ctxMenu.getBoundingClientRect();
    const left = clamp(x, 8, window.innerWidth - r.width - 8);
    const top = y + r.height > window.innerHeight - 8 ? Math.max(8, y - r.height) : y;
    ctxMenu.style.left = `${left}px`; ctxMenu.style.top = `${top}px`;
    const first = $('.menu__item', ctxMenu); if (first) first.focus({ preventScroll: true });
  }
  function menuItems(items) {
    return items.map((it) => {
      if (it === '-') return '<div class="menu__sep"></div>';
      if (it.label && !it.run) return `<div class="menu__label">${esc(it.label)}</div>`;
      return `<button class="menu__item ${it.danger ? 'menu__item--danger' : ''}" role="menuitem" data-mi="${it.id}">${icon(it.icon || 'right')}${esc(it.text)}</button>`;
    }).join('');
  }
  function openMenu(items, x, y, anchorRow) {
    closeMenus();
    let id = 0;
    const map = new Map();
    const tag = (list) => list.map((it) => { if (it !== '-' && it.run) { it.id = ++id; map.set(String(it.id), it); } return it; });
    ctxMenu.innerHTML = menuItems(tag(items));
    ctxMenu._map = map;
    if (anchorRow) { menuAnchor = anchorRow; anchorRow.classList.add('is-menu'); }
    placeMenu(x, y);
  }
  ctxMenu.addEventListener('click', (e) => {
    const b = e.target.closest('[data-mi]');
    if (!b) return;
    const it = ctxMenu._map && ctxMenu._map.get(b.dataset.mi);
    if (!it) return;
    if (it.keepOpen) { it.run(); return; }
    closeMenus();
    it.run();
  });
  ctxMenu.addEventListener('keydown', (e) => {
    const items = $$('.menu__item', ctxMenu);
    const i = items.indexOf(document.activeElement);
    if (e.key === 'ArrowDown') { e.preventDefault(); (items[i + 1] || items[0]).focus(); }
    if (e.key === 'ArrowUp') { e.preventDefault(); (items[i - 1] || items[items.length - 1]).focus(); }
  });

  function playlistSubmenu(trackIds, x, y, back) {
    const items = [
      { text: 'Back', icon: 'left', run: back, keepOpen: true },
      '-',
      { text: 'New playlist…', icon: 'plus', run: () => openNewPlaylist(trackIds) },
    ];
    if (boot.playlists.length) items.push('-', { label: 'Your playlists' });
    boot.playlists.forEach((p) => items.push({ text: p.name, icon: 'list-music', run: () => addToPlaylist(p.id, trackIds) }));
    openMenu(items, x, y);
  }
  function trackMenu(t, x, y, row) {
    if (!t) return;
    const list = row && row.closest('[data-tracklist]');
    const removable = list && list.dataset.removable;
    const isLiked = liked.has(t.id);
    const items = [
      { text: 'Play next', icon: 'list-start', run: () => addToQueue([t], true) },
      { text: 'Add to queue', icon: 'list-plus', run: () => addToQueue([t], false) },
      { text: 'Add to playlist…', icon: 'plus', keepOpen: true, run: () => playlistSubmenu([t.id], x, y, () => trackMenu(t, x, y, row)) },
      '-',
      { text: isLiked ? 'Remove from Liked Songs' : 'Save to Liked Songs', icon: isLiked ? 'heart-fill' : 'heart', run: () => toggleLike(t.id) },
    ];
    if (t.album) items.push({ text: 'Go to album', icon: 'disc', run: () => Router.go(t.album.url) });
    if (t.youtube_id) items.push({ text: 'Open on YouTube', icon: 'video', run: () => window.open(`https://www.youtube.com/watch?v=${encodeURIComponent(t.youtube_id)}`, '_blank', 'noopener') });
    (t.artists || []).slice(0, 3).forEach((a) => items.push({ text: `Go to ${a.name}`, icon: 'user', run: () => Router.go(a.url) }));
    if (removable && row) {
      items.push('-', { text: 'Remove from this playlist', icon: 'trash', danger: true, run: () => removeRowFromPlaylist(row, removable, t) });
    }
    openMenu(items, x, y, row);
  }
  function currentTrackMenu(x, y) {
    const t = current();
    if (!t) return;
    trackMenu(t, x, y, null);
    const extra = [
      '-',
      { text: 'Show lyrics', icon: 'mic', run: () => { openNP(); selectTab('lyrics', true); } },
      { text: 'Show queue', icon: 'queue', run: () => { openNP(); selectTab('queue', true); } },
      { text: 'Track info', icon: 'info', run: () => { openNP(); selectTab('info', true); } },
    ];
    const map = ctxMenu._map;
    let id = 1000;
    extra.forEach((it) => { if (it !== '-') { it.id = ++id; map.set(String(it.id), it); } });
    ctxMenu.insertAdjacentHTML('beforeend', menuItems(extra));
    placeMenu(x, y);
  }
  async function collectionMenu(spec, x, y) {
    let tracks = null;
    const get = async () => tracks || (tracks = await fetchCollection(spec));
    openMenu([
      { text: 'Play next', icon: 'list-start', run: async () => addToQueue(await get(), true) },
      { text: 'Add to queue', icon: 'list-plus', run: async () => addToQueue(await get(), false) },
      { text: 'Add to playlist…', icon: 'plus', keepOpen: true, run: async () => { const t = await get(); playlistSubmenu(t.map((x) => x.id), x, y, () => collectionMenu(spec, x, y)); } },
      '-',
      { text: 'Copy link', icon: 'link', run: () => copyText(location.href) },
    ], x, y);
  }
  async function removeRowFromPlaylist(row, playlistId, t) {
    const list = row.closest('[data-tracklist]');
    const order = $$('.track', list).map((r) => Number(r.dataset.id));
    const nextSibling = row.nextElementSibling;
    row.style.transition = 'opacity .2s'; row.style.opacity = '0';
    try {
      await api('DELETE', route(R.playlistRemove, { id: playlistId, track: t.id }));
      setTimeout(() => { row.remove(); renumber(list); }, 200);
      toast('Removed from playlist', 'ok', {
        label: 'Undo',
        run: async () => {
          try {
            await api('POST', route(R.playlistAdd, { id: playlistId }), { track_ids: [t.id] });
            await api('PUT', route(R.playlistOrder, { id: playlistId }), { track_ids: order });
            row.style.opacity = '1';
            if (nextSibling && nextSibling.parentElement === list) nextSibling.before(row); else list.appendChild(row);
            renumber(list);
          } catch (e) { toast(e.message, 'error'); }
        },
      });
    } catch (e) {
      row.style.opacity = '1';
      toast(e.message, 'error');
    }
  }
  function renumber(list) {
    $$('.track', list).forEach((r, i) => { const idx = $('.track__idx', r); if (idx) idx.textContent = i + 1; });
  }
  function copyText(text) {
    const done = () => toast('Link copied');
    if (navigator.clipboard && window.isSecureContext) navigator.clipboard.writeText(text).then(done, () => fallback());
    else fallback();
    function fallback() {
      const ta = document.createElement('textarea'); ta.value = text; ta.style.position = 'fixed'; ta.style.opacity = '0';
      document.body.appendChild(ta); ta.select();
      try { document.execCommand('copy'); done(); } catch { toast('Copy this link: ' + text); }
      ta.remove();
    }
  }

  /* ═════════════════════════ NOW PLAYING ═════════════════════════ */
  let npPushed = false;
  function openNP() {
    if (!current()) { toast('Play something first'); return; }
    if (!npEl.hidden) return;
    npEl.hidden = false;
    npEl.classList.remove('is-closing');
    npEl.classList.add('is-open');
    document.body.classList.add('np-open');
    history.pushState(Object.assign({}, history.state, { np: true }), '', location.href);
    npPushed = true;
    renderTrack(); renderQueue(); renderInfo();
    selectTab(npEl.dataset.tab || 'lyrics');
    Viz.start();
    Bg.visibility();
    requestAnimationFrame(() => Dock.update());
    setTimeout(() => Dock.update(), 480);
    setTimeout(() => $('[data-action="np-close"]', npEl).focus(), 50);
  }
  function closeNP(fromPop = false) {
    if (npEl.hidden || npEl.classList.contains('is-closing')) return;
    npEl.classList.add('is-closing');
    Viz.stop();
    const done = () => { npEl.hidden = true; npEl.classList.remove('is-open', 'is-closing', 'show-side'); document.body.classList.remove('np-open'); Bg.visibility(); Dock.update(); };
    Dock.update();
    setTimeout(done, 280);
    if (!fromPop && npPushed) history.back();
    npPushed = false;
  }
  function selectTab(name, showSide = false) {
    npEl.dataset.tab = name;
    $$('[data-np-tab]', npEl).forEach((t) => t.setAttribute('aria-selected', t.dataset.npTab === name ? 'true' : 'false'));
    $$('[data-np-panel]', npEl).forEach((p) => { p.hidden = p.dataset.npPanel !== name; });
    if (showSide) npEl.classList.add('show-side');
    Dock.update();
    if (name === 'lyrics') loadLyrics();
    if (name === 'info') renderInfo();
  }
  function renderInfo() {
    const t = current();
    const dl = $('#np-info');
    if (!t || !dl) return;
    const rows = [
      ['Title', esc(t.title)],
      ['Artists', artistLinks(t)],
      ['Album', t.album ? `<a href="${esc(t.album.url)}">${esc(t.album.title)}</a>` : '—'],
      ['Duration', fmt(t.duration)],
      ['Format', esc((t.format || 'unknown').toUpperCase()) + (['flac', 'wav'].includes(t.format) ? ' · lossless' : '')],
      ['Liked', liked.has(t.id) ? 'Yes' : 'No'],
      ['Playing from', esc(P.context || 'Queue')],
    ];
    dl.innerHTML = rows.map(([k, v]) => `<dt>${k}</dt><dd>${v}</dd>`).join('');
  }

  /* ═════════════════════════ LYRICS ═════════════════════════ */
  const Lyrics = {
    cache: new Map(),
    lines: [],
    active: -1,
    trackId: null,
    userScrollAt: 0,
    el: $('#lyrics'),
    parse(content) {
      let offset = 0;
      const out = [];
      content.split(/\r?\n/).forEach((raw) => {
        const off = raw.match(/^\[offset:\s*([+-]?\d+)\]/i);
        if (off) { offset = parseInt(off[1], 10) / 1000; return; }
        const stamps = [...raw.matchAll(/\[(\d{1,3}):(\d{1,2})(?:[.:](\d{1,3}))?\]/g)];
        if (!stamps.length) return;
        const text = raw.replace(/\[[^\]]*\]/g, '').trim();
        stamps.forEach((m) => {
          const frac = m[3] ? parseInt(m[3], 10) / Math.pow(10, m[3].length) : 0;
          out.push({ t: parseInt(m[1], 10) * 60 + parseInt(m[2], 10) + frac, text });
        });
      });
      return out.map((l) => ({ t: Math.max(0, l.t - offset), text: l.text })).sort((a, b) => a.t - b.t);
    },
    render(data) {
      const el = this.el;
      this.lines = []; this.active = -1;
      if (!data || !data.content) {
        el.className = 'lyrics';
        el.innerHTML = `<div class="lyrics__empty">${icon('mic')}<strong>No lyrics for this song</strong><span>An administrator can add plain or synchronized (LRC) lyrics from the track editor.</span></div>`;
        return;
      }
      if (data.type === 'lrc') {
        this.lines = this.parse(data.content);
        if (this.lines.length) {
          el.className = 'lyrics';
          el.innerHTML = this.lines.map((l, i) => `<button class="lyrics__line" data-line="${i}" data-t="${l.t}">${esc(l.text) || '♪'}</button>`).join('')
            + `<p class="lyrics__note">Synchronized lyrics · tap a line to jump there${data.source ? ' · ' + esc(data.source) : ''}</p>`;
          this.sync(true);
          return;
        }
      }
      el.className = 'lyrics lyrics--plain';
      el.innerHTML = data.content.replace(/\[[^\]]*\]/g, '').split(/\r?\n/).map((l) => `<p class="lyrics__line">${esc(l) || '&nbsp;'}</p>`).join('')
        + `<p class="lyrics__note">Lyrics${data.source ? ' · ' + esc(data.source) : ''}</p>`;
    },
    sync(force = false) {
      if (!this.lines.length || npEl.hidden) return;
      const t = nowTime() + 0.25;
      let lo = 0, hi = this.lines.length - 1, idx = -1;
      while (lo <= hi) { const mid = (lo + hi) >> 1; if (this.lines[mid].t <= t) { idx = mid; lo = mid + 1; } else hi = mid - 1; }
      if (idx === this.active && !force) return;
      this.active = idx;
      $$('.lyrics__line', this.el).forEach((b, i) => { b.classList.toggle('is-active', i === idx); b.classList.toggle('is-past', i < idx); });
      const activeEl = idx >= 0 ? $(`[data-line="${idx}"]`, this.el) : null;
      const panel = this.el.closest('.np__panel');
      if (activeEl && panel && Date.now() - this.userScrollAt > 2500) {
        const top = activeEl.offsetTop - panel.clientHeight * 0.38;
        panel.scrollTo({ top, behavior: document.documentElement.classList.contains('reduce-motion') ? 'auto' : 'smooth' });
      }
    },
  };
  async function loadLyrics() {
    const t = current();
    if (!t || npEl.hidden || (npEl.dataset.tab || 'lyrics') !== 'lyrics') return;
    if (Lyrics.trackId === t.id) return;
    Lyrics.trackId = t.id;
    Lyrics.lines = []; Lyrics.active = -1;
    if (Lyrics.cache.has(t.id)) { Lyrics.render(Lyrics.cache.get(t.id)); return; }
    Lyrics.el.innerHTML = '<div class="skeleton-rows"><div class="skeleton"></div><div class="skeleton"></div><div class="skeleton"></div></div>';
    try {
      const data = await api('GET', route(R.lyrics, { id: t.id }));
      Lyrics.cache.set(t.id, data);
      if (current() && current().id === t.id) Lyrics.render(data);
    } catch {
      Lyrics.trackId = null;
      Lyrics.el.innerHTML = `<div class="lyrics__empty">${icon('alert')}<span>Lyrics could not be loaded.</span></div>`;
    }
  }
  Lyrics.el.addEventListener('click', (e) => {
    const b = e.target.closest('[data-t]');
    if (!b) return;
    seek(parseFloat(b.dataset.t));
    if (isPaused()) playSafe();
    Lyrics.userScrollAt = 0;
  });
  const lyricsPanel = Lyrics.el.closest('.np__panel');
  ['wheel', 'touchmove'].forEach((ev) => lyricsPanel.addEventListener(ev, () => { Lyrics.userScrollAt = Date.now(); }, { passive: true }));

  /* ═════════════════════════ VISUALIZER (real Web Audio analysis) ═════════════════════════ */
  const Viz = {
    ctx: null, analyser: null, data: null, raf: 0, color: '#9B5CFF',
    canvas: $('#np-viz'),
    allowed() {
      if (!prefs.visualizer || prefs.motion === 'reduced') return false;
      if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return false;
      // Skip on clearly low-end devices (few cores AND little memory) or data-saver mode.
      const weak = navigator.hardwareConcurrency && navigator.hardwareConcurrency <= 2 && navigator.deviceMemory && navigator.deviceMemory <= 2;
      if (weak || (navigator.connection && navigator.connection.saveData)) return false;
      return true;
    },
    ensure() {
      if (this.ctx) return true;
      const AC = window.AudioContext || window.webkitAudioContext;
      if (!AC) return false;
      try {
        this.ctx = new AC();
        const src = this.ctx.createMediaElementSource(audio); // single routing: element → analyser → speakers
        this.analyser = this.ctx.createAnalyser();
        this.analyser.fftSize = 256;
        this.analyser.smoothingTimeConstant = 0.82;
        src.connect(this.analyser);
        this.analyser.connect(this.ctx.destination);
        this.data = new Uint8Array(this.analyser.frequencyBinCount);
        return true;
      } catch (e) {
        this.ctx = null;
        return false;
      }
    },
    start() {
      $$('[data-action="toggle-visualizer"]').forEach((b) => b.setAttribute('aria-pressed', this.allowed() ? 'true' : 'false'));
      if (!this.allowed() || npEl.hidden) { this.clear(); return; }
      if (!this.ensure()) return;
      if (this.ctx.state === 'suspended') this.ctx.resume().catch(() => {});
      this.update();
    },
    update() {
      cancelAnimationFrame(this.raf);
      if (!this.ctx || npEl.hidden || !this.allowed()) { this.clear(); return; }
      if (isYT()) { this.clear(); return; }
      if (audio.paused) { this.fadeOut(); return; }
      const c = this.canvas, g = c.getContext('2d');
      const draw = () => {
        const w = c.clientWidth, h = c.clientHeight, dpr = Math.min(2, window.devicePixelRatio || 1);
        if (c.width !== Math.round(w * dpr) || c.height !== Math.round(h * dpr)) { c.width = Math.round(w * dpr); c.height = Math.round(h * dpr); }
        g.setTransform(dpr, 0, 0, dpr, 0, 0);
        g.clearRect(0, 0, w, h);
        this.analyser.getByteFrequencyData(this.data);
        const bins = Math.floor(this.data.length * 0.72);
        const bars = Math.min(bins, Math.floor(w / 9));
        const step = bins / bars;
        const bw = w / bars;
        const grad = g.createLinearGradient(0, h, 0, 0);
        grad.addColorStop(0, this.color);
        grad.addColorStop(1, 'rgba(53,217,245,0)');
        g.fillStyle = grad;
        for (let i = 0; i < bars; i++) {
          const v = this.data[Math.floor(i * step)] / 255;
          const bh = Math.pow(v, 1.7) * h * 0.9;
          g.globalAlpha = 0.18 + v * 0.45;
          g.fillRect(i * bw + 1.5, h - bh, Math.max(1, bw - 3), bh);
        }
        g.globalAlpha = 1;
        this.raf = requestAnimationFrame(draw);
      };
      this.raf = requestAnimationFrame(draw);
    },
    fadeOut() { cancelAnimationFrame(this.raf); },
    clear() { cancelAnimationFrame(this.raf); const g = this.canvas.getContext('2d'); g.clearRect(0, 0, this.canvas.width, this.canvas.height); },
    stop() { cancelAnimationFrame(this.raf); },
  };

  /* ═════════════════════════ BACKGROUND VIDEOS ═════════════════════════ */
  const Bg = {
    stage: $('#bg-stage'),
    slot: null,
    apply(json) {
      const data = parseJSON(json);
      const wantsVideo = prefs.bg_video !== false;
      const reduced = prefs.motion === 'reduced' || window.matchMedia('(prefers-reduced-motion: reduce)').matches;
      const saveData = navigator.connection && navigator.connection.saveData;
      if (!data || !wantsVideo) {
        this.slot = null;
        this.clear();
        this.stage.classList.toggle('is-static', !!data || page.classList.contains('has-bg'));
        return;
      }
      this.stage.classList.remove('is-static');
      const key = data.slot + (reduced || saveData ? ':still' : '');
      if (this.slot === key) { this.visibility(); return; }
      this.slot = key;
      const old = $$('.bg-stage__layer', this.stage);
      const layer = document.createElement('div');
      layer.className = 'bg-stage__layer';
      if (data.poster) {
        const img = new Image(); img.alt = ''; img.decoding = 'async'; img.src = data.poster;
        layer.appendChild(img);
      }
      if (data.video && !reduced && !saveData) {
        const v = document.createElement('video');
        Object.assign(v, { muted: true, loop: true, playsInline: true, autoplay: true, preload: 'auto' });
        v.setAttribute('muted', ''); v.setAttribute('playsinline', ''); v.setAttribute('aria-hidden', 'true'); v.disablePictureInPicture = true;
        if (data.poster) v.poster = data.poster;
        v.src = data.video;
        v.style.opacity = '0'; v.style.transition = 'opacity 1s ease'; v.style.position = 'absolute'; v.style.inset = '0';
        v.addEventListener('playing', () => { v.style.opacity = '1'; }, { once: true });
        v.addEventListener('error', () => v.remove(), { once: true });
        layer.appendChild(v);
        const p = v.play(); if (p && p.catch) p.catch(() => {});
      }
      this.stage.appendChild(layer);
      requestAnimationFrame(() => layer.classList.add('is-on'));
      old.forEach((l) => { l.classList.remove('is-on'); setTimeout(() => this.dispose(l), 900); });
    },
    dispose(layer) {
      $$('video', layer).forEach((v) => { v.pause(); v.removeAttribute('src'); v.load(); });
      layer.remove();
    },
    clear() { $$('.bg-stage__layer', this.stage).forEach((l) => { l.classList.remove('is-on'); setTimeout(() => this.dispose(l), 900); }); },
    visibility() {
      const hide = document.visibilityState === 'hidden' || !npEl.hidden;
      $$('video', this.stage).forEach((v) => { if (hide) v.pause(); else { const p = v.play(); if (p && p.catch) p.catch(() => {}); } });
    },
  };

  /* ═════════════════════════ PREFS ═════════════════════════ */
  function applyPrefs(p) {
    if (!p) return;
    const changedVideo = prefs.bg_video !== p.bg_video || prefs.motion !== p.motion;
    prefs = p;
    const html = document.documentElement;
    html.classList.toggle('theme-oled', p.theme === 'oled');
    html.classList.toggle('theme-obsidian', p.theme !== 'oled');
    html.classList.toggle('reduce-motion', p.motion === 'reduced');
    if (boot.accents && boot.accents[p.accent]) html.style.setProperty('--accent', boot.accents[p.accent]);
    document.body.classList.toggle('sidebar-collapsed', !!p.sidebar_collapsed);
    if (changedVideo) Bg.slot = null;
    if (!npEl.hidden) Viz.start();
  }
  async function savePref(values) {
    try {
      const data = await api('POST', R.prefs, values);
      applyPrefs(data.prefs);
      return true;
    } catch (e) { toast(e.message, 'error'); return false; }
  }

  /* ═════════════════════════ ROUTER ═════════════════════════ */
  const loader = (() => {
    const bar = document.createElement('div'); bar.className = 'page-loader'; document.body.appendChild(bar);
    let t;
    return {
      start() { clearTimeout(t); bar.style.opacity = '1'; bar.style.width = '0'; requestAnimationFrame(() => { bar.style.width = '70%'; }); },
      done() { bar.style.width = '100%'; t = setTimeout(() => { bar.style.opacity = '0'; bar.style.width = '0'; }, 250); },
    };
  })();
  history.scrollRestoration = 'manual';
  if (!history.state || !history.state.aft) history.replaceState({ aft: 1, scroll: 0 }, '', location.href);

  const NON_PAGE = /^\/(stream|media|logout|up)(\/|$)|\.(mp3|flac|wav|m4a|ogg|mp4|jpg|jpeg|png|webp|zip|pdf)$/i;
  const Router = {
    ctrl: null,
    async go(href, opts = {}) {
      const { push = true, method = 'GET', body = null, scrollTo = 0 } = opts;
      const u = new URL(href, location.href);
      if (u.origin !== location.origin || NON_PAGE.test(u.pathname)) { location.href = u.href; return; }
      if (this.ctrl) this.ctrl.abort();
      const ctrl = new AbortController();
      this.ctrl = ctrl;
      closeMenus();
      if (!npEl.hidden && push) closeNP();
      history.replaceState(Object.assign({}, history.state, { aft: 1, scroll: main.scrollTop }), '', location.href);
      loader.start();
      page.classList.add('is-leaving');
      let res, text;
      try {
        res = await fetch(u.href, {
          method, body, credentials: 'same-origin', signal: ctrl.signal, cache: 'no-store',
          headers: { 'X-Aftertone-Partial': '1', Accept: 'text/html', 'X-CSRF-TOKEN': csrf() },
        });
        text = await res.text();
      } catch (e) {
        if (e.name === 'AbortError') return;
        loader.done(); page.classList.remove('is-leaving');
        toast('Network problem — check your connection and try again.', 'error');
        return;
      }
      if (ctrl !== this.ctrl) return;
      if (res.status === 419) { location.reload(); return; }
      const doc = new DOMParser().parseFromString(text, 'text/html');
      const fresh = doc.getElementById('page');
      if (!fresh) {
        loader.done(); page.classList.remove('is-leaving');
        if (res.ok || res.redirected || res.status === 401) { location.href = res.url; return; }
        toast(res.status === 404 ? 'That page doesn’t exist (anymore).' : res.status === 403 ? 'You don’t have access to that.' : res.status === 429 ? 'Slow down a little — too many requests.' : 'Something went wrong on the server.', 'error');
        return;
      }
      const finalUrl = res.url + (u.hash && !res.url.includes('#') ? u.hash : '');
      if (push) {
        if (finalUrl === location.href && method !== 'GET') history.replaceState({ aft: 1, scroll: 0 }, '', finalUrl);
        else history.pushState({ aft: 1, scroll: 0 }, '', finalUrl);
      } else {
        history.replaceState(Object.assign({}, history.state, { aft: 1 }), '', finalUrl);
      }
      swap(fresh);
      loader.done();
      const hashEl = u.hash ? document.getElementById(decodeURIComponent(u.hash.slice(1))) : null;
      if (hashEl) hashEl.scrollIntoView({ block: 'start' });
      else main.scrollTop = scrollTo;
      if (method === 'GET' && push) main.focus({ preventScroll: true });
    },
  };
  function swap(fresh) {
    const imported = document.importNode(fresh, true);
    page.replaceWith(imported);
    page = imported;
    page.classList.add('is-entering');
    setTimeout(() => page.classList.remove('is-entering'), 450);
    document.title = page.dataset.title || 'AFTERTONE';
    hydrate(page);
  }
  window.addEventListener('popstate', (e) => {
    if (!npEl.hidden) { closeNP(true); return; }
    const st = e.state || {};
    Router.go(location.href, { push: false, scrollTo: st.scroll || 0 });
  });

  /* ═════════════════════════ PAGE HYDRATION ═════════════════════════ */
  function markNav() {
    const nav = page.dataset.nav;
    $$('[data-nav]').forEach((a) => {
      if (a === page) return;
      if (a.dataset.nav === nav) a.setAttribute('aria-current', 'page'); else a.removeAttribute('aria-current');
    });
    $$('[data-playlist-link]').forEach((a) => {
      if (new URL(a.href).pathname === location.pathname) a.setAttribute('aria-current', 'page'); else a.removeAttribute('aria-current');
    });
  }
  function greet(el) {
    const h = new Date().getHours();
    const name = el.dataset.name;
    const g = h < 5 ? 'Up late' : h < 12 ? 'Good morning' : h < 18 ? 'Good afternoon' : h < 22 ? 'Good evening' : 'Late night';
    el.textContent = `${g}, ${name}`;
  }
  function hydrate(root) {
    applyPrefs(parseJSON(root.dataset.prefs, prefs));
    if (root.dataset.playlists) renderSidebarPlaylists(parseJSON(root.dataset.playlists, boot.playlists));
    markNav();
    markRows();
    renderLikes();
    Bg.apply(root.dataset.bg);
    topbar.classList.toggle('is-solid', main.scrollTop > 40);
    $('#topbar-slot').textContent = (root.dataset.title || '').replace(/ · AFTERTONE$/, '');
    if (root.dataset.flash) toast(root.dataset.flash);
    $$('[data-greeting]', root).forEach(greet);
    $$('[data-open-dialog]', root).forEach((el) => { const d = document.getElementById(el.dataset.openDialog); if (d && !d.open) d.showModal(); });
    $$('[data-sortable]', root).forEach((list) => {
      const [, id] = list.dataset.sortable.split(':');
      sortable(list, '.track', async (from, to) => {
        const ids = $$('.track', list).map((r) => Number(r.dataset.id));
        renumber(list);
        try {
          await api('PUT', route(R.playlistOrder, { id }), { track_ids: ids });
        } catch (e) {
          // roll back the optimistic move by re-reading the saved order
          toast(e.message, 'error');
          Router.go(location.href, { push: false, scrollTo: main.scrollTop });
        }
      });
    });
    $$('[data-range]', root).forEach((r) => {
      const out = r.closest('.field').querySelector('[data-range-out]');
      r.addEventListener('input', () => { if (out) out.textContent = r.value + '%'; });
    });
    $$('[data-hover-play]', root).forEach((v) => {
      v.addEventListener('mouseenter', () => { const p = v.play(); if (p && p.catch) p.catch(() => {}); });
      v.addEventListener('mouseleave', () => v.pause());
    });
    const uploader = $('[data-uploader]', root);
    if (uploader) Uploader.init(uploader);
    const search = $('[data-search-form]', root);
    if (search) Search.init(search);
  }

  /* ═════════════════════════ SEARCH ═════════════════════════ */
  const YT_LINK = /(youtube\.com\/|youtu\.be\/|youtube-nocookie\.com\/)/i;
  const Search = {
    form: null, input: null, results: null, idle: null, suggest: null, ctrl: null, sCtrl: null, sel: -1, lastQ: null,
    tab: 'library', yt: null, ytCtrl: null, ytLastQ: null, ytCache: new Map(),
    init(form) {
      this.form = form;
      this.input = $('[data-search-input]', form);
      this.suggest = $('[data-suggest]', form);
      this.results = $('[data-search-results]', page);
      this.idle = $('[data-search-idle]', page);
      this.yt = $('[data-yt-results]', page);
      this.tabInput = $('[data-search-tab-input]', form);
      this.tab = this.tabInput && this.tabInput.value === 'youtube' && this.yt ? 'youtube' : 'library';
      this.ytCache = new Map(); this.ytLastQ = null;
      this.lastQ = this.input.value.trim();
      const clearBtn = $('[data-search-clear]', form);
      const run = debounce(() => this.run(this.input.value.trim()), 260);
      const sug = debounce(() => this.loadSuggest(this.input.value.trim()), 140);
      $$('[data-search-tab]', page).forEach((b) => b.addEventListener('click', () => this.setTab(b.dataset.searchTab, true)));
      this.setTab(this.tab, false);
      if (this.tab === 'youtube' && this.lastQ) this.runYt(this.lastQ);
      this.input.addEventListener('input', () => {
        clearBtn.hidden = !this.input.value;
        const q = this.input.value.trim();
        // Pasting a YouTube link jumps straight to the YouTube tab (no search quota used).
        if (this.yt && YT_LINK.test(q)) { this.setTab('youtube', false); this.runYt(q); return; }
        if (this.tab === 'youtube') { this.suggest.hidden = true; if (!q) this.runYt(''); return; }
        run(); sug();
      });
      this.input.addEventListener('keydown', (e) => this.keys(e));
      this.input.addEventListener('blur', () => setTimeout(() => { this.suggest.hidden = true; }, 150));
      clearBtn.addEventListener('click', () => { this.input.value = ''; clearBtn.hidden = true; this.suggest.hidden = true; this.tab === 'youtube' ? this.runYt('') : this.run(''); this.input.focus(); });
      form.addEventListener('submit', (e) => {
        e.preventDefault(); e.stopPropagation();
        const q = this.input.value.trim();
        this.suggest.hidden = true;
        if (this.tab === 'youtube') { this.runYt(q, true); this.record(q); return; }
        this.run(q, true);
        this.record(q);
      });
      if (this.yt) this.yt.addEventListener('click', (e) => { if (e.target.closest('.track__play, [data-like-yt], [data-like]')) this.record(this.input.value.trim()); });
      this.suggest.addEventListener('click', (e) => {
        const b = e.target.closest('[data-s]');
        if (!b) return;
        this.input.value = b.dataset.s; clearBtn.hidden = false; this.suggest.hidden = true;
        this.run(b.dataset.s, true); this.record(b.dataset.s);
      });
      this.results.addEventListener('click', (e) => { if (e.target.closest('a, [data-record-search], .track__play, [data-play]')) this.record(this.input.value.trim()); });
      if (!this.input.value && !coarse()) this.input.focus({ preventScroll: true });
    },
    setTab(tab, user) {
      if (!this.yt) tab = 'library';
      this.tab = tab;
      if (this.tabInput) this.tabInput.value = tab;
      $$('[data-search-tab]', page).forEach((b) => { if (b.dataset.searchTab === tab) b.setAttribute('aria-current', 'page'); else b.removeAttribute('aria-current'); });
      const q = this.input.value.trim();
      this.input.placeholder = tab === 'youtube' ? 'Search YouTube or paste a YouTube link' : 'Songs, artists, albums, playlists, genres';
      this.results.hidden = tab !== 'library';
      if (this.yt) this.yt.hidden = tab !== 'youtube';
      this.idle.hidden = tab === 'youtube' || !!q;
      this.suggest.hidden = true;
      const u = new URL(location.href);
      if (tab === 'youtube') u.searchParams.set('tab', 'youtube'); else u.searchParams.delete('tab');
      history.replaceState(Object.assign({}, history.state, { aft: 1 }), '', u.href);
      if (!user) return;
      if (tab === 'youtube' && q) this.runYt(q);
      if (tab === 'library') { this.lastQ = null; this.run(q); }
      this.input.focus({ preventScroll: true });
    },
    async runYt(q, force = false) {
      if (!this.yt) return;
      if (q === this.ytLastQ && !force) return;
      this.ytLastQ = q;
      const u = new URL(location.href);
      if (q) u.searchParams.set('q', q); else u.searchParams.delete('q');
      history.replaceState(Object.assign({}, history.state, { aft: 1 }), '', u.href);
      if (this.ytCache.has(q)) { this.yt.innerHTML = this.ytCache.get(q); markRows(); renderLikes(); return; }
      if (this.ytCtrl) this.ytCtrl.abort();
      const ctrl = new AbortController(); this.ytCtrl = ctrl;
      if (q) this.yt.innerHTML = '<div class="skeleton-rows"><div class="skeleton"></div><div class="skeleton"></div><div class="skeleton"></div><div class="skeleton"></div></div>';
      try {
        const res = await fetch(`${R.ytSearch}?q=${encodeURIComponent(q)}`, { signal: ctrl.signal, credentials: 'same-origin', headers: { Accept: 'text/html' } });
        if (!res.ok) throw new Error(res.status === 429 ? 'Too many YouTube searches — wait a minute.' : 'YouTube search failed');
        const html = await res.text();
        if (ctrl !== this.ytCtrl) return;
        this.ytCache.set(q, html);
        this.yt.innerHTML = html;
        markRows(); renderLikes();
      } catch (e) {
        if (e.name !== 'AbortError') { this.yt.innerHTML = ''; toast(e.message, 'error'); this.ytLastQ = null; }
      }
    },
    async run(q, immediate = false) {
      if (q === this.lastQ && !immediate) return;
      this.lastQ = q;
      const u = new URL(location.href);
      if (q) u.searchParams.set('q', q); else u.searchParams.delete('q');
      u.searchParams.delete('page');
      if (this.tab === 'youtube') u.searchParams.set('tab', 'youtube');
      history.replaceState(Object.assign({}, history.state, { aft: 1 }), '', u.href);
      document.title = (q ? `Search: ${q}` : 'Search') + ' · AFTERTONE';
      if (!q) { this.results.innerHTML = ''; this.idle.hidden = this.tab === 'youtube'; return; }
      this.idle.hidden = true;
      if (this.ctrl) this.ctrl.abort();
      const ctrl = new AbortController(); this.ctrl = ctrl;
      if (!this.results.children.length) this.results.innerHTML = '<div class="skeleton-rows"><div class="skeleton"></div><div class="skeleton"></div><div class="skeleton"></div><div class="skeleton"></div></div>';
      this.results.classList.add('is-loading');
      try {
        const res = await fetch(`${R.search}?q=${encodeURIComponent(q)}`, { signal: ctrl.signal, credentials: 'same-origin', headers: { Accept: 'text/html' } });
        if (!res.ok) throw new Error(res.status === 429 ? 'Too many searches — wait a moment.' : 'Search failed');
        const html = await res.text();
        if (ctrl !== this.ctrl) return;
        this.results.innerHTML = html;
        markRows(); renderLikes();
      } catch (e) {
        if (e.name !== 'AbortError') { this.results.innerHTML = ''; toast(e.message, 'error'); }
      } finally {
        if (ctrl === this.ctrl) this.results.classList.remove('is-loading');
      }
    },
    async loadSuggest(q) {
      if (!q || document.activeElement !== this.input) { this.suggest.hidden = true; return; }
      if (this.sCtrl) this.sCtrl.abort();
      const ctrl = new AbortController(); this.sCtrl = ctrl;
      try {
        const res = await fetch(`${R.suggest}?q=${encodeURIComponent(q)}`, { signal: ctrl.signal, credentials: 'same-origin', headers: { Accept: 'application/json' } });
        const items = await res.json();
        if (ctrl !== this.sCtrl) return;
        this.sel = -1;
        const lower = q.toLowerCase();
        const list = items.filter((s) => s.toLowerCase() !== lower);
        this.suggest.innerHTML = list.map((s) => `<li><button type="button" role="option" data-s="${esc(s)}">${icon('search')}${esc(s)}</button></li>`).join('');
        this.suggest.hidden = !list.length;
      } catch { /* ignore */ }
    },
    keys(e) {
      const opts = $$('[data-s]', this.suggest);
      if (this.suggest.hidden || !opts.length) { if (e.key === 'Escape') this.input.blur(); return; }
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
        e.preventDefault();
        this.sel = (this.sel + (e.key === 'ArrowDown' ? 1 : -1) + opts.length) % opts.length;
        opts.forEach((o, i) => o.setAttribute('aria-selected', i === this.sel ? 'true' : 'false'));
        this.input.value = opts[this.sel].dataset.s;
      } else if (e.key === 'Escape') { this.suggest.hidden = true; }
    },
    record(q) {
      if (!q) return;
      api('POST', R.searchHistory, { q }).catch(() => {});
    },
  };

  /* ═════════════════════════ ADMIN UPLOADER ═════════════════════════ */
  const Uploader = {
    init(zone) {
      if (zone.dataset.bound) return;
      zone.dataset.bound = '1';
      const input = $('[data-uploader-input]', zone);
      const list = $('[data-upload-list]', page);
      const queue = [];
      let active = 0;
      const pump = () => {
        while (active < 2 && queue.length) { active++; send(queue.shift()).finally(() => { active--; pump(); }); }
      };
      const add = (files) => {
        Array.from(files).forEach((file) => {
          const li = document.createElement('li');
          li.className = 'upload-item';
          li.innerHTML = `<span class="upload-item__name">${esc(file.name)}</span><span class="upload-item__status">Waiting…</span><span class="upload-item__bar"><span></span></span>`;
          list.prepend(li);
          queue.push({ file, li });
        });
        pump();
      };
      const send = ({ file, li }) => new Promise((resolve) => {
        const status = $('.upload-item__status', li), bar = $('.upload-item__bar span', li);
        const xhr = new XMLHttpRequest();
        xhr.open('POST', zone.dataset.uploader);
        xhr.setRequestHeader('X-CSRF-TOKEN', csrf());
        xhr.setRequestHeader('Accept', 'application/json');
        xhr.upload.onprogress = (e) => { if (e.lengthComputable) { const p = Math.round((e.loaded / e.total) * 100); bar.style.width = p + '%'; status.textContent = p < 100 ? `${p}%` : 'Reading metadata…'; } };
        xhr.onload = () => {
          let data = {};
          try { data = JSON.parse(xhr.responseText); } catch { /* not json */ }
          if (xhr.status >= 200 && xhr.status < 300) {
            li.classList.add('is-done'); bar.style.width = '100%';
            status.innerHTML = esc(data.message) + (data.track ? ` · <a href="${esc(data.track.edit)}">edit</a>` : '') + (data.review ? ' · <span class="tag tag--warn">review</span>' : '');
          } else {
            li.classList.add('is-error');
            const first = data.errors ? Object.values(data.errors)[0][0] : null;
            status.textContent = first || data.message || (xhr.status === 413 ? 'File is larger than the server allows' : `Failed (${xhr.status})`);
          }
          resolve();
        };
        xhr.onerror = () => { li.classList.add('is-error'); status.textContent = 'Network error'; resolve(); };
        const fd = new FormData(); fd.append('file', file); fd.append('_token', csrf());
        xhr.send(fd);
      });
      zone.addEventListener('click', () => input.click());
      zone.addEventListener('keydown', (e) => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); input.click(); } });
      input.addEventListener('change', () => { add(input.files); input.value = ''; });
      ['dragenter', 'dragover'].forEach((ev) => zone.addEventListener(ev, (e) => { e.preventDefault(); zone.classList.add('is-over'); }));
      ['dragleave', 'drop'].forEach((ev) => zone.addEventListener(ev, (e) => { e.preventDefault(); zone.classList.remove('is-over'); }));
      zone.addEventListener('drop', (e) => { if (e.dataTransfer && e.dataTransfer.files.length) add(e.dataTransfer.files); });
    },
  };

  /* ═════════════════════════ GLOBAL EVENTS ═════════════════════════ */
  document.addEventListener('click', async (e) => {
    const t = e.target;

    // close menus when clicking elsewhere
    if (!t.closest('.menu') && !t.closest('[data-action="track-menu"], [data-action="user-menu"], [data-action="track-menu-current"], [data-action="collection-menu"]')) closeMenus();

    const act = t.closest('[data-action]');
    if (act) {
      const handled = handleAction(act.dataset.action, act, e);
      if (handled !== false) return;
    }

    const likeBtn = t.closest('[data-like]');
    if (likeBtn) { e.preventDefault(); toggleLike(likeBtn.dataset.like, likeBtn); return; }
    const likeYt = t.closest('[data-like-yt]');
    if (likeYt) {
      e.preventDefault();
      resolveRow(likeYt.closest('.track')).then((tr) => { if (tr) toggleLike(tr.id, likeYt); });
      return;
    }

    const playBtn = t.closest('[data-play]');
    if (playBtn) {
      e.preventDefault(); e.stopPropagation();
      const spec = playBtn.dataset.play;
      const label = playBtn.getAttribute('aria-label')?.replace(/^Play /, '') || contextLabelFor(playBtn) || '';
      playCollection(spec, playBtn.hasAttribute('data-shuffle'), label);
      return;
    }
    const jsonBtn = t.closest('[data-play-track-json]');
    if (jsonBtn) { playList([parseJSON(jsonBtn.dataset.playTrackJson)], 0, { context: 'Preview' }); return; }

    const save = t.closest('[data-save-album]');
    if (save) { toggleButtonState(save, route(R.saveAlbum, { id: save.dataset.saveAlbum }), 'saved', ['Saved to your library', 'Removed from your library']); return; }
    const follow = t.closest('[data-follow]');
    if (follow) {
      const data = await toggleButtonState(follow, route(R.followArtist, { id: follow.dataset.follow }), 'following', ['Following', 'Unfollowed']);
      const c = $('[data-follower-count]', page);
      if (data && c) c.textContent = `${data.followers.toLocaleString()} ${data.followers === 1 ? 'follower' : 'followers'}`;
      return;
    }
    const copy = t.closest('[data-copy]');
    if (copy) { copyText(copy.dataset.copy); return; }
    const opener = t.closest('[data-dialog-open]');
    if (opener) { const d = document.getElementById(opener.dataset.dialogOpen); if (d) { $$('dialog[open]').forEach((x) => x !== d && x.close()); d.showModal(); } return; }
    const closer = t.closest('[data-dialog-close]');
    if (closer) { closer.closest('dialog').close(); return; }
    const pset = t.closest('[data-pref-set]');
    if (pset) {
      const [k, v] = pset.dataset.prefSet.split(':');
      if (await savePref({ [k]: v })) Router.go(location.href, { push: false, scrollTo: main.scrollTop });
      return;
    }

    // queue items
    const qRemove = t.closest('[data-q-remove]');
    if (qRemove) { e.stopPropagation(); removeFromQueue(Number(qRemove.dataset.qRemove)); return; }
    const qItem = t.closest('[data-q]');
    if (qItem && !t.closest('[data-grip]')) { const i = Number(qItem.dataset.q); if (i === P.index) toggle(); else load(i, true); return; }

    // mobile: tap anywhere on a track row plays it
    const row = t.closest('.track');
    if (row && coarse() && !t.closest('a, button')) { playRow(row); return; }

    // mobile mini-player opens Now Playing
    if (mobile() && t.closest('.player') && !t.closest('button') && current()) { e.preventDefault(); openNP(); return; }

    // in-app links
    const link = t.closest('a[href]');
    if (link && !e.defaultPrevented && e.button === 0 && !e.metaKey && !e.ctrlKey && !e.shiftKey && !e.altKey) {
      if (link.target && link.target !== '_self') return;
      if (link.hasAttribute('download') || link.hasAttribute('data-full')) return;
      const href = link.getAttribute('href');
      if (!href || href.startsWith('#') || href.startsWith('mailto:') || href.startsWith('tel:') || href.startsWith('javascript:')) return;
      const u = new URL(link.href);
      if (u.origin !== location.origin) return;
      e.preventDefault();
      if (u.pathname === location.pathname && u.search === location.search && u.hash) {
        const el = document.getElementById(decodeURIComponent(u.hash.slice(1)));
        if (el) el.scrollIntoView({ behavior: 'smooth', block: 'start' });
        return;
      }
      Router.go(u.href);
    }
  });

  function handleAction(a, el, e) {
    switch (a) {
      case 'toggle': toggle(); return;
      case 'next': next(false); return;
      case 'prev': prev(); return;
      case 'shuffle': if (!current()) return; applyShuffle(!P.shuffle); toast(P.shuffle ? 'Shuffle on' : 'Shuffle off'); return;
      case 'repeat': cycleRepeat(); return;
      case 'mute': toggleMute(); return;
      case 'like-current': if (current()) toggleLike(current().id, el); return;
      case 'np-open': e.preventDefault(); openNP(); return;
      case 'np-open-mobile': if (mobile()) { e.preventDefault(); openNP(); return; } return false;
      case 'np-close': closeNP(); return;
      case 'lyrics':
        if (!npEl.hidden && npEl.classList.contains('show-side') && npEl.dataset.tab === 'lyrics' && window.innerWidth < 1100) { npEl.classList.remove('show-side'); Dock.update(); return; }
        openNP(); selectTab('lyrics', true); return;
      case 'toggle-queue': {
        if (mobile() || window.innerWidth < 1100) {
          if (!current()) { toast('Your queue is empty'); return; }
          if (!npEl.hidden && npEl.classList.contains('show-side') && npEl.dataset.tab === 'queue') { npEl.classList.remove('show-side'); Dock.update(); return; }
          openNP(); selectTab('queue', true); return;
        }
        queuePanel.hidden = !queuePanel.hidden; renderQueue(); return;
      }
      case 'clear-queue': clearQueue(); return;
      case 'yt-close': Dock.closed = true; pausePlayback(); Dock.update(); return;
      case 'toggle-visualizer': savePref({ visualizer: !prefs.visualizer }).then(() => { Viz.start(); toast(prefs.visualizer ? 'Visualizer on' : 'Visualizer off'); }); return;
      case 'toggle-sidebar': {
        const on = !document.body.classList.contains('sidebar-collapsed');
        document.body.classList.toggle('sidebar-collapsed', on);
        savePref({ sidebar_collapsed: on });
        return;
      }
      case 'history-back': history.back(); return;
      case 'history-forward': history.forward(); return;
      case 'user-menu': {
        const m = $('#user-menu');
        const open = m.hidden;
        closeMenus();
        m.hidden = !open;
        el.setAttribute('aria-expanded', open ? 'true' : 'false');
        if (open) $('.menu__item', m).focus();
        return;
      }
      case 'new-playlist': openNewPlaylist(); return;
      case 'play-row': { const row = el.closest('.track'); if (row) playRow(row); return; }
      case 'play-card-track': {
        const card = el.closest('[data-track]');
        const scope = card.closest('.shelf') || card.parentElement;
        const cards = $$(':scope > [data-track]', scope);
        const list = (cards.length ? cards : [card]).map((c) => parseJSON(c.dataset.track));
        const idx = Math.max(0, cards.indexOf(card));
        const t = list[idx];
        if (current() && t && current().id === t.id) { toggle(); return; }
        playList(list, idx, { context: contextLabelFor(card) });
        return;
      }
      case 'track-menu': {
        const row = el.closest('.track');
        const r = el.getBoundingClientRect();
        if (!ctxMenu.hidden && menuAnchor === row) { closeMenus(); return; }
        if (row && row.dataset.yt && !row.dataset.track) resolveRow(row).then((tr) => { if (tr) trackMenu(tr, r.right - 230, r.bottom + 4, row); });
        else trackMenu(parseJSON(row && row.dataset.track), r.right - 230, r.bottom + 4, row);
        return;
      }
      case 'track-menu-current': { const r = el.getBoundingClientRect(); currentTrackMenu(r.right - 230, r.bottom + 4); return; }
      case 'collection-menu': { const r = el.getBoundingClientRect(); collectionMenu(el.dataset.collection, r.left, r.bottom + 4); return; }
      case 'clear-search-history': {
        api('DELETE', R.searchHistory)
          .then(() => { const h = $('[data-history]', page); if (h) h.closest('section').remove(); toast('Search history cleared'); })
          .catch((err) => toast(err.message, 'error'));
        return;
      }
      default: return false;
    }
  }

  // double-click a row to play (desktop)
  document.addEventListener('dblclick', (e) => {
    const row = e.target.closest('.track');
    if (row && !e.target.closest('a, button')) { window.getSelection()?.removeAllRanges(); playRow(row); }
  });
  // right-click a row for the context menu
  document.addEventListener('contextmenu', (e) => {
    const row = e.target.closest('.track');
    if (!row || e.target.closest('a')) return;
    e.preventDefault();
    const x = e.clientX, y = e.clientY;
    if (row.dataset.yt && !row.dataset.track) resolveRow(row).then((tr) => { if (tr) trackMenu(tr, x, y, row); });
    else trackMenu(parseJSON(row.dataset.track), x, y, row);
  });

  // forms: submitted in-app so the player never stops
  document.addEventListener('submit', async (e) => {
    const form = e.target;
    if (e.defaultPrevented || form.method === 'dialog' || form.hasAttribute('data-full') || (form.target && form.target !== '_self')) return;
    e.preventDefault();
    if (form.dataset.confirm && !(await confirmDialog(form.dataset.confirm))) return;
    const submitter = e.submitter;
    const method = (form.getAttribute('method') || 'GET').toUpperCase();
    const action = form.getAttribute('action') || location.href;
    let fd;
    try { fd = new FormData(form, submitter || undefined); } catch { fd = new FormData(form); }
    if (submitter) { submitter.classList.add('is-loading'); submitter.disabled = true; }
    const dialog = form.closest('dialog');
    try {
      if (method === 'GET') {
        const u = new URL(action, location.href);
        u.search = new URLSearchParams(fd).toString();
        await Router.go(u.href);
      } else {
        if (dialog && dialog.open) dialog.close();
        await Router.go(action, { method: 'POST', body: fd, scrollTo: main.scrollTop });
      }
    } finally {
      if (submitter && submitter.isConnected) { submitter.classList.remove('is-loading'); submitter.disabled = false; }
    }
  });

  // confirm for data-full forms (account deletion etc.)
  document.addEventListener('submit', (e) => {
    const form = e.target;
    if (form.hasAttribute('data-full') && form.dataset.confirm && !form.dataset.confirmed) {
      e.preventDefault();
      confirmDialog(form.dataset.confirm).then((ok) => { if (ok) { form.dataset.confirmed = '1'; form.submit(); } });
    }
  }, true);

  // instant preferences
  document.addEventListener('change', async (e) => {
    const sel = e.target.closest('[data-pref]');
    if (sel) { if (await savePref({ [sel.dataset.pref]: sel.value })) Router.go(location.href, { push: false, scrollTo: main.scrollTop }); return; }
    const file = e.target.closest('[data-preview-input]');
    if (file && file.files && file.files[0]) {
      const src = URL.createObjectURL(file.files[0]);
      const holder = file.closest('label');
      const target = $('[data-preview-img]', holder) || $('.cover', holder);
      if (!target) return;
      if (target.tagName === 'IMG') target.src = src;
      else if (target.classList.contains('cover')) target.innerHTML = `<img src="${src}" alt="">`;
      else target.outerHTML = `<img src="${src}" alt="" class="avatar avatar--xl" data-preview-img>`;
    }
  });

  // NP tabs
  $$('[data-np-tab]', npEl).forEach((tab) => tab.addEventListener('click', () => selectTab(tab.dataset.npTab, true)));

  // topbar becomes solid on scroll
  main.addEventListener('scroll', () => {
    topbar.classList.toggle('is-solid', main.scrollTop > 40);
    if (!ctxMenu.hidden) closeMenus();
  }, { passive: true });
  window.addEventListener('resize', debounce(closeMenus, 100));

  // keyboard shortcuts
  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') {
      if (!ctxMenu.hidden || !$('#user-menu').hidden) { closeMenus(); return; }
      if ($('dialog[open]')) return;
      if (npEl.classList.contains('show-side') && mobile()) { npEl.classList.remove('show-side'); Dock.update(); return; }
      if (!npEl.hidden) { closeNP(); return; }
      return;
    }
    if (e.ctrlKey || e.metaKey || e.altKey || isTyping(e.target) || $('dialog[open]')) return;
    const onControl = e.target.closest && e.target.closest('button, a, [role="slider"], summary');
    switch (e.key) {
      case ' ':
        if (onControl) return;
        e.preventDefault(); toggle(); break;
      case 'ArrowRight':
        if (onControl && !e.shiftKey) return;
        e.preventDefault(); e.shiftKey ? next(false) : seek(nowTime() + 5); break;
      case 'ArrowLeft':
        if (onControl && !e.shiftKey) return;
        e.preventDefault(); e.shiftKey ? prev() : seek(nowTime() - 5); break;
      case 'ArrowUp': if (e.shiftKey) { e.preventDefault(); setVolume(P.volume + 0.05); } break;
      case 'ArrowDown': if (e.shiftKey) { e.preventDefault(); setVolume(P.volume - 0.05); } break;
      case 'm': case 'M': toggleMute(); break;
      case 's': case 'S': if (current()) { applyShuffle(!P.shuffle); toast(P.shuffle ? 'Shuffle on' : 'Shuffle off'); } break;
      case 'r': case 'R': cycleRepeat(); break;
      case 'l': case 'L': if (current()) toggleLike(current().id); break;
      case 'q': case 'Q': handleAction('toggle-queue', null, e); break;
      case 'f': case 'F': npEl.hidden ? openNP() : closeNP(); break;
      case 'n': case 'N': if (e.shiftKey) next(false); break;
      case 'p': case 'P': if (e.shiftKey) prev(); break;
      case '/': e.preventDefault(); if (location.pathname !== '/search') Router.go('/search'); else $('[data-search-input]')?.focus(); break;
      default: break;
    }
  });

  /* ═════════════════════════ START ═════════════════════════ */
  (function start() {
    const saved = boot.player;
    const startVol = saved ? saved.volume : boot.volume;
    P.volume = clamp((startVol ?? 80) / 100, 0, 1);
    audio.volume = P.volume;
    if (saved) {
      P.queue = saved.queue;
      P.shuffle = !!saved.shuffle;
      P.original = P.shuffle ? saved.queue.slice() : null;
      P.repeat = ['off', 'all', 'one'].includes(saved.repeat) ? saved.repeat : 'off';
      P.muted = !!saved.muted;
      audio.muted = P.muted;
      // Restore without autoplay: browsers block audible autoplay after a refresh.
      load(saved.index || 0, false, saved.position || 0);
    } else {
      renderTrack();
      renderQueue();
    }
    renderVolume();
    renderModes();
    renderPlaying();
    hydrate(page);
  })();
})();
