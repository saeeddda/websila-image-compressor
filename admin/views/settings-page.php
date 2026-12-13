<?php
/**
 * Settings page template.
 *
 * @package WebsilaImageCompressor
 * @var array  $settings
 * @var WSIC_Image_Processor $processor
 */

defined( 'ABSPATH' ) || exit;

$alt_format       = $settings['alt_format'] ?? 'webp';
$max_file_size_mb = max( 1, (int) round( (int) ( $settings['max_file_size'] ?? 15 * 1024 * 1024 ) / ( 1024 * 1024 ) ) );

$settings_tabs = array(
	'general'  => __( 'عمومی', 'websila-image-compressor' ),
	'format'   => __( 'فرمت و نمایش', 'websila-image-compressor' ),
	'files'    => __( 'فایل‌ها', 'websila-image-compressor' ),
	'queue'    => __( 'صف و پردازش', 'websila-image-compressor' ),
	'advanced' => __( 'پیشرفته', 'websila-image-compressor' ),
);
?>
<div class="wrap wsic-wrap wsic-wrap--settings">
	<h1><?php esc_html_e( 'تنظیمات فشرده ساز وبسیلا', 'websila-image-compressor' ); ?></h1>

	<nav class="wsic-settings-tabs" role="tablist" aria-label="<?php esc_attr_e( 'بخش‌های تنظیمات', 'websila-image-compressor' ); ?>">
		<?php
		$is_first_tab = true;
		foreach ( $settings_tabs as $tab_id => $tab_label ) :
			?>
			<button
				type="button"
				class="wsic-settings-tab<?php echo $is_first_tab ? ' is-active' : ''; ?>"
				role="tab"
				id="wsic-tab-<?php echo esc_attr( $tab_id ); ?>"
				data-tab="<?php echo esc_attr( $tab_id ); ?>"
				aria-controls="wsic-panel-<?php echo esc_attr( $tab_id ); ?>"
				aria-selected="<?php echo $is_first_tab ? 'true' : 'false'; ?>"
				tabindex="<?php echo $is_first_tab ? '0' : '-1'; ?>"
			>
				<?php echo esc_html( $tab_label ); ?>
			</button>
			<?php
			$is_first_tab = false;
		endforeach;
		?>
	</nav>

	<form id="wsic-settings-form" class="wsic-settings-form" method="post" action="" novalidate>
		<?php wp_nonce_field( 'wsic_settings_nonce' ); ?>

		<div id="wsic-panel-general" class="wsic-settings-panel is-active" role="tabpanel" aria-labelledby="wsic-tab-general">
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
				<h2><?php esc_html_e( 'تبدیل PNG به JPEG', 'websila-image-compressor' ); ?></h2>
				<table class="form-table">
					<tr>
						<th scope="row"><?php esc_html_e( 'فعال‌سازی', 'websila-image-compressor' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="wsic[png_to_jpeg_enabled]" value="1" <?php checked( ! empty( $settings['png_to_jpeg_enabled'] ) ); ?>>
								<?php esc_html_e( 'تبدیل PNG بدون شفافیت به JPEG', 'websila-image-compressor' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'PNGهایی که کانال آلفا (شفافیت) ندارند به JPEG تبدیل می‌شوند تا حجم کمتر شود.', 'websila-image-compressor' ); ?></p>
						</td>
					</tr>
				</table>
			</div>
		</div>

		<div id="wsic-panel-format" class="wsic-settings-panel" role="tabpanel" aria-labelledby="wsic-tab-format" hidden>
			<div class="wsic-card">
				<h2><?php esc_html_e( 'فرمت جایگزین', 'websila-image-compressor' ); ?></h2>
				<table class="form-table">
					<tr>
						<th scope="row"><?php esc_html_e( 'تولید فرمت', 'websila-image-compressor' ); ?></th>
						<td>
							<fieldset>
								<label style="display:block;margin-bottom:6px;">
									<input type="radio" name="wsic[alt_format]" value="webp" <?php checked( $alt_format, 'webp' ); ?> <?php disabled( ! $processor->supports_webp() ); ?>>
									<?php esc_html_e( 'WebP (پیشنهادی)', 'websila-image-compressor' ); ?>
								</label>
								<label style="display:block;margin-bottom:6px;">
									<input type="radio" name="wsic[alt_format]" value="avif" <?php checked( $alt_format, 'avif' ); ?> <?php disabled( ! $processor->supports_avif() ); ?>>
									<?php esc_html_e( 'AVIF', 'websila-image-compressor' ); ?>
								</label>
								<label style="display:block;">
									<input type="radio" name="wsic[alt_format]" value="none" <?php checked( $alt_format, 'none' ); ?>>
									<?php esc_html_e( 'بدون فرمت جایگزین — فقط فشرده‌سازی فایل اصلی', 'websila-image-compressor' ); ?>
								</label>
							</fieldset>
							<p class="description"><?php esc_html_e( 'فقط یکی از فرمت‌ها تولید می‌شود. پیش‌فرض: WebP.', 'websila-image-compressor' ); ?></p>
							<?php if ( ! $processor->supports_webp() ) : ?>
								<p class="description wsic-warning"><?php esc_html_e( 'سرور از WebP پشتیبانی نمی‌کند.', 'websila-image-compressor' ); ?></p>
							<?php endif; ?>
							<?php if ( ! $processor->supports_avif() ) : ?>
								<p class="description wsic-warning"><?php esc_html_e( 'سرور از AVIF پشتیبانی نمی‌کند.', 'websila-image-compressor' ); ?></p>
							<?php endif; ?>
						</td>
					</tr>
				</table>
			</div>

			<div class="wsic-card">
				<h2><?php esc_html_e( 'نمایش در سایت', 'websila-image-compressor' ); ?></h2>
				<table class="form-table">
					<tr>
						<th scope="row"><?php esc_html_e( 'سرو فرمت مدرن', 'websila-image-compressor' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="wsic[serve_modern_format]" value="1" <?php checked( ! empty( $settings['serve_modern_format'] ) ); ?>>
								<?php esc_html_e( 'نمایش خودکار تصاویر با فرمت انتخاب‌شده (WebP یا AVIF) در سایت', 'websila-image-compressor' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'اگر فایل جایگزین کنار تصویر اصلی وجود داشته باشد، در frontend استفاده می‌شود.', 'websila-image-compressor' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Picture Fallback', 'websila-image-compressor' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="wsic[picture_fallback]" value="1" <?php checked( ! empty( $settings['picture_fallback'] ) ); ?>>
								<?php esc_html_e( 'استفاده از تگ picture با fallback به تصویر اصلی فشرده‌شده', 'websila-image-compressor' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'اگر مرورگر فرمت مدرن را پشتیبانی نکند، همان JPG/PNG فشرده نمایش داده می‌شود. پیشنهاد می‌شود فعال باشد.', 'websila-image-compressor' ); ?></p>
						</td>
					</tr>
				</table>
			</div>

			<div class="wsic-card">
				<h2><?php esc_html_e( 'حذف فایل‌های تولیدشده', 'websila-image-compressor' ); ?></h2>
				<table class="form-table">
					<tr>
						<th scope="row"><?php esc_html_e( 'حذف WebP', 'websila-image-compressor' ); ?></th>
						<td>
							<button type="button" class="button wsic-delete-format" data-format="webp">
								<?php esc_html_e( 'حذف همه فایل‌های WebP', 'websila-image-compressor' ); ?>
							</button>
							<p class="description"><?php esc_html_e( 'فقط فایل‌های .webp تولیدشده توسط افزونه حذف می‌شوند؛ فایل اصلی دست‌نخورده می‌ماند.', 'websila-image-compressor' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'حذف AVIF', 'websila-image-compressor' ); ?></th>
						<td>
							<button type="button" class="button wsic-delete-format" data-format="avif">
								<?php esc_html_e( 'حذف همه فایل‌های AVIF', 'websila-image-compressor' ); ?>
							</button>
							<p class="description"><?php esc_html_e( 'فقط فایل‌های .avif تولیدشده توسط افزونه حذف می‌شوند؛ فایل اصلی دست‌نخورده می‌ماند.', 'websila-image-compressor' ); ?></p>
						</td>
					</tr>
				</table>
				<div id="wsic-cleanup-message" class="wsic-message" style="display:none;"></div>
			</div>
		</div>

		<div id="wsic-panel-files" class="wsic-settings-panel" role="tabpanel" aria-labelledby="wsic-tab-files" hidden>
			<div class="wsic-card">
				<h2><?php esc_html_e( 'مدیریت فایل اصلی', 'websila-image-compressor' ); ?></h2>
				<table class="form-table">
					<tr>
						<th scope="row"><?php esc_html_e( 'نسخه پشتیبان', 'websila-image-compressor' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="wsic[backup_original_enabled]" value="1" <?php checked( $settings['backup_original_enabled'] ); ?>>
								<?php esc_html_e( 'نگهداری نسخه فشرده‌نشده تصویر اصلی قبل از پردازش', 'websila-image-compressor' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'یک کپی از فایل اصلی در همان پوشه ذخیره می‌شود؛ فایل اصلی فشرده می‌شود و در کتابخانه رسانه استفاده می‌شود.', 'websila-image-compressor' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'پیشوند / پسوند پشتیبان', 'websila-image-compressor' ); ?></th>
						<td>
							<input type="text" name="wsic[backup_marker]" value="<?php echo esc_attr( $settings['backup_marker'] ); ?>" class="regular-text" placeholder="-original">
							<p class="description"><?php esc_html_e( 'مثال: با پسوند «-original» فایل photo.jpg به photo-original.jpg تبدیل می‌شود.', 'websila-image-compressor' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'موقعیت در نام فایل', 'websila-image-compressor' ); ?></th>
						<td>
							<label>
								<input type="radio" name="wsic[backup_position]" value="suffix" <?php checked( $settings['backup_position'], 'suffix' ); ?>>
								<?php esc_html_e( 'پسوند (قبل از پسوند فایل)', 'websila-image-compressor' ); ?>
							</label>
							<br>
							<label>
								<input type="radio" name="wsic[backup_position]" value="prefix" <?php checked( $settings['backup_position'], 'prefix' ); ?>>
								<?php esc_html_e( 'پیشوند (ابتدای نام فایل)', 'websila-image-compressor' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'مثال پیشوند: original-photo.jpg', 'websila-image-compressor' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'حذف فایل اصلی', 'websila-image-compressor' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="wsic[delete_original]" value="1" <?php checked( $settings['delete_original'] ); ?>>
								<?php esc_html_e( 'حذف فایل اصلی پس از تولید فرمت جایگزین', 'websila-image-compressor' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'پیش‌فرض: فایل اصلی حفظ می‌شود. با فعال بودن Picture Fallback معمولاً نباید این گزینه را روشن کنید.', 'websila-image-compressor' ); ?></p>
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
							<input type="number" name="wsic[max_file_size_mb]" value="<?php echo esc_attr( $max_file_size_mb ); ?>" min="1" max="512" step="1" class="small-text"> MB
							<p class="description"><?php esc_html_e( 'پیش‌فرض: 15 مگابایت. مقدار در پایگاه‌داده به بایت ذخیره می‌شود.', 'websila-image-compressor' ); ?></p>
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
				<h2><?php esc_html_e( 'واترمارک', 'websila-image-compressor' ); ?></h2>
				<table class="form-table">
					<tr>
						<th scope="row"><?php esc_html_e( 'فعال‌سازی', 'websila-image-compressor' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="wsic[watermark_enabled]" value="1" <?php checked( ! empty( $settings['watermark_enabled'] ) ); ?>>
								<?php esc_html_e( 'افزودن واترمارک به تصاویر پردازش‌شده', 'websila-image-compressor' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'تصویر واترمارک', 'websila-image-compressor' ); ?></th>
						<td>
							<?php
							$wm_id  = (int) ( $settings['watermark_image_id'] ?? 0 );
							$wm_url = $wm_id ? wp_get_attachment_image_url( $wm_id, 'thumbnail' ) : '';
							?>
							<input type="hidden" name="wsic[watermark_image_id]" id="wsic-watermark-id" value="<?php echo esc_attr( $wm_id ); ?>">
							<div id="wsic-watermark-preview">
								<?php if ( $wm_url ) : ?>
									<img src="<?php echo esc_url( $wm_url ); ?>" alt="" style="max-width:120px;height:auto;">
								<?php endif; ?>
							</div>
							<button type="button" class="button" id="wsic-select-watermark"><?php esc_html_e( 'انتخاب تصویر', 'websila-image-compressor' ); ?></button>
							<button type="button" class="button" id="wsic-remove-watermark" <?php disabled( ! $wm_id ); ?>><?php esc_html_e( 'حذف', 'websila-image-compressor' ); ?></button>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'موقعیت', 'websila-image-compressor' ); ?></th>
						<td>
							<?php $wm_pos = $settings['watermark_position'] ?? 'bottom-right'; ?>
							<select name="wsic[watermark_position]">
								<option value="top-left" <?php selected( $wm_pos, 'top-left' ); ?>><?php esc_html_e( 'بالا چپ', 'websila-image-compressor' ); ?></option>
								<option value="top-center" <?php selected( $wm_pos, 'top-center' ); ?>><?php esc_html_e( 'بالا وسط', 'websila-image-compressor' ); ?></option>
								<option value="top-right" <?php selected( $wm_pos, 'top-right' ); ?>><?php esc_html_e( 'بالا راست', 'websila-image-compressor' ); ?></option>
								<option value="center-left" <?php selected( $wm_pos, 'center-left' ); ?>><?php esc_html_e( 'وسط چپ', 'websila-image-compressor' ); ?></option>
								<option value="center" <?php selected( $wm_pos, 'center' ); ?>><?php esc_html_e( 'وسط', 'websila-image-compressor' ); ?></option>
								<option value="center-right" <?php selected( $wm_pos, 'center-right' ); ?>><?php esc_html_e( 'وسط راست', 'websila-image-compressor' ); ?></option>
								<option value="bottom-left" <?php selected( $wm_pos, 'bottom-left' ); ?>><?php esc_html_e( 'پایین چپ', 'websila-image-compressor' ); ?></option>
								<option value="bottom-center" <?php selected( $wm_pos, 'bottom-center' ); ?>><?php esc_html_e( 'پایین وسط', 'websila-image-compressor' ); ?></option>
								<option value="bottom-right" <?php selected( $wm_pos, 'bottom-right' ); ?>><?php esc_html_e( 'پایین راست', 'websila-image-compressor' ); ?></option>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'شفافیت', 'websila-image-compressor' ); ?></th>
						<td>
							<input type="number" name="wsic[watermark_opacity]" value="<?php echo esc_attr( $settings['watermark_opacity'] ?? 80 ); ?>" min="1" max="100" class="small-text"> %
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'اندازه نسبت به تصویر', 'websila-image-compressor' ); ?></th>
						<td>
							<input type="number" name="wsic[watermark_scale]" value="<?php echo esc_attr( $settings['watermark_scale'] ?? 20 ); ?>" min="5" max="100" class="small-text"> %
							<p class="description"><?php esc_html_e( 'عرض واترمارک به‌صورت درصدی از عرض تصویر اصلی.', 'websila-image-compressor' ); ?></p>
						</td>
					</tr>
				</table>
			</div>
		</div>

		<div id="wsic-panel-queue" class="wsic-settings-panel" role="tabpanel" aria-labelledby="wsic-tab-queue" hidden>
			<div class="wsic-card">
				<h2><?php esc_html_e( 'صف پردازش و زمان‌بندی', 'websila-image-compressor' ); ?></h2>
				<table class="form-table">
					<tr>
						<th scope="row"><?php esc_html_e( 'فعال‌سازی صف', 'websila-image-compressor' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="wsic[queue_enabled]" value="1" <?php checked( ! empty( $settings['queue_enabled'] ) ); ?>>
								<?php esc_html_e( 'به‌جای پردازش فوری هنگام آپلود، تصاویر وارد صف شوند', 'websila-image-compressor' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'وقتی فعال باشد، آپلود سریع‌تر انجام می‌شود و فشرده‌سازی/تبدیل بعداً توسط صف یا زمان‌بندی اجرا می‌شود.', 'websila-image-compressor' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'زمان‌بندی خودکار', 'websila-image-compressor' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="wsic[queue_schedule_enabled]" value="1" <?php checked( ! empty( $settings['queue_schedule_enabled'] ) ); ?>>
								<?php esc_html_e( 'اجرای خودکار صف با WP-Cron در زمان مشخص', 'websila-image-compressor' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'ساعات اجرا', 'websila-image-compressor' ); ?></th>
						<td>
							<?php
							$schedule_times = isset( $settings['queue_schedule_times'] ) && is_array( $settings['queue_schedule_times'] )
								? $settings['queue_schedule_times']
								: array( $settings['queue_schedule_time'] ?? '02:00' );
							?>
							<textarea name="wsic[queue_schedule_times_text]" rows="4" class="large-text code"><?php echo esc_textarea( implode( "\n", $schedule_times ) ); ?></textarea>
							<p class="description"><?php esc_html_e( 'هر ساعت در یک خط (فرمت HH:MM). می‌توانید چند بازه در روز تعریف کنید. مثال: 02:00 و 04:30', 'websila-image-compressor' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'روزهای اجرا', 'websila-image-compressor' ); ?></th>
						<td>
							<?php
							$selected_days = isset( $settings['queue_schedule_days'] ) && is_array( $settings['queue_schedule_days'] )
								? array_map( 'intval', $settings['queue_schedule_days'] )
								: array( 0, 1, 2, 3, 4, 5, 6 );
							$day_options = array(
								0 => __( 'یکشنبه', 'websila-image-compressor' ),
								1 => __( 'دوشنبه', 'websila-image-compressor' ),
								2 => __( 'سه‌شنبه', 'websila-image-compressor' ),
								3 => __( 'چهارشنبه', 'websila-image-compressor' ),
								4 => __( 'پنجشنبه', 'websila-image-compressor' ),
								5 => __( 'جمعه', 'websila-image-compressor' ),
								6 => __( 'شنبه', 'websila-image-compressor' ),
							);
							foreach ( $day_options as $day_num => $day_label ) :
								?>
								<label style="display:inline-block;margin:0 12px 8px 0;">
									<input type="checkbox" name="wsic[queue_schedule_days][]" value="<?php echo esc_attr( $day_num ); ?>" <?php checked( in_array( (int) $day_num, $selected_days, true ) ); ?>>
									<?php echo esc_html( $day_label ); ?>
								</label>
							<?php endforeach; ?>
							<p class="description"><?php esc_html_e( 'اگر هیچ روزی انتخاب نشود، همه روزها در نظر گرفته می‌شوند.', 'websila-image-compressor' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'تعداد در هر دسته', 'websila-image-compressor' ); ?></th>
						<td>
							<input type="number" name="wsic[queue_batch_size]" value="<?php echo esc_attr( $settings['queue_batch_size'] ?? 20 ); ?>" min="1" max="200" class="small-text">
							<p class="description"><?php esc_html_e( 'چند تصویر در هر دسته داخل یک اجرای صف پردازش شود. پیش‌فرض: 20 (حداکثر 200)', 'websila-image-compressor' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'حداکثر زمان هر اجرا', 'websila-image-compressor' ); ?></th>
						<td>
							<input type="number" name="wsic[queue_max_runtime]" value="<?php echo esc_attr( $settings['queue_max_runtime'] ?? 600 ); ?>" min="0" max="3600" class="small-text"> <?php esc_html_e( 'ثانیه', 'websila-image-compressor' ); ?>
							<p class="description"><?php esc_html_e( 'برای اجرای دستی از صفحه صف. کرون زمان‌بندی‌شده برای جلوگیری از مسدود شدن Action Scheduler سقف کوتاه‌تری دارد (حدود ۲۰ ثانیه در هر تیک). پیش‌فرض تنظیم: 600. 0 = بدون محدودیت در اجرای دستی.', 'websila-image-compressor' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'حداکثر تصاویر هر اجرا', 'websila-image-compressor' ); ?></th>
						<td>
							<input type="number" name="wsic[queue_max_items_per_run]" value="<?php echo esc_attr( $settings['queue_max_items_per_run'] ?? 500 ); ?>" min="0" max="5000" class="small-text">
							<p class="description"><?php esc_html_e( 'سقف تعداد تصاویر در یک اجرای صف و همچنین سقف افزودن دستی تصاویر پردازش‌نشده به صف. پیش‌فرض: 500. 0 = بدون محدودیت تعداد (در افزودن دستی تا ۱۰۰۰ در هر کلیک).', 'websila-image-compressor' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'حداکثر تلاش مجدد', 'websila-image-compressor' ); ?></th>
						<td>
							<input type="number" name="wsic[queue_max_retries]" value="<?php echo esc_attr( $settings['queue_max_retries'] ?? 3 ); ?>" min="1" max="10" class="small-text">
							<p class="description"><?php esc_html_e( 'پس از این تعداد شکست، آیتم به‌عنوان ناموفق علامت می‌خورد. پیش‌فرض: 3', 'websila-image-compressor' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'ادامه تا خالی شدن', 'websila-image-compressor' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="wsic[queue_auto_continue]" value="1" <?php checked( ! empty( $settings['queue_auto_continue'] ) ); ?>>
								<?php esc_html_e( 'اگر پس از یک اجرا هنوز آیتم باقی مانده، ادامه را با کرون جداگانه زمان‌بندی کن', 'websila-image-compressor' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'وقتی سقف هر تیک کرون پر شد، ادامه را با فاصله کافی (حدود ۲ دقیقه در صورت وجود Action Scheduler) زمان‌بندی می‌کند تا بقیه صف AS هم فرصت اجرا داشته باشند.', 'websila-image-compressor' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'مدیریت صف', 'websila-image-compressor' ); ?></th>
						<td>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=wsic-queue' ) ); ?>" class="button">
								<?php esc_html_e( 'صفحه صف پردازش', 'websila-image-compressor' ); ?>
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

			<div class="wsic-card">
				<h2><?php esc_html_e( 'بازسازی Thumbnail', 'websila-image-compressor' ); ?></h2>
				<table class="form-table">
					<tr>
						<th scope="row"><?php esc_html_e( 'افزودن خودکار به صف', 'websila-image-compressor' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="wsic[thumbnail_regen_auto]" value="1" <?php checked( ! empty( $settings['thumbnail_regen_auto'] ) ); ?>>
								<?php esc_html_e( 'وقتی قالب اندازه‌های جدید ثبت کند، تصاویر پردازش‌شده را خودکار به صف اضافه کن', 'websila-image-compressor' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'در غیر این صورت، اعلان در داشبورد نمایش داده می‌شود و می‌توانید دستی بازسازی کنید.', 'websila-image-compressor' ); ?></p>
						</td>
					</tr>
				</table>
			</div>

			<div class="wsic-card">
				<h2><?php esc_html_e( 'پردازش پس‌زمینه', 'websila-image-compressor' ); ?></h2>
				<table class="form-table">
					<tr>
						<th scope="row"><?php esc_html_e( 'فعال‌سازی', 'websila-image-compressor' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="wsic[background_processing_enabled]" value="1" <?php checked( ! empty( $settings['background_processing_enabled'] ) ); ?>>
								<?php esc_html_e( 'پردازش خارج از درخواست PHP (Action Scheduler یا WP-Cron)', 'websila-image-compressor' ); ?>
							</label>
							<p class="description">
								<?php
								$bg = WSIC_Background_Processor::instance();
								printf(
									/* translators: %s: driver name */
									esc_html__( 'موتور فعلی: %s', 'websila-image-compressor' ),
									esc_html( $bg->get_driver_label() )
								);
								?>
							</p>
							<?php if ( ! $bg->has_action_scheduler() ) : ?>
								<p class="description wsic-warning"><?php esc_html_e( 'Action Scheduler یافت نشد (معمولاً با WooCommerce نصب می‌شود). از WP-Cron به‌عنوان fallback استفاده می‌شود.', 'websila-image-compressor' ); ?></p>
							<?php endif; ?>
						</td>
					</tr>
				</table>
			</div>
		</div>

		<div id="wsic-panel-advanced" class="wsic-settings-panel" role="tabpanel" aria-labelledby="wsic-tab-advanced" hidden>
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
				<h2><?php esc_html_e( 'تشخیص تصاویر تکراری', 'websila-image-compressor' ); ?></h2>
				<table class="form-table">
					<tr>
						<th scope="row"><?php esc_html_e( 'فعال‌سازی', 'websila-image-compressor' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="wsic[duplicate_detection_enabled]" value="1" <?php checked( ! empty( $settings['duplicate_detection_enabled'] ) ); ?>>
								<?php esc_html_e( 'شناسایی تصاویر با محتوای یکسان (هش SHA-256)', 'websila-image-compressor' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'رفتار هنگام آپلود تکراری', 'websila-image-compressor' ); ?></th>
						<td>
							<?php $dup_action = $settings['duplicate_action'] ?? 'warn'; ?>
							<select name="wsic[duplicate_action]">
								<option value="warn" <?php selected( $dup_action, 'warn' ); ?>><?php esc_html_e( 'اجازه آپلود + هشدار ادمین', 'websila-image-compressor' ); ?></option>
								<option value="block" <?php selected( $dup_action, 'block' ); ?>><?php esc_html_e( 'مسدود کردن آپلود', 'websila-image-compressor' ); ?></option>
								<option value="log" <?php selected( $dup_action, 'log' ); ?>><?php esc_html_e( 'فقط ثبت در لاگ', 'websila-image-compressor' ); ?></option>
							</select>
							<p class="description">
								<a href="<?php echo esc_url( admin_url( 'admin.php?page=wsic-duplicates' ) ); ?>">
									<?php esc_html_e( 'صفحه اسکن و لیست تصاویر تکراری', 'websila-image-compressor' ); ?>
								</a>
							</p>
						</td>
					</tr>
				</table>
			</div>
		</div>

		<div class="submit wsic-settings-savebar">
			<div id="wsic-settings-message" class="wsic-message" style="display:none;" role="status" aria-live="polite"></div>
			<input type="submit" name="wsic_save_settings" class="button button-primary" value="<?php esc_attr_e( 'ذخیره تنظیمات', 'websila-image-compressor' ); ?>">
		</div>
	</form>
</div>
