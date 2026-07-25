(function ($) {
	'use strict';

	function batchNonce() {
		return (window.wsicAdmin && (wsicAdmin.batchNonce || wsicAdmin.nonce)) || '';
	}

	function adminNonce() {
		return (window.wsicAdmin && wsicAdmin.nonce) || '';
	}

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
				nonce: batchNonce()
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
				nonce: batchNonce()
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
				nonce: batchNonce()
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

	var FormatCleaner = {
		init: function () {
			var self = this;
			$(document).on('click', '.wsic-delete-format', function () {
				var format = $(this).data('format');
				var confirmMsg = format === 'avif'
					? wsicAdmin.i18n.confirmDeleteAvif
					: wsicAdmin.i18n.confirmDeleteWebp;

				if (!confirm(confirmMsg)) {
					return;
				}

				var $btn = $(this);
				var $msg = $('#wsic-cleanup-message');
				$btn.prop('disabled', true);
				$msg.removeClass('success error').addClass('success').text(wsicAdmin.i18n.deleting).show();

				$.post(wsicAdmin.ajaxUrl, {
					action: 'wsic_delete_format_files',
					nonce: adminNonce(),
					format: format
				})
					.done(function (response) {
						if (response.success) {
							$msg.removeClass('error').addClass('success').text(response.data.message).show();
						} else {
							$msg.removeClass('success').addClass('error')
								.text(response.data && response.data.message ? response.data.message : wsicAdmin.i18n.error)
								.show();
						}
					})
					.fail(function () {
						$msg.removeClass('success').addClass('error').text(wsicAdmin.i18n.error).show();
					})
					.always(function () {
						$btn.prop('disabled', false);
					});
			});
		}
	};

	var SingleCompress = {
		init: function () {
			$(document).on('click', '.wsic-compress-single', function () {
				var $btn = $(this);
				var $box = $btn.closest('.wsic-metabox');
				var $msg = $box.find('.wsic-metabox-message');
				var attachmentId = $box.data('attachment-id');

				$btn.prop('disabled', true);
				$msg.removeClass('success error').addClass('success').text(wsicAdmin.i18n.compressing).show();

				$.post(wsicAdmin.ajaxUrl, {
					action: 'wsic_compress_attachment',
					nonce: adminNonce(),
					attachment_id: attachmentId
				})
					.done(function (response) {
						if (response.success) {
							var text = response.data.message || wsicAdmin.i18n.compressDone;
							if (response.data.formats && response.data.formats.length) {
								text += ' (' + response.data.formats.join(', ') + ')';
							}
							$msg.removeClass('error').addClass('success').text(text).show();
							$btn.text(wsicAdmin.i18n.compressDone);
						} else {
							$msg.removeClass('success').addClass('error')
								.text(response.data && response.data.message ? response.data.message : wsicAdmin.i18n.error)
								.show();
						}
					})
					.fail(function () {
						$msg.removeClass('success').addClass('error').text(wsicAdmin.i18n.error).show();
					})
					.always(function () {
						$btn.prop('disabled', false);
					});
			});
		}
	};

	$(document).ready(function () {
		if ($('#wsic-start-batch').length) {
			BatchOptimizer.init();
		}
		FormatCleaner.init();
		SingleCompress.init();
	});
})(jQuery);
