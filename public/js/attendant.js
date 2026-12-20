/* Painel do atendente: chamar, rechamar, iniciar, finalizar, transferir, cancelar, ausência. */
(function () {
	'use strict';

	var root = document.getElementById('rpsga-attendant');
	if (!root || !window.RPSGA_CFG) { return; }

	var cfg = window.RPSGA_CFG;
	var ctx = null;
	var sel = { unit: null, counter: null, dept: 0 };
	var data = { current: null, waiting: null, history: [] };
	var busy = false;
	var msg = { text: '', type: 'info' };
	var notesDirty = false;

	function store(k, v) { try { if (v === undefined) { return window.localStorage.getItem('rpsga_' + k); } window.localStorage.setItem('rpsga_' + k, v); } catch (e) { return null; } }

	function h(tag, attrs, kids) {
		var el = document.createElement(tag);
		Object.keys(attrs || {}).forEach(function (k) {
			if (k === 'class') { el.className = attrs[k]; }
			else if (k === 'text') { el.textContent = attrs[k]; }
			else if (k === 'value') { el.value = attrs[k]; }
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
			return r.json().then(function (d) {
				if (!r.ok) { throw new Error((d && d.message) || 'Erro'); }
				return d;
			});
		});
	}

	var STATUS = { called: 'Chamada', in_progress: 'Em atendimento', finished: 'Concluída', no_show: 'Ausente', cancelled: 'Cancelada', transferred: 'Transferida' };

	function unitObj() { return ctx.units.filter(function (u) { return u.id === sel.unit; })[0] || null; }

	function say(text, type) { msg = { text: text, type: type || 'info' }; }

	function act(action, body) {
		if (busy) { return; }
		busy = true;
		var payload = body || {};
		if (action === 'call-next') { payload.counter_id = sel.counter; payload.department_id = sel.dept || 0; }
		api('attendant/' + action, 'POST', payload).then(function (r) {
			data.current = r.current;
			notesDirty = false;
			say(action === 'call-next' && r.current ? 'Senha ' + r.current.code + ' chamada.' : 'Operação concluída.', 'success');
		}).catch(function (e) { say(e.message, 'danger'); }).then(function () { busy = false; refresh(true); });
	}

	function refresh(force) {
		if (!ctx || (!force && (busy || document.hidden))) { return Promise.resolve(); }
		var q = sel.counter ? '?counter_id=' + encodeURIComponent(sel.counter) : '';
		return api('attendant/state' + q).then(function (d) {
			var editing = document.activeElement && document.activeElement.id === 'rpsga-notes';
			data = d;
			if (!editing && !notesDirty) { render(); }
		}).catch(function (e) { say(e.message, 'danger'); render(); });
	}

	function select(label, id, options, value, onChange) {
		var s = h('select', { id: id, class: 'form-select', 'aria-label': label });
		options.forEach(function (o) {
			var opt = h('option', { value: String(o.id), text: o.name });
			if (String(o.id) === String(value)) { opt.selected = true; }
			s.appendChild(opt);
		});
		s.addEventListener('change', function () { onChange(s.value); });
		return h('div', { class: 'col-md-4' }, [h('label', { class: 'form-label', for: id, text: label }), s]);
	}

	function render() {
		while (root.firstChild) { root.removeChild(root.firstChild); }

		var unit = unitObj();
		if (!unit) {
			root.appendChild(h('div', { class: 'alert alert-warning', text: 'Nenhuma unidade liberada para o seu usuário. Fale com o administrador.' }));
			return;
		}

		var counters = unit.counters;
		var deptOpts = [{ id: 0, name: 'Todos os meus departamentos' }].concat(unit.departments);

		var top = h('div', { class: 'row g-3 mb-3' });
		if (ctx.units.length > 1) {
			top.appendChild(select('Unidade', 'rpsga-unit', ctx.units, sel.unit, function (v) { sel.unit = parseInt(v, 10); sel.counter = null; sel.dept = 0; autoCounter(); store('unit', v); refresh(true); }));
		}
		top.appendChild(select('Guichê', 'rpsga-counter', counters.length ? counters : [{ id: '', name: '—' }], sel.counter || '', function (v) { sel.counter = v ? parseInt(v, 10) : null; store('counter', v); refresh(true); }));
		top.appendChild(select('Departamento', 'rpsga-dept', deptOpts, sel.dept, function (v) { sel.dept = parseInt(v, 10); }));
		root.appendChild(top);

		if (msg.text) { root.appendChild(h('div', { class: 'alert alert-' + msg.type, role: 'alert', text: msg.text })); }

		var cur = data.current;
		var card = h('div', { class: 'card rpsga-current mb-3' });
		var body = h('div', { class: 'card-body' });

		if (!cur) {
			body.appendChild(h('p', { class: 'text-muted mb-1', text: 'Nenhuma senha em atendimento.' }));
			body.appendChild(h('p', { class: 'mb-3', text: data.waiting === null ? 'Selecione um guichê.' : ('Aguardando: ' + data.waiting) }));
			body.appendChild(h('button', { type: 'button', class: 'btn btn-primary btn-lg', disabled: (!sel.counter || busy) ? 'disabled' : null, onclick: function () { act('call-next'); }, text: 'Chamar próxima senha' }));
			if (!sel.counter || busy) { body.lastChild.setAttribute('disabled', 'disabled'); } else { body.lastChild.removeAttribute('disabled'); }
		} else {
			body.appendChild(h('div', { class: 'rpsga-code', text: cur.code }));
			body.appendChild(h('p', { class: 'mb-1', text: cur.department + ' — ' + cur.category }));
			body.appendChild(h('p', { class: 'mb-1', text: 'Situação: ' + (STATUS[cur.status] || cur.status) }));
			if (cur.client_name) { body.appendChild(h('p', { class: 'mb-1', text: 'Nome: ' + cur.client_name })); }
			body.appendChild(h('p', { class: 'text-muted', text: 'Emitida em ' + cur.issued_at }));

			var btns = h('div', { class: 'd-flex flex-wrap gap-2 mb-3' });
			function btn(label, cls, fn) { btns.appendChild(h('button', { type: 'button', class: 'btn ' + cls, onclick: fn, text: label })); }
			btn('Chamar novamente', 'btn-outline-primary', function () { act('recall'); });
			if (cur.status === 'called') {
				btn('Iniciar atendimento', 'btn-success', function () { act('start'); });
				btn('Ausente', 'btn-warning', function () { if (window.confirm('Registrar ausência?')) { act('no-show'); } });
			}
			if (cur.status === 'in_progress') {
				btn('Finalizar', 'btn-success', function () { act('finish', { notes: document.getElementById('rpsga-notes').value }); });
			}
			btn('Cancelar senha', 'btn-outline-danger', function () { if (window.confirm('Cancelar esta senha?')) { act('cancel', { notes: document.getElementById('rpsga-notes').value }); } });
			body.appendChild(btns);

			var notes = h('textarea', { id: 'rpsga-notes', class: 'form-control mb-2', rows: '3', maxlength: '2000', placeholder: 'Observações do atendimento' });
			notes.value = cur.notes || '';
			notes.addEventListener('input', function () { notesDirty = true; });
			body.appendChild(h('label', { class: 'form-label', for: 'rpsga-notes', text: 'Observações' }));
			body.appendChild(notes);
			body.appendChild(h('button', { type: 'button', class: 'btn btn-sm btn-outline-secondary mb-3', onclick: function () { act('notes', { notes: notes.value }); }, text: 'Salvar observações' }));

			var targets = unit.transfer_targets.filter(function (d) { return d.name !== cur.department; });
			if (targets.length) {
				var tsel = h('select', { id: 'rpsga-transfer', class: 'form-select', 'aria-label': 'Transferir para' });
				targets.forEach(function (d) { tsel.appendChild(h('option', { value: String(d.id), text: d.name })); });
				body.appendChild(h('div', { class: 'input-group' }, [
					tsel,
					h('button', { type: 'button', class: 'btn btn-outline-dark', onclick: function () {
						if (window.confirm('Transferir a senha para a fila selecionada?')) { act('transfer', { department_id: parseInt(tsel.value, 10), notes: notes.value }); }
					}, text: 'Transferir' })
				]));
			}
		}
		card.appendChild(body);
		root.appendChild(card);

		root.appendChild(h('h2', { class: 'h5', text: 'Meu histórico de hoje' }));
		if (!data.history.length) {
			root.appendChild(h('p', { class: 'text-muted', text: 'Sem atendimentos hoje.' }));
		} else {
			var tbl = h('table', { class: 'table table-sm' }, [
				h('thead', {}, [h('tr', {}, ['Senha', 'Situação', 'Chamada', 'Fim'].map(function (t) { return h('th', { text: t }); }))])
			]);
			var tb = h('tbody');
			data.history.forEach(function (r) {
				tb.appendChild(h('tr', {}, [r.code, STATUS[r.status] || r.status, r.called_at || '', r.finished_at || ''].map(function (t) { return h('td', { text: t }); })));
			});
			tbl.appendChild(tb);
			root.appendChild(tbl);
		}
	}

	function autoCounter() {
		var u = unitObj();
		if (!u) { return; }
		var saved = parseInt(store('counter') || '0', 10);
		var found = u.counters.filter(function (c) { return c.id === saved; })[0];
		sel.counter = found ? found.id : (u.counters.length === 1 ? u.counters[0].id : null);
	}

	api('attendant/context').then(function (c) {
		ctx = c;
		var savedUnit = parseInt(store('unit') || '0', 10);
		var u = c.units.filter(function (x) { return x.id === savedUnit; })[0] || c.units[0];
		sel.unit = u ? u.id : null;
		autoCounter();
		return refresh(true);
	}).then(function () {
		setInterval(function () { refresh(false); }, ctx.poll_ms);
	}).catch(function (e) {
		root.appendChild(h('div', { class: 'alert alert-danger', text: e.message }));
	});
})();
