/* Configurações: seletor da Biblioteca de Mídia nativa do WordPress. */
jQuery(function ($) {
	$(document).on('click', '.rpsga-pick-media', function (e) {
		e.preventDefault();
		var $field = $(this).closest('.rpsga-media-field');
		var types = String($field.data('type') || 'image').split(',');
		var frame = wp.media({ title: 'Selecionar mídia', multiple: false, library: { type: types } });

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
