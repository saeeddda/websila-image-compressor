<?php
/**
 * Logs page template.
 *
 * @package WebsilaImageCompressor
 * @var array  $logs
 * @var string $selected
 * @var array  $entries
 * @var array  $settings
 * @var WSIC_Logger $logger
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="wrap wsic-wrap">
	<h1><?php esc_html_e( 'لاگ‌های فشرده ساز وبسیلا', 'websila-image-compressor' ); ?></h1>

	<p class="description">
		<?php
		printf(
			/* translators: 1: enabled/disabled, 2: log level, 3: retention days */
			esc_html__( 'وضعیت: %1$s | سطح: %2$s | نگهداری: %3$d روز', 'websila-image-compressor' ),
			! empty( $settings['logging_enabled'] ) ? esc_html__( 'فعال', 'websila-image-compressor' ) : esc_html__( 'غیرفعال', 'websila-image-compressor' ),
			esc_html( strtoupper( $settings['log_level'] ?? 'error' ) ),
			(int) ( $settings['log_retention_days'] ?? 14 )
		);
		?>
		—
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=wsic-settings' ) ); ?>">
			<?php esc_html_e( 'تنظیمات لاگ', 'websila-image-compressor' ); ?>
		</a>
	</p>

	<div class="wsic-grid">
		<div class="wsic-card">
			<h2><?php esc_html_e( 'فایل‌های لاگ روزانه', 'websila-image-compressor' ); ?></h2>

			<?php if ( empty( $logs ) ) : ?>
				<p><?php esc_html_e( 'هنوز لاگی ثبت نشده است.', 'websila-image-compressor' ); ?></p>
			<?php else : ?>
				<ul class="wsic-log-files">
					<?php foreach ( $logs as $log ) : ?>
						<li class="<?php echo $selected === $log['date'] ? 'is-active' : ''; ?>">
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=wsic-logs&log_date=' . rawurlencode( $log['date'] ) ) ); ?>">
								<strong><?php echo esc_html( $log['date'] ); ?></strong>
								<span><?php echo esc_html( size_format( $log['size'] ) ); ?></span>
							</a>
							<form method="post" class="wsic-inline-form" onsubmit="return confirm('<?php echo esc_js( __( 'این لاگ حذف شود؟', 'websila-image-compressor' ) ); ?>');">
								<?php wp_nonce_field( 'wsic_logs_nonce' ); ?>
								<input type="hidden" name="wsic_log_action" value="delete">
								<input type="hidden" name="log_date" value="<?php echo esc_attr( $log['date'] ); ?>">
								<button type="submit" class="button-link-delete"><?php esc_html_e( 'حذف', 'websila-image-compressor' ); ?></button>
							</form>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>

			<form method="post" class="wsic-log-actions">
				<?php wp_nonce_field( 'wsic_logs_nonce' ); ?>
				<button type="submit" name="wsic_log_action" value="cleanup" class="button">
					<?php esc_html_e( 'پاک‌سازی لاگ‌های منقضی', 'websila-image-compressor' ); ?>
				</button>
				<button type="submit" name="wsic_log_action" value="clear_all" class="button button-link-delete" onclick="return confirm('<?php echo esc_js( __( 'همه لاگ‌ها حذف شوند؟', 'websila-image-compressor' ) ); ?>');">
					<?php esc_html_e( 'حذف همه لاگ‌ها', 'websila-image-compressor' ); ?>
				</button>
			</form>
		</div>

		<div class="wsic-card wsic-log-viewer">
			<h2>
				<?php
				if ( $selected ) {
					printf(
						/* translators: %s: date */
						esc_html__( 'جزئیات لاگ — %s', 'websila-image-compressor' ),
						esc_html( $selected )
					);
				} else {
					esc_html_e( 'جزئیات لاگ', 'websila-image-compressor' );
				}
				?>
			</h2>

			<?php if ( empty( $entries ) ) : ?>
				<p><?php esc_html_e( 'موردی برای نمایش نیست.', 'websila-image-compressor' ); ?></p>
			<?php else : ?>
				<div class="wsic-log-entries">
					<?php foreach ( array_reverse( $entries ) as $entry ) : ?>
						<?php
						$level_class = 'wsic-log-' . strtolower( $entry['level'] ?? 'info' );
						?>
						<details class="wsic-log-entry <?php echo esc_attr( $level_class ); ?>">
							<summary>
								<span class="wsic-log-level"><?php echo esc_html( $entry['level'] ?? '' ); ?></span>
								<span class="wsic-log-time"><?php echo esc_html( $entry['timestamp'] ?? '' ); ?></span>
								<span class="wsic-log-title"><?php echo esc_html( $entry['title'] ?? '' ); ?></span>
								<span class="wsic-log-msg"><?php echo esc_html( wp_html_excerpt( $entry['message'] ?? '', 120, '…' ) ); ?></span>
							</summary>
							<div class="wsic-log-detail">
								<p><strong><?php esc_html_e( 'پیام:', 'websila-image-compressor' ); ?></strong> <?php echo esc_html( $entry['message'] ?? '' ); ?></p>
								<?php if ( ! empty( $entry['exception'] ) && is_array( $entry['exception'] ) ) : ?>
									<p><strong><?php esc_html_e( 'Exception:', 'websila-image-compressor' ); ?></strong> <?php echo esc_html( $entry['exception']['class'] ?? '' ); ?></p>
									<p><strong><?php esc_html_e( 'کد:', 'websila-image-compressor' ); ?></strong> <?php echo esc_html( (string) ( $entry['exception']['code'] ?? '' ) ); ?></p>
									<p><strong><?php esc_html_e( 'فایل:', 'websila-image-compressor' ); ?></strong> <?php echo esc_html( ( $entry['exception']['file'] ?? '' ) . ':' . ( $entry['exception']['line'] ?? '' ) ); ?></p>
									<?php if ( ! empty( $entry['exception']['trace'] ) ) : ?>
										<pre class="wsic-log-trace"><?php echo esc_html( $entry['exception']['trace'] ); ?></pre>
									<?php endif; ?>
								<?php endif; ?>
								<?php if ( ! empty( $entry['context'] ) ) : ?>
									<pre class="wsic-log-context"><?php echo esc_html( wp_json_encode( $entry['context'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) ); ?></pre>
								<?php endif; ?>
							</div>
						</details>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
		</div>
	</div>
</div>
