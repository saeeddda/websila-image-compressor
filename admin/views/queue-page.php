<?php
/**
 * Queue management page template.
 *
 * @package WebsilaImageCompressor
 * @var array $summary
 * @var array $settings
 */

defined( 'ABSPATH' ) || exit;

$counts = $summary['counts'] ?? array();
$paused = ! empty( $summary['paused'] );
$days   = array(
	0 => __( 'یکشنبه', 'websila-image-compressor' ),
	1 => __( 'دوشنبه', 'websila-image-compressor' ),
	2 => __( 'سه‌شنبه', 'websila-image-compressor' ),
	3 => __( 'چهارشنبه', 'websila-image-compressor' ),
	4 => __( 'پنجشنبه', 'websila-image-compressor' ),
	5 => __( 'جمعه', 'websila-image-compressor' ),
	6 => __( 'شنبه', 'websila-image-compressor' ),
);
$schedule_days = $summary['schedule_days'] ?? array();
$day_labels    = array();
foreach ( (array) $schedule_days as $d ) {
	if ( isset( $days[ (int) $d ] ) ) {
		$day_labels[] = $days[ (int) $d ];
	}
}
?>
<div class="wrap wsic-wrap" id="wsic-queue-page">
	<h1><?php esc_html_e( 'صف پردازش و زمان‌بندی', 'websila-image-compressor' ); ?></h1>

	<?php if ( empty( $summary['enabled'] ) ) : ?>
		<div class="notice notice-warning">
			<p>
				<?php esc_html_e( 'حالت صف غیرفعال است. برای صف‌بندی خودکار آپلودها، از تنظیمات گزینه «فعال‌سازی صف» را روشن کنید.', 'websila-image-compressor' ); ?>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=wsic-settings' ) ); ?>"><?php esc_html_e( 'رفتن به تنظیمات', 'websila-image-compressor' ); ?></a>
			</p>
		</div>
	<?php endif; ?>

	<?php if ( ! empty( $summary['wp_cron_disabled'] ) && ! empty( $summary['schedule_enabled'] ) ) : ?>
		<div class="notice notice-info">
			<p><?php esc_html_e( 'WP-Cron در این سایت غیرفعال است (DISABLE_WP_CRON). برای اجرای زمان‌بندی، باید cron واقعی سرور wp-cron.php را فراخوانی کند.', 'websila-image-compressor' ); ?></p>
		</div>
	<?php endif; ?>

	<div class="wsic-grid">
		<div class="wsic-card">
			<h2><?php esc_html_e( 'وضعیت صف', 'websila-image-compressor' ); ?></h2>
			<div class="wsic-stats-grid">
				<div class="wsic-stat">
					<span class="wsic-stat-value" id="wsic-q-pending"><?php echo esc_html( number_format_i18n( $counts['pending'] ?? 0 ) ); ?></span>
					<span class="wsic-stat-label"><?php esc_html_e( 'در انتظار', 'websila-image-compressor' ); ?></span>
				</div>
				<div class="wsic-stat">
					<span class="wsic-stat-value" id="wsic-q-processing"><?php echo esc_html( number_format_i18n( $counts['processing'] ?? 0 ) ); ?></span>
					<span class="wsic-stat-label"><?php esc_html_e( 'در حال پردازش', 'websila-image-compressor' ); ?></span>
				</div>
				<div class="wsic-stat">
					<span class="wsic-stat-value wsic-stat-success" id="wsic-q-completed"><?php echo esc_html( number_format_i18n( $counts['completed'] ?? 0 ) ); ?></span>
					<span class="wsic-stat-label"><?php esc_html_e( 'انجام‌شده', 'websila-image-compressor' ); ?></span>
				</div>
				<div class="wsic-stat">
					<span class="wsic-stat-value wsic-stat-error" id="wsic-q-failed"><?php echo esc_html( number_format_i18n( $counts['failed'] ?? 0 ) ); ?></span>
					<span class="wsic-stat-label"><?php esc_html_e( 'ناموفق', 'websila-image-compressor' ); ?></span>
				</div>
			</div>

			<ul class="wsic-info-list" style="margin-top:16px;">
				<li>
					<span><?php esc_html_e( 'حالت صف', 'websila-image-compressor' ); ?></span>
					<span class="<?php echo ! empty( $summary['enabled'] ) ? 'wsic-badge-success' : 'wsic-badge-info'; ?>" id="wsic-q-enabled-badge">
						<?php echo ! empty( $summary['enabled'] ) ? esc_html__( 'فعال', 'websila-image-compressor' ) : esc_html__( 'غیرفعال', 'websila-image-compressor' ); ?>
					</span>
				</li>
				<li>
					<span><?php esc_html_e( 'وضعیت اجرا', 'websila-image-compressor' ); ?></span>
					<span class="<?php echo $paused ? 'wsic-badge-error' : 'wsic-badge-success'; ?>" id="wsic-q-paused-badge">
						<?php echo $paused ? esc_html__( 'متوقف', 'websila-image-compressor' ) : esc_html__( 'آماده', 'websila-image-compressor' ); ?>
					</span>
				</li>
				<li>
					<span><?php esc_html_e( 'زمان‌بندی', 'websila-image-compressor' ); ?></span>
					<span class="wsic-badge-info" id="wsic-q-schedule-badge">
						<?php
						if ( ! empty( $summary['schedule_enabled'] ) ) {
							printf(
								/* translators: 1: schedule times, 2: next run */
								esc_html__( 'ساعت‌های %1$s — بعدی: %2$s', 'websila-image-compressor' ),
								esc_html( $summary['schedule_time'] ?? '02:00' ),
								esc_html( $summary['next_cron_human'] ?: '—' )
							);
						} else {
							esc_html_e( 'غیرفعال', 'websila-image-compressor' );
						}
						?>
					</span>
				</li>
				<?php if ( ! empty( $day_labels ) && ! empty( $summary['schedule_enabled'] ) ) : ?>
				<li>
					<span><?php esc_html_e( 'روزهای اجرا', 'websila-image-compressor' ); ?></span>
					<span class="wsic-badge-info"><?php echo esc_html( implode( '، ', $day_labels ) ); ?></span>
				</li>
				<?php endif; ?>
				<li>
					<span><?php esc_html_e( 'محدودیت هر اجرا', 'websila-image-compressor' ); ?></span>
					<span class="wsic-badge-info">
						<?php
						$runtime = (int) ( $summary['max_runtime'] ?? 600 );
						$items   = (int) ( $summary['max_items_per_run'] ?? 500 );
						$batch   = (int) ( $summary['batch_size'] ?? 20 );
						printf(
							/* translators: 1: batch size, 2: max seconds, 3: max items */
							esc_html__( 'دسته %1$d — حداکثر %2$s / %3$s تصویر', 'websila-image-compressor' ),
							$batch,
							$runtime > 0 ? sprintf(
								/* translators: %d: seconds */
								__( '%d ثانیه', 'websila-image-compressor' ),
								$runtime
							) : __( 'بدون محدودیت زمان', 'websila-image-compressor' ),
							$items > 0 ? number_format_i18n( $items ) : __( 'بدون محدودیت', 'websila-image-compressor' )
						);
						?>
					</span>
				</li>
				<li>
					<span><?php esc_html_e( 'آخرین پیام', 'websila-image-compressor' ); ?></span>
					<span id="wsic-q-last-message"><?php echo esc_html( $summary['state']['last_message'] ?? '—' ); ?></span>
				</li>
			</ul>
		</div>

		<div class="wsic-card">
			<h2><?php esc_html_e( 'کنترل‌ها', 'websila-image-compressor' ); ?></h2>
			<p class="wsic-description"><?php esc_html_e( 'پردازش دستی، توقف/ادامه، افزودن تصاویر موجود، و مدیریت آیتم‌های ناموفق.', 'websila-image-compressor' ); ?></p>

			<div class="wsic-batch-actions wsic-queue-actions">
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

			<div class="wsic-batch-actions wsic-queue-actions">
				<button type="button" class="button" id="wsic-queue-enqueue-all">
					<?php esc_html_e( 'افزودن تصاویر پردازش‌نشده به صف', 'websila-image-compressor' ); ?>
				</button>
				<button type="button" class="button" id="wsic-queue-retry-failed">
					<?php esc_html_e( 'تلاش مجدد ناموفق‌ها', 'websila-image-compressor' ); ?>
				</button>
				<button type="button" class="button button-link-delete" id="wsic-queue-clear">
					<?php esc_html_e( 'خالی کردن صف در انتظار', 'websila-image-compressor' ); ?>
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

	<div class="wsic-card" style="margin-top:20px;">
		<h2><?php esc_html_e( 'آیتم‌های صف', 'websila-image-compressor' ); ?></h2>

		<div class="wsic-queue-filters">
			<label>
				<?php esc_html_e( 'فیلتر وضعیت:', 'websila-image-compressor' ); ?>
				<select id="wsic-queue-status-filter">
					<option value=""><?php esc_html_e( 'همه', 'websila-image-compressor' ); ?></option>
					<option value="pending"><?php esc_html_e( 'در انتظار', 'websila-image-compressor' ); ?></option>
					<option value="processing"><?php esc_html_e( 'در حال پردازش', 'websila-image-compressor' ); ?></option>
					<option value="completed"><?php esc_html_e( 'انجام‌شده', 'websila-image-compressor' ); ?></option>
					<option value="failed"><?php esc_html_e( 'ناموفق', 'websila-image-compressor' ); ?></option>
				</select>
			</label>
			<button type="button" class="button" id="wsic-queue-refresh"><?php esc_html_e( 'بازنشانی لیست', 'websila-image-compressor' ); ?></button>
		</div>

		<table class="wp-list-table widefat fixed striped" id="wsic-queue-table">
			<thead>
				<tr>
					<th><?php esc_html_e( 'تصویر', 'websila-image-compressor' ); ?></th>
					<th><?php esc_html_e( 'وضعیت', 'websila-image-compressor' ); ?></th>
					<th><?php esc_html_e( 'اولویت', 'websila-image-compressor' ); ?></th>
					<th><?php esc_html_e( 'تلاش', 'websila-image-compressor' ); ?></th>
					<th><?php esc_html_e( 'خطا', 'websila-image-compressor' ); ?></th>
					<th><?php esc_html_e( 'ایجاد', 'websila-image-compressor' ); ?></th>
					<th><?php esc_html_e( 'عملیات', 'websila-image-compressor' ); ?></th>
				</tr>
			</thead>
			<tbody id="wsic-queue-tbody">
				<tr><td colspan="7"><?php esc_html_e( 'در حال بارگذاری...', 'websila-image-compressor' ); ?></td></tr>
			</tbody>
		</table>

		<div class="wsic-queue-pagination" id="wsic-queue-pagination"></div>
	</div>
</div>
