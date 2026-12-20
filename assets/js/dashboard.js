/* Dashboard RPSGA: jQuery AJAX. Cards a cada ciclo (RPSGA_DASH.interval); tabelas e gráficos a cada N ciclos.
 * Todo dado do servidor entra no DOM via .text()/atributos, nunca como HTML. */
jQuery(function ($) {
	'use strict';

	var COLORS = { waiting: '#b45309', in_progress: '#1d4ed8', finished: '#15803d', cancelled: '#6b7280', no_show: '#b91c1c' };
	var LABELS = {
		waiting: 'Aguardando', in_progress: 'Em atendimento', finished: 'Concluídas', cancelled: 'Canceladas', no_show: 'Ausentes'
	};

	function pad(n) { return (n < 10 ? '0' : '') + n; }

	function Dash($root) {
		var self = this, busy = false, tick = 0, lastCards = null;

		function unit() { return parseInt($root.find('[data-rpsga-unit]').val() || '0', 10) || 0; }

		function request(part, done) {
			return $.post(RPSGA_DASH.ajaxUrl, { action: 'rpsga_dashboard_data', nonce: RPSGA_DASH.nonce, part: part, unit_id: unit() })
				.done(function (res) {
					$root.find('[data-rpsga-error]').prop('hidden', true);
					if (res && res.success) { done(res.data); }
				})
				.fail(function () { $root.find('[data-rpsga-error]').prop('hidden', false); });
		}

		function renderCards(d) {
			lastCards = d;
			$.each(d, function (key, value) {
				$root.find('[data-rpsga-stat="' + key + '"]').text(value);
			});
			// "Em atendimento" soma as senhas chamadas e as em atendimento.
			$root.find('[data-rpsga-stat="in_progress"]').text(d.in_progress + d.called);
			renderDonut(d);
		}

		function renderDonut(d) {
			var parts = [
				['waiting', d.waiting], ['in_progress', d.in_progress + d.called], ['finished', d.finished],
				['cancelled', d.cancelled], ['no_show', d.no_show]
			];
			var total = 0, i;
			for (i = 0; i < parts.length; i++) { total += parts[i][1]; }
			var stops = [], acc = 0, summary = [];
			var $legend = $root.find('[data-rpsga-legend]').empty();
			for (i = 0; i < parts.length; i++) {
				var key = parts[i][0], n = parts[i][1];
				var from = total ? acc / total * 100 : 0;
				acc += n;
				var to = total ? acc / total * 100 : 0;
				if (n > 0) { stops.push(COLORS[key] + ' ' + from.toFixed(2) + '% ' + to.toFixed(2) + '%'); }
				var $li = $('<li>');
				$('<i>').css('background', COLORS[key]).appendTo($li);
				$('<span>').text(LABELS[key] + ': ').appendTo($li);
				$('<strong>').text(n).appendTo($li);
				$legend.append($li);
				summary.push(LABELS[key] + ' ' + n);
			}
			var $donut = $root.find('[data-rpsga-donut]');
			$donut.css('background', total ? 'conic-gradient(' + stops.join(',') + ')' : '#e5e7eb');
			$donut.attr('aria-label', total ? summary.join(', ') : 'Sem senhas hoje');
			$donut.attr('data-total', total);
		}

		function fillTable(name, rows, cols) {
			var $body = $root.find('[data-rpsga-table="' + name + '"] tbody').empty();
			if (!rows.length) {
				$('<tr>').append($('<td>').attr('colspan', cols.length).addClass('empty').text('Sem dados hoje.')).appendTo($body);
				return;
			}
			$.each(rows, function (_, row) {
				var $tr = $('<tr>');
				$.each(cols, function (_, c) {
					var $td = $('<td>').text(row[c.k]);
					if (c.n) { $td.addClass('n'); }
					if (c.busy && row.busy) { $td.addClass('busy'); }
					$tr.append($td);
				});
				$body.append($tr);
			});
		}

		function renderHours(hours) {
			var first = 24, last = -1, max = 0, h;
			for (h = 0; h < 24; h++) {
				if (hours[h] > 0) { first = Math.min(first, h); last = Math.max(last, h); max = Math.max(max, hours[h]); }
			}
			var start = Math.min(8, first === 24 ? 8 : first), end = Math.max(18, last);
			var $box = $root.find('[data-rpsga-hours]').empty();
			for (h = start; h <= end; h++) {
				var $b = $('<div class="b">').attr('title', pad(h) + ':00 – ' + pad(h) + ':59: ' + hours[h] + ' senha(s)');
				$('<em>').text(hours[h] || '').appendTo($b);
				$('<i>').css('height', max ? (hours[h] / max * 100) + '%' : '0%').appendTo($b);
				$('<span>').text(pad(h)).appendTo($b);
				$box.append($b);
			}
		}

		function renderTables(d) {
			fillTable('departments', d.departments, [
				{ k: 'name' }, { k: 'waiting', n: 1 }, { k: 'active', n: 1 }, { k: 'finished', n: 1 }, { k: 'avg_wait', n: 1 }, { k: 'avg_service', n: 1 }
			]);
			fillTable('attendants', d.attendants, [
				{ k: 'name' }, { k: 'state', busy: 1 }, { k: 'finished', n: 1 }, { k: 'avg_service', n: 1 }
			]);
			renderHours(d.hours);
		}

		this.refresh = function (force) {
			if (busy || (document.hidden && !force)) { return; }
			busy = true;
			var withTables = force || tick % RPSGA_DASH.tablesEvery === 0;
			tick++;
			var jobs = [request('cards', renderCards)];
			if (withTables) { jobs.push(request('tables', renderTables)); }
			$.when.apply($, jobs).always(function () { busy = false; });
		};

		$root.on('change', '[data-rpsga-unit]', function () { tick = 0; busy = false; self.refresh(true); });
		document.addEventListener('visibilitychange', function () { if (!document.hidden) { self.refresh(true); } });

		self.refresh(true);
		setInterval(function () { self.refresh(false); }, RPSGA_DASH.interval);
	}

	$('[data-rpsga-dashboard]').each(function () { new Dash($(this)); });
});
