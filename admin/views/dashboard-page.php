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
 * @var array  $batch_failures
 * @var array|null $thumbnail_pending
 * @var int    $duplicate_count
 * @var string $background_label
 */

defined( 'ABSPATH' ) || exit;

$saved_bytes    = (int) ( $stats['saved_size'] ?? 0 );
$reduction_pct  = WSIC_Statistics::instance()->get_average_reduction();
$media_progress = $total_images > 0 ? min( 100, (int) round( ( $processed_attachments / $total_images ) * 100 ) ) : 0;
?>
<div class="wrap wsic-wrap wsic-dashboard">
	<header class="wsic-dash-hero">
		<div class="wsic-dash-hero__content">
			<p class="wsic-dash-hero__eyebrow"><?php esc_html_e( 'داشبورد فشرده‌سازی تصاویر', 'websila-image-compressor' ); ?></p>
			<h1><?php esc_html_e( 'Websila Image Compressor', 'websila-image-compressor' ); ?></h1>
			<p class="wsic-dash-hero__lead">
				<?php esc_html_e( 'نمای کلی عملکرد بهینه‌سازی تصاویر کتابخانه رسانه.', 'websila-image-compressor' ); ?>
			</p>
		</div>
		<div class="wsic-dash-hero__highlights">
			<div class="wsic-dash-highlight wsic-dash-highlight--success">
				<span class="wsic-dash-highlight__value"><?php echo esc_html( WSIC_Statistics::format_bytes( $saved_bytes ) ); ?></span>
				<span class="wsic-dash-highlight__label"><?php esc_html_e( 'فضای ذخیره‌شده', 'websila-image-compressor' ); ?></span>
			</div>
			<div class="wsic-dash-highlight wsic-dash-highlight--accent">
				<span class="wsic-dash-highlight__value"><?php echo esc_html( $reduction_pct ); ?>%</span>
				<span class="wsic-dash-highlight__label"><?php esc_html_e( 'میانگین کاهش حجم', 'websila-image-compressor' ); ?></span>
			</div>
			<div class="wsic-dash-highlight">
				<span class="wsic-dash-highlight__value"><?php echo esc_html( number_format_i18n( $unprocessed ) ); ?></span>
				<span class="wsic-dash-highlight__label"><?php esc_html_e( 'در انتظار پردازش', 'websila-image-compressor' ); ?></span>
			</div>
		</div>
	</header>

	<section class="wsic-dash-panel wsic-dash-panel--stats">
		<div class="wsic-dash-panel__head">
			<h2><?php esc_html_e( 'گزارشات فشرده‌سازی', 'websila-image-compressor' ); ?></h2>
		</div>
		<div class="wsic-dash-kpi-grid">
			<article class="wsic-dash-kpi">
				<span class="wsic-dash-kpi__value"><?php echo esc_html( number_format_i18n( $processed_attachments ) ); ?></span>
				<span class="wsic-dash-kpi__label"><?php esc_html_e( 'تصاویر بهینه‌شده', 'websila-image-compressor' ); ?></span>
			</article>
			<article class="wsic-dash-kpi">
				<span class="wsic-dash-kpi__value"><?php echo esc_html( number_format_i18n( $stats['processed_count'] ) ); ?></span>
				<span class="wsic-dash-kpi__label"><?php esc_html_e( 'فایل‌های پردازش‌شده', 'websila-image-compressor' ); ?></span>
			</article>
			<article class="wsic-dash-kpi wsic-dash-kpi--error">
				<span class="wsic-dash-kpi__value"><?php echo esc_html( number_format_i18n( $stats['failed_count'] ) ); ?></span>
				<span class="wsic-dash-kpi__label"><?php esc_html_e( 'ناموفق', 'websila-image-compressor' ); ?></span>
			</article>
			<article class="wsic-dash-kpi">
				<span class="wsic-dash-kpi__value"><?php echo esc_html( WSIC_Statistics::format_bytes( $stats['original_size'] ) ); ?></span>
				<span class="wsic-dash-kpi__label"><?php esc_html_e( 'حجم اولیه', 'websila-image-compressor' ); ?></span>
			</article>
			<article class="wsic-dash-kpi">
				<span class="wsic-dash-kpi__value"><?php echo esc_html( WSIC_Statistics::format_bytes( $stats['final_size'] ) ); ?></span>
				<span class="wsic-dash-kpi__label"><?php esc_html_e( 'حجم نهایی', 'websila-image-compressor' ); ?></span>
			</article>
		</div>
		<p class="wsic-dash-note">
			<?php esc_html_e( '«فایل‌های پردازش‌شده» شامل فایل اصلی و thumbnailهاست؛ «تصاویر بهینه‌شده» تعداد attachmentهای کتابخانه است.', 'websila-image-compressor' ); ?>
		</p>
	</section>

	<div class="wsic-dash-split">
		<section class="wsic-dash-panel wsic-dash-panel--library">
			<div class="wsic-dash-panel__head">
				<h2><?php esc_html_e( 'کتابخانه رسانه', 'websila-image-compressor' ); ?></h2>
				<a class="wsic-dash-link" href="<?php echo esc_url( admin_url( 'upload.php' ) ); ?>">
					<?php esc_html_e( 'باز کردن Media Library', 'websila-image-compressor' ); ?>
				</a>
			</div>

			<div class="wsic-dash-progress-meta">
				<span><?php esc_html_e( 'پیشرفت بهینه‌سازی', 'websila-image-compressor' ); ?></span>
				<strong><?php echo esc_html( $media_progress ); ?>%</strong>
			</div>
			<div class="wsic-dash-progress-bar" role="progressbar" aria-valuenow="<?php echo esc_attr( $media_progress ); ?>" aria-valuemin="0" aria-valuemax="100">
				<span class="wsic-dash-progress-bar__fill" style="width:<?php echo esc_attr( $media_progress ); ?>%"></span>
			</div>

			<div class="wsic-dash-library-grid">
				<div class="wsic-dash-library-item">
					<span class="wsic-dash-library-item__value"><?php echo esc_html( number_format_i18n( $total_images ) ); ?></span>
					<span class="wsic-dash-library-item__label"><?php esc_html_e( 'کل تصاویر', 'websila-image-compressor' ); ?></span>
				</div>
				<div class="wsic-dash-library-item wsic-dash-library-item--success">
					<span class="wsic-dash-library-item__value"><?php echo esc_html( number_format_i18n( $processed_attachments ) ); ?></span>
					<span class="wsic-dash-library-item__label"><?php esc_html_e( 'بهینه‌شده', 'websila-image-compressor' ); ?></span>
				</div>
				<div class="wsic-dash-library-item wsic-dash-library-item--warn">
					<span class="wsic-dash-library-item__value"><?php echo esc_html( number_format_i18n( $unprocessed ) ); ?></span>
					<span class="wsic-dash-library-item__label"><?php esc_html_e( 'پردازش‌نشده', 'websila-image-compressor' ); ?></span>
				</div>
				<div class="wsic-dash-library-item">
					<span class="wsic-dash-library-item__value"><?php echo esc_html( number_format_i18n( $webp_count ) ); ?></span>
					<span class="wsic-dash-library-item__label"><?php esc_html_e( 'دارای WebP', 'websila-image-compressor' ); ?></span>
				</div>
				<div class="wsic-dash-library-item">
					<span class="wsic-dash-library-item__value"><?php echo esc_html( number_format_i18n( $avif_count ) ); ?></span>
					<span class="wsic-dash-library-item__label"><?php esc_html_e( 'دارای AVIF', 'websila-image-compressor' ); ?></span>
				</div>
			</div>
		</section>

		<section class="wsic-dash-panel wsic-dash-panel--batch">
			<div class="wsic-dash-panel__head">
				<h2><?php esc_html_e( 'پردازش تصاویر موجود', 'websila-image-compressor' ); ?></h2>
			</div>

			<p class="wsic-dash-batch-lead">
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

			<div class="wsic-batch-actions wsic-dash-batch-actions">
				<button type="button" class="button button-primary button-hero" id="wsic-start-batch" <?php disabled( 0 === $unprocessed ); ?>>
					<?php esc_html_e( 'شروع پردازش گروهی', 'websila-image-compressor' ); ?>
				</button>
				<button type="button" class="button" id="wsic-stop-batch" style="display:none;">
					<?php esc_html_e( 'توقف', 'websila-image-compressor' ); ?>
				</button>
			</div>

			<div id="wsic-batch-message" class="wsic-message" style="display:none;"></div>

			<?php if ( ! empty( $queue_summary['enabled'] ) && $unprocessed > 0 ) : ?>
				<p class="wsic-dash-note">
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
		</section>
	</div>

	<?php if ( ! empty( $thumbnail_pending ) ) : ?>
	<section class="wsic-dash-panel wsic-dash-panel--notice">
		<div class="wsic-dash-panel__head">
			<h2><?php esc_html_e( 'اندازه‌های تصویر تغییر کرده‌اند', 'websila-image-compressor' ); ?></h2>
		</div>
		<p>
			<?php
			printf(
				/* translators: %d: attachment count */
				esc_html__( 'قالب یا افزونه جدیدی اندازه‌های thumbnail جدیدی ثبت کرده است. %d تصویر ممکن است نیاز به بازسازی thumbnail داشته باشند.', 'websila-image-compressor' ),
				(int) ( $thumbnail_pending['count'] ?? 0 )
			);
			?>
		</p>
		<div class="wsic-batch-actions">
			<button type="button" class="button button-primary" id="wsic-regen-thumbnails">
				<?php esc_html_e( 'بازسازی thumbnailها', 'websila-image-compressor' ); ?>
			</button>
		</div>
		<div class="wsic-progress-wrap" id="wsic-regen-progress-wrap" style="display:none;">
			<div class="wsic-progress-bar">
				<div class="wsic-progress-fill" id="wsic-regen-progress-fill" style="width:0%"></div>
			</div>
			<p class="wsic-progress-text" id="wsic-regen-progress-text">0%</p>
		</div>
		<div id="wsic-regen-message" class="wsic-message" style="display:none;"></div>
	</section>
	<?php endif; ?>

	<?php if ( ! empty( $batch_failures ) ) : ?>
	<section class="wsic-dash-panel wsic-dash-panel--failures">
		<div class="wsic-dash-panel__head">
			<h2><?php esc_html_e( 'خطاهای پردازش گروهی', 'websila-image-compressor' ); ?></h2>
			<button type="button" class="button button-small" id="wsic-clear-batch-failures">
				<?php esc_html_e( 'پاک کردن', 'websila-image-compressor' ); ?>
			</button>
		</div>
		<table class="wp-list-table widefat fixed striped wsic-failures-table">
			<thead>
				<tr>
					<th><?php esc_html_e( 'تصویر', 'websila-image-compressor' ); ?></th>
					<th><?php esc_html_e( 'پیام خطا', 'websila-image-compressor' ); ?></th>
					<th><?php esc_html_e( 'زمان', 'websila-image-compressor' ); ?></th>
				</tr>
			</thead>
			<tbody id="wsic-batch-failures-tbody">
				<?php foreach ( array_slice( $batch_failures, 0, 20 ) as $failure ) : ?>
				<tr>
					<td>
						<?php if ( ! empty( $failure['edit_link'] ) ) : ?>
							<a href="<?php echo esc_url( $failure['edit_link'] ); ?>"><?php echo esc_html( $failure['title'] ?? '' ); ?></a>
						<?php else : ?>
							<?php echo esc_html( $failure['title'] ?? '' ); ?>
						<?php endif; ?>
					</td>
					<td class="wsic-queue-error"><?php echo esc_html( $failure['message'] ?? '' ); ?></td>
					<td><?php echo esc_html( ! empty( $failure['time'] ) ? wp_date( 'Y-m-d H:i', $failure['time'] ) : '' ); ?></td>
				</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</section>
	<?php endif; ?>

	<?php if ( WSIC_Settings::instance()->get( 'duplicate_detection_enabled' ) ) : ?>
	<section class="wsic-dash-panel wsic-dash-panel--duplicates">
		<div class="wsic-dash-panel__head">
			<h2><?php esc_html_e( 'تصاویر تکراری', 'websila-image-compressor' ); ?></h2>
			<span class="wsic-badge-info"><?php echo esc_html( number_format_i18n( $duplicate_count ) ); ?></span>
		</div>
		<p class="wsic-description"><?php esc_html_e( 'تصاویری که محتوای یکسانی دارند (بر اساس هش فایل).', 'websila-image-compressor' ); ?></p>
		<div class="wsic-batch-actions">
			<button type="button" class="button" id="wsic-scan-duplicates"><?php esc_html_e( 'اسکن کتابخانه', 'websila-image-compressor' ); ?></button>
		</div>
		<div class="wsic-progress-wrap" id="wsic-dup-progress-wrap" style="display:none;">
			<div class="wsic-progress-bar">
				<div class="wsic-progress-fill" id="wsic-dup-progress-fill" style="width:0%"></div>
			</div>
			<p class="wsic-progress-text" id="wsic-dup-progress-text">0%</p>
		</div>
		<div id="wsic-duplicates-list"></div>
	</section>
	<?php endif; ?>
</div>
