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
				<h2><?php esc_html_e( 'Image Editor', 'websila-image-compressor' ); ?></h2>
				<table class="form-table">
					<tr>
						<th scope="row"><?php esc_html_e( 'موتور پردازش تصویر', 'websila-image-compressor' ); ?></th>
						<td>
							<?php
							$editor_value      = $settings['image_editor'] ?? 'auto';
							$best_editor       = $processor->detect_best_editor();
							$imagick_available = class_exists( 'WP_Image_Editor_Imagick' ) && WP_Image_Editor_Imagick::test();
							$gd_available      = class_exists( 'WP_Image_Editor_GD' ) && WP_Image_Editor_GD::test();
							?>
							<select name="wsic[image_editor]">
								<option value="auto" <?php selected( $editor_value, 'auto' ); ?>>
									<?php
									printf(
										/* translators: %s: detected editor */
										esc_html__( 'خودکار — بهترین گزینه (%s)', 'websila-image-compressor' ),
										esc_html( strtoupper( $best_editor ) )
									);
									?>
								</option>
								<option value="imagick" <?php selected( $editor_value, 'imagick' ); ?> <?php disabled( ! $imagick_available ); ?>>
									Imagick<?php echo $imagick_available ? '' : ' (' . esc_html__( 'در دسترس نیست', 'websila-image-compressor' ) . ')'; ?>
								</option>
								<option value="gd" <?php selected( $editor_value, 'gd' ); ?> <?php disabled( ! $gd_available ); ?>>
									GD<?php echo $gd_available ? '' : ' (' . esc_html__( 'در دسترس نیست', 'websila-image-compressor' ) . ')'; ?>
								</option>
							</select>
							<p class="description">
								<?php esc_html_e( 'در حالت خودکار، سیستم بهترین موتور موجود را انتخاب می‌کند. Imagick معمولاً کیفیت و سازگاری بهتری دارد.', 'websila-image-compressor' ); ?>
							</p>
							<p class="description">
								<?php
								printf(
									/* translators: %s: active editor label */
									esc_html__( 'موتور فعال فعلی: %s', 'websila-image-compressor' ),
									'<strong>' . esc_html( $processor->get_active_editor_label() ) . '</strong>'
								);
								?>
							</p>
						</td>
					</tr>
				</table>
			</div>

			<div class="wsic-card">
				<h2><?php esc_html_e( 'سیستم لاگ', 'websila-image-compressor' ); ?></h2>
				<table class="form-table">
					<tr>
						<th scope="row"><?php esc_html_e( 'فعال‌سازی لاگ', 'websila-image-compressor' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="wsic[logging_enabled]" value="1" <?php checked( ! empty( $settings['logging_enabled'] ) ); ?>>
								<?php esc_html_e( 'ثبت خطاها و رویدادها در فایل لاگ روزانه', 'websila-image-compressor' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'سطح لاگ', 'websila-image-compressor' ); ?></th>
						<td>
							<?php $log_level = $settings['log_level'] ?? 'error'; ?>
							<select name="wsic[log_level]">
								<option value="error" <?php selected( $log_level, 'error' ); ?>><?php esc_html_e( 'فقط Error', 'websila-image-compressor' ); ?></option>
								<option value="warning" <?php selected( $log_level, 'warning' ); ?>><?php esc_html_e( 'Warning و بالاتر', 'websila-image-compressor' ); ?></option>
								<option value="info" <?php selected( $log_level, 'info' ); ?>><?php esc_html_e( 'Info و بالاتر', 'websila-image-compressor' ); ?></option>
								<option value="debug" <?php selected( $log_level, 'debug' ); ?>><?php esc_html_e( 'همه (Debug)', 'websila-image-compressor' ); ?></option>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'نگهداری لاگ (روز)', 'websila-image-compressor' ); ?></th>
						<td>
							<input type="number" name="wsic[log_retention_days]" value="<?php echo esc_attr( $settings['log_retention_days'] ?? 14 ); ?>" min="1" max="365" class="small-text">
							<p class="description"><?php esc_html_e( 'لاگ‌های قدیمی‌تر به‌صورت خودکار حذف می‌شوند. پیش‌فرض: ۱۴ روز.', 'websila-image-compressor' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Stack Trace', 'websila-image-compressor' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="wsic[log_include_trace]" value="1" <?php checked( ! empty( $settings['log_include_trace'] ) ); ?>>
								<?php esc_html_e( 'ذخیره stack trace در لاگ Exceptionها', 'websila-image-compressor' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'مشاهده لاگ‌ها', 'websila-image-compressor' ); ?></th>
						<td>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=wsic-logs' ) ); ?>" class="button">
								<?php esc_html_e( 'صفحه لاگ‌ها', 'websila-image-compressor' ); ?>
							</a>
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
