/* Consulta pública de senha. Dados do servidor entram só via .text(). */
jQuery(function ($) {
	'use strict';

	$('[data-rpsga-lookup]').each(function () {
		var $root = $(this), $result = $root.find('[data-rpsga-result]'), timer = null, last = null, inflight = null;

		function show(kind, build) {
			var $box = $('<div class="alert" role="status">').addClass('alert-' + kind);
			build($box);
			$result.empty().append($box);
		}

		function render(d) {
			show(d.status === 'finished' ? 'success' : (d.status === 'called' || d.status === 'in_progress' ? 'primary' : 'info'), function ($b) {
				$('<div class="rpsga-code">').text(d.code).appendTo($b);
				$('<p class="h4 mb-1">').text(d.status_label).appendTo($b);
				if (d.department) { $('<p class="mb-1">').text(d.department).appendTo($b); }
				if (d.position) { $('<p class="mb-1">').text(d.position === 1 ? 'Você é o próximo da fila.' : 'Posição na fila: ' + d.position + 'º').appendTo($b); }
				if (d.counter) { $('<p class="mb-1">').text('Dirija-se a: ' + d.counter).appendTo($b); }
				$('<small class="text-muted">').text('Emitida às ' + d.issued_at).appendTo($b);
				if (d.telegram_url && /^https:\/\/t\.me\//.test(d.telegram_url)) {
					$('<p class="mt-2 mb-0">').append($('<a class="btn btn-outline-primary btn-sm" target="_blank" rel="noopener">').attr('href', d.telegram_url).text('Receber avisos no Telegram')).appendTo($b);
				}
			});
		}

		// Reconsulta a cada RPSGA_LOOKUP.refresh ms enquanto a senha está ativa; pausa com a aba oculta.
		function schedule() {
			timer = setTimeout(function () {
				if (document.hidden) { schedule(); } else { query(); }
			}, RPSGA_LOOKUP.refresh);
		}

		function query() {
			if (!last || inflight) { return; }
			inflight = $.ajax({ url: RPSGA_LOOKUP.url, method: 'GET', data: last, dataType: 'json' })
				.done(function (d) {
					render(d);
					clearTimeout(timer);
					if (d.status === 'waiting' || d.status === 'called' || d.status === 'in_progress') { schedule(); }
				})
				.fail(function (xhr) {
					clearTimeout(timer);
					var msg = (xhr.responseJSON && xhr.responseJSON.message) || 'Não foi possível consultar agora. Tente novamente.';
					show(xhr.status === 404 ? 'warning' : 'danger', function ($b) { $b.text(msg); });
				})
				.always(function () { inflight = null; });
		}

		$root.on('submit', 'form', function (e) {
			e.preventDefault();
			var code = $.trim($root.find('[name=code]').val());
			if (!code) { show('warning', function ($b) { $b.text('Digite o código da senha.'); }); return; }
			last = { code: code, unit_id: $root.find('[name=unit_id]').val() };
			clearTimeout(timer);
			query();
		});
	});
});
