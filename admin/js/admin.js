(function ($) {
	'use strict';

	var BatchOptimizer = {
		running: false,
		stopped: false,

		init: function () {
			this.$startBtn = $('#wsic-start-batch');
			this.$stopBtn = $('#wsic-stop-batch');
			this.$progressWrap = $('#wsic-progress-wrap');
			this.$progressFill = $('#wsic-progress-fill');
			this.$progressText = $('#wsic-progress-text');
			this.$message = $('#wsic-batch-message');

			this.bindEvents();
		},

		bindEvents: function () {
			var self = this;

			this.$startBtn.on('click', function () {
				self.start();
			});

			this.$stopBtn.on('click', function () {
				if (confirm(wsicAdmin.i18n.confirmStop)) {
					self.stop();
				}
			});
		},

		start: function () {
			var self = this;

			this.running = true;
			this.stopped = false;
			this.$startBtn.prop('disabled', true);
			this.$stopBtn.show();
			this.$progressWrap.show();
			this.showMessage(wsicAdmin.i18n.starting, 'success');

			$.post(wsicAdmin.ajaxUrl, {
				action: 'wsic_start_batch',
				nonce: wsicAdmin.nonce
			})
				.done(function (response) {
					if (response.success) {
						self.processNext();
					} else {
						self.handleError(response.data ? response.data.message : wsicAdmin.i18n.error);
					}
				})
				.fail(function () {
					self.handleError(wsicAdmin.i18n.error);
				});
		},

		processNext: function () {
			var self = this;

			if (this.stopped) {
				return;
			}

			$.post(wsicAdmin.ajaxUrl, {
				action: 'wsic_process_batch',
				nonce: wsicAdmin.nonce
			})
				.done(function (response) {
					if (!response.success) {
						self.handleError(response.data ? response.data.message : wsicAdmin.i18n.error);
						return;
					}

					var data = response.data;
					self.updateProgress(data.progress);

					if (data.completed) {
						self.complete();
					} else {
						self.processNext();
					}
				})
				.fail(function () {
					self.handleError(wsicAdmin.i18n.error);
				});
		},

		stop: function () {
			var self = this;

			this.stopped = true;
			this.running = false;

			$.post(wsicAdmin.ajaxUrl, {
				action: 'wsic_stop_batch',
				nonce: wsicAdmin.nonce
			})
				.done(function () {
					self.resetUI();
					self.showMessage(wsicAdmin.i18n.stopped, 'error');
				});
		},

		complete: function () {
			this.running = false;
			this.updateProgress(100);
			this.resetUI();
			this.showMessage(wsicAdmin.i18n.completed, 'success');
		},

		updateProgress: function (percent) {
			this.$progressFill.css('width', percent + '%');
			this.$progressText.text(percent + '%');
		},

		resetUI: function () {
			this.$startBtn.prop('disabled', false);
			this.$stopBtn.hide();
		},

		handleError: function (message) {
			this.running = false;
			this.resetUI();
			this.showMessage(message, 'error');
		},

		showMessage: function (text, type) {
			this.$message
				.removeClass('success error')
				.addClass(type)
				.text(text)
				.show();
		}
	};

	$(document).ready(function () {
		if ($('#wsic-start-batch').length) {
			BatchOptimizer.init();
		}
	});
})(jQuery);
