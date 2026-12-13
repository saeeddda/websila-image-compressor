<?php
/**
 * Queue management page template.
 *
 * @package WebsilaImageCompressor
 * @var array                 $summary
 * @var array                 $settings
 * @var WSIC_Queue_List_Table $list_table
 * @var string                $notice
 */

defined( 'ABSPATH' ) || exit;

$counts   = $summary['counts'] ?? array();
$paused   = ! empty( $summary['paused'] );
$enabled  = ! empty( $summary['enabled'] );
$schedule = ! empty( $summary['schedule_enabled'] );
?>
<div class="wrap wsic-wrap wsic-queue-page full-width" id="wsic-queue-page">
	<h1><?php esc_html_e( 'صف پردازش و زمان‌بندی', 'websila-image-compressor' ); ?></h1>

	<?php if ( ! empty( $notice ) ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php echo esc_html( $notice ); ?></p></div>
	<?php endif; ?>

	<?php if ( ! $enabled ) : ?>
		<div class="notice notice-warning">
			<p>
				<?php esc_html_e( 'حالت صف غیرفعال است. برای صف‌بندی خودکار آپلودها، از تنظیمات گزینه «فعال‌سازی صف» را روشن کنید.', 'websila-image-compressor' ); ?>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=wsic-settings' ) ); ?>"><?php esc_html_e( 'رفتن به تنظیمات', 'websila-image-compressor' ); ?></a>
			</p>
		</div>
	<?php endif; ?>

	<?php if ( ! empty( $summary['wp_cron_disabled'] ) && $schedule ) : ?>
		<div class="notice notice-info">
			<p><?php esc_html_e( 'WP-Cron در این سایت غیرفعال است (DISABLE_WP_CRON). برای اجرای زمان‌بندی، باید cron واقعی سرور wp-cron.php را فراخوانی کند.', 'websila-image-compressor' ); ?></p>
		</div>
	<?php endif; ?>

	<div class="wsic-card wsic-queue-panel">
		<div class="wsic-queue-panel__status">
			<ul class="wsic-queue-status-line">
				<li>
					<span class="wsic-queue-status-line__label"><?php esc_html_e( 'وضعیت', 'websila-image-compressor' ); ?></span>
					<span class="wsic-queue-status-line__value">
						<span id="wsic-q-enabled-badge"><?php echo $enabled ? esc_html__( 'فعال', 'websila-image-compressor' ) : esc_html__( 'غیرفعال', 'websila-image-compressor' ); ?></span>
						<span class="wsic-queue-dot" aria-hidden="true">/</span>
						<span id="wsic-q-paused-badge"><?php echo $paused ? esc_html__( 'متوقف', 'websila-image-compressor' ) : esc_html__( 'آماده', 'websila-image-compressor' ); ?></span>
					</span>
				</li>
				<li>
					<span class="wsic-queue-status-line__label"><?php esc_html_e( 'صف', 'websila-image-compressor' ); ?></span>
					<span class="wsic-queue-status-line__value">
						<?php
						echo wp_kses(
							sprintf(
								/* translators: 1: pending, 2: processing, 3: completed, 4: failed */
								__( '%1$s در انتظار · %2$s در حال اجرا · %3$s انجام‌شده · %4$s ناموفق', 'websila-image-compressor' ),
								'<strong id="wsic-q-pending">' . esc_html( number_format_i18n( $counts['pending'] ?? 0 ) ) . '</strong>',
								'<strong id="wsic-q-processing">' . esc_html( number_format_i18n( $counts['processing'] ?? 0 ) ) . '</strong>',
								'<strong id="wsic-q-completed">' . esc_html( number_format_i18n( $counts['completed'] ?? 0 ) ) . '</strong>',
								'<strong id="wsic-q-failed">' . esc_html( number_format_i18n( $counts['failed'] ?? 0 ) ) . '</strong>'
							),
							array(
								'strong' => array(
									'id' => true,
								),
							)
						);
						?>
					</span>
				</li>
				<li>
					<span class="wsic-queue-status-line__label"><?php esc_html_e( 'زمان‌بندی', 'websila-image-compressor' ); ?></span>
					<span class="wsic-queue-status-line__value" id="wsic-q-schedule-badge">
						<?php
						if ( $schedule ) {
							printf(
								/* translators: 1: times, 2: next run */
								esc_html__( '%1$s — بعدی %2$s', 'websila-image-compressor' ),
								esc_html( $summary['schedule_time'] ?? '02:00' ),
								esc_html( $summary['next_cron_human'] ?: '—' )
							);
						} else {
							esc_html_e( 'خاموش', 'websila-image-compressor' );
						}
						?>
					</span>
				</li>
				<?php if ( ! empty( $summary['state']['last_message'] ) ) : ?>
				<li>
					<span class="wsic-queue-status-line__label"><?php esc_html_e( 'آخرین اجرا', 'websila-image-compressor' ); ?></span>
					<span class="wsic-queue-status-line__value" id="wsic-q-last-message"><?php echo esc_html( $summary['state']['last_message'] ); ?></span>
				</li>
				<?php else : ?>
				<li class="is-empty-message">
					<span class="wsic-queue-status-line__label"><?php esc_html_e( 'آخرین اجرا', 'websila-image-compressor' ); ?></span>
					<span class="wsic-queue-status-line__value" id="wsic-q-last-message">—</span>
				</li>
				<?php endif; ?>
			</ul>
		</div>

		<div class="wsic-queue-panel__divider" aria-hidden="true"></div>

		<div class="wsic-queue-panel__controls">
			<div class="wsic-queue-controls-row">
				<button type="button" class="button button-primary" id="wsic-queue-process">
					<?php esc_html_e( 'پردازش الان', 'websila-image-compressor' ); ?>
				</button>
				<button type="button" class="button" id="wsic-queue-stop" style="display:none;">
					<?php esc_html_e( 'توقف پردازش دستی', 'websila-image-compressor' ); ?>
				</button>
				<button type="button" class="button" id="wsic-queue-pause" <?php disabled( $paused ); ?>>
					<?php esc_html_e( 'توقف صف', 'websila-image-compressor' ); ?>
				</button>
				<button type="button" class="button" id="wsic-queue-resume" <?php disabled( ! $paused ); ?>>
					<?php esc_html_e( 'ادامه صف', 'websila-image-compressor' ); ?>
				</button>
			</div>

			<div class="wsic-queue-controls-row">
				<button type="button" class="button" id="wsic-queue-enqueue-all">
					<?php esc_html_e( 'افزودن پردازش‌نشده‌ها', 'websila-image-compressor' ); ?>
				</button>
				<button type="button" class="button" id="wsic-queue-retry-failed">
					<?php esc_html_e( 'تلاش مجدد ناموفق‌ها', 'websila-image-compressor' ); ?>
				</button>
				<button type="button" class="button button-link-delete" id="wsic-queue-clear">
					<?php esc_html_e( 'خالی کردن در انتظار', 'websila-image-compressor' ); ?>
				</button>
			</div>

			<div class="wsic-progress-wrap" id="wsic-queue-progress-wrap" style="display:none;">
				<div class="wsic-progress-bar">
					<div class="wsic-progress-fill" id="wsic-queue-progress-fill" style="width:0%"></div>
				</div>
				<p class="wsic-progress-text" id="wsic-queue-progress-text">0%</p>
			</div>

			<div id="wsic-queue-message" class="wsic-message" style="display:none;"></div>
		</div>
	</div>

	<form method="post" id="wsic-queue-items-form">
		<input type="hidden" name="page" value="wsic-queue" />
		<?php
		$status_filter = $list_table->get_status_filter();
		if ( $status_filter ) :
			?>
			<input type="hidden" name="status" value="<?php echo esc_attr( $status_filter ); ?>" />
		<?php endif; ?>
		<?php
		$list_table->prepare_items();
		$list_table->views();
		$list_table->display();
		?>
	</form>
</div>
