<?php
/**
 * WordPress upload hooks handler.
 *
 * @package WebsilaImageCompressor
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class WSIC_Upload_Handler
 */
class WSIC_Upload_Handler {

	/**
	 * Singleton instance.
	 *
	 * @var WSIC_Upload_Handler|null
	 */
	private static $instance = null;

	/**
	 * Validator instance.
	 *
	 * @var WSIC_Validator
	 */
	private $validator;

	/**
	 * Processor instance.
	 *
	 * @var WSIC_Image_Processor
	 */
	private $processor;

	/**
	 * Statistics instance.
	 *
	 * @var WSIC_Statistics
	 */
	private $statistics;

	/**
	 * Settings instance.
	 *
	 * @var WSIC_Settings
	 */
	private $settings;

	/**
	 * Original file size before processing (for stats).
	 *
	 * @var int
	 */
	private $pre_process_size = 0;

	/**
	 * Paths from recently processed uploads, keyed by file path.
	 *
	 * @var array
	 */
	private static $pending_paths = array();

	/**
	 * Get singleton instance.
	 *
	 * @return WSIC_Upload_Handler
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		$this->validator  = new WSIC_Validator();
		$this->processor  = new WSIC_Image_Processor();
		$this->statistics = WSIC_Statistics::instance();
		$this->settings   = WSIC_Settings::instance();

		add_filter( 'wp_handle_upload_prefilter', array( $this, 'validate_before_upload' ) );
		add_filter( 'wp_handle_upload', array( $this, 'process_uploaded_file' ), 10, 2 );
		add_filter( 'wp_generate_attachment_metadata', array( $this, 'process_thumbnails' ), 10, 2 );
		add_filter( 'wp_get_attachment_metadata', array( $this, 'add_alt_formats_to_metadata' ), 10, 2 );
	}

	/**
	 * Validate file before upload.
	 *
	 * @param array $file Upload file array.
	 * @return array
	 */
	public function validate_before_upload( array $file ) {
		if ( ! $this->is_image_upload( $file ) ) {
			return $file;
		}

		$result = $this->validator->validate_upload( $file );

		if ( is_wp_error( $result ) ) {
			$file['error'] = $result->get_error_message();
			$this->statistics->record_failure();
		}

		return $file;
	}

	/**
	 * Process uploaded file after WordPress handles it.
	 *
	 * @param array  $upload Upload result.
	 * @param string $context Upload context.
	 * @return array
	 */
	public function process_uploaded_file( array $upload, $context = 'upload' ) {
		if ( 'upload' !== $context || empty( $upload['file'] ) ) {
			return $upload;
		}

		if ( ! $this->is_processable_mime( $upload['type'] ?? '' ) ) {
			return $upload;
		}

		$file_path = $upload['file'];
		$this->pre_process_size = filesize( $file_path );

		$result = $this->processor->process( $file_path, $this->pre_process_size );

		if ( is_wp_error( $result ) ) {
			$this->statistics->record_failure();
			return $upload;
		}

		$this->statistics->record_success( $result['original_size'], $result['final_size'] );

		if ( $this->settings->get( 'delete_original', false ) ) {
			$this->maybe_replace_with_webp( $upload, $result );
		}

		self::$pending_paths[ $file_path ] = $result['paths'];

		return $upload;
	}

	/**
	 * Process all generated thumbnails.
	 *
	 * @param array $metadata    Attachment metadata.
	 * @param int   $attachment_id Attachment ID.
	 * @return array
	 */
	public function process_thumbnails( array $metadata, $attachment_id ) {
		if ( empty( $metadata['file'] ) ) {
			return $metadata;
		}

		$upload_dir = wp_upload_dir();
		$base_dir   = $upload_dir['basedir'];
		$main_dir   = dirname( $metadata['file'] );

		if ( ! empty( $metadata['sizes'] ) ) {
			foreach ( $metadata['sizes'] as $size_name => $size_data ) {
				$thumb_path = $base_dir . '/' . $main_dir . '/' . $size_data['file'];

				if ( ! file_exists( $thumb_path ) ) {
					continue;
				}

				$original_thumb_size = filesize( $thumb_path );
				$result = $this->processor->process_thumbnail( $thumb_path );

				if ( is_wp_error( $result ) ) {
					continue;
				}

				$this->statistics->record_success( $original_thumb_size, $result['final_size'] );

				if ( ! empty( $result['paths']['webp'] ) ) {
					$metadata['sizes'][ $size_name ]['wsic_webp'] = basename( $result['paths']['webp'] );
				}
				if ( ! empty( $result['paths']['avif'] ) ) {
					$metadata['sizes'][ $size_name ]['wsic_avif'] = basename( $result['paths']['avif'] );
				}
			}
		}

		$main_file = $base_dir . '/' . $metadata['file'];

		if ( isset( self::$pending_paths[ $main_file ] ) ) {
			$paths = self::$pending_paths[ $main_file ];
			unset( self::$pending_paths[ $main_file ] );
		} else {
			$paths = get_post_meta( $attachment_id, '_wsic_paths', true );
			if ( empty( $paths ) && file_exists( $main_file ) ) {
				$processor_result = $this->processor->process( $main_file );
				if ( ! is_wp_error( $processor_result ) ) {
					$paths = $processor_result['paths'];
				}
			}
		}

		if ( ! empty( $paths['webp'] ) ) {
			$metadata['wsic_webp'] = basename( $paths['webp'] );
		}
		if ( ! empty( $paths['avif'] ) ) {
			$metadata['wsic_avif'] = basename( $paths['avif'] );
		}

		update_post_meta( $attachment_id, '_wsic_paths', $paths );
		update_post_meta( $attachment_id, '_wsic_processed', time() );

		return $metadata;
	}

	/**
	 * Add alt format info to attachment metadata on read.
	 *
	 * @param array $metadata      Attachment metadata.
	 * @param int   $attachment_id Attachment ID.
	 * @return array
	 */
	public function add_alt_formats_to_metadata( $metadata, $attachment_id ) {
		if ( ! is_array( $metadata ) ) {
			return $metadata;
		}

		$paths = get_post_meta( $attachment_id, '_wsic_paths', true );
		if ( empty( $paths ) ) {
			return $metadata;
		}

		if ( ! empty( $paths['webp'] ) ) {
			$metadata['wsic_webp'] = basename( $paths['webp'] );
		}
		if ( ! empty( $paths['avif'] ) ) {
			$metadata['wsic_avif'] = basename( $paths['avif'] );
		}

		return $metadata;
	}

	/**
	 * Replace original with WebP if delete_original is enabled.
	 *
	 * @param array $upload Upload array.
	 * @param array $result Processing result.
	 */
	private function maybe_replace_with_webp( array &$upload, array $result ) {
		if ( empty( $result['paths']['webp'] ) ) {
			return;
		}

		$original = $result['paths']['original'];
		$webp     = $result['paths']['webp'];

		if ( file_exists( $original ) && file_exists( $webp ) ) {
			wp_delete_file( $original );
		}
	}

	/**
	 * Check if upload is an image.
	 *
	 * @param array $file File array.
	 * @return bool
	 */
	private function is_image_upload( array $file ) {
		$type = $file['type'] ?? '';
		if ( $type ) {
			return $this->is_processable_mime( $type );
		}

		$filetype = wp_check_filetype( $file['name'] ?? '' );
		return $this->is_processable_mime( $filetype['type'] ?? '' );
	}

	/**
	 * Check if MIME type is processable.
	 *
	 * @param string $mime MIME type.
	 * @return bool
	 */
	private function is_processable_mime( $mime ) {
		return in_array( $mime, WSIC_Validator::ALLOWED_MIMES, true );
	}
}
