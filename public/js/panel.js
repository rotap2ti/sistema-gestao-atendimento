/*
 * Painel eletrônico de senhas (ES5, para navegadores de Smart TV).
 *
 * - Relógio no fuso do WordPress (corrigido pelo horário do servidor).
 * - Mídia (vídeos/imagens) em loop; ao chamar uma senha o vídeo é pausado SEM mexer em
 *   src/currentTime, a chamada ocupa a área de mídia e, após N segundos sem nova chamada,
 *   o vídeo continua exatamente do ponto em que parou.
 * - Atualização por WebSocket (se configurado) com fallback automático para polling.
 */
(function () {
	'use strict';

	var boot = window.RPSGA_PANEL;
	if (!boot) { return; }

	function $(id) { return document.getElementById(id); }

	var el = {
		headerText: $('sgp-header-text'), time: $('sgp-time'), date: $('sgp-date'),
		video: $('sgp-video'), image: $('sgp-image'), text: $('sgp-text'), hero: $('sgp-hero'),
		heroCode: $('sgp-hero-code'), heroCounter: $('sgp-hero-counter'), heroDept: $('sgp-hero-dept'), heroName: $('sgp-hero-name'),
		lastCode: $('sgp-last-code'), lastCounter: $('sgp-last-counter'), lastDept: $('sgp-last-dept'), lastMeta: $('sgp-last-meta'),
		history: $('sgp-history'), track: $('sgp-track'), ticker: $('sgp-ticker'), start: $('sgp-start')
	};

	var cfg = null;
	var clockDelta = 0;
	var offsetSec = 0;
	var lastCallId = null;      // null = ainda não inicializado (não anuncia chamadas antigas)
	var polling = false;
	var wsOpen = false;
	var ws = null;
	var wsRetry = 2000;
	var pollTimer = null;

	var media = {
		list: [], index: 0, started: false, inCall: false,
		resumeTimer: null, slideTimer: null, slideStart: 0, slideRemaining: 0, current: null
	};

	var audioCtx = null;

	/* ---------- utilitários ---------- */

	function pad(n, len) { var s = String(n); while (s.length < (len || 2)) { s = '0' + s; } return s; }

	function api(path) {
		return fetch(boot.root + 'panel/' + boot.key + '/' + path, { cache: 'no-store', credentials: 'omit' }).then(function (r) {
			if (!r.ok) { throw new Error('HTTP ' + r.status); }
			return r.json();
		});
	}

	function clear(node) { while (node.firstChild) { node.removeChild(node.firstChild); } }

	function div(cls, text) {
		var d = document.createElement('div');
		if (cls) { d.className = cls; }
		if (text !== undefined) { d.textContent = text; }
		return d;
	}

	/* ---------- relógio ---------- */

	function tick() {
		var now = new Date(Date.now() + clockDelta + offsetSec * 1000);
		el.time.textContent = pad(now.getUTCHours()) + ' : ' + pad(now.getUTCMinutes()) + ' : ' + pad(now.getUTCSeconds());
		el.date.textContent = pad(now.getUTCDate()) + ' : ' + pad(now.getUTCMonth() + 1) + ' : ' + pad(now.getUTCFullYear(), 4);
	}

	/* ---------- mídia ---------- */

	function hideMedia() {
		el.video.hidden = true; el.image.hidden = true; el.text.hidden = true;
	}

	function fitText() {
		var px = Math.round(window.innerHeight * 0.05);
		el.text.style.fontSize = px + 'px';
		while (el.text.scrollHeight > el.text.clientHeight && px > 12) {
			px -= 2;
			el.text.style.fontSize = px + 'px';
		}
	}

	function showTextMode() {
		hideMedia();
		el.text.innerHTML = cfg.no_video_html || ''; // HTML sanitizado no servidor (wp_kses_post)
		el.text.hidden = false;
		fitText();
	}

	function nextItem() {
		media.index = (media.index + 1) % media.list.length;
		playItem();
	}

	function tryPlay() {
		var p;
		try { p = el.video.play(); } catch (e) { return; }
		if (p && typeof p.catch === 'function') {
			p.catch(function () {
				// Autoplay com som bloqueado: toca mudo até o usuário liberar o áudio.
				el.video.muted = true;
				var q;
				try { q = el.video.play(); } catch (e2) { return; }
				if (q && typeof q.catch === 'function') { q.catch(function () {}); }
			});
		}
	}

	function playItem() {
		var item = media.list[media.index];
		media.current = item;
		hideMedia();
		clearTimeout(media.slideTimer);

		if (item.type === 'image') {
			el.image.src = item.url;
			el.image.hidden = false;
			media.slideRemaining = item.seconds * 1000;
			media.slideStart = Date.now();
			media.slideTimer = setTimeout(nextItem, media.slideRemaining);
			return;
		}

		el.video.hidden = false;
		el.video.loop = media.list.length === 1;
		el.video.volume = Math.max(0, Math.min(1, (cfg.video_volume || 0) / 100));
		if (el.video.getAttribute('src') !== item.url) {
			el.video.src = item.url;
		} else if (media.list.length === 1) {
			el.video.currentTime = 0;
		}
		tryPlay();
	}

	function startMedia() {
		media.started = true;
		if (!media.list.length) { showTextMode(); return; }
		media.index = 0;
		playItem();
	}

	function pauseMedia() {
		var item = media.current;
		if (!media.started || !item) { return; }
		if (item.type === 'video') {
			try { el.video.pause(); } catch (e) {}      // não altera src nem currentTime
		} else {
			clearTimeout(media.slideTimer);
			media.slideRemaining = Math.max(0, media.slideRemaining - (Date.now() - media.slideStart));
		}
	}

	function resumeMedia() {
		if (!media.started) { startMedia(); return; }
		if (!media.list.length) { showTextMode(); return; }
		var item = media.current;
		if (item.type === 'video') {
			el.video.hidden = false;
			tryPlay();
		} else {
			el.image.hidden = false;
			media.slideStart = Date.now();
			media.slideTimer = setTimeout(nextItem, media.slideRemaining);
		}
	}

	el.video.addEventListener('ended', function () {
		if (!media.inCall && media.list.length > 1) { nextItem(); }
	});

	/* ---------- ajuste de fonte à largura (senhas/nomes longos) ---------- */

	// Largura real (fracionária) do texto; scrollWidth arredonda e escondia 1px de estouro.
	function overflows(node) {
		var box = node.getBoundingClientRect().width;
		try {
			var range = document.createRange();
			range.selectNodeContents(node);
			var text = range.getBoundingClientRect().width;
			if (text > 0 || box > 0) { return text > box + 0.01; }
		} catch (e) {}
		return node.scrollWidth > node.clientWidth;
	}

	function fit(node) {
		if (!node) { return; }
		node.style.fontSize = '';
		var base = parseFloat(window.getComputedStyle(node).fontSize);
		if (!base || isNaN(base)) { return; }
		var size = base, min = base * 0.4, guard = 0;
		while (overflows(node) && size > min && guard++ < 40) {
			size = Math.max(min, size * 0.94);
			node.style.fontSize = size + 'px';
		}
	}

	// Linha do histórico: reduz a fonte da linha até que código e guichê caibam (a linha secundária pode usar reticências).
	function fitRow(li) {
		li.style.fontSize = '';
		var base = parseFloat(window.getComputedStyle(li).fontSize);
		if (!base || isNaN(base)) { return; }
		function over() {
			for (var i = 0; i < li.children.length; i++) {
				var k = li.children[i];
				if (k.className !== 'sub' && overflows(k)) { return true; }
			}
			return false;
		}
		var size = base, min = base * 0.5, guard = 0;
		while (over() && size > min && guard++ < 30) {
			size = Math.max(min, size * 0.94);
			li.style.fontSize = size + 'px';
		}
	}

	function fitAll() {
		[el.heroCode, el.heroCounter, el.heroDept, el.heroName, el.lastCode, el.lastCounter, el.lastDept, el.lastMeta].forEach(fit);
	}

	window.addEventListener('resize', function () {
		fitAll();
		Array.prototype.forEach.call(el.history.children, fitRow);
		if (!el.text.hidden) { fitText(); }
	});

	/* ---------- chamadas ---------- */

	function endCall() {
		media.inCall = false;
		el.hero.hidden = true;
		resumeMedia();
	}

	function showHero(call) {
		el.heroCode.textContent = call.code;
		el.heroCounter.textContent = call.counter || '';
		el.heroDept.textContent = call.department || '';
		el.heroName.textContent = call.name || '';
		el.hero.hidden = false;
		hideMedia();
		fit(el.heroCode); fit(el.heroCounter); fit(el.heroDept); fit(el.heroName);
	}

	function onNewCall(call) {
		if (!media.inCall) { pauseMedia(); }
		media.inCall = true;
		showHero(call);
		clearTimeout(media.resumeTimer);   // nova chamada reinicia a contagem
		media.resumeTimer = setTimeout(endCall, cfg.resume_seconds * 1000);
	}

	var lastSig = '';

	function renderCalls(calls) {
		var seen = {};
		var unique = [];
		calls.forEach(function (c) {
			if (!seen[c.code]) { seen[c.code] = true; unique.push(c); }
		});

		var sig = unique.map(function (c) { return c.id + ':' + c.code; }).join(',') + '|' + (cfg.history_size || 5);
		if (sig === lastSig) { return; }   // nada mudou: evita refazer o DOM a cada polling
		lastSig = sig;

		var last = unique[0];
		if (last) {
			el.lastCode.textContent = last.code;
			el.lastCounter.textContent = last.counter || '';
			el.lastDept.textContent = last.department || '';
			el.lastMeta.textContent = (last.name ? last.name + ' · ' : '') + last.time;
			fit(el.lastCode); fit(el.lastCounter); fit(el.lastDept); fit(el.lastMeta);
		}

		clear(el.history);
		unique.slice(1, 1 + (cfg.history_size || 5)).forEach(function (c) {
			var li = document.createElement('li');
			li.appendChild(div('code', c.code));
			li.appendChild(div('where', (c.counter || '') + ' · ' + c.time));
			var sub = (c.department || '') + (c.name ? ' · ' + c.name : '');
			if (sub) { li.appendChild(div('sub', sub)); }
			el.history.appendChild(li);
			fitRow(li);
		});
	}

	function handleFeed(data) {
		var calls = data.calls || [];
		if (lastCallId === null) {
			lastCallId = calls.length ? calls[0].id : 0;
			renderCalls(calls);
			return;
		}
		var fresh = calls.filter(function (c) { return c.id > lastCallId; }).reverse(); // mais antigas primeiro
		renderCalls(calls);
		if (!fresh.length) { return; }
		lastCallId = Math.max(lastCallId, fresh[fresh.length - 1].id);
		announceAll(fresh);
		onNewCall(fresh[fresh.length - 1]);
	}

	/* ---------- voz e alerta ---------- */

	// Sequências do alerta: [frequência Hz, início s, duração s, forma de onda].
	var ALERTS = {
		chime: { len: 1.5, notes: [[988, 0, 0.55, 'sine'], [988, 0, 0.55, 'triangle'], [740, 0.6, 0.85, 'sine'], [740, 0.6, 0.85, 'triangle']] },
		triple: { len: 1.2, notes: [[1175, 0, 0.18, 'square'], [1175, 0.32, 0.18, 'square'], [1175, 0.64, 0.18, 'square']] },
		siren: { len: 1.6, notes: [[700, 0, 0.4, 'sawtooth'], [950, 0.4, 0.4, 'sawtooth'], [700, 0.8, 0.4, 'sawtooth'], [950, 1.2, 0.4, 'sawtooth']] },
		beep: { len: 0.6, notes: [[880, 0, 0.2, 'sine'], [880, 0.3, 0.2, 'sine']] }
	};

	// Toca o alerta (campainha por padrão) e devolve a duração total em ms, para a voz começar depois.
	function playAlert(v) {
		var style = ALERTS[v.alert_style] ? v.alert_style : 'chime';
		var def = ALERTS[style];
		var times = Math.max(1, Math.min(3, v.alert_repeat || 1));
		var vol = Math.max(0, Math.min(1, (v.alert_volume === undefined ? 85 : v.alert_volume) / 100)) * 0.6;
		try {
			var AC = window.AudioContext || window.webkitAudioContext;
			if (!AC) { return 0; }
			audioCtx = audioCtx || new AC();
			if (audioCtx.state === 'suspended') { audioCtx.resume(); }
			for (var r = 0; r < times; r++) {
				var base = audioCtx.currentTime + 0.05 + r * (def.len + 0.35);
				def.notes.forEach(function (n) {
					var osc = audioCtx.createOscillator();
					var gain = audioCtx.createGain();
					osc.type = n[3]; osc.frequency.value = n[0];
					var t0 = base + n[1], t1 = t0 + n[2];
					var peak = Math.max(0.0001, vol / (def.notes.length > 2 && style === 'chime' ? 2 : 1));
					gain.gain.setValueAtTime(0.0001, t0);
					gain.gain.exponentialRampToValueAtTime(peak, t0 + 0.02);
					gain.gain.exponentialRampToValueAtTime(0.0001, t1);   // decaimento natural, sem estalo
					osc.connect(gain); gain.connect(audioCtx.destination);
					osc.start(t0); osc.stop(t1 + 0.02);
				});
			}
		} catch (e) { return 0; }
		return Math.round((times * (def.len + 0.35)) * 1000);
	}

	function flashScreen() {
		var b = window.document.body;
		b.classList.remove('sgp-flash');
		void b.offsetWidth;   // reinicia a animação
		b.classList.add('sgp-flash');
		setTimeout(function () { b.classList.remove('sgp-flash'); }, 4200);
	}

	var FEMALE_RE = /google|luciana|francisca|maria|vit[oó]ria|fernanda|heloisa|helo[ií]sa|camila|thalita|let[ií]cia|helena|raquel|joana|female|feminin|brasil/i;
	var MALE_RE = /daniel|ant[oô]nio|felipe|ricardo|jorge|donato|male\b|masculin/i;

	// Escolhe a voz: nome exato configurado > voz do idioma, preferindo a "Google português do
	// Brasil" e vozes femininas conhecidas (quando o tipo configurado é feminino).
	function pickVoice(v) {
		var voices = window.speechSynthesis.getVoices ? window.speechSynthesis.getVoices() : [];
		var i;
		if (v.name) {
			for (i = 0; i < voices.length; i++) { if (voices[i].name === v.name) { return voices[i]; } }
		}
		var lang = String(v.lang || 'pt-BR').toLowerCase();
		var prefix = lang.slice(0, 2);
		var best = null, bestScore = -1e9;
		for (i = 0; i < voices.length; i++) {
			var vl = String(voices[i].lang).toLowerCase().replace('_', '-');
			if (vl.indexOf(prefix) !== 0) { continue; }
			var score = 0, nm = String(voices[i].name);
			if (vl === lang) { score += 20; }
			if (v.gender !== 'any') {
				if (/google/i.test(nm)) { score += 10; }
				if (FEMALE_RE.test(nm)) { score += 5; }
				if (MALE_RE.test(nm)) { score -= 30; }
			}
			if (voices[i].localService === false) { score += 1; }
			if (score > bestScore) { best = voices[i]; bestScore = score; }
		}
		return best;
	}

	function spoken(call, tpl) {
		var code = String(call.code).split('').join(' ');
		return String(tpl || 'Senha {senha}. {guiche}.')
			.replace(/\{senha\}/g, code)
			.replace(/\{guiche\}/g, call.counter || '')
			.replace(/\{departamento\}/g, call.department || '')
			.replace(/\{nome\}/g, call.spoken_name || call.name || '');
	}

	// Anuncia um lote de chamadas novas: um único alerta (campainha + piscar) e depois a voz de cada uma,
	// da mais antiga para a mais nova, sem sobrepor campainhas.
	function announceAll(calls) {
		var v = cfg && cfg.voice;
		if (!v || !calls.length) { return; }
		if (v.alert_flash) { flashScreen(); }
		var wait = v.alert ? playAlert(v) : 0;
		if (!v.enabled || !window.speechSynthesis || typeof window.SpeechSynthesisUtterance === 'undefined') { return; }
		var run = function () { calls.forEach(function (c) { speak(c, v); }); };
		if (wait > 0) { setTimeout(run, wait); } else { run(); }
	}

	function speak(call, v) {
		try {
			var named = !!(call.spoken_name && v.template_named);
			var text = spoken(call, named ? v.template_named : v.template);
			for (var i = 0; i < v.repeat; i++) {
				var u = new window.SpeechSynthesisUtterance(text);
				u.lang = v.lang || 'pt-BR';
				u.rate = v.rate || 1;
				u.volume = Math.max(0, Math.min(1, (v.volume === undefined ? 100 : v.volume) / 100));
				var voice = pickVoice(v);
				if (voice) { u.voice = voice; u.lang = voice.lang || u.lang; }
				window.speechSynthesis.speak(u);
			}
		} catch (e) {}
	}

	/* ---------- faixa de mensagens ---------- */

	function buildTicker() {
		var t = cfg.ticker;
		clear(el.track);
		var normal = [], prio = [], seq = [], i;
		t.messages.forEach(function (m) { (m.priority ? prio : normal).push(m); });
		if (!normal.length) { seq = prio; }
		else if (!prio.length) { seq = normal; }
		else { for (i = 0; i < normal.length; i++) { seq.push(normal[i]); seq.push(prio[i % prio.length]); } }

		seq.forEach(function (m) {
			var s = document.createElement('span');
			s.className = 'sgp-msg' + (m.priority ? ' priority' : '');
			s.innerHTML = m.html; // sanitizado no servidor (wp_kses_post)
			el.track.appendChild(s);
		});

		var root = document.documentElement.style;
		root.setProperty('--tpx', t.font_px);
		root.setProperty('--gap', t.gap_px);
		root.setProperty('--tcolor', t.color);
		root.setProperty('--tbg', t.bg);

		// Velocidade em px/s na largura de referência 1920; escala com a largura real.
		var pxPerSec = Math.max(10, t.speed * (window.innerWidth / 1920 || 1));
		var distance = window.innerWidth + el.track.scrollWidth;
		el.track.style.setProperty('--dur', Math.max(5, distance / pxPerSec) + 's');
		el.track.style.display = seq.length ? '' : 'none';
	}

	/* ---------- configuração ---------- */

	function sameMedia(a, b) { return JSON.stringify(a) === JSON.stringify(b); }

	function applyConfig(next, first) {
		var prev = cfg;
		cfg = next;
		document.title = next.name || document.title;

		var root = document.documentElement.style;
		root.setProperty('--bg', next.colors.bg);
		root.setProperty('--accent', next.colors.accent);
		root.setProperty('--header-bg', next.colors.header_bg);
		root.setProperty('--header-color', next.colors.header);
		root.setProperty('--clock-color', next.colors.clock);
		root.setProperty('--date-color', next.colors.date);
		root.setProperty('--frame-bg', next.colors.frame);
		root.setProperty('--frame-radius', next.colors.radius + 'px');
		root.setProperty('--frame-gap', next.colors.gap + 'px');

		el.headerText.innerHTML = next.header_html || ''; // sanitizado no servidor
		buildTicker();

		var mediaChanged = first || !prev || !sameMedia(prev.media, next.media) || prev.no_video_html !== next.no_video_html;
		media.list = next.media;
		if (mediaChanged) {
			clearTimeout(media.slideTimer);
			media.started = false;
			if (!media.inCall) { startMedia(); }
		}
		if (el.video) { el.video.volume = Math.max(0, Math.min(1, (next.video_volume || 0) / 100)); }
	}

	var version = null;

	function loadConfig(first) {
		var before = Date.now();
		return api('config').then(function (c) {
			clockDelta = c.now - ((before + Date.now()) / 2);
			offsetSec = c.offset_seconds || 0;
			tick();
			if (c.version !== version) {
				version = c.version;
				applyConfig(c, first);
				connectWs();
			}
		});
	}

	/* ---------- atualização: WebSocket com fallback para polling ---------- */

	function schedulePoll(delay) {
		clearTimeout(pollTimer);
		pollTimer = setTimeout(poll, delay);
	}

	function poll() {
		if (polling) { return; }
		polling = true;
		api('feed').then(handleFeed).catch(function () {}).then(function () {
			polling = false;
			schedulePoll(wsOpen ? 15000 : cfg.poll_ms);
		});
	}

	function connectWs() {
		if (!cfg || !cfg.ws_url || typeof window.WebSocket === 'undefined' || ws) { return; }
		try {
			ws = new window.WebSocket(cfg.ws_url);
		} catch (e) { ws = null; return; }
		ws.onopen = function () { wsOpen = true; wsRetry = 2000; };
		ws.onmessage = function (ev) {
			try {
				var m = JSON.parse(ev.data);
				if (m && m.type === 'call') { clearTimeout(pollTimer); poll(); }
			} catch (e) {}
		};
		ws.onclose = function () {
			wsOpen = false; ws = null;
			schedulePoll(0);   // cai para polling imediatamente
			setTimeout(connectWs, wsRetry);
			wsRetry = Math.min(wsRetry * 2, 30000);
		};
		ws.onerror = function () { try { ws.close(); } catch (e) {} };
	}

	/* ---------- liberar áudio / tela cheia ---------- */

	el.start.addEventListener('click', function () {
		try {
			var AC = window.AudioContext || window.webkitAudioContext;
			if (AC) { audioCtx = audioCtx || new AC(); audioCtx.resume(); }
			el.video.muted = false;
			if (window.speechSynthesis) { window.speechSynthesis.getVoices(); }
			var root = document.documentElement;
			var req = root.requestFullscreen || root.webkitRequestFullscreen;
			if (req && !document.fullscreenElement) { req.call(root); }
		} catch (e) {}
		el.start.hidden = true;
	});

	/* ---------- início ---------- */

	loadConfig(true).then(function () {
		setInterval(tick, 1000);
		setInterval(function () { loadConfig(false).catch(function () {}); }, 60000);
		poll();
	}).catch(function () {
		el.text.hidden = false;
		el.text.textContent = 'Aguardando conexão com o servidor…';
		setTimeout(function () { window.location.reload(); }, 10000);
	});
})();
