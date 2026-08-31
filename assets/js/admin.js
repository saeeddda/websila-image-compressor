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

	function queueNonce() {
		return (window.wsicAdmin && (wsicAdmin.queueNonce || wsicAdmin.nonce)) || '';
	}

	var QueueManager = {
		running: false,
		stopped: false,
		page: 1,
		initialPending: 0,

		init: function () {
			if (!$('#wsic-queue-page').length) {
				return;
			}

			this.bindEvents();
			this.loadList();
		},

		bindEvents: function () {
			var self = this;

			$('#wsic-queue-process').on('click', function () {
				self.startManual();
			});

			$('#wsic-queue-stop').on('click', function () {
				self.stopped = true;
				self.running = false;
				self.resetProcessUI();
				self.showMessage(wsicAdmin.i18n.stopped, 'error');
			});

			$('#wsic-queue-pause').on('click', function () {
				self.post('wsic_queue_pause');
			});

			$('#wsic-queue-resume').on('click', function () {
				self.post('wsic_queue_resume');
			});

			$('#wsic-queue-clear').on('click', function () {
				if (confirm(wsicAdmin.i18n.confirmClearQueue)) {
					self.post('wsic_queue_clear');
				}
			});

			$('#wsic-queue-retry-failed').on('click', function () {
				self.post('wsic_queue_retry_failed');
			});

			$('#wsic-queue-enqueue-all').on('click', function () {
				self.post('wsic_queue_enqueue_unprocessed');
			});

			$('#wsic-queue-refresh, #wsic-queue-status-filter').on('change click', function (e) {
				if (e.type === 'click' && this.id === 'wsic-queue-status-filter') {
					return;
				}
				self.page = 1;
				self.loadList();
			});

			$('#wsic-queue-status-filter').on('change', function () {
				self.page = 1;
				self.loadList();
			});

			$(document).on('click', '.wsic-queue-remove', function () {
				if (!confirm(wsicAdmin.i18n.confirmRemoveItem)) {
					return;
				}
				var id = $(this).data('id');
				self.post('wsic_queue_remove_item', { id: id }, function () {
					self.loadList();
				});
			});

			$(document).on('click', '.wsic-queue-save-priority', function () {
				var $row = $(this).closest('tr');
				var id = $(this).data('id');
				var priority = $row.find('.wsic-queue-priority-input').val();
				self.post('wsic_queue_set_priority', { id: id, priority: priority }, function () {
					self.showMessage(wsicAdmin.i18n.priorityUpdated, 'success');
					self.loadList();
				});
			});

			$(document).on('click', '.wsic-queue-page-btn', function () {
				self.page = parseInt($(this).data('page'), 10) || 1;
				self.loadList();
			});
		},

		post: function (action, extra, cb) {
			var self = this;
			var data = $.extend({
				action: action,
				nonce: queueNonce()
			}, extra || {});

			$.post(wsicAdmin.ajaxUrl, data)
				.done(function (response) {
					if (!response.success) {
						self.showMessage(response.data && response.data.message ? response.data.message : wsicAdmin.i18n.error, 'error');
						return;
					}
					if (response.data.summary) {
						self.updateSummary(response.data.summary);
					}
					if (response.data.message) {
						self.showMessage(response.data.message, 'success');
					}
					self.loadList();
					if (typeof cb === 'function') {
						cb(response);
					}
				})
				.fail(function () {
					self.showMessage(wsicAdmin.i18n.error, 'error');
				});
		},

		startManual: function () {
			var self = this;
			this.running = true;
			this.stopped = false;
			this.initialPending = parseInt($('#wsic-q-pending').text().replace(/[^\d]/g, ''), 10) || 0;

			$('#wsic-queue-process').prop('disabled', true);
			$('#wsic-queue-stop').show();
			$('#wsic-queue-progress-wrap').show();
			this.showMessage(wsicAdmin.i18n.processing, 'success');
			this.processNext();
		},

		processNext: function () {
			var self = this;

			if (this.stopped) {
				return;
			}

			$.post(wsicAdmin.ajaxUrl, {
				action: 'wsic_queue_process',
				nonce: queueNonce()
			})
				.done(function (response) {
					if (!response.success) {
						self.handleProcessError(response.data && response.data.message ? response.data.message : wsicAdmin.i18n.error);
						return;
					}

					var data = response.data;
					if (data.summary) {
						self.updateSummary(data.summary);
					}

					if (data.paused) {
						self.handleProcessError(wsicAdmin.i18n.queuePaused);
						return;
					}

					var remaining = data.remaining || 0;
					var total = Math.max(self.initialPending, remaining + (data.processed || 0));
					var done = total - remaining;
					var percent = total > 0 ? Math.min(100, Math.round((done / total) * 100)) : 100;
					self.updateProgress(percent);

					if (remaining > 0 && !self.stopped) {
						self.processNext();
					} else {
						self.completeManual(data.message);
					}
				})
				.fail(function () {
					self.handleProcessError(wsicAdmin.i18n.error);
				});
		},

		completeManual: function (message) {
			this.running = false;
			this.updateProgress(100);
			this.resetProcessUI();
			this.showMessage(message || wsicAdmin.i18n.completed, 'success');
			this.loadList();
		},

		handleProcessError: function (message) {
			this.running = false;
			this.resetProcessUI();
			this.showMessage(message, 'error');
			this.loadList();
		},

		resetProcessUI: function () {
			$('#wsic-queue-process').prop('disabled', false);
			$('#wsic-queue-stop').hide();
		},

		updateProgress: function (percent) {
			$('#wsic-queue-progress-fill').css('width', percent + '%');
			$('#wsic-queue-progress-text').text(percent + '%');
		},

		updateSummary: function (summary) {
			var counts = summary.counts || {};
			$('#wsic-q-pending').text(counts.pending || 0);
			$('#wsic-q-processing').text(counts.processing || 0);
			$('#wsic-q-completed').text(counts.completed || 0);
			$('#wsic-q-failed').text(counts.failed || 0);

			var $paused = $('#wsic-q-paused-badge');
			if (summary.paused) {
				$paused.removeClass('wsic-badge-success').addClass('wsic-badge-error').text(wsicAdmin.i18n.paused);
				$('#wsic-queue-pause').prop('disabled', true);
				$('#wsic-queue-resume').prop('disabled', false);
			} else {
				$paused.removeClass('wsic-badge-error').addClass('wsic-badge-success').text(wsicAdmin.i18n.ready);
				$('#wsic-queue-pause').prop('disabled', false);
				$('#wsic-queue-resume').prop('disabled', true);
			}

			if (summary.state && summary.state.last_message) {
				$('#wsic-q-last-message').text(summary.state.last_message);
			}
		},

		statusLabel: function (status) {
			var map = {
				pending: wsicAdmin.i18n.statusPending,
				processing: wsicAdmin.i18n.statusProcessing,
				completed: wsicAdmin.i18n.statusCompleted,
				failed: wsicAdmin.i18n.statusFailed
			};
			return map[status] || status;
		},

		loadList: function () {
			var self = this;
			var status = $('#wsic-queue-status-filter').val() || '';

			$.post(wsicAdmin.ajaxUrl, {
				action: 'wsic_queue_list',
				nonce: queueNonce(),
				status: status,
				page: this.page
			})
				.done(function (response) {
					if (!response.success) {
						return;
					}

					if (response.data.summary) {
						self.updateSummary(response.data.summary);
					}

					var items = response.data.items || [];
					var $tbody = $('#wsic-queue-tbody');
					$tbody.empty();

					if (!items.length) {
						$tbody.append('<tr><td colspan="6">' + wsicAdmin.i18n.noItems + '</td></tr>');
						$('#wsic-queue-pagination').empty();
						return;
					}

					items.forEach(function (item) {
						var title = item.edit_link
							? '<a href="' + item.edit_link + '">' + $('<div>').text(item.title).html() + '</a>'
							: $('<div>').text(item.title).html();
						var error = item.error_message
							? '<div class="wsic-queue-error">' + $('<div>').text(item.error_message).html() + '</div>'
							: '';
						var badgeClass = 'wsic-media-pending';
						if (item.status === 'completed') {
							badgeClass = 'wsic-media-done';
						} else if (item.status === 'failed') {
							badgeClass = 'wsic-queue-failed';
						} else if (item.status === 'processing') {
							badgeClass = 'wsic-queue-processing';
						}

						var row = '<tr>' +
							'<td>' + title + error + '</td>' +
							'<td><span class="wsic-media-badge ' + badgeClass + '">' + self.statusLabel(item.status) + '</span></td>' +
							'<td><input type="number" class="small-text wsic-queue-priority-input" min="0" max="100" value="' + item.priority + '"> ' +
							'<button type="button" class="button button-small wsic-queue-save-priority" data-id="' + item.id + '">' + wsicAdmin.i18n.savePriority + '</button></td>' +
							'<td>' + item.attempts + '</td>' +
							'<td>' + $('<div>').text(item.created_at || '').html() + '</td>' +
							'<td><button type="button" class="button button-small wsic-queue-remove" data-id="' + item.id + '">' + wsicAdmin.i18n.remove + '</button></td>' +
							'</tr>';
						$tbody.append(row);
					});

					var total = response.data.total || 0;
					var perPage = 20;
					var pages = Math.ceil(total / perPage);
					var $pager = $('#wsic-queue-pagination').empty();
					if (pages > 1) {
						for (var p = 1; p <= pages; p++) {
							var cls = p === self.page ? 'button button-primary' : 'button';
							$pager.append(
								'<button type="button" class="' + cls + ' wsic-queue-page-btn" data-page="' + p + '">' + p + '</button> '
							);
						}
					}
				});
		},

		showMessage: function (text, type) {
			$('#wsic-queue-message')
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
		FormatCleaner.init();
		SingleCompress.init();
		QueueManager.init();
	});
})(jQuery);
