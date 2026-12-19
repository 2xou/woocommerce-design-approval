/* WooCommerce Design Approval: upload designs via AJAX when picked.
 * WooCommerce classic checkout submits with AJAX serialization, which drops
 * file inputs, so the design must reach the server before "Place order". */
(function ($) {
	'use strict';

	$(function () {
		$(document.body).on('change', '.wda-design-input', function () {
			var input = this;
			var $status = $(input).closest('.wda-design-field').find('.wda-design-status');
			if (!input.files || !input.files.length) {
				return;
			}
			var formData = new FormData();
			formData.append('action', 'wda_upload_design');
			formData.append('_ajax_nonce', window.wdaCheckout.nonce);
			formData.append('cart_key', $(input).data('cart-key'));
			formData.append('wda_design_file', input.files[0]);

			$status.text(window.wdaCheckout.uploading);
			$('#place_order').prop('disabled', true);

			$.ajax({
				url: window.wdaCheckout.ajaxUrl,
				type: 'POST',
				data: formData,
				contentType: false,
				processData: false
			}).done(function (response) {
				if (response && response.success) {
					$status.text(window.wdaCheckout.uploaded + ' (' + response.data.filename + ')');
				} else {
					$status.text((response && response.data && response.data.message) || window.wdaCheckout.failed);
					input.value = '';
				}
			}).fail(function (xhr) {
				var message = window.wdaCheckout.failed;
				if (xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) {
					message = xhr.responseJSON.data.message;
				}
				$status.text(message);
				input.value = '';
			}).always(function () {
				$('#place_order').prop('disabled', false);
			});
		});
	});
})(jQuery);
