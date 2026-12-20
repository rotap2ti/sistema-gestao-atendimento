/* Totem de autoatendimento: seleção de departamento/categoria, emissão e impressão. */
(function () {
	'use strict';

	var root = document.getElementById('rpsga-totem');
	var slip = document.getElementById('rpsga-slip');
	if (!root || !window.RPSGA_CFG) { return; }

	var cfg = window.RPSGA_CFG;
	var opts = null;
	var state = { unit: null, dept: null, cat: null };
	var timer = null;
	var printer = { kind: '', port: null, dev: null, ep: 0 };

	function notice(msg) {
		var n = document.getElementById('rpsga-notice');
		if (!n) { n = document.createElement('div'); n.id = 'rpsga-notice'; n.className = 'alert alert-warning text-center'; n.setAttribute('role', 'alert'); root.parentNode.insertBefore(n, root); }
		n.textContent = msg;
		setTimeout(function () { if (n.parentNode) { n.parentNode.removeChild(n); } }, 8000);
	}

	/* ---- Impressão ESC/POS direta (WebSerial/WebUSB). O usuário concede a porta uma única vez. ---- */
	function b64ToBytes(b64) {
		var bin = atob(b64), out = new Uint8Array(bin.length), i;
		for (i = 0; i < bin.length; i++) { out[i] = bin.charCodeAt(i); }
		return out;
	}

	function openSerial(port) {
		return port.open({ baudRate: opts.serial_baud || 9600 }).catch(function (e) {
			if (e && e.name === 'InvalidStateError') { return; } // já estava aberta
			throw e;
		}).then(function () { printer = { kind: 'serial', port: port }; });
	}

	function openUsb(dev) {
		return Promise.resolve(dev.opened ? null : dev.open()).then(function () {
			return dev.configuration ? null : dev.selectConfiguration(1);
		}).then(function () {
			var found = null;
			dev.configuration.interfaces.forEach(function (itf) {
				itf.alternates.forEach(function (alt) {
					alt.endpoints.forEach(function (ep) {
						if (!found && ep.direction === 'out' && ep.type === 'bulk') { found = { itf: itf.interfaceNumber, ep: ep.endpointNumber }; }
					});
				});
			});
			if (!found) { throw new Error('A impressora USB não expõe um canal de saída.'); }
			return dev.claimInterface(found.itf).then(function () { printer = { kind: 'usb', dev: dev, ep: found.ep }; });
		});
	}

	function connectPrinter() {
		if (navigator.serial) { return navigator.serial.requestPort().then(openSerial); }
		if (navigator.usb) { return navigator.usb.requestDevice({ filters: [{ classCode: 7 }] }).then(openUsb); }
		return Promise.reject(new Error('Este navegador não permite impressão direta. Use Chrome ou Edge em HTTPS.'));
	}

	function reconnectPrinter() {
		if (navigator.serial && navigator.serial.getPorts) {
			return navigator.serial.getPorts().then(function (ports) { return ports.length ? openSerial(ports[0]) : null; });
		}
		if (navigator.usb && navigator.usb.getDevices) {
			return navigator.usb.getDevices().then(function (devs) { return devs.length ? openUsb(devs[0]) : null; });
		}
		return Promise.resolve();
	}

	function sendBytes(bytes) {
		if (printer.kind === 'serial') {
			var w = printer.port.writable.getWriter();
			return w.write(bytes).then(function () { w.releaseLock(); }, function (e) { w.releaseLock(); throw e; });
		}
		if (printer.kind === 'usb') { return printer.dev.transferOut(printer.ep, bytes); }
		return Promise.reject(new Error('Impressora não conectada.'));
	}

	function printEscpos(t) {
		return sendBytes(b64ToBytes(t.escpos));
	}

	function h(tag, attrs, kids) {
		var el = document.createElement(tag);
		Object.keys(attrs || {}).forEach(function (k) {
			if (k === 'class') { el.className = attrs[k]; }
			else if (k === 'text') { el.textContent = attrs[k]; }
			else if (k.indexOf('on') === 0) { el.addEventListener(k.slice(2), attrs[k]); }
			else { el.setAttribute(k, attrs[k]); }
		});
		(kids || []).forEach(function (c) { if (c) { el.appendChild(c); } });
		return el;
	}

	function api(path, method, body) {
		var init = { method: method || 'GET', credentials: 'same-origin', headers: { 'X-WP-Nonce': cfg.nonce } };
		if (body) { init.headers['Content-Type'] = 'application/json'; init.body = JSON.stringify(body); }
		return fetch(cfg.root + path, init).then(function (r) {
			return r.json().then(function (data) {
				if (!r.ok) { throw new Error((data && data.message) || 'Erro'); }
				return data;
			});
		});
	}

	function clear() { while (root.firstChild) { root.removeChild(root.firstChild); } }
	function reset() { clearTimeout(timer); state = { unit: opts.units.length === 1 ? opts.units[0] : null, dept: null, cat: null }; render(); }

	function header() {
		var kids = [];
		if (opts.logo_url) { kids.push(h('img', { src: opts.logo_url, class: 'rpsga-logo', alt: '' })); }
		if (opts.institution) { kids.push(h('h1', { class: 'rpsga-title', text: opts.institution })); }
		if (opts.checkin && !state.dept && !state.checkin) {
			kids.push(h('div', { class: 'mt-3' }, [
				h('button', { type: 'button', class: 'btn btn-lg btn-outline-primary', onclick: function () { state.checkin = true; render(); }, text: 'Tenho agendamento' })
			]));
		}
		if (opts.members && !state.dept && !state.checkin && !state.mflow) {
			kids.push(h('div', { class: 'mt-3' }, [
				state.member
					? h('span', { class: 'fs-5 me-2', text: 'Olá, ' + state.member.first_name + '!' })
					: null,
				state.member
					? h('button', { type: 'button', class: 'btn btn-sm btn-outline-secondary', onclick: function () { state.member = null; render(); }, text: 'Não sou eu' })
					: h('button', { type: 'button', class: 'btn btn-lg btn-outline-success', onclick: function () { state.mflow = 'number'; state.mnum = ''; render(); }, text: 'Sou associado' })
			]));
		}
		if (opts.print && opts.print_mode === 'escpos') {
			kids.push(h('div', { class: 'rpsga-printer small text-muted mt-2' }, [
				printer.kind
					? h('span', { text: 'Impressora conectada' })
					: h('button', { type: 'button', class: 'btn btn-sm btn-outline-secondary', onclick: function () { connectPrinter().then(render, function (e) { notice(e.message); }); }, text: 'Conectar impressora' })
			]));
		}
		return h('div', { class: 'rpsga-header text-center mb-4' }, kids);
	}

	function bigButton(label, onClick, sub) {
		return h('button', { type: 'button', class: 'btn btn-primary rpsga-big-btn', onclick: onClick }, [
			h('span', { text: label }),
			sub ? h('small', { class: 'd-block', text: sub }) : null
		]);
	}

	function grid(buttons) { return h('div', { class: 'rpsga-grid' }, buttons); }

	function back(label, fn) { return h('button', { type: 'button', class: 'btn btn-outline-secondary mt-4', onclick: fn, text: label }); }

	function render() {
		clear();
		root.appendChild(header());

		if (!opts.units.length) {
			root.appendChild(h('p', { class: 'text-center', text: 'Nenhum departamento disponível para este usuário.' }));
			return;
		}

		if (state.mflow) { memberScreen(); return; }

		if (state.checkin) {
			var inp = h('input', { type: 'text', class: 'form-control form-control-lg text-center text-uppercase', maxlength: '8', autocomplete: 'off', autocapitalize: 'characters', 'aria-label': 'Código do agendamento', placeholder: 'CÓDIGO' });
			var msg = h('div', { class: 'text-danger mt-2', role: 'alert' });
			var go = h('button', { type: 'button', class: 'btn btn-primary btn-lg mt-3', text: 'Confirmar chegada' });
			go.onclick = function () {
				var c = (inp.value || '').replace(/[^A-Za-z0-9]/g, '').toUpperCase();
				if (c.length !== 8) { msg.textContent = 'Digite os 8 caracteres do código.'; return; }
				go.disabled = true; msg.textContent = '';
				api('totem/checkin', 'POST', { booking_code: c }).then(function (t) { showResult(t); }, function (e) { go.disabled = false; msg.textContent = e.message; });
			};
			root.appendChild(h('h2', { class: 'text-center mb-3', text: 'Digite o código do seu agendamento' }));
			root.appendChild(h('div', { class: 'mx-auto', style: 'max-width:20rem' }, [inp, go, msg]));
			root.appendChild(back('Voltar', function () { state.checkin = false; render(); }));
			return;
		}

		if (!state.unit) {
			root.appendChild(h('h2', { class: 'text-center mb-3', text: 'Selecione a unidade' }));
			root.appendChild(grid(opts.units.map(function (u) {
				return bigButton(u.name, function () { state.unit = u; render(); });
			})));
			return;
		}

		if (!state.dept) {
			if (opts.welcome_html) {
				var w = h('div', { class: 'rpsga-welcome text-center mb-4' });
				w.innerHTML = opts.welcome_html; // HTML já sanitizado no servidor (wp_kses_post).
				root.appendChild(w);
			}
			root.appendChild(h('h2', { class: 'text-center mb-3', text: 'Selecione o atendimento' }));
			root.appendChild(grid(state.unit.departments.map(function (d) {
				return bigButton(d.name, function () { state.dept = d; render(); }, d.description);
			})));
			if (opts.units.length > 1) { root.appendChild(back('Trocar unidade', function () { state.unit = null; render(); })); }
			return;
		}

		if (!state.cat) {
			root.appendChild(h('h2', { class: 'text-center mb-3', text: state.dept.name }));
			root.appendChild(h('p', { class: 'text-center', text: 'Tipo de atendimento' }));
			root.appendChild(grid(opts.categories.map(function (c) {
				return bigButton(c.name, function () { state.cat = c; (opts.ask_name && !state.member) ? render() : issue(''); });
			})));
			root.appendChild(back('Voltar', function () { state.dept = null; render(); }));
			return;
		}

		// Pergunta de nome (opcional), com teclado na tela para totens sem teclado físico.
		var input = h('input', { type: 'text', class: 'form-control form-control-lg text-center', maxlength: '60', autocomplete: 'off', autocapitalize: 'words', spellcheck: 'false', placeholder: 'Digite seu nome', 'aria-label': 'Seu nome' });
		var NAME_RE = /[^A-Za-zÀ-ÖØ-öø-ÿ '\-.]/g;
		function idle() { clearTimeout(timer); timer = setTimeout(reset, 90000); }
		function tidy() {
			var v = input.value.replace(NAME_RE, '').replace(/\s{2,}/g, ' ');
			// Primeira letra de cada palavra em maiúscula enquanto digita.
			v = v.replace(/(^|[\s\-'])([a-zà-öø-ÿ])/g, function (m, p1, p2) { return p1 + p2.toUpperCase(); });
			if (v !== input.value) { input.value = v; }
			idle();
		}
		input.addEventListener('input', tidy);
		function press(ch) { input.value += ch; tidy(); input.focus(); }
		function keyBtn(label, fn, cls) { return h('button', { type: 'button', class: 'btn btn-outline-dark rpsga-key ' + (cls || ''), onclick: fn, text: label }); }
		var rows = ['QWERTYUIOP', 'ASDFGHJKL', 'ZXCVBNM'];
		var kb = h('div', { class: 'rpsga-keyboard', 'aria-label': 'Teclado na tela' });
		rows.forEach(function (r, ri) {
			var line = h('div', { class: 'rpsga-key-row' });
			r.split('').forEach(function (c) { line.appendChild(keyBtn(c, function () { press(c); })); });
			if (ri === 2) { line.appendChild(keyBtn('⌫', function () { input.value = input.value.slice(0, -1); tidy(); }, 'rpsga-key-wide')); }
			kb.appendChild(line);
		});
		var accents = h('div', { class: 'rpsga-key-row' });
		['Á', 'À', 'Â', 'Ã', 'É', 'Ê', 'Í', 'Ó', 'Ô', 'Õ', 'Ú', 'Ç'].forEach(function (c) { accents.appendChild(keyBtn(c, function () { press(c); })); });
		kb.appendChild(accents);
		kb.appendChild(h('div', { class: 'rpsga-key-row' }, [
			keyBtn('Espaço', function () { press(' '); }, 'rpsga-key-space'),
			keyBtn('Limpar', function () { input.value = ''; tidy(); }, 'rpsga-key-wide')
		]));
		root.appendChild(h('h2', { class: 'text-center mb-2', text: 'Qual é o seu nome?' }));
		root.appendChild(h('p', { class: 'text-center text-muted mb-3', text: 'Opcional. Informe só o primeiro nome, se preferir.' }));
		if (opts.name_notice) { root.appendChild(h('p', { class: 'text-center small mb-3', text: opts.name_notice })); }
		root.appendChild(h('div', { class: 'rpsga-name' }, [input]));
		root.appendChild(kb);
		root.appendChild(h('div', { class: 'text-center mt-4' }, [
			bigButton('Emitir senha', function () { clearTimeout(timer); issue(input.value.trim()); }),
			h('button', { type: 'button', class: 'btn btn-outline-secondary btn-lg ms-2', onclick: function () { clearTimeout(timer); issue(''); }, text: 'Continuar sem nome' }),
			back('Voltar', function () { clearTimeout(timer); state.cat = null; render(); })
		]));
		idle();
	}

	// Teclado genérico para campos curtos (nº de associado e CPF) em totens sem teclado físico.
	function keypad(input, rows, onChange) {
		var kb = h('div', { class: 'rpsga-keyboard', 'aria-label': 'Teclado na tela' });
		rows.forEach(function (r) {
			var line = h('div', { class: 'rpsga-key-row' });
			r.split('').forEach(function (c) {
				line.appendChild(h('button', { type: 'button', class: 'btn btn-outline-dark rpsga-key', text: c, onclick: function () { input.value += c; onChange(); } }));
			});
			kb.appendChild(line);
		});
		kb.appendChild(h('div', { class: 'rpsga-key-row' }, [
			h('button', { type: 'button', class: 'btn btn-outline-dark rpsga-key rpsga-key-wide', text: '⌫', 'aria-label': 'Apagar', onclick: function () { input.value = input.value.slice(0, -1); onChange(); } }),
			h('button', { type: 'button', class: 'btn btn-outline-dark rpsga-key rpsga-key-wide', text: 'Limpar', onclick: function () { input.value = ''; onChange(); } })
		]));
		return kb;
	}

	function maskCpf(v) {
		var d = v.replace(/\D/g, '').slice(0, 11), o = d;
		if (d.length > 9) { o = d.slice(0, 3) + '.' + d.slice(3, 6) + '.' + d.slice(6, 9) + '-' + d.slice(9); }
		else if (d.length > 6) { o = d.slice(0, 3) + '.' + d.slice(3, 6) + '.' + d.slice(6); }
		else if (d.length > 3) { o = d.slice(0, 3) + '.' + d.slice(3); }
		return o;
	}

	// Identificação do associado: nº de associado e, em seguida, CPF (nada é guardado no totem; só um token de 5 min).
	function memberScreen() {
		function idle() { clearTimeout(timer); timer = setTimeout(reset, 90000); }
		var msg = h('div', { class: 'text-danger text-center mt-2', role: 'alert' });
		idle();
		if (state.mflow === 'number') {
			var num = h('input', { type: 'text', class: 'form-control form-control-lg text-center text-uppercase', maxlength: '30', autocomplete: 'off', 'aria-label': 'Número de associado', placeholder: 'Nº DE ASSOCIADO' });
			num.addEventListener('input', function () { num.value = num.value.toUpperCase().replace(/[^A-Z0-9._\-\/]/g, ''); idle(); });
			root.appendChild(h('h2', { class: 'text-center mb-3', text: 'Qual é o seu número de associado?' }));
			root.appendChild(h('div', { class: 'rpsga-name' }, [num]));
			root.appendChild(keypad(num, ['1234567890', 'QWERTYUIOP', 'ASDFGHJKL', 'ZXCVBNM', '-./'], function () { idle(); }));
			root.appendChild(msg);
			root.appendChild(h('div', { class: 'text-center mt-4' }, [
				bigButton('Continuar', function () {
					if (!num.value.trim()) { msg.textContent = 'Informe o número de associado.'; return; }
					state.mnum = num.value.trim(); state.mflow = 'cpf'; render();
				}),
				back('Voltar', function () { clearTimeout(timer); state.mflow = null; render(); })
			]));
			return;
		}
		var cpf = h('input', { type: 'text', inputmode: 'numeric', class: 'form-control form-control-lg text-center', maxlength: '14', autocomplete: 'off', 'aria-label': 'CPF', placeholder: '000.000.000-00' });
		function fix() { cpf.value = maskCpf(cpf.value); idle(); }
		cpf.addEventListener('input', fix);
		var go = bigButton('Confirmar', function () {
			if (cpf.value.replace(/\D/g, '').length !== 11) { msg.textContent = 'Digite os 11 números do CPF.'; return; }
			go.disabled = true; msg.textContent = '';
			api('totem/member', 'POST', { member_number: state.mnum, cpf: cpf.value }).then(function (m) {
				state.member = m; state.mflow = null; state.mnum = ''; render();
			}, function (e) { go.disabled = false; cpf.value = ''; msg.textContent = e.message; });
		});
		root.appendChild(h('h2', { class: 'text-center mb-3', text: 'Digite o seu CPF' }));
		root.appendChild(h('div', { class: 'rpsga-name' }, [cpf]));
		root.appendChild(keypad(cpf, ['123', '456', '789', '0'], fix));
		root.appendChild(msg);
		root.appendChild(h('div', { class: 'text-center mt-4' }, [
			go,
			back('Voltar', function () { clearTimeout(timer); state.mflow = 'number'; render(); })
		]));
	}

	function issue(name) {
		clear();
		root.appendChild(h('p', { class: 'text-center fs-3', text: 'Emitindo senha…' }));
		api('totem/issue', 'POST', {
			unit_id: state.unit.id, department_id: state.dept.id, category_id: state.cat.id, client_name: name || '',
			member_token: state.member ? state.member.token : ''
		}).then(showResult).catch(function (e) {
			clear();
			root.appendChild(h('div', { class: 'alert alert-danger text-center fs-4', text: e.message }));
			root.appendChild(h('div', { class: 'text-center' }, [back('Voltar ao início', reset)]));
			timer = setTimeout(reset, opts.return_seconds * 1000);
		});
	}

	function showResult(t) {
		clear();
		root.appendChild(header());
		root.appendChild(h('div', { class: 'rpsga-result text-center' }, [
			h('p', { class: 'fs-3', text: 'Sua senha' }),
			h('div', { class: 'rpsga-code', text: t.code }),
			h('p', { class: 'fs-4', text: t.department + ' — ' + t.category }),
			t.member_notice ? h('p', { class: 'fs-5 text-success', text: t.member_notice }) : null,
			h('p', { class: 'fs-5', text: t.waiting > 0 ? ('Pessoas à sua frente na fila do departamento: ' + t.waiting) : 'Aguarde ser chamado.' })
		]));
		root.appendChild(h('div', { class: 'text-center mt-4' }, [
			h('button', { type: 'button', class: 'btn btn-outline-primary btn-lg', onclick: reset, text: 'Nova senha' })
		]));
		if (opts.print) {
			if (opts.print_mode === 'escpos' && t.escpos) {
				printEscpos(t).catch(function (e) {
					notice('Falha na impressora (' + (e && e.message ? e.message : 'erro') + '). Usando a impressão do navegador.');
					printSlip(t);
				});
			} else {
				printSlip(t);
			}
		}
		timer = setTimeout(reset, opts.return_seconds * 1000);
	}

	function printSlip(t) {
		if (!slip) { return; }
		while (slip.firstChild) { slip.removeChild(slip.firstChild); }
		slip.style.setProperty('--rpsga-paper', t.paper_mm + 'mm');
		[
			h('div', { class: 'rpsga-slip-inst', text: t.institution || t.unit }),
			h('div', { class: 'rpsga-slip-unit', text: t.institution ? t.unit : '' }),
			h('div', { class: 'rpsga-slip-code', text: t.code }),
			h('div', { text: t.department }),
			h('div', { text: t.category }),
			h('div', { class: 'rpsga-slip-date', text: t.issued_at }),
			h('div', { class: 'rpsga-slip-foot', text: t.footer || '' })
		].forEach(function (n) { slip.appendChild(n); });
		document.body.classList.add('rpsga-printing');
		setTimeout(function () {
			window.print();
			setTimeout(function () { document.body.classList.remove('rpsga-printing'); }, 500);
		}, 100);
	}

	api('totem/options').then(function (o) {
		opts = o;
		reset();
		if (opts.print && opts.print_mode === 'escpos') { reconnectPrinter().then(render, function () {}); }
	}).catch(function (e) {
		root.appendChild(h('div', { class: 'alert alert-danger', text: e.message }));
	});
})();
