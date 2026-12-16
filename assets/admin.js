/* Stock History admin: progress of the history import and the stock check, switch labels. Works without it too. */
(function ($) {
	'use strict';
	var cfg = window.algWcStockSnapshot || {};

	// Switch state text follows the checkbox.
	$(document).on('change', '.wpf-shr-switch input', function () {
		var on = this.checked;
		$(this).closest('.wpf-shr-switch').find('.state').text(on ? (cfg.text && cfg.text.on) || 'On' : (cfg.text && cfg.text.off) || 'Off');
	});

	// Import or check running: poll, reload when done.
	var $p = $('[data-progress]');
	if ($p.length && cfg.ajax) {
		var tick = function () {
			$.post(cfg.ajax, { action: 'alg_wc_stock_snapshot_progress', _ajax_nonce: cfg.nonce }).done(function (r) {
				if (!r || !r.success) {
					return;
				}
				var importDone = !r.data.import || r.data.import.status !== 'running';
				var checkDone = !r.data.check || r.data.check.status !== 'running';
				if (importDone && checkDone) {
					window.location.reload();
					return;
				}
				setTimeout(tick, 4000);
			});
		};
		setTimeout(tick, 2000);
	}
})(jQuery);
