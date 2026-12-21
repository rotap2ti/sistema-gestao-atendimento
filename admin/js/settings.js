/* Configurações: seletor da Biblioteca de Mídia nativa do WordPress. */
jQuery(function ($) {
	$(document).on('click', '.rpsga-pick-media', function (e) {
		e.preventDefault();
		var $field = $(this).closest('.rpsga-media-field');
		var typeList = String($field.data('type') || 'image').split(',').filter(Boolean);
		var frameOptions = { title: 'Selecionar mídia', multiple: false };
		// A API de mídia do WordPress espera um único tipo no filtro. Para campos
		// que aceitam vídeo e imagem, deixar a biblioteca sem filtro evita quebrar o modal.
		if (1 === typeList.length) { frameOptions.library = { type: typeList[0] }; }
		if (!window.wp || !wp.media) { return; }
		var frame = wp.media(frameOptions);

		frame.on('select', function () {
			var att = frame.state().get('selection').first().toJSON();
			$field.find('input[type=hidden]').val(att.id);
			$field.find('.rpsga-media-preview').attr('src', att.url).show();
		});
		frame.open();
	});

	$(document).on('click', '.rpsga-clear-media', function (e) {
		e.preventDefault();
		var $field = $(this).closest('.rpsga-media-field');
		$field.find('input[type=hidden]').val('0');
		$field.find('.rpsga-media-preview').hide().attr('src', '');
	});
});
