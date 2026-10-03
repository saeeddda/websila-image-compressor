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
						$tbody.append('<tr><td colspan="7">' + wsicAdmin.i18n.noItems + '</td></tr>');
						$('#wsic-queue-pagination').empty();
						return;
					}

					items.forEach(function (item) {
						var title = item.edit_link
							? '<a href="' + item.edit_link + '">' + $('<div>').text(item.title).html() + '</a>'
							: $('<div>').text(item.title).html();
						var errorCell = item.error_message
							? '<span class="wsic-queue-error" title="' + $('<div>').text(item.error_message).html() + '">' + $('<div>').text(item.error_message).html() + '</span>'
							: '—';
						var badgeClass = 'wsic-media-pending';
						if (item.status === 'completed') {
							badgeClass = 'wsic-media-done';
						} else if (item.status === 'failed') {
							badgeClass = 'wsic-queue-failed';
						} else if (item.status === 'processing') {
							badgeClass = 'wsic-queue-processing';
						}

						var row = '<tr>' +
							'<td>' + title + '</td>' +
							'<td><span class="wsic-media-badge ' + badgeClass + '">' + self.statusLabel(item.status) + '</span></td>' +
							'<td><input type="number" class="small-text wsic-queue-priority-input" min="0" max="100" value="' + item.priority + '"> ' +
							'<button type="button" class="button button-small wsic-queue-save-priority" data-id="' + item.id + '">' + wsicAdmin.i18n.savePriority + '</button></td>' +
							'<td>' + item.attempts + '</td>' +
							'<td>' + errorCell + '</td>' +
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

	var SettingsPage = {
		storageKey: 'wsic_settings_tab',
		saveLabel: '',

		init: function () {
			this.$form = $('#wsic-settings-form');
			if (!this.$form.length) {
				return;
			}

			this.$tabs = $('.wsic-settings-tab');
			this.$panels = $('.wsic-settings-panel');
			this.$message = $('#wsic-settings-message');
			this.$submit = this.$form.find('.wsic-settings-savebar [type="submit"]');
			this.saveLabel = this.$submit.val();

			this.bindTabs();
			this.bindSave();
			this.restoreTab();
		},

		bindTabs: function () {
			var self = this;

			this.$tabs.on('click', function () {
				self.activate($(this).data('tab'), true);
			});

			this.$tabs.on('keydown', function (e) {
				var keys = ['ArrowLeft', 'ArrowRight', 'Home', 'End'];
				if (keys.indexOf(e.key) === -1) {
					return;
				}

				e.preventDefault();
				var $items = self.$tabs;
				var index = $items.index(this);
				var isRtl = $('html').attr('dir') === 'rtl';
				var next = index;

				if (e.key === 'Home') {
					next = 0;
				} else if (e.key === 'End') {
					next = $items.length - 1;
				} else {
					var delta = e.key === 'ArrowRight' ? 1 : -1;
					if (isRtl) {
						delta = -delta;
					}
					next = (index + delta + $items.length) % $items.length;
				}

				self.activate($items.eq(next).data('tab'), true);
				$items.eq(next).trigger('focus');
			});
		},

		restoreTab: function () {
			var hash = (window.location.hash || '').replace('#', '');
			var fromHash = hash.indexOf('wsic-') === 0 ? hash.replace('wsic-', '') : '';
			var stored = '';

			try {
				stored = window.localStorage.getItem(this.storageKey) || '';
			} catch (err) {
				stored = '';
			}

			var tab = fromHash || stored;
			if (tab && this.$tabs.filter('[data-tab="' + tab + '"]').length) {
				this.activate(tab, false);
			}
		},

		activate: function (tab, persist) {
			if (!tab) {
				return;
			}

			this.$tabs.each(function () {
				var $tab = $(this);
				var active = $tab.data('tab') === tab;
				$tab.toggleClass('is-active', active);
				$tab.attr('aria-selected', active ? 'true' : 'false');
				$tab.attr('tabindex', active ? '0' : '-1');
			});

			this.$panels.each(function () {
				var $panel = $(this);
				var active = $panel.attr('id') === 'wsic-panel-' + tab;
				$panel.toggleClass('is-active', active);
				if (active) {
					$panel.removeAttr('hidden');
				} else {
					$panel.attr('hidden', 'hidden');
				}
			});

			if (!persist) {
				return;
			}

			try {
				window.localStorage.setItem(this.storageKey, tab);
			} catch (err) {
				// Ignore quota / private mode.
			}

			if (window.history && window.history.replaceState) {
				window.history.replaceState(null, '', '#wsic-' + tab);
			}
		},

		bindSave: function () {
			var self = this;

			this.$form.on('submit', function (e) {
				e.preventDefault();
				self.save();
			});
		},

		save: function () {
			var self = this;
			var i18n = (window.wsicAdmin && wsicAdmin.i18n) || {};

			this.$submit.prop('disabled', true).val(i18n.savingSettings || this.saveLabel);
			this.showMessage(i18n.savingSettings || '', 'success');

			$.post(wsicAdmin.ajaxUrl, this.$form.serialize() + '&action=wsic_save_settings')
				.done(function (response) {
					if (response.success) {
						var text = (response.data && response.data.message) || i18n.settingsSaved;
						self.showMessage(text, 'success');
					} else {
						self.showMessage(
							(response.data && response.data.message) ? response.data.message : i18n.settingsError,
							'error'
						);
					}
				})
				.fail(function () {
					self.showMessage(i18n.settingsError || i18n.error, 'error');
				})
				.always(function () {
					self.$submit.prop('disabled', false).val(self.saveLabel);
				});
		},

		showMessage: function (text, type) {
			var self = this;

			if (this._msgTimer) {
				clearTimeout(this._msgTimer);
				this._msgTimer = null;
			}

			if (!text) {
				this.$message.hide();
				return;
			}

			this.$message
				.removeClass('success error')
				.addClass(type)
				.text(text)
				.show();

			if (type === 'success' && text !== ((window.wsicAdmin && wsicAdmin.i18n && wsicAdmin.i18n.savingSettings) || '')) {
				this._msgTimer = setTimeout(function () {
					self.$message.fadeOut(200);
				}, 4000);
			}
		}
	};

	$(document).ready(function () {
		if ($('#wsic-start-batch').length) {
			BatchOptimizer.init();
		}
		FormatCleaner.init();
		SingleCompress.init();
		QueueManager.init();
		DashboardExtras.init();
		WatermarkPicker.init();
		SettingsPage.init();
	});

	var DashboardExtras = {
		init: function () {
			var self = this;

			$('#wsic-clear-batch-failures').on('click', function () {
				$.post(wsicAdmin.ajaxUrl, {
					action: 'wsic_clear_batch_failures',
					nonce: batchNonce()
				}).done(function (response) {
					if (response.success) {
						$('.wsic-dash-panel--failures').remove();
					}
				});
			});

			$('#wsic-regen-thumbnails').on('click', function () {
				self.runRegen(0);
			});

			$('#wsic-scan-duplicates').on('click', function () {
				self.runDupScan(0);
			});

			$('#wsic-clear-duplicates').on('click', function () {
				if (!confirm(wsicAdmin.i18n.confirmClearDups || '')) {
					return;
				}
				$.post(wsicAdmin.ajaxUrl, {
					action: 'wsic_duplicate_clear',
					nonce: adminNonce()
				}).done(function (response) {
					if (response.success) {
						window.location.reload();
					}
				});
			});

			$('#wsic-duplicates-form').on('submit', function () {
				var action = ($('#bulk-action-selector-top').val() || '-1');
				if (action === '-1') {
					action = ($('#bulk-action-selector-bottom').val() || '-1');
				}
				if (action === 'delete') {
					return confirm(wsicAdmin.i18n.confirmBulkDelete || '');
				}
				return true;
			});
		},

		runRegen: function (offset) {
			var self = this;
			$('#wsic-regen-progress-wrap').show();
			$('#wsic-regen-thumbnails').prop('disabled', true);

			$.post(wsicAdmin.ajaxUrl, {
				action: 'wsic_regen_thumbnails',
				nonce: adminNonce(),
				offset: offset
			}).done(function (response) {
				if (!response.success) {
					$('#wsic-regen-message').removeClass('success').addClass('error').text(wsicAdmin.i18n.error).show();
					$('#wsic-regen-thumbnails').prop('disabled', false);
					return;
				}

				var data = response.data;
				$('#wsic-regen-progress-fill').css('width', data.progress + '%');
				$('#wsic-regen-progress-text').text(data.progress + '%');

				if (!data.completed) {
					self.runRegen(data.offset);
				} else {
					$('#wsic-regen-message').removeClass('error').addClass('success').text(wsicAdmin.i18n.regenCompleted).show();
					$('#wsic-regen-thumbnails').prop('disabled', false);
				}
			});
		},

		runDupScan: function (offset) {
			var self = this;
			var $msg = $('#wsic-dup-message');

			$('#wsic-dup-progress-wrap').show();
			$('#wsic-scan-duplicates').prop('disabled', true);
			$('#wsic-clear-duplicates').prop('disabled', true);
			$msg.hide();

			$.post(wsicAdmin.ajaxUrl, {
				action: 'wsic_duplicate_scan',
				nonce: adminNonce(),
				offset: offset
			}).done(function (response) {
				if (!response.success) {
					$('#wsic-scan-duplicates').prop('disabled', false);
					$('#wsic-clear-duplicates').prop('disabled', false);
					$msg.removeClass('success').addClass('error').text(wsicAdmin.i18n.error).show();
					return;
				}

				var data = response.data;
				$('#wsic-dup-progress-fill').css('width', data.progress + '%');
				$('#wsic-dup-progress-text').text(data.progress + '%');

				if (!data.completed) {
					self.runDupScan(data.offset);
				} else {
					$('#wsic-scan-duplicates').prop('disabled', false);
					$('#wsic-clear-duplicates').prop('disabled', false);
					$msg.removeClass('error').addClass('success')
						.text(wsicAdmin.i18n.scanCompleted || wsicAdmin.i18n.completed)
						.show();
					if (data.reload) {
						window.setTimeout(function () {
							window.location.reload();
						}, 600);
					}
				}
			}).fail(function () {
				$('#wsic-scan-duplicates').prop('disabled', false);
				$('#wsic-clear-duplicates').prop('disabled', false);
				$msg.removeClass('success').addClass('error').text(wsicAdmin.i18n.error).show();
			});
		}
	};

	var WatermarkPicker = {
		frame: null,

		init: function () {
			if (!$('#wsic-select-watermark').length || typeof wp === 'undefined' || !wp.media) {
				return;
			}

			var self = this;

			$('#wsic-select-watermark').on('click', function (e) {
				e.preventDefault();
				self.open();
			});

			$('#wsic-remove-watermark').on('click', function (e) {
				e.preventDefault();
				$('#wsic-watermark-id').val('0');
				$('#wsic-watermark-preview').empty();
				$(this).prop('disabled', true);
			});
		},

		open: function () {
			var self = this;

			if (this.frame) {
				this.frame.open();
				return;
			}

			this.frame = wp.media({
				title: wsicAdmin.i18n.selectWatermark,
				button: { text: wsicAdmin.i18n.selectWatermark },
				multiple: false,
				library: { type: 'image' }
			});

			this.frame.on('select', function () {
				var attachment = self.frame.state().get('selection').first().toJSON();
				$('#wsic-watermark-id').val(attachment.id);
				$('#wsic-watermark-preview').html('<img src="' + attachment.url + '" alt="" style="max-width:120px;height:auto;">');
				$('#wsic-remove-watermark').prop('disabled', false);
			});

			this.frame.open();
		}
	};
})(jQuery);
