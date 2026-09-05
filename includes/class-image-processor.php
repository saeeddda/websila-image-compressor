<?php
/**
 * Core image processing pipeline.
 *
 * @package WebsilaImageCompressor
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class WSIC_Image_Processor
 */
class WSIC_Image_Processor {

	/**
	 * Settings instance.
	 *
	 * @var WSIC_Settings
	 */
	private $settings;

	/**
	 * Logger instance.
	 *
	 * @var WSIC_Logger
	 */
	private $logger;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->settings = WSIC_Settings::instance();
		$this->logger   = WSIC_Logger::instance();
	}

	/**
	 * Process an image file through the full pipeline.
	 *
	 * Individual step failures are logged and skipped; the overall process
	 * continues so a single error never aborts the upload/pipeline.
	 *
	 * @param string $file_path Absolute path to the image.
	 * @param int    $original_size Original file size before processing.
	 * @param bool   $backup_main Whether to create an uncompressed backup (main file only).
	 * @param bool   $apply_watermark Apply watermark when enabled. False for thumbnails already derived from a watermarked original.
	 * @return array|WP_Error Processing result with paths, sizes, and errors.
	 */
	public function process( $file_path, $original_size = 0, $backup_main = false, $apply_watermark = true ) {
		$errors    = array();
		$generated = array(
			'original' => $file_path,
		);

		if ( ! file_exists( $file_path ) ) {
			$error = new WP_Error(
				'wsic_file_not_found',
				__( 'فایل یافت نشد.', 'websila-image-compressor' )
			);
			$this->logger->wp_error( $error, 'File not found', array( 'file' => $file_path, 'step' => 'init' ) );
			return $error;
		}

		if ( 0 === $original_size ) {
			$original_size = (int) filesize( $file_path );
		}

		if ( $backup_main ) {
			$backup_path = $this->maybe_create_backup( $file_path );
			if ( $backup_path ) {
				$generated['backup'] = $backup_path;
			}
		}

		// Optional PNG-without-transparency → JPEG conversion.
		if ( $this->settings->get( 'png_to_jpeg_enabled', false ) ) {
			$converted = $this->safe_convert_png_to_jpeg( $file_path, $errors );
			if ( $converted ) {
				$file_path              = $converted;
				$generated['original']  = $file_path;
			}
		}

		try {
			$editor = $this->get_image_editor( $file_path );
			if ( is_wp_error( $editor ) ) {
				$this->record_step_error( $errors, $editor, 'load_editor', $file_path );
			} else {
				if ( $this->settings->get( 'resize_enabled', true ) ) {
					$resize_result = $this->safe_resize( $editor, $file_path );
					if ( is_wp_error( $resize_result ) ) {
						$this->record_step_error( $errors, $resize_result, 'resize', $file_path );
					} else {
						$editor = $resize_result;
					}
				}

				if ( $this->settings->get( 'exif_removal_enabled', true ) ) {
					$this->strip_editor_metadata( $editor );
				}

				$quality = $this->get_quality_for_file( $file_path );
				try {
					$editor->set_quality( $quality );
					$saved = $editor->save( $file_path );
					if ( is_wp_error( $saved ) ) {
						$this->record_step_error( $errors, $saved, 'compress', $file_path );
					}
				} catch ( Exception $e ) {
					$this->record_exception( $errors, $e, 'compress', $file_path );
				} catch ( Throwable $e ) {
					$this->record_exception( $errors, $e, 'compress', $file_path );
				}

				if ( $apply_watermark && $this->settings->get( 'watermark_enabled', false ) ) {
					$this->safe_apply_watermark_to_file( $file_path, $errors );
				}
			}

			$alt_format = $this->settings->get( 'alt_format', 'webp' );

			if ( 'webp' === $alt_format && $this->supports_webp() && ! $this->source_is_format( $file_path, 'webp' ) ) {
				$webp_path = $this->safe_generate_webp( $file_path, $errors );
				if ( $webp_path ) {
					$generated['webp'] = $webp_path;
				}
			} elseif ( 'avif' === $alt_format && $this->supports_avif() && ! $this->source_is_format( $file_path, 'avif' ) ) {
				$avif_path = $this->safe_generate_avif( $file_path, $errors );
				if ( $avif_path ) {
					$generated['avif'] = $avif_path;
				}
			}
		} catch ( Exception $e ) {
			$this->record_exception( $errors, $e, 'process', $file_path );
		} catch ( Throwable $e ) {
			$this->record_exception( $errors, $e, 'process', $file_path );
		}

		$final_size = $this->calculate_total_size( $generated );

		return array(
			'paths'         => $generated,
			'original_size' => $original_size,
			'final_size'    => $final_size,
			'errors'        => $errors,
			'has_errors'    => ! empty( $errors ),
		);
	}

	/**
	 * Get image editor respecting plugin preference.
	 *
	 * @param string $file_path File path.
	 * @return WP_Image_Editor|WP_Error
	 */
	public function get_image_editor( $file_path ) {
		$preference = $this->settings->get( 'image_editor', 'auto' );
		$mime       = wp_get_image_mime( $file_path );

		$args = array();
		if ( $mime ) {
			$args['mime_type'] = $mime;
		}

		if ( 'auto' === $preference ) {
			return wp_get_image_editor( $file_path, $args );
		}

		$editors = $this->ordered_editors( $preference );
		foreach ( $editors as $editor_class ) {
			if ( ! class_exists( $editor_class ) ) {
				continue;
			}
			if ( ! call_user_func( array( $editor_class, 'test' ), $args ) ) {
				continue;
			}
			if ( $mime && ! call_user_func( array( $editor_class, 'supports_mime_type' ), $mime ) ) {
				continue;
			}
			/** @var WP_Image_Editor $editor */
			$editor = new $editor_class( $file_path );
			$loaded = $editor->load();
			if ( ! is_wp_error( $loaded ) ) {
				return $editor;
			}
		}

		// Fallback to WordPress default selection.
		return wp_get_image_editor( $file_path, $args );
	}

	/**
	 * Ordered editor class names for a preference.
	 *
	 * @param string $preference auto|imagick|gd.
	 * @return array
	 */
	private function ordered_editors( $preference ) {
		if ( 'gd' === $preference ) {
			return array( 'WP_Image_Editor_GD', 'WP_Image_Editor_Imagick' );
		}
		if ( 'imagick' === $preference ) {
			return array( 'WP_Image_Editor_Imagick', 'WP_Image_Editor_GD' );
		}
		return array( 'WP_Image_Editor_Imagick', 'WP_Image_Editor_GD' );
	}

	/**
	 * Filter callback: reorder WordPress image editors.
	 *
	 * @param array $editors Editor class names.
	 * @return array
	 */
	public static function filter_image_editors( $editors ) {
		$preference = WSIC_Settings::instance()->get( 'image_editor', 'auto' );

		if ( 'auto' === $preference ) {
			return $editors;
		}

		if ( 'gd' === $preference ) {
			return array( 'WP_Image_Editor_GD', 'WP_Image_Editor_Imagick' );
		}

		if ( 'imagick' === $preference ) {
			return array( 'WP_Image_Editor_Imagick', 'WP_Image_Editor_GD' );
		}

		return $editors;
	}

	/**
	 * Detect best available image editor for display/auto mode.
	 *
	 * @return string imagick|gd|none
	 */
	public function detect_best_editor() {
		if ( class_exists( 'WP_Image_Editor_Imagick' ) && WP_Image_Editor_Imagick::test() ) {
			return 'imagick';
		}

		if ( class_exists( 'WP_Image_Editor_GD' ) && WP_Image_Editor_GD::test() ) {
			return 'gd';
		}

		$chosen = _wp_image_editor_choose();
		if ( $chosen ) {
			if ( false !== strpos( $chosen, 'Imagick' ) ) {
				return 'imagick';
			}
			if ( false !== strpos( $chosen, 'GD' ) ) {
				return 'gd';
			}
		}

		return 'none';
	}

	/**
	 * Human-readable active editor label.
	 *
	 * @return string
	 */
	public function get_active_editor_label() {
		$preference = $this->settings->get( 'image_editor', 'auto' );
		$best       = $this->detect_best_editor();

		if ( 'auto' === $preference ) {
			return sprintf(
				/* translators: %s: editor name */
				__( 'خودکار (%s)', 'websila-image-compressor' ),
				strtoupper( $best )
			);
		}

		return strtoupper( $preference );
	}

	/**
	 * Record a WP_Error step failure without aborting.
	 *
	 * @param array    $errors    Errors collector.
	 * @param WP_Error $error     Error.
	 * @param string   $step      Step name.
	 * @param string   $file_path File path.
	 */
	private function record_step_error( array &$errors, WP_Error $error, $step, $file_path ) {
		$errors[] = array(
			'step'    => $step,
			'code'    => $error->get_error_code(),
			'message' => $error->get_error_message(),
		);
		$this->logger->wp_error(
			$error,
			sprintf( 'Step failed: %s', $step ),
			array(
				'step' => $step,
				'file' => $file_path,
			)
		);
	}

	/**
	 * Record an exception without aborting.
	 *
	 * @param array     $errors    Errors collector.
	 * @param Throwable $e         Exception.
	 * @param string    $step      Step name.
	 * @param string    $file_path File path.
	 */
	private function record_exception( array &$errors, $e, $step, $file_path ) {
		$errors[] = array(
			'step'    => $step,
			'code'    => get_class( $e ),
			'message' => $e->getMessage(),
		);
		$this->logger->exception(
			$e,
			sprintf( 'Exception in %s', $step ),
			array(
				'step' => $step,
				'file' => $file_path,
			)
		);
	}

	/**
	 * Resize with error isolation.
	 *
	 * @param WP_Image_Editor $editor    Editor.
	 * @param string          $file_path Path.
	 * @return WP_Image_Editor|WP_Error
	 */
	private function safe_resize( $editor, $file_path ) {
		try {
			return $this->resize( $editor, $file_path );
		} catch ( Exception $e ) {
			return new WP_Error( 'wsic_resize_exception', $e->getMessage() );
		} catch ( Throwable $e ) {
			return new WP_Error( 'wsic_resize_exception', $e->getMessage() );
		}
	}

	/**
	 * Strip metadata on the in-memory editor (no extra JPEG encode).
	 *
	 * @param WP_Image_Editor $editor Editor.
	 */
	private function strip_editor_metadata( $editor ) {
		if ( ! is_object( $editor ) ) {
			return;
		}

		try {
			if ( method_exists( $editor, 'strip_meta' ) ) {
				$ref = new ReflectionMethod( $editor, 'strip_meta' );
				$ref->setAccessible( true );
				$ref->invoke( $editor );
				return;
			}

			if ( class_exists( 'Imagick' ) && class_exists( 'ReflectionProperty' ) ) {
				$ref = new ReflectionProperty( $editor, 'image' );
				$ref->setAccessible( true );
				$image = $ref->getValue( $editor );
				if ( $image instanceof Imagick && method_exists( $image, 'stripImage' ) ) {
					$image->stripImage();
				}
			}
		} catch ( Exception $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
			// GD JPEG save already drops EXIF; ignore Imagick/reflection failures.
		} catch ( Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
		}
	}

	/**
	 * Generate WebP with error isolation.
	 *
	 * @param string $file_path File path.
	 * @param array  $errors    Errors collector.
	 * @return string|false
	 */
	private function safe_generate_webp( $file_path, array &$errors ) {
		try {
			$path = $this->generate_webp( $file_path );
			if ( ! $path ) {
				$error = new WP_Error( 'wsic_webp_failed', __( 'تولید WebP ناموفق بود.', 'websila-image-compressor' ) );
				$this->record_step_error( $errors, $error, 'webp', $file_path );
				return false;
			}
			return $path;
		} catch ( Exception $e ) {
			$this->record_exception( $errors, $e, 'webp', $file_path );
			return false;
		} catch ( Throwable $e ) {
			$this->record_exception( $errors, $e, 'webp', $file_path );
			return false;
		}
	}

	/**
	 * Generate AVIF with error isolation.
	 *
	 * @param string $file_path File path.
	 * @param array  $errors    Errors collector.
	 * @return string|false
	 */
	private function safe_generate_avif( $file_path, array &$errors ) {
		try {
			$path = $this->generate_avif( $file_path );
			if ( ! $path ) {
				$error = new WP_Error( 'wsic_avif_failed', __( 'تولید AVIF ناموفق بود.', 'websila-image-compressor' ) );
				$this->record_step_error( $errors, $error, 'avif', $file_path );
				return false;
			}
			return $path;
		} catch ( Exception $e ) {
			$this->record_exception( $errors, $e, 'avif', $file_path );
			return false;
		} catch ( Throwable $e ) {
			$this->record_exception( $errors, $e, 'avif', $file_path );
			return false;
		}
	}

	/**
	 * Resize image if it exceeds max width.
	 *
	 * @param WP_Image_Editor $editor    Image editor instance.
	 * @param string          $file_path File path for dimension check.
	 * @return WP_Image_Editor|WP_Error
	 */
	private function resize( $editor, $file_path ) {
		$size = $editor->get_size();
		if ( is_wp_error( $size ) ) {
			return $size;
		}

		$max_width  = (int) $this->settings->get( 'resize_max_width', 1920 );
		$max_height = (int) $this->settings->get( 'resize_max_height', 0 );

		$needs_resize = false;
		$new_width    = $size['width'];
		$new_height   = $size['height'];

		if ( $max_width > 0 && $size['width'] > $max_width ) {
			$ratio        = $max_width / $size['width'];
			$new_width    = $max_width;
			$new_height   = (int) round( $size['height'] * $ratio );
			$needs_resize = true;
		}

		if ( $max_height > 0 && $new_height > $max_height ) {
			$ratio        = $max_height / $new_height;
			$new_height   = $max_height;
			$new_width    = (int) round( $new_width * $ratio );
			$needs_resize = true;
		}

		if ( ! $needs_resize ) {
			return $editor;
		}

		$resized = $editor->resize( $new_width, $new_height, false );
		if ( is_wp_error( $resized ) ) {
			return $resized;
		}

		return $editor;
	}

	/**
	 * Strip EXIF metadata from image file without a second pipeline encode.
	 *
	 * @param string $file_path File path.
	 */
	public function strip_exif( $file_path ) {
		$editor = $this->get_image_editor( $file_path );
		if ( is_wp_error( $editor ) ) {
			return;
		}

		$this->strip_editor_metadata( $editor );
		$quality = $this->get_quality_for_file( $file_path );
		$editor->set_quality( $quality );
		$editor->save( $file_path );
	}

	/**
	 * Get compression quality for a file based on its type.
	 *
	 * @param string $file_path File path.
	 * @return int
	 */
	private function get_quality_for_file( $file_path ) {
		$mime = wp_get_image_mime( $file_path );

		switch ( $mime ) {
			case 'image/png':
				// WordPress Imagick uses a 1–100 scale; GD ignores PNG quality on save.
				return min( 100, max( 1, (int) $this->settings->get( 'jpeg_quality', 82 ) ) );
			case 'image/webp':
				return (int) $this->settings->get( 'webp_quality', 82 );
			default:
				return (int) $this->settings->get( 'jpeg_quality', 82 );
		}
	}

	/**
	 * Generate WebP version of an image.
	 *
	 * Uses Imagick/GD directly so palette (indexed) PNGs are converted to
	 * truecolor first — GD's imagewebp() fatals on palette images.
	 *
	 * @param string $file_path Source file path.
	 * @return string|false WebP file path or false on failure.
	 */
	public function generate_webp( $file_path ) {
		if ( ! $this->supports_webp() ) {
			return false;
		}

		$webp_path = preg_replace( '/\.[^.]+$/', '.webp', $file_path );
		if ( ! $webp_path || $this->paths_are_same( $file_path, $webp_path ) ) {
			return false;
		}

		$quality   = (int) $this->settings->get( 'webp_quality', 82 );
		$preference = $this->settings->get( 'image_editor', 'auto' );

		if ( 'gd' !== $preference && $this->generate_webp_with_imagick( $file_path, $webp_path, $quality ) ) {
			return $webp_path;
		}

		if ( 'imagick' !== $preference && $this->generate_webp_with_gd( $file_path, $webp_path, $quality ) ) {
			return $webp_path;
		}

		// Auto / fallback: try the other engine if preferred failed.
		if ( 'gd' === $preference && $this->generate_webp_with_imagick( $file_path, $webp_path, $quality ) ) {
			return $webp_path;
		}
		if ( 'imagick' === $preference && $this->generate_webp_with_gd( $file_path, $webp_path, $quality ) ) {
			return $webp_path;
		}

		return false;
	}

	/**
	 * Generate WebP using Imagick.
	 *
	 * @param string $source  Source path.
	 * @param string $dest    Destination path.
	 * @param int    $quality Compression quality.
	 * @return bool
	 */
	private function generate_webp_with_imagick( $source, $dest, $quality ) {
		if ( ! extension_loaded( 'imagick' ) || ! class_exists( 'Imagick' ) ) {
			return false;
		}

		try {
			$formats = Imagick::queryFormats( 'WEBP' );
			if ( empty( $formats ) ) {
				return false;
			}

			$imagick = new Imagick( $source );
			$imagick->setImageFormat( 'WEBP' );
			$imagick->setImageCompressionQuality( $quality );
			$imagick->stripImage();
			$result = $imagick->writeImage( $dest );
			$imagick->destroy();

			return $result && $this->is_valid_output_file( $dest );
		} catch ( Exception $e ) {
			$this->logger->exception( $e, 'Imagick WebP failed', array( 'file' => $source, 'step' => 'webp_imagick' ) );
			return false;
		}
	}

	/**
	 * Generate WebP using GD, converting palette images to truecolor first.
	 *
	 * @param string $source  Source path.
	 * @param string $dest    Destination path.
	 * @param int    $quality Compression quality.
	 * @return bool
	 */
	private function generate_webp_with_gd( $source, $dest, $quality ) {
		if ( ! function_exists( 'imagewebp' ) ) {
			return false;
		}

		$image = $this->load_gd_image( $source );
		if ( ! $image ) {
			return false;
		}

		$this->ensure_gd_truecolor( $image );

		$result = imagewebp( $image, $dest, $quality );
		imagedestroy( $image );

		return $result && $this->is_valid_output_file( $dest );
	}

	/**
	 * Generate AVIF version of an image.
	 *
	 * @param string $file_path Source file path.
	 * @return string|false AVIF file path or false on failure.
	 */
	public function generate_avif( $file_path ) {
		if ( ! $this->supports_avif() ) {
			return false;
		}

		$avif_path  = preg_replace( '/\.[^.]+$/', '.avif', $file_path );
		if ( ! $avif_path || $this->paths_are_same( $file_path, $avif_path ) ) {
			return false;
		}

		$quality    = (int) $this->settings->get( 'avif_quality', 65 );
		$preference = $this->settings->get( 'image_editor', 'auto' );

		if ( 'gd' !== $preference && $this->generate_avif_with_imagick( $file_path, $avif_path ) ) {
			return $avif_path;
		}

		if ( 'imagick' !== $preference && $this->generate_avif_with_gd( $file_path, $avif_path, $quality ) ) {
			return $avif_path;
		}

		if ( 'gd' === $preference && $this->generate_avif_with_imagick( $file_path, $avif_path ) ) {
			return $avif_path;
		}
		if ( 'imagick' === $preference && $this->generate_avif_with_gd( $file_path, $avif_path, $quality ) ) {
			return $avif_path;
		}

		return false;
	}

	/**
	 * Generate AVIF using Imagick directly.
	 *
	 * @param string $source Source path.
	 * @param string $dest   Destination path.
	 * @return bool
	 */
	private function generate_avif_with_imagick( $source, $dest ) {
		if ( ! extension_loaded( 'imagick' ) || ! class_exists( 'Imagick' ) ) {
			return false;
		}

		try {
			$imagick = new Imagick( $source );
			$formats = Imagick::queryFormats( 'AVIF' );

			if ( empty( $formats ) ) {
				$imagick->destroy();
				return false;
			}

			$quality = (int) $this->settings->get( 'avif_quality', 65 );
			$imagick->setImageFormat( 'AVIF' );
			$imagick->setImageCompressionQuality( $quality );
			$imagick->stripImage();
			$result = $imagick->writeImage( $dest );
			$imagick->destroy();

			return $result && $this->is_valid_output_file( $dest );
		} catch ( Exception $e ) {
			$this->logger->exception( $e, 'Imagick AVIF failed', array( 'file' => $source, 'step' => 'avif_imagick' ) );
			return false;
		}
	}

	/**
	 * Generate AVIF using GD, converting palette images to truecolor first.
	 *
	 * @param string $source  Source path.
	 * @param string $dest    Destination path.
	 * @param int    $quality Compression quality.
	 * @return bool
	 */
	private function generate_avif_with_gd( $source, $dest, $quality ) {
		if ( ! function_exists( 'imageavif' ) ) {
			return false;
		}

		$image = $this->load_gd_image( $source );
		if ( ! $image ) {
			return false;
		}

		$this->ensure_gd_truecolor( $image );

		$result = imageavif( $image, $dest, $quality );
		imagedestroy( $image );

		return $result && $this->is_valid_output_file( $dest );
	}

	/**
	 * Load an image into a GD resource from disk.
	 *
	 * @param string $source Source path.
	 * @return resource|\GdImage|false
	 */
	private function load_gd_image( $source ) {
		$mime = wp_get_image_mime( $source );

		switch ( $mime ) {
			case 'image/jpeg':
			case 'image/jpg':
				return function_exists( 'imagecreatefromjpeg' ) ? @imagecreatefromjpeg( $source ) : false;
			case 'image/png':
				return function_exists( 'imagecreatefrompng' ) ? @imagecreatefrompng( $source ) : false;
			case 'image/gif':
				return function_exists( 'imagecreatefromgif' ) ? @imagecreatefromgif( $source ) : false;
			case 'image/webp':
				return function_exists( 'imagecreatefromwebp' ) ? @imagecreatefromwebp( $source ) : false;
			default:
				return false;
		}
	}

	/**
	 * Convert palette GD images to truecolor (required for WebP/AVIF).
	 *
	 * @param resource|\GdImage $image GD image.
	 */
	private function ensure_gd_truecolor( $image ) {
		if ( function_exists( 'imageistruecolor' ) && ! imageistruecolor( $image ) ) {
			imagepalettetotruecolor( $image );
		}

		if ( function_exists( 'imagealphablending' ) ) {
			imagealphablending( $image, false );
		}

		if ( function_exists( 'imagesavealpha' ) ) {
			imagesavealpha( $image, true );
		}
	}

	/**
	 * Check that an output file exists and is non-empty.
	 *
	 * @param string $path File path.
	 * @return bool
	 */
	private function is_valid_output_file( $path ) {
		return file_exists( $path ) && filesize( $path ) > 0;
	}

	/**
	 * Check if WebP generation is supported.
	 *
	 * @return bool
	 */
	public function supports_webp() {
		if ( function_exists( 'imagewebp' ) ) {
			return true;
		}

		if ( extension_loaded( 'imagick' ) ) {
			$formats = Imagick::queryFormats( 'WEBP' );
			return ! empty( $formats );
		}

		return false;
	}

	/**
	 * Check if AVIF generation is supported.
	 *
	 * @return bool
	 */
	public function supports_avif() {
		if ( extension_loaded( 'imagick' ) && class_exists( 'Imagick' ) ) {
			$formats = Imagick::queryFormats( 'AVIF' );
			if ( ! empty( $formats ) ) {
				return true;
			}
		}

		if ( function_exists( 'imageavif' ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Calculate total size of all generated files.
	 *
	 * @param array $paths Array of file paths.
	 * @return int
	 */
	private function calculate_total_size( array $paths ) {
		$main = $paths['original'] ?? '';
		if ( $main && file_exists( $main ) ) {
			return (int) filesize( $main );
		}

		return 0;
	}

	/**
	 * Copy the main file to a backup path before compression (if enabled).
	 *
	 * Existing backups are never overwritten so the true original is preserved on re-process.
	 *
	 * @param string $file_path Source file path.
	 * @return string|false Backup path or false on failure / disabled.
	 */
	private function maybe_create_backup( $file_path ) {
		if ( ! $this->settings->get( 'backup_original_enabled', false ) ) {
			return false;
		}

		$backup_path = $this->get_backup_path( $file_path );
		if ( ! $backup_path ) {
			return false;
		}

		if ( file_exists( $backup_path ) ) {
			return $backup_path;
		}

		if ( ! copy( $file_path, $backup_path ) ) {
			$this->logger->warning(
				'Backup failed',
				'Could not copy original file before compression',
				array(
					'file'   => $file_path,
					'backup' => $backup_path,
					'step'   => 'backup',
				)
			);
			return false;
		}

		return $backup_path;
	}

	/**
	 * Build backup file path from settings (prefix or suffix marker).
	 *
	 * @param string $file_path Source file path.
	 * @return string|false
	 */
	private function get_backup_path( $file_path ) {
		$marker   = (string) $this->settings->get( 'backup_marker', '-original' );
		$position = (string) $this->settings->get( 'backup_position', 'suffix' );

		if ( '' === $marker ) {
			return false;
		}

		$dir      = dirname( $file_path );
		$filename = basename( $file_path );
		$info     = pathinfo( $filename );
		$name     = $info['filename'] ?? $filename;
		$ext      = isset( $info['extension'] ) ? '.' . $info['extension'] : '';

		if ( 'prefix' === $position ) {
			$backup_name = $marker . $name . $ext;
		} else {
			$backup_name = $name . $marker . $ext;
		}

		return trailingslashit( $dir ) . $backup_name;
	}

	/**
	 * Process a thumbnail file.
	 *
	 * Thumbnails are generated from the already-processed original, so watermark
	 * is skipped to avoid compositing it a second time.
	 *
	 * @param string $file_path Thumbnail file path.
	 * @return array|WP_Error
	 */
	public function process_thumbnail( $file_path ) {
		return $this->process( $file_path, 0, false, false );
	}

	/**
	 * Whether the source file is already the given format (no sidecar needed).
	 *
	 * @param string $file_path File path.
	 * @param string $format    webp|avif.
	 * @return bool
	 */
	private function source_is_format( $file_path, $format ) {
		$ext  = strtolower( pathinfo( $file_path, PATHINFO_EXTENSION ) );
		$mime = (string) wp_get_image_mime( $file_path );

		if ( 'webp' === $format ) {
			return 'webp' === $ext || 'image/webp' === $mime;
		}

		if ( 'avif' === $format ) {
			return 'avif' === $ext || 'image/avif' === $mime;
		}

		return false;
	}

	/**
	 * Compare two filesystem paths.
	 *
	 * @param string $left  First path.
	 * @param string $right Second path.
	 * @return bool
	 */
	private function paths_are_same( $left, $right ) {
		if ( ! $left || ! $right ) {
			return false;
		}

		$left  = strtolower( wp_normalize_path( $left ) );
		$right = strtolower( wp_normalize_path( $right ) );

		return $left === $right;
	}

	/**
	 * Check if a PNG image has transparency.
	 *
	 * @param string $file_path PNG file path.
	 * @return bool
	 */
	public function png_has_transparency( $file_path ) {
		if ( 'image/png' !== wp_get_image_mime( $file_path ) ) {
			return false;
		}

		$handle = fopen( $file_path, 'rb' );
		if ( $handle ) {
			$header = fread( $handle, 26 );
			fclose( $handle );

			if ( is_string( $header ) && strlen( $header ) >= 26 && "\x89PNG\r\n\x1a\n" === substr( $header, 0, 8 ) ) {
				$color_type = ord( $header[25] );
				if ( 4 === $color_type || 6 === $color_type ) {
					return true;
				}
				if ( 3 === $color_type ) {
					return $this->png_has_trns_chunk( $file_path );
				}
				return false;
			}
		}

		if ( extension_loaded( 'imagick' ) && class_exists( 'Imagick' ) ) {
			try {
				$imagick = new Imagick( $file_path );
				$alpha   = $imagick->getImageAlphaChannel();
				$imagick->destroy();
				return (bool) $alpha;
			} catch ( Exception $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
			}
		}

		return true;
	}

	/**
	 * Whether a palette PNG has a tRNS chunk.
	 *
	 * @param string $file_path PNG path.
	 * @return bool
	 */
	private function png_has_trns_chunk( $file_path ) {
		$handle = fopen( $file_path, 'rb' );
		if ( ! $handle ) {
			return true;
		}

		fread( $handle, 8 );

		while ( ! feof( $handle ) ) {
			$len_data = fread( $handle, 4 );
			if ( ! is_string( $len_data ) || strlen( $len_data ) < 4 ) {
				break;
			}

			$unpacked = unpack( 'N', $len_data );
			$length   = isset( $unpacked[1] ) ? (int) $unpacked[1] : 0;
			$type     = fread( $handle, 4 );

			if ( 'tRNS' === $type ) {
				fclose( $handle );
				return true;
			}

			if ( 'IDAT' === $type || 'IEND' === $type ) {
				break;
			}

			if ( $length < 0 || $length > 50 * 1024 * 1024 ) {
				break;
			}

			fseek( $handle, $length + 4, SEEK_CUR );
		}

		fclose( $handle );
		return false;
	}

	/**
	 * Convert opaque PNG to JPEG.
	 *
	 * @param string $file_path PNG file path.
	 * @return string|false New JPEG path or false.
	 */
	public function convert_png_to_jpeg( $file_path ) {
		if ( 'image/png' !== wp_get_image_mime( $file_path ) ) {
			return false;
		}

		if ( $this->png_has_transparency( $file_path ) ) {
			return false;
		}

		$jpeg_path = preg_replace( '/\.png$/i', '.jpg', $file_path );
		if ( $jpeg_path === $file_path ) {
			$jpeg_path = $file_path . '.jpg';
		}

		$editor = $this->get_image_editor( $file_path );
		if ( is_wp_error( $editor ) ) {
			return false;
		}

		$quality = (int) $this->settings->get( 'jpeg_quality', 82 );
		$editor->set_quality( $quality );
		$saved = $editor->save( $jpeg_path, 'image/jpeg' );

		if ( is_wp_error( $saved ) ) {
			return false;
		}

		if ( file_exists( $file_path ) && $jpeg_path !== $file_path ) {
			wp_delete_file( $file_path );
		}

		return $jpeg_path;
	}

	/**
	 * Convert PNG to JPEG with error isolation.
	 *
	 * @param string $file_path File path.
	 * @param array  $errors    Errors collector.
	 * @return string|false
	 */
	private function safe_convert_png_to_jpeg( $file_path, array &$errors ) {
		try {
			$converted = $this->convert_png_to_jpeg( $file_path );
			if ( ! $converted ) {
				return false;
			}
			return $converted;
		} catch ( Exception $e ) {
			$this->record_exception( $errors, $e, 'png_to_jpeg', $file_path );
			return false;
		} catch ( Throwable $e ) {
			$this->record_exception( $errors, $e, 'png_to_jpeg', $file_path );
			return false;
		}
	}

	/**
	 * Apply watermark overlay to an image file (GD/Imagick).
	 *
	 * @param WP_Image_Editor|null $editor    Unused; kept for backward compatibility.
	 * @param string               $file_path Target file path.
	 * @return bool|WP_Error
	 */
	public function apply_watermark( $editor, $file_path ) {
		unset( $editor );
		return $this->apply_watermark_to_file( $file_path );
	}

	/**
	 * Apply watermark overlay using Imagick or GD.
	 *
	 * @param string $file_path Target file path.
	 * @return true|WP_Error
	 */
	public function apply_watermark_to_file( $file_path ) {
		$watermark_id = (int) $this->settings->get( 'watermark_image_id', 0 );
		if ( ! $watermark_id ) {
			return new WP_Error( 'wsic_no_watermark', __( 'تصویر واترمارک تنظیم نشده است.', 'websila-image-compressor' ) );
		}

		$watermark_path = get_attached_file( $watermark_id );
		if ( ! $watermark_path || ! file_exists( $watermark_path ) ) {
			return new WP_Error( 'wsic_watermark_missing', __( 'فایل واترمارک یافت نشد.', 'websila-image-compressor' ) );
		}

		$preference = $this->settings->get( 'image_editor', 'auto' );

		if ( 'gd' !== $preference && $this->watermark_with_imagick( $file_path, $watermark_path ) ) {
			return true;
		}

		if ( 'imagick' !== $preference && $this->watermark_with_gd( $file_path, $watermark_path ) ) {
			return true;
		}

		if ( 'gd' === $preference && $this->watermark_with_imagick( $file_path, $watermark_path ) ) {
			return true;
		}

		if ( 'imagick' === $preference && $this->watermark_with_gd( $file_path, $watermark_path ) ) {
			return true;
		}

		return new WP_Error( 'wsic_watermark_failed', __( 'اعمال واترمارک ناموفق بود.', 'websila-image-compressor' ) );
	}

	/**
	 * Watermark coordinates for a given position.
	 *
	 * @param string $position Position key.
	 * @param int    $image_w  Base width.
	 * @param int    $image_h  Base height.
	 * @param int    $wm_w     Watermark width.
	 * @param int    $wm_h     Watermark height.
	 * @return array{0:int,1:int}
	 */
	private function watermark_destination( $position, $image_w, $image_h, $wm_w, $wm_h ) {
		$pad = 10;

		switch ( $position ) {
			case 'top-left':
				return array( $pad, $pad );
			case 'top-center':
				return array( (int) round( ( $image_w - $wm_w ) / 2 ), $pad );
			case 'top-right':
				return array( $image_w - $wm_w - $pad, $pad );
			case 'center-left':
				return array( $pad, (int) round( ( $image_h - $wm_h ) / 2 ) );
			case 'center':
				return array( (int) round( ( $image_w - $wm_w ) / 2 ), (int) round( ( $image_h - $wm_h ) / 2 ) );
			case 'center-right':
				return array( $image_w - $wm_w - $pad, (int) round( ( $image_h - $wm_h ) / 2 ) );
			case 'bottom-left':
				return array( $pad, $image_h - $wm_h - $pad );
			case 'bottom-center':
				return array( (int) round( ( $image_w - $wm_w ) / 2 ), $image_h - $wm_h - $pad );
			case 'bottom-right':
			default:
				return array( $image_w - $wm_w - $pad, $image_h - $wm_h - $pad );
		}
	}

	/**
	 * Composite watermark with Imagick.
	 *
	 * @param string $file_path       Base image path.
	 * @param string $watermark_path  Watermark path.
	 * @return bool
	 */
	private function watermark_with_imagick( $file_path, $watermark_path ) {
		if ( ! extension_loaded( 'imagick' ) || ! class_exists( 'Imagick' ) ) {
			return false;
		}

		try {
			$base = new Imagick( $file_path );
			$wm   = new Imagick( $watermark_path );

			$image_w = $base->getImageWidth();
			$image_h = $base->getImageHeight();
			$wm_w    = $wm->getImageWidth();
			$wm_h    = $wm->getImageHeight();

			$scale_pct = (int) $this->settings->get( 'watermark_scale', 20 );
			$target_w  = max( 10, (int) round( $image_w * ( $scale_pct / 100 ) ) );
			$ratio     = $target_w / max( 1, $wm_w );
			$target_h  = max( 10, (int) round( $wm_h * $ratio ) );

			$wm->resizeImage( $target_w, $target_h, Imagick::FILTER_LANCZOS, 1, true );

			$opacity = (int) $this->settings->get( 'watermark_opacity', 80 );
			if ( $opacity < 100 ) {
				$factor = max( 0.01, min( 1, $opacity / 100 ) );
				if ( method_exists( $wm, 'getImageAlphaChannel' ) && ! $wm->getImageAlphaChannel() ) {
					$wm->setImageAlphaChannel( defined( 'Imagick::ALPHACHANNEL_OPAQUE' ) ? Imagick::ALPHACHANNEL_OPAQUE : 1 );
				}
				$wm->evaluateImage( Imagick::EVALUATE_MULTIPLY, $factor, Imagick::CHANNEL_ALPHA );
			}

			list( $dest_x, $dest_y ) = $this->watermark_destination(
				$this->settings->get( 'watermark_position', 'bottom-right' ),
				$image_w,
				$image_h,
				$wm->getImageWidth(),
				$wm->getImageHeight()
			);

			$base->compositeImage( $wm, Imagick::COMPOSITE_OVER, max( 0, $dest_x ), max( 0, $dest_y ) );
			$result = $base->writeImage( $file_path );

			$wm->destroy();
			$base->destroy();

			return (bool) $result;
		} catch ( Exception $e ) {
			$this->logger->exception( $e, 'Imagick watermark failed', array( 'file' => $file_path, 'step' => 'watermark_imagick' ) );
			return false;
		}
	}

	/**
	 * Composite watermark with GD.
	 *
	 * @param string $file_path      Base image path.
	 * @param string $watermark_path Watermark path.
	 * @return bool
	 */
	private function watermark_with_gd( $file_path, $watermark_path ) {
		$base = $this->load_gd_image( $file_path );
		$wm   = $this->load_gd_image( $watermark_path );

		if ( ! $base || ! $wm ) {
			if ( $base ) {
				imagedestroy( $base );
			}
			if ( $wm ) {
				imagedestroy( $wm );
			}
			return false;
		}

		$this->ensure_gd_truecolor( $base );
		$this->ensure_gd_truecolor( $wm );

		$image_w = imagesx( $base );
		$image_h = imagesy( $base );
		$wm_w    = imagesx( $wm );
		$wm_h    = imagesy( $wm );

		$scale_pct = (int) $this->settings->get( 'watermark_scale', 20 );
		$target_w  = max( 10, (int) round( $image_w * ( $scale_pct / 100 ) ) );
		$ratio     = $target_w / max( 1, $wm_w );
		$target_h  = max( 10, (int) round( $wm_h * $ratio ) );

		$scaled = imagecreatetruecolor( $target_w, $target_h );
		if ( ! $scaled ) {
			imagedestroy( $base );
			imagedestroy( $wm );
			return false;
		}

		imagealphablending( $scaled, false );
		imagesavealpha( $scaled, true );
		$transparent = imagecolorallocatealpha( $scaled, 0, 0, 0, 127 );
		imagefilledrectangle( $scaled, 0, 0, $target_w, $target_h, $transparent );
		imagealphablending( $scaled, true );
		imagecopyresampled( $scaled, $wm, 0, 0, 0, 0, $target_w, $target_h, $wm_w, $wm_h );
		imagedestroy( $wm );

		$opacity = (int) $this->settings->get( 'watermark_opacity', 80 );
		if ( $opacity < 100 ) {
			$this->gd_apply_opacity( $scaled, $opacity );
		}

		list( $dest_x, $dest_y ) = $this->watermark_destination(
			$this->settings->get( 'watermark_position', 'bottom-right' ),
			$image_w,
			$image_h,
			$target_w,
			$target_h
		);

		imagealphablending( $base, true );
		imagecopy( $base, $scaled, max( 0, $dest_x ), max( 0, $dest_y ), 0, 0, $target_w, $target_h );
		imagedestroy( $scaled );

		$saved = $this->save_gd_image( $base, $file_path );
		imagedestroy( $base );

		return $saved;
	}

	/**
	 * Apply 0–100 opacity to a GD image with alpha.
	 *
	 * @param resource|\GdImage $image   GD image.
	 * @param int               $opacity Percent.
	 */
	private function gd_apply_opacity( $image, $opacity ) {
		$factor = max( 0, min( 100, $opacity ) ) / 100;
		$width  = imagesx( $image );
		$height = imagesy( $image );

		imagealphablending( $image, false );
		imagesavealpha( $image, true );

		for ( $x = 0; $x < $width; $x++ ) {
			for ( $y = 0; $y < $height; $y++ ) {
				$rgba  = imagecolorat( $image, $x, $y );
				$alpha = ( $rgba >> 24 ) & 0x7F;
				$r     = ( $rgba >> 16 ) & 0xFF;
				$g     = ( $rgba >> 8 ) & 0xFF;
				$b     = $rgba & 0xFF;
				$new_a = (int) min( 127, round( 127 - ( ( 127 - $alpha ) * $factor ) ) );
				$color = imagecolorallocatealpha( $image, $r, $g, $b, $new_a );
				imagesetpixel( $image, $x, $y, $color );
			}
		}
	}

	/**
	 * Save a GD image back to disk using the source mime type.
	 *
	 * @param resource|\GdImage $image     GD image.
	 * @param string            $file_path Destination path.
	 * @return bool
	 */
	private function save_gd_image( $image, $file_path ) {
		$mime    = wp_get_image_mime( $file_path );
		$quality = $this->get_quality_for_file( $file_path );

		switch ( $mime ) {
			case 'image/png':
				return function_exists( 'imagepng' ) ? (bool) imagepng( $image, $file_path ) : false;
			case 'image/webp':
				return function_exists( 'imagewebp' ) ? (bool) imagewebp( $image, $file_path, $quality ) : false;
			case 'image/jpeg':
			case 'image/jpg':
			default:
				return function_exists( 'imagejpeg' ) ? (bool) imagejpeg( $image, $file_path, $quality ) : false;
		}
	}

	/**
	 * Apply watermark with error isolation.
	 *
	 * @param string $file_path File path.
	 * @param array  $errors    Errors collector.
	 */
	private function safe_apply_watermark_to_file( $file_path, array &$errors ) {
		try {
			$result = $this->apply_watermark_to_file( $file_path );
			if ( is_wp_error( $result ) ) {
				$this->record_step_error( $errors, $result, 'watermark', $file_path );
			}
		} catch ( Exception $e ) {
			$this->record_exception( $errors, $e, 'watermark', $file_path );
		} catch ( Throwable $e ) {
			$this->record_exception( $errors, $e, 'watermark', $file_path );
		}
	}
}
