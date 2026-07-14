<?php
/**
 * Dashboard page template.
 *
 * @package WebsilaImageCompressor
 * @var array  $stats
 * @var array  $batch_state
 * @var int    $unprocessed
 * @var WSIC_Image_Processor $processor
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="wrap wsic-wrap">
	<h1><?php esc_html_e( 'Websila Image Compressor', 'websila-image-compressor' ); ?></h1>

	<div class="wsic-grid">
		<div class="wsic-card wsic-stats-card">
			<h2><?php esc_html_e( 'گزارشات', 'websila-image-compressor' ); ?></h2>
			<div class="wsic-stats-grid">
				<div class="wsic-stat">
					<span class="wsic-stat-value"><?php echo esc_html( number_format_i18n( $stats['processed_count'] ) ); ?></span>
					<span class="wsic-stat-label"><?php esc_html_e( 'تصاویر پردازش‌شده', 'websila-image-compressor' ); ?></span>
				</div>
				<div class="wsic-stat">
					<span class="wsic-stat-value wsic-stat-error"><?php echo esc_html( number_format_i18n( $stats['failed_count'] ) ); ?></span>
					<span class="wsic-stat-label"><?php esc_html_e( 'تصاویر ناموفق', 'websila-image-compressor' ); ?></span>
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
						<?php
						$editor = _wp_image_editor_choose();
						echo esc_html( $editor ? $editor : __( 'نامشخص', 'websila-image-compressor' ) );
						?>
					</span>
				</li>
			</ul>
		</div>
	</div>
</div>
