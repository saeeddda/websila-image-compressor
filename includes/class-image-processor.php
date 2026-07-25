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
	 * Constructor.
	 */
	public function __construct() {
		$this->settings = WSIC_Settings::instance();
	}

	/**
	 * Process an image file through the full pipeline.
	 *
	 * @param string $file_path Absolute path to the image.
	 * @param int    $original_size Original file size before processing.
	 * @return array|WP_Error Processing result with paths and sizes.
	 */
	public function process( $file_path, $original_size = 0 ) {
		if ( ! file_exists( $file_path ) ) {
			return new WP_Error(
				'wsic_file_not_found',
				__( 'فایل یافت نشد.', 'websila-image-compressor' )
			);
		}

		if ( 0 === $original_size ) {
			$original_size = filesize( $file_path );
		}

		$editor = wp_get_image_editor( $file_path );
		if ( is_wp_error( $editor ) ) {
			return $editor;
		}

		if ( $this->settings->get( 'resize_enabled', true ) ) {
			$result = $this->resize( $editor, $file_path );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			$editor = $result;
		}

		if ( $this->settings->get( 'exif_removal_enabled', true ) ) {
			$this->strip_exif( $file_path );
		}

		$quality = $this->get_quality_for_file( $file_path );
		$editor->set_quality( $quality );

		$saved = $editor->save( $file_path );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}

		$generated = array(
			'original' => $file_path,
		);

		if ( $this->settings->get( 'webp_enabled', true ) ) {
			$webp_path = $this->generate_webp( $file_path );
			if ( $webp_path ) {
				$generated['webp'] = $webp_path;
			}
		}

		if ( $this->settings->get( 'avif_enabled', true ) && $this->supports_avif() ) {
			$avif_path = $this->generate_avif( $file_path );
			if ( $avif_path ) {
				$generated['avif'] = $avif_path;
			}
		}

		$final_size = $this->calculate_total_size( $generated );

		return array(
			'paths'         => $generated,
			'original_size' => $original_size,
			'final_size'    => $final_size,
		);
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
			$ratio      = $max_width / $size['width'];
			$new_width  = $max_width;
			$new_height = (int) round( $size['height'] * $ratio );
			$needs_resize = true;
		}

		if ( $max_height > 0 && $new_height > $max_height ) {
			$ratio      = $max_height / $new_height;
			$new_height = $max_height;
			$new_width  = (int) round( $new_width * $ratio );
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
	 * Strip EXIF metadata from image file.
	 *
	 * @param string $file_path File path.
	 */
	public function strip_exif( $file_path ) {
		if ( ! function_exists( 'exif_read_data' ) ) {
			return;
		}

		$mime = wp_get_image_mime( $file_path );
		if ( ! in_array( $mime, array( 'image/jpeg', 'image/jpg' ), true ) ) {
			return;
		}

		$editor = wp_get_image_editor( $file_path );
		if ( is_wp_error( $editor ) ) {
			return;
		}

		$quality = $this->settings->get( 'jpeg_quality', 82 );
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
				return 9;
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
		$quality   = (int) $this->settings->get( 'webp_quality', 82 );

		if ( $this->generate_webp_with_imagick( $file_path, $webp_path, $quality ) ) {
			return $webp_path;
		}

		if ( $this->generate_webp_with_gd( $file_path, $webp_path, $quality ) ) {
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

		$avif_path = preg_replace( '/\.[^.]+$/', '.avif', $file_path );
		$quality   = (int) $this->settings->get( 'avif_quality', 65 );

		if ( $this->generate_avif_with_imagick( $file_path, $avif_path ) ) {
			return $avif_path;
		}

		if ( $this->generate_avif_with_gd( $file_path, $avif_path, $quality ) ) {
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

			return $result && file_exists( $dest );
		} catch ( Exception $e ) {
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
			imagealphablending( $image, true );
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
		$total = 0;
		foreach ( $paths as $path ) {
			if ( file_exists( $path ) ) {
				$total += filesize( $path );
			}
		}
		return $total;
	}

	/**
	 * Process a thumbnail file.
	 *
	 * @param string $file_path Thumbnail file path.
	 * @return array|WP_Error
	 */
	public function process_thumbnail( $file_path ) {
		return $this->process( $file_path );
	}
}
