<?php
/**
 * Dashboard page template.
 *
 * @package WebsilaImageCompressor
 * @var array  $stats
 * @var array  $batch_state
 * @var int    $unprocessed
 * @var int    $processed_attachments
 * @var int    $total_images
 * @var int    $webp_count
 * @var int    $avif_count
 * @var array  $queue_summary
 * @var array  $settings
 * @var array  $logs
 * @var WSIC_Image_Processor $processor
 */

defined( 'ABSPATH' ) || exit;

$queue_counts   = $queue_summary['counts'] ?? array();
$queue_paused   = ! empty( $queue_summary['paused'] );
$alt_format     = $settings['alt_format'] ?? 'webp';
$alt_labels     = array(
	'webp' => __( 'WebP', 'websila-image-compressor' ),
	'avif' => __( 'AVIF', 'websila-image-compressor' ),
	'none' => __( 'هیچ‌کدام', 'websila-image-compressor' ),
);
$alt_label      = $alt_labels[ $alt_format ] ?? $alt_format;
$log_count      = is_array( $logs ) ? count( $logs ) : 0;
$today          = wp_date( 'Y-m-d' );
$today_log_size = 0;
if ( ! empty( $logs ) ) {
	foreach ( $logs as $log_row ) {
		if ( ! empty( $log_row['date'] ) && $log_row['date'] === $today ) {
			$today_log_size = (int) ( $log_row['size'] ?? 0 );
			break;
		}
	}
}
?>
<div class="wrap wsic-wrap">
	<h1><?php esc_html_e( 'Websila Image Compressor', 'websila-image-compressor' ); ?></h1>

	<div class="wsic-grid">
		<div class="wsic-card wsic-stats-card">
			<h2><?php esc_html_e( 'گزارشات فشرده‌سازی', 'websila-image-compressor' ); ?></h2>
			<div class="wsic-stats-grid">
				<div class="wsic-stat">
					<span class="wsic-stat-value"><?php echo esc_html( number_format_i18n( $processed_attachments ) ); ?></span>
					<span class="wsic-stat-label"><?php esc_html_e( 'تصاویر بهینه‌شده', 'websila-image-compressor' ); ?></span>
				</div>
				<div class="wsic-stat">
					<span class="wsic-stat-value"><?php echo esc_html( number_format_i18n( $stats['processed_count'] ) ); ?></span>
					<span class="wsic-stat-label"><?php esc_html_e( 'فایل‌های پردازش‌شده', 'websila-image-compressor' ); ?></span>
				</div>
				<div class="wsic-stat">
					<span class="wsic-stat-value wsic-stat-error"><?php echo esc_html( number_format_i18n( $stats['failed_count'] ) ); ?></span>
					<span class="wsic-stat-label"><?php esc_html_e( 'ناموفق', 'websila-image-compressor' ); ?></span>
				</div>
				<div class="wsic-stat">
					<span class="wsic-stat-value"><?php echo esc_html( WSIC_Statistics::format_bytes( $stats['original_size'] ) ); ?></span>
					<span class="wsic-stat-label"><?php esc_html_e( 'حجم اولیه', 'websila-image-compressor' ); ?></span>
				</div>
				<div class="wsic-stat">
					<span class="wsic-stat-value"><?php echo esc_html( WSIC_Statistics::format_bytes( $stats['final_size'] ) ); ?></span>
					<span class="wsic-stat-label"><?php esc_html_e( 'حجم نهایی', 'websila-image-compressor' ); ?></span>
				</div>
				<div class="wsic-stat">
					<span class="wsic-stat-value wsic-stat-success"><?php echo esc_html( WSIC_Statistics::format_bytes( $stats['saved_size'] ) ); ?></span>
					<span class="wsic-stat-label"><?php esc_html_e( 'فضای ذخیره‌شده', 'websila-image-compressor' ); ?></span>
				</div>
				<div class="wsic-stat">
					<span class="wsic-stat-value wsic-stat-success"><?php echo esc_html( WSIC_Statistics::instance()->get_average_reduction() ); ?>%</span>
					<span class="wsic-stat-label"><?php esc_html_e( 'میانگین کاهش حجم', 'websila-image-compressor' ); ?></span>
				</div>
			</div>
			<p class="wsic-stat-note">
				<?php esc_html_e( '«فایل‌های پردازش‌شده» شامل فایل اصلی و thumbnailهاست؛ «تصاویر بهینه‌شده» تعداد attachmentهای کتابخانه است.', 'websila-image-compressor' ); ?>
			</p>
		</div>

		<div class="wsic-card">
			<h2><?php esc_html_e( 'کتابخانه رسانه', 'websila-image-compressor' ); ?></h2>
			<div class="wsic-stats-grid">
				<div class="wsic-stat">
					<span class="wsic-stat-value"><?php echo esc_html( number_format_i18n( $total_images ) ); ?></span>
					<span class="wsic-stat-label"><?php esc_html_e( 'کل تصاویر', 'websila-image-compressor' ); ?></span>
				</div>
				<div class="wsic-stat">
					<span class="wsic-stat-value wsic-stat-success"><?php echo esc_html( number_format_i18n( $processed_attachments ) ); ?></span>
					<span class="wsic-stat-label"><?php esc_html_e( 'بهینه‌شده', 'websila-image-compressor' ); ?></span>
				</div>
				<div class="wsic-stat">
					<span class="wsic-stat-value"><?php echo esc_html( number_format_i18n( $unprocessed ) ); ?></span>
					<span class="wsic-stat-label"><?php esc_html_e( 'پردازش‌نشده', 'websila-image-compressor' ); ?></span>
				</div>
				<div class="wsic-stat">
					<span class="wsic-stat-value"><?php echo esc_html( number_format_i18n( $webp_count ) ); ?></span>
					<span class="wsic-stat-label"><?php esc_html_e( 'دارای WebP', 'websila-image-compressor' ); ?></span>
				</div>
				<div class="wsic-stat">
					<span class="wsic-stat-value"><?php echo esc_html( number_format_i18n( $avif_count ) ); ?></span>
					<span class="wsic-stat-label"><?php esc_html_e( 'دارای AVIF', 'websila-image-compressor' ); ?></span>
				</div>
			</div>
			<p class="wsic-card-footer">
				<a href="<?php echo esc_url( admin_url( 'upload.php' ) ); ?>"><?php esc_html_e( 'باز کردن Media Library', 'websila-image-compressor' ); ?></a>
			</p>
		</div>

		<div class="wsic-card">
			<h2><?php esc_html_e( 'صف پردازش', 'websila-image-compressor' ); ?></h2>
			<div class="wsic-stats-grid">
				<div class="wsic-stat">
					<span class="wsic-stat-value"><?php echo esc_html( number_format_i18n( $queue_counts['pending'] ?? 0 ) ); ?></span>
					<span class="wsic-stat-label"><?php esc_html_e( 'در انتظار', 'websila-image-compressor' ); ?></span>
				</div>
				<div class="wsic-stat">
					<span class="wsic-stat-value"><?php echo esc_html( number_format_i18n( $queue_counts['processing'] ?? 0 ) ); ?></span>
					<span class="wsic-stat-label"><?php esc_html_e( 'در حال پردازش', 'websila-image-compressor' ); ?></span>
				</div>
				<div class="wsic-stat">
					<span class="wsic-stat-value wsic-stat-success"><?php echo esc_html( number_format_i18n( $queue_counts['completed'] ?? 0 ) ); ?></span>
					<span class="wsic-stat-label"><?php esc_html_e( 'انجام‌شده', 'websila-image-compressor' ); ?></span>
				</div>
				<div class="wsic-stat">
					<span class="wsic-stat-value wsic-stat-error"><?php echo esc_html( number_format_i18n( $queue_counts['failed'] ?? 0 ) ); ?></span>
					<span class="wsic-stat-label"><?php esc_html_e( 'ناموفق', 'websila-image-compressor' ); ?></span>
				</div>
			</div>
			<ul class="wsic-info-list" style="margin-top:16px;">
				<li>
					<span><?php esc_html_e( 'حالت صف', 'websila-image-compressor' ); ?></span>
					<span class="<?php echo ! empty( $queue_summary['enabled'] ) ? 'wsic-badge-success' : 'wsic-badge-info'; ?>">
						<?php echo ! empty( $queue_summary['enabled'] ) ? esc_html__( 'فعال', 'websila-image-compressor' ) : esc_html__( 'غیرفعال', 'websila-image-compressor' ); ?>
					</span>
				</li>
				<li>
					<span><?php esc_html_e( 'وضعیت اجرا', 'websila-image-compressor' ); ?></span>
					<span class="<?php echo $queue_paused ? 'wsic-badge-error' : 'wsic-badge-success'; ?>">
						<?php echo $queue_paused ? esc_html__( 'متوقف', 'websila-image-compressor' ) : esc_html__( 'آماده', 'websila-image-compressor' ); ?>
					</span>
				</li>
				<li>
					<span><?php esc_html_e( 'زمان‌بندی', 'websila-image-compressor' ); ?></span>
					<span class="wsic-badge-info">
						<?php
						if ( ! empty( $queue_summary['schedule_enabled'] ) ) {
							printf(
								/* translators: 1: schedule times, 2: next run */
								esc_html__( 'ساعت %1$s — بعدی: %2$s', 'websila-image-compressor' ),
								esc_html( $queue_summary['schedule_time'] ?? '02:00' ),
								esc_html( ! empty( $queue_summary['next_cron_human'] ) ? $queue_summary['next_cron_human'] : '—' )
							);
						} else {
							esc_html_e( 'غیرفعال', 'websila-image-compressor' );
						}
						?>
					</span>
				</li>
			</ul>
			<p class="wsic-card-footer">
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=wsic-queue' ) ); ?>"><?php esc_html_e( 'مدیریت صف', 'websila-image-compressor' ); ?></a>
			</p>
		</div>

		<div class="wsic-card wsic-batch-card">
			<h2><?php esc_html_e( 'پردازش تصاویر موجود', 'websila-image-compressor' ); ?></h2>
			<p class="wsic-description">
				<?php
				printf(
					/* translators: %d: number of unprocessed images */
					esc_html__( '%d تصویر پردازش‌نشده در کتابخانه رسانه وجود دارد.', 'websila-image-compressor' ),
					(int) $unprocessed
				);
				?>
			</p>

			<div class="wsic-progress-wrap" id="wsic-progress-wrap" style="<?php echo 'idle' === $batch_state['status'] ? 'display:none;' : ''; ?>">
				<div class="wsic-progress-bar">
					<div class="wsic-progress-fill" id="wsic-progress-fill" style="width:0%"></div>
				</div>
				<p class="wsic-progress-text" id="wsic-progress-text">0%</p>
			</div>

			<div class="wsic-batch-actions">
				<button type="button" class="button button-primary" id="wsic-start-batch" <?php disabled( 0 === $unprocessed ); ?>>
					<?php esc_html_e( 'شروع پردازش گروهی', 'websila-image-compressor' ); ?>
				</button>
				<button type="button" class="button" id="wsic-stop-batch" style="display:none;">
					<?php esc_html_e( 'توقف', 'websila-image-compressor' ); ?>
				</button>
			</div>

			<div id="wsic-batch-message" class="wsic-message" style="display:none;"></div>

			<?php if ( ! empty( $queue_summary['enabled'] ) && $unprocessed > 0 ) : ?>
				<p class="wsic-stat-note">
					<?php
					printf(
						/* translators: %s: queue page URL */
						wp_kses(
							__( 'برای پردازش در ساعات کم‌ترافیک، تصاویر را از <a href="%s">صف پردازش</a> زمان‌بندی کنید.', 'websila-image-compressor' ),
							array( 'a' => array( 'href' => array() ) )
						),
						esc_url( admin_url( 'admin.php?page=wsic-queue' ) )
					);
					?>
				</p>
			<?php endif; ?>
		</div>

		<div class="wsic-card">
			<h2><?php esc_html_e( 'پیکربندی فعال', 'websila-image-compressor' ); ?></h2>
			<ul class="wsic-info-list">
				<li>
					<span><?php esc_html_e( 'فرمت جایگزین', 'websila-image-compressor' ); ?></span>
					<span class="wsic-badge-info"><?php echo esc_html( $alt_label ); ?></span>
				</li>
				<li>
					<span><?php esc_html_e( 'سرو فرمت مدرن', 'websila-image-compressor' ); ?></span>
					<span class="<?php echo ! empty( $settings['serve_modern_format'] ) ? 'wsic-badge-success' : 'wsic-badge-info'; ?>">
						<?php echo ! empty( $settings['serve_modern_format'] ) ? esc_html__( 'فعال', 'websila-image-compressor' ) : esc_html__( 'غیرفعال', 'websila-image-compressor' ); ?>
					</span>
				</li>
				<li>
					<span><?php esc_html_e( 'Picture Fallback', 'websila-image-compressor' ); ?></span>
					<span class="<?php echo ! empty( $settings['picture_fallback'] ) ? 'wsic-badge-success' : 'wsic-badge-info'; ?>">
						<?php echo ! empty( $settings['picture_fallback'] ) ? esc_html__( 'فعال', 'websila-image-compressor' ) : esc_html__( 'غیرفعال', 'websila-image-compressor' ); ?>
					</span>
				</li>
				<li>
					<span><?php esc_html_e( 'Resize', 'websila-image-compressor' ); ?></span>
					<span class="wsic-badge-info">
						<?php
						if ( ! empty( $settings['resize_enabled'] ) ) {
							printf(
								/* translators: %d: max width */
								esc_html__( 'فعال — حداکثر عرض %dpx', 'websila-image-compressor' ),
								(int) ( $settings['resize_max_width'] ?? 1920 )
							);
						} else {
							esc_html_e( 'غیرفعال', 'websila-image-compressor' );
						}
						?>
					</span>
				</li>
				<li>
					<span><?php esc_html_e( 'حذف EXIF', 'websila-image-compressor' ); ?></span>
					<span class="<?php echo ! empty( $settings['exif_removal_enabled'] ) ? 'wsic-badge-success' : 'wsic-badge-info'; ?>">
						<?php echo ! empty( $settings['exif_removal_enabled'] ) ? esc_html__( 'فعال', 'websila-image-compressor' ) : esc_html__( 'غیرفعال', 'websila-image-compressor' ); ?>
					</span>
				</li>
				<li>
					<span><?php esc_html_e( 'حذف فایل اصلی', 'websila-image-compressor' ); ?></span>
					<span class="<?php echo ! empty( $settings['delete_original'] ) ? 'wsic-badge-error' : 'wsic-badge-info'; ?>">
						<?php echo ! empty( $settings['delete_original'] ) ? esc_html__( 'فعال', 'websila-image-compressor' ) : esc_html__( 'غیرفعال', 'websila-image-compressor' ); ?>
					</span>
				</li>
				<li>
					<span><?php esc_html_e( 'اندازه Batch', 'websila-image-compressor' ); ?></span>
					<span class="wsic-badge-info"><?php echo esc_html( (int) ( $settings['batch_size'] ?? 10 ) ); ?></span>
				</li>
			</ul>
			<p class="wsic-card-footer">
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=wsic-settings' ) ); ?>"><?php esc_html_e( 'ویرایش تنظیمات', 'websila-image-compressor' ); ?></a>
			</p>
		</div>

		<div class="wsic-card wsic-info-card">
			<h2><?php esc_html_e( 'وضعیت سرور', 'websila-image-compressor' ); ?></h2>
			<ul class="wsic-info-list">
				<li>
					<span><?php esc_html_e( 'WebP', 'websila-image-compressor' ); ?></span>
					<span class="<?php echo $processor->supports_webp() ? 'wsic-badge-success' : 'wsic-badge-error'; ?>">
						<?php echo $processor->supports_webp()
							? esc_html__( 'پشتیبانی می‌شود', 'websila-image-compressor' )
							: esc_html__( 'پشتیبانی نمی‌شود', 'websila-image-compressor' ); ?>
					</span>
				</li>
				<li>
					<span><?php esc_html_e( 'AVIF', 'websila-image-compressor' ); ?></span>
					<span class="<?php echo $processor->supports_avif() ? 'wsic-badge-success' : 'wsic-badge-error'; ?>">
						<?php echo $processor->supports_avif()
							? esc_html__( 'پشتیبانی می‌شود', 'websila-image-compressor' )
							: esc_html__( 'پشتیبانی نمی‌شود', 'websila-image-compressor' ); ?>
					</span>
				</li>
				<li>
					<span><?php esc_html_e( 'Image Editor', 'websila-image-compressor' ); ?></span>
					<span class="wsic-badge-info">
						<?php echo esc_html( $processor->get_active_editor_label() ); ?>
					</span>
				</li>
				<li>
					<span><?php esc_html_e( 'تنظیم موتور', 'websila-image-compressor' ); ?></span>
					<span class="wsic-badge-info">
						<?php
						$editor_pref = $settings['image_editor'] ?? 'auto';
						$editor_labels = array(
							'auto'    => __( 'خودکار', 'websila-image-compressor' ),
							'imagick' => 'Imagick',
							'gd'      => 'GD',
						);
						echo esc_html( $editor_labels[ $editor_pref ] ?? $editor_pref );
						?>
					</span>
				</li>
				<li>
					<span><?php esc_html_e( 'WP-Cron', 'websila-image-compressor' ); ?></span>
					<span class="<?php echo ! empty( $queue_summary['wp_cron_disabled'] ) ? 'wsic-badge-error' : 'wsic-badge-success'; ?>">
						<?php
						echo ! empty( $queue_summary['wp_cron_disabled'] )
							? esc_html__( 'غیرفعال (DISABLE_WP_CRON)', 'websila-image-compressor' )
							: esc_html__( 'فعال', 'websila-image-compressor' );
						?>
					</span>
				</li>
			</ul>
		</div>

		<div class="wsic-card">
			<h2><?php esc_html_e( 'لاگ‌ها', 'websila-image-compressor' ); ?></h2>
			<ul class="wsic-info-list">
				<li>
					<span><?php esc_html_e( 'سیستم لاگ', 'websila-image-compressor' ); ?></span>
					<span class="<?php echo ! empty( $settings['logging_enabled'] ) ? 'wsic-badge-success' : 'wsic-badge-info'; ?>">
						<?php echo ! empty( $settings['logging_enabled'] ) ? esc_html__( 'فعال', 'websila-image-compressor' ) : esc_html__( 'غیرفعال', 'websila-image-compressor' ); ?>
					</span>
				</li>
				<li>
					<span><?php esc_html_e( 'سطح لاگ', 'websila-image-compressor' ); ?></span>
					<span class="wsic-badge-info"><?php echo esc_html( strtoupper( (string) ( $settings['log_level'] ?? 'error' ) ) ); ?></span>
				</li>
				<li>
					<span><?php esc_html_e( 'فایل‌های لاگ', 'websila-image-compressor' ); ?></span>
					<span class="wsic-badge-info"><?php echo esc_html( number_format_i18n( $log_count ) ); ?></span>
				</li>
				<li>
					<span><?php esc_html_e( 'حجم لاگ امروز', 'websila-image-compressor' ); ?></span>
					<span class="wsic-badge-info"><?php echo esc_html( WSIC_Statistics::format_bytes( $today_log_size ) ); ?></span>
				</li>
				<li>
					<span><?php esc_html_e( 'نگهداری', 'websila-image-compressor' ); ?></span>
					<span class="wsic-badge-info">
						<?php
						printf(
							/* translators: %d: retention days */
							esc_html__( '%d روز', 'websila-image-compressor' ),
							(int) ( $settings['log_retention_days'] ?? 14 )
						);
						?>
					</span>
				</li>
			</ul>
			<p class="wsic-card-footer">
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=wsic-logs' ) ); ?>"><?php esc_html_e( 'مشاهده لاگ‌ها', 'websila-image-compressor' ); ?></a>
			</p>
		</div>
	</div>
</div>
