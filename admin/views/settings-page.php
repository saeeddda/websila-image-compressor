<?php
/**
 * Settings page template.
 *
 * @package WebsilaImageCompressor
 * @var array  $settings
 * @var WSIC_Image_Processor $processor
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="wrap wsic-wrap">
	<h1><?php esc_html_e( 'تنظیمات Image Compressor', 'websila-image-compressor' ); ?></h1>

	<form method="post" action="">
		<?php wp_nonce_field( 'wsic_settings_nonce' ); ?>

		<div class="wsic-settings-sections">
			<div class="wsic-card">
				<h2><?php esc_html_e( 'Resize', 'websila-image-compressor' ); ?></h2>
				<table class="form-table">
					<tr>
						<th scope="row"><?php esc_html_e( 'فعال‌سازی', 'websila-image-compressor' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="wsic[resize_enabled]" value="1" <?php checked( $settings['resize_enabled'] ); ?>>
								<?php esc_html_e( 'تغییر اندازه تصاویر بزرگ', 'websila-image-compressor' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'حداکثر عرض', 'websila-image-compressor' ); ?></th>
						<td>
							<input type="number" name="wsic[resize_max_width]" value="<?php echo esc_attr( $settings['resize_max_width'] ); ?>" min="0" class="small-text"> px
							<p class="description"><?php esc_html_e( 'پیش‌فرض: 1920px. مقدار 0 = بدون محدودیت.', 'websila-image-compressor' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'حداکثر ارتفاع', 'websila-image-compressor' ); ?></th>
						<td>
							<input type="number" name="wsic[resize_max_height]" value="<?php echo esc_attr( $settings['resize_max_height'] ); ?>" min="0" class="small-text"> px
							<p class="description"><?php esc_html_e( 'پیش‌فرض: 0 (بدون محدودیت ارتفاع).', 'websila-image-compressor' ); ?></p>
						</td>
					</tr>
				</table>
			</div>

			<div class="wsic-card">
				<h2><?php esc_html_e( 'Compression', 'websila-image-compressor' ); ?></h2>
				<table class="form-table">
					<tr>
						<th scope="row"><?php esc_html_e( 'کیفیت JPEG', 'websila-image-compressor' ); ?></th>
						<td>
							<input type="number" name="wsic[jpeg_quality]" value="<?php echo esc_attr( $settings['jpeg_quality'] ); ?>" min="1" max="100" class="small-text">
							<p class="description"><?php esc_html_e( 'پیش‌فرض: 82', 'websila-image-compressor' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'کیفیت WebP', 'websila-image-compressor' ); ?></th>
						<td>
							<input type="number" name="wsic[webp_quality]" value="<?php echo esc_attr( $settings['webp_quality'] ); ?>" min="1" max="100" class="small-text">
							<p class="description"><?php esc_html_e( 'پیش‌فرض: 82', 'websila-image-compressor' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'کیفیت AVIF', 'websila-image-compressor' ); ?></th>
						<td>
							<input type="number" name="wsic[avif_quality]" value="<?php echo esc_attr( $settings['avif_quality'] ); ?>" min="1" max="100" class="small-text">
							<p class="description"><?php esc_html_e( 'پیش‌فرض: 65 (محدوده 60-70)', 'websila-image-compressor' ); ?></p>
						</td>
					</tr>
				</table>
			</div>

			<div class="wsic-card">
				<h2><?php esc_html_e( 'فرمت‌های خروجی', 'websila-image-compressor' ); ?></h2>
				<table class="form-table">
					<tr>
						<th scope="row"><?php esc_html_e( 'WebP', 'websila-image-compressor' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="wsic[webp_enabled]" value="1" <?php checked( $settings['webp_enabled'] ); ?> <?php disabled( ! $processor->supports_webp() ); ?>>
								<?php esc_html_e( 'تولید نسخه WebP', 'websila-image-compressor' ); ?>
							</label>
							<?php if ( ! $processor->supports_webp() ) : ?>
								<p class="description wsic-warning"><?php esc_html_e( 'سرور از WebP پشتیبانی نمی‌کند.', 'websila-image-compressor' ); ?></p>
							<?php endif; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'AVIF', 'websila-image-compressor' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="wsic[avif_enabled]" value="1" <?php checked( $settings['avif_enabled'] ); ?> <?php disabled( ! $processor->supports_avif() ); ?>>
								<?php esc_html_e( 'تولید نسخه AVIF', 'websila-image-compressor' ); ?>
							</label>
							<?php if ( ! $processor->supports_avif() ) : ?>
								<p class="description wsic-warning"><?php esc_html_e( 'سرور از AVIF پشتیبانی نمی‌کند.', 'websila-image-compressor' ); ?></p>
							<?php endif; ?>
						</td>
					</tr>
				</table>
			</div>

			<div class="wsic-card">
				<h2><?php esc_html_e( 'EXIF', 'websila-image-compressor' ); ?></h2>
				<table class="form-table">
					<tr>
						<th scope="row"><?php esc_html_e( 'حذف EXIF', 'websila-image-compressor' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="wsic[exif_removal_enabled]" value="1" <?php checked( $settings['exif_removal_enabled'] ); ?>>
								<?php esc_html_e( 'حذف اطلاعات EXIF (GPS، دوربین، ISO و ...)', 'websila-image-compressor' ); ?>
							</label>
						</td>
					</tr>
				</table>
			</div>

			<div class="wsic-card">
				<h2><?php esc_html_e( 'مدیریت فایل اصلی', 'websila-image-compressor' ); ?></h2>
				<table class="form-table">
					<tr>
						<th scope="row"><?php esc_html_e( 'حذف فایل اصلی', 'websila-image-compressor' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="wsic[delete_original]" value="1" <?php checked( $settings['delete_original'] ); ?>>
								<?php esc_html_e( 'حذف فایل اصلی پس از تولید WebP', 'websila-image-compressor' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'پیش‌فرض: فایل اصلی حفظ می‌شود.', 'websila-image-compressor' ); ?></p>
						</td>
					</tr>
				</table>
			</div>

			<div class="wsic-card">
				<h2><?php esc_html_e( 'اعتبارسنجی آپلود', 'websila-image-compressor' ); ?></h2>
				<table class="form-table">
					<tr>
						<th scope="row"><?php esc_html_e( 'حداکثر حجم فایل', 'websila-image-compressor' ); ?></th>
						<td>
							<input type="number" name="wsic[max_file_size]" value="<?php echo esc_attr( $settings['max_file_size'] ); ?>" min="1" class="regular-text"> bytes
							<p class="description"><?php esc_html_e( 'پیش‌فرض: 15728640 (15MB)', 'websila-image-compressor' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'حداکثر عرض آپلود', 'websila-image-compressor' ); ?></th>
						<td>
							<input type="number" name="wsic[max_width]" value="<?php echo esc_attr( $settings['max_width'] ); ?>" min="1" class="small-text"> px
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'حداکثر ارتفاع آپلود', 'websila-image-compressor' ); ?></th>
						<td>
							<input type="number" name="wsic[max_height]" value="<?php echo esc_attr( $settings['max_height'] ); ?>" min="1" class="small-text"> px
						</td>
					</tr>
				</table>
			</div>

			<div class="wsic-card">
				<h2><?php esc_html_e( 'پردازش گروهی', 'websila-image-compressor' ); ?></h2>
				<table class="form-table">
					<tr>
						<th scope="row"><?php esc_html_e( 'تعداد در هر Batch', 'websila-image-compressor' ); ?></th>
						<td>
							<input type="number" name="wsic[batch_size]" value="<?php echo esc_attr( $settings['batch_size'] ); ?>" min="1" max="50" class="small-text">
							<p class="description"><?php esc_html_e( 'پیش‌فرض: 10', 'websila-image-compressor' ); ?></p>
						</td>
					</tr>
				</table>
			</div>
		</div>

		<p class="submit">
			<input type="submit" name="wsic_save_settings" class="button button-primary" value="<?php esc_attr_e( 'ذخیره تنظیمات', 'websila-image-compressor' ); ?>">
		</p>
	</form>
</div>
