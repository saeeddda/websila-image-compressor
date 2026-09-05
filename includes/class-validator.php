<?php
/**
 * File validation before processing.
 *
 * @package WebsilaImageCompressor
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class WSIC_Validator
 */
class WSIC_Validator {

	/**
	 * Allowed MIME types.
	 *
	 * @var array
	 */
	const ALLOWED_MIMES = array(
		'image/jpeg',
		'image/jpg',
		'image/png',
		'image/webp',
	);

	/**
	 * Allowed file extensions.
	 *
	 * @var array
	 */
	const ALLOWED_EXTENSIONS = array(
		'jpg',
		'jpeg',
		'png',
		'webp',
	);

	/**
	 * Settings instance.
	 *
	 * @var WSIC_Settings
	 */
	private $settings;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->settings = WSIC_Settings::instance();
	}

	/**
	 * Validate an uploaded file array.
	 *
	 * @param array $file WordPress upload file array.
	 * @return true|WP_Error
	 */
	public function validate_upload( array $file ) {
		if ( ! empty( $file['error'] ) ) {
			return new WP_Error(
				'wsic_upload_error',
				__( 'خطا در آپلود فایل.', 'websila-image-compressor' )
			);
		}

		if ( empty( $file['tmp_name'] ) || ! is_uploaded_file( $file['tmp_name'] ) ) {
			return new WP_Error(
				'wsic_invalid_file',
				__( 'فایل آپلود شده معتبر نیست.', 'websila-image-compressor' )
			);
		}

		return $this->validate_file( $file['tmp_name'], $file['name'], $file['size'] ?? 0 );
	}

	/**
	 * Validate a file on disk.
	 *
	 * @param string $file_path Absolute file path.
	 * @param string $filename  Original filename.
	 * @param int    $file_size File size in bytes.
	 * @return true|WP_Error
	 */
	public function validate_file( $file_path, $filename = '', $file_size = 0 ) {
		if ( ! file_exists( $file_path ) ) {
			return new WP_Error(
				'wsic_file_not_found',
				__( 'فایل یافت نشد.', 'websila-image-compressor' )
			);
		}

		$filename = $filename ?: basename( $file_path );
		$filetype = wp_check_filetype_and_ext( $file_path, $filename );

		if ( empty( $filetype['type'] ) || ! in_array( $filetype['type'], self::ALLOWED_MIMES, true ) ) {
			return new WP_Error(
				'wsic_invalid_mime',
				sprintf(
					/* translators: %s: allowed formats */
					__( 'فرمت فایل مجاز نیست. فرمت‌های مجاز: %s', 'websila-image-compressor' ),
					implode( ', ', self::ALLOWED_EXTENSIONS )
				)
			);
		}

		if ( ! $this->is_valid_image( $file_path ) ) {
			return new WP_Error(
				'wsic_invalid_image',
				__( 'فایل یک تصویر معتبر نیست.', 'websila-image-compressor' )
			);
		}

		if ( 0 === $file_size ) {
			$file_size = filesize( $file_path );
		}

		$max_size = (int) $this->settings->get( 'max_file_size', 15 * 1024 * 1024 );
		if ( $file_size > $max_size ) {
			return new WP_Error(
				'wsic_file_too_large',
				sprintf(
					/* translators: %s: max file size */
					__( 'حجم فایل بیش از حد مجاز (%s) است.', 'websila-image-compressor' ),
					WSIC_Statistics::format_bytes( $max_size )
				)
			);
		}

		$dimensions = $this->get_image_dimensions( $file_path );
		if ( is_wp_error( $dimensions ) ) {
			return $dimensions;
		}

		$max_width  = (int) $this->settings->get( 'max_width', 5000 );
		$max_height = (int) $this->settings->get( 'max_height', 5000 );

		if ( $dimensions['width'] > $max_width || $dimensions['height'] > $max_height ) {
			return new WP_Error(
				'wsic_dimensions_too_large',
				sprintf(
					/* translators: 1: max width, 2: max height */
					__( 'ابعاد تصویر بیش از حد مجاز است (حداکثر: %1$d×%2$d پیکسل).', 'websila-image-compressor' ),
					$max_width,
					$max_height
				)
			);
		}

		return true;
	}

	/**
	 * Check if file is a valid image using WordPress image editor.
	 *
	 * @param string $file_path File path.
	 * @return bool
	 */
	private function is_valid_image( $file_path ) {
		$editor = wp_get_image_editor( $file_path );
		return ! is_wp_error( $editor );
	}

	/**
	 * Get image dimensions.
	 *
	 * @param string $file_path File path.
	 * @return array|WP_Error
	 */
	public function get_image_dimensions( $file_path ) {
		$size = wp_getimagesize( $file_path );

		if ( false === $size ) {
			return new WP_Error(
				'wsic_cannot_read_dimensions',
				__( 'امکان خواندن ابعاد تصویر وجود ندارد.', 'websila-image-compressor' )
			);
		}

		return array(
			'width'  => (int) $size[0],
			'height' => (int) $size[1],
		);
	}

	/**
	 * Check if a file is a processable image.
	 *
	 * Upload size/dimension limits are not applied so existing oversized library
	 * files can still be resized and compressed in batch/queue.
	 *
	 * @param string $file_path File path.
	 * @return bool
	 */
	public function is_processable( $file_path ) {
		if ( ! $file_path || ! file_exists( $file_path ) ) {
			return false;
		}

		$filename = basename( $file_path );
		$filetype = wp_check_filetype_and_ext( $file_path, $filename );

		if ( empty( $filetype['type'] ) || ! in_array( $filetype['type'], self::ALLOWED_MIMES, true ) ) {
			return false;
		}

		return $this->is_valid_image( $file_path );
	}
}
