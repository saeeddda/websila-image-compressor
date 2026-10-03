<?php
/**
 * Duplicates scan page template.
 *
 * @package WebsilaImageCompressor
 * @var array                      $stored
 * @var WSIC_Duplicates_List_Table $list_table
 * @var string                     $notice
 */

defined( 'ABSPATH' ) || exit;

$last_scan = ! empty( $stored['last_scan'] ) ? (int) $stored['last_scan'] : 0;
$count     = (int) ( $stored['count'] ?? 0 );
?>
<div class="wrap wsic-wrap full-width wsic-duplicates-page">
	<h1><?php esc_html_e( 'اسکن تصاویر تکراری', 'websila-image-compressor' ); ?></h1>

	<?php if ( ! empty( $notice ) ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php echo esc_html( $notice ); ?></p></div>
	<?php endif; ?>

	<div class="wsic-card" style="margin-bottom:20px;">
		<p class="description">
			<?php esc_html_e( 'تصاویر کتابخانه رسانه بر اساس هش محتوای فایل (SHA-256) اسکن می‌شوند. نتیجه اسکن ذخیره می‌شود تا پس از بستن صفحه هم قابل مشاهده باشد.', 'websila-image-compressor' ); ?>
		</p>

		<div class="wsic-batch-actions" style="margin-top:12px;">
			<button type="button" class="button button-primary" id="wsic-scan-duplicates">
				<?php esc_html_e( 'شروع اسکن', 'websila-image-compressor' ); ?>
			</button>
			<button type="button" class="button" id="wsic-clear-duplicates" <?php disabled( 0 === $count && ! $last_scan ); ?>>
				<?php esc_html_e( 'پاک کردن لیست ذخیره‌شده', 'websila-image-compressor' ); ?>
			</button>
		</div>

		<div class="wsic-progress-wrap" id="wsic-dup-progress-wrap" style="display:none;margin-top:16px;">
			<div class="wsic-progress-bar">
				<div class="wsic-progress-fill" id="wsic-dup-progress-fill" style="width:0%"></div>
			</div>
			<p class="wsic-progress-text" id="wsic-dup-progress-text">0%</p>
		</div>

		<div id="wsic-dup-message" class="wsic-message" style="display:none;"></div>

		<p class="wsic-description" style="margin-top:14px;">
			<?php if ( $last_scan ) : ?>
				<?php
				printf(
					/* translators: 1: formatted datetime, 2: duplicate count */
					esc_html__( 'آخرین اسکن: %1$s — %2$s تصویر تکراری یافت شد.', 'websila-image-compressor' ),
					esc_html( wp_date( 'Y-m-d H:i', $last_scan ) ),
					esc_html( number_format_i18n( $count ) )
				);
				?>
			<?php else : ?>
				<?php esc_html_e( 'هنوز اسکنی انجام نشده است.', 'websila-image-compressor' ); ?>
			<?php endif; ?>
		</p>
	</div>

	<form method="post" id="wsic-duplicates-form">
		<input type="hidden" name="page" value="wsic-duplicates" />
		<?php
		$list_table->prepare_items();
		$list_table->display();
		?>
	</form>
</div>
