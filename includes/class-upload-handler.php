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
	 * When true, skip queue deferral (used while processing queue/batch items).
	 *
	 * @var bool
	 */
	private static $force_immediate = false;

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
	 * Logger instance.
	 *
	 * @var WSIC_Logger
	 */
	private $logger;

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
	 * Run a callback with immediate processing (ignore queue deferral).
	 *
	 * @param callable $callback Callback.
	 * @return mixed
	 */
	public static function with_immediate_processing( $callback ) {
		$previous               = self::$force_immediate;
		self::$force_immediate = true;
		try {
			return $callback();
		} finally {
			self::$force_immediate = $previous;
		}
	}

	/**
	 * Whether upload processing should be deferred to the queue.
	 *
	 * @return bool
	 */
	private function should_defer_to_queue() {
		return ! self::$force_immediate && WSIC_Queue::instance()->is_enabled();
	}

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
		$this->logger     = WSIC_Logger::instance();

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
			$this->logger->wp_error( $result, 'Upload validation failed', array(
				'step' => 'validate',
				'file' => $file['name'] ?? '',
			) );
		}

		return $file;
	}

	/**
	 * Process uploaded file after WordPress handles it.
	 *
	 * Errors are logged and counted as failures; the upload itself is never aborted.
	 *
	 * @param array  $upload Upload result.
	 * @param string $context Upload context.
	 * @return array
	 */
	public function process_uploaded_file( array $upload, $context = 'upload' ) {
		if ( ! in_array( $context, array( 'upload', 'sideload' ), true ) || empty( $upload['file'] ) ) {
			return $upload;
		}

		$mime = $upload['type'] ?? '';
		if ( ! $mime && ! empty( $upload['file'] ) ) {
			$mime = (string) wp_get_image_mime( $upload['file'] );
			$upload['type'] = $mime;
		}

		if ( ! $this->is_processable_mime( $mime ) ) {
			return $upload;
		}

		// Queue mode: defer compression until scheduled/manual queue processing.
		if ( $this->should_defer_to_queue() ) {
			return $upload;
		}

		$file_path = $upload['file'];
		$this->pre_process_size = file_exists( $file_path ) ? (int) filesize( $file_path ) : 0;

		try {
			$result = $this->processor->process( $file_path, $this->pre_process_size, true );
		} catch ( Exception $e ) {
			$this->logger->exception( $e, 'Upload processing exception', array( 'file' => $file_path, 'step' => 'upload' ) );
			$this->statistics->record_failure();
			return $upload;
		} catch ( Throwable $e ) {
			$this->logger->exception( $e, 'Upload processing exception', array( 'file' => $file_path, 'step' => 'upload' ) );
			$this->statistics->record_failure();
			return $upload;
		}

		if ( is_wp_error( $result ) ) {
			$this->statistics->record_failure();
			$this->logger->wp_error( $result, 'Upload processing failed', array( 'file' => $file_path, 'step' => 'upload' ) );
			return $upload;
		}

		$this->record_process_outcome( $result, $file_path );

		$new_original = $result['paths']['original'] ?? $file_path;
		if ( $new_original && $new_original !== $file_path ) {
			$mime = wp_get_image_mime( $new_original );
			$this->retarget_upload( $upload, $new_original, $mime ? $mime : 'image/jpeg' );
			$result['paths']['original'] = $new_original;
		}

		if ( $this->settings->get( 'delete_original', false ) ) {
			try {
				$this->maybe_replace_with_alt_format( $upload, $result );
			} catch ( Exception $e ) {
				$this->logger->exception( $e, 'Replace with alt format failed', array( 'file' => $file_path, 'step' => 'delete_original' ) );
				$this->statistics->record_failure();
			} catch ( Throwable $e ) {
				$this->logger->exception( $e, 'Replace with alt format failed', array( 'file' => $file_path, 'step' => 'delete_original' ) );
				$this->statistics->record_failure();
			}
		}

		self::$pending_paths[ $upload['file'] ] = $result['paths'];

		return $upload;
	}

	/**
	 * Record stats for a process result (partial failures count separately).
	 *
	 * @param array  $result    Process result.
	 * @param string $file_path File path.
	 */
	private function record_process_outcome( array $result, $file_path ) {
		$error_count = ! empty( $result['errors'] ) ? count( $result['errors'] ) : 0;

		if ( $error_count > 0 ) {
			for ( $i = 0; $i < $error_count; $i++ ) {
				$this->statistics->record_failure();
			}
		}

		$paths = $result['paths'] ?? array();
		$did_work = count( $paths ) > 1 || empty( $result['has_errors'] );

		if ( $did_work || empty( $result['has_errors'] ) ) {
			$this->statistics->record_success(
				(int) ( $result['original_size'] ?? 0 ),
				(int) ( $result['final_size'] ?? 0 )
			);
		}

		if ( $error_count > 0 ) {
			$this->logger->warning(
				'Partial processing',
				sprintf( '%d step(s) failed during processing', $error_count ),
				array(
					'file'   => $file_path,
					'errors' => $result['errors'],
					'step'   => 'outcome',
				)
			);
		}
	}

	/**
	 * Process all generated thumbnails.
	 *
	 * @param array $metadata    Attachment metadata.
	 * @param int   $attachment_id Attachment ID.
	 * @return array
	 */
	public function process_thumbnails( array $metadata, $attachment_id ) {
		try {
			return $this->do_process_thumbnails( $metadata, $attachment_id );
		} catch ( Exception $e ) {
			$this->logger->exception( $e, 'Thumbnail processing exception', array(
				'attachment_id' => $attachment_id,
				'step'          => 'thumbnails',
			) );
			$this->statistics->record_failure();
			return $metadata;
		} catch ( Throwable $e ) {
			$this->logger->exception( $e, 'Thumbnail processing exception', array(
				'attachment_id' => $attachment_id,
				'step'          => 'thumbnails',
			) );
			$this->statistics->record_failure();
			return $metadata;
		}
	}

	/**
	 * Internal thumbnail processing.
	 *
	 * @param array $metadata      Attachment metadata.
	 * @param int   $attachment_id Attachment ID.
	 * @return array
	 */
	private function do_process_thumbnails( array $metadata, $attachment_id ) {
		if ( empty( $metadata['file'] ) ) {
			return $metadata;
		}

		// Queue mode: keep original upload untouched and enqueue for later processing.
		if ( $this->should_defer_to_queue() ) {
			$result = WSIC_Queue::instance()->enqueue( (int) $attachment_id );
			if ( is_wp_error( $result ) ) {
				$this->logger->wp_error( $result, 'Failed to enqueue uploaded image', array(
					'attachment_id' => $attachment_id,
					'step'          => 'queue',
				) );
			}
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
					$this->statistics->record_failure();
					$this->logger->wp_error( $result, 'Thumbnail processing failed', array(
						'file'          => $thumb_path,
						'attachment_id' => $attachment_id,
						'size'          => $size_name,
						'step'          => 'thumbnail',
					) );
					continue;
				}

				if ( ! empty( $result['has_errors'] ) ) {
					foreach ( $result['errors'] as $ignored ) {
						$this->statistics->record_failure();
					}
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
		$paths     = array();

		if ( isset( self::$pending_paths[ $main_file ] ) ) {
			$paths = self::$pending_paths[ $main_file ];
			unset( self::$pending_paths[ $main_file ] );
		} else {
			$existing = get_post_meta( $attachment_id, '_wsic_paths', true );
			if ( ! empty( $existing ) && is_array( $existing ) ) {
				$paths = $existing;
			} elseif ( file_exists( $main_file ) ) {
				$processor_result = $this->processor->process( $main_file, 0, true );
				if ( is_wp_error( $processor_result ) ) {
					$this->statistics->record_failure();
					$this->logger->wp_error( $processor_result, 'Main file reprocess failed', array(
						'file'          => $main_file,
						'attachment_id' => $attachment_id,
						'step'          => 'metadata',
					) );
				} else {
					if ( ! empty( $processor_result['has_errors'] ) ) {
						foreach ( $processor_result['errors'] as $ignored ) {
							$this->statistics->record_failure();
						}
					}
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

		if ( ! empty( $paths ) ) {
			update_post_meta( $attachment_id, '_wsic_paths', $paths );
			update_post_meta( $attachment_id, '_wsic_processed', time() );
		}

		return $metadata;
	}

	/**
	 * Process thumbnails for an existing attachment (used after size regeneration).
	 *
	 * @param int    $attachment_id Attachment ID.
	 * @param string $main_file     Main file path.
	 * @return bool|WP_Error
	 */
	public function process_attachment_thumbnails( $attachment_id, $main_file ) {
		$metadata = wp_get_attachment_metadata( $attachment_id );
		if ( ! is_array( $metadata ) || empty( $metadata['sizes'] ) ) {
			return true;
		}

		$upload_dir = wp_upload_dir();
		$base_dir   = $upload_dir['basedir'];
		$main_dir   = dirname( $metadata['file'] );

		foreach ( $metadata['sizes'] as $size_name => $size_data ) {
			$thumb_path = $base_dir . '/' . $main_dir . '/' . $size_data['file'];

			if ( ! file_exists( $thumb_path ) ) {
				continue;
			}

			$original_thumb_size = filesize( $thumb_path );
			$result              = $this->processor->process_thumbnail( $thumb_path );

			if ( is_wp_error( $result ) ) {
				continue;
			}

			if ( ! empty( $result['has_errors'] ) ) {
				foreach ( $result['errors'] as $ignored ) {
					$this->statistics->record_failure();
				}
			}

			$this->statistics->record_success( $original_thumb_size, $result['final_size'] );

			if ( ! empty( $result['paths']['webp'] ) ) {
				$metadata['sizes'][ $size_name ]['wsic_webp'] = basename( $result['paths']['webp'] );
			}
			if ( ! empty( $result['paths']['avif'] ) ) {
				$metadata['sizes'][ $size_name ]['wsic_avif'] = basename( $result['paths']['avif'] );
			}
		}

		wp_update_attachment_metadata( $attachment_id, $metadata );
		return true;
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
	 * Point the upload array at a new file (PNG→JPEG or delete-original).
	 *
	 * @param array  $upload   Upload array.
	 * @param string $new_path New absolute path.
	 * @param string $mime     MIME type.
	 */
	private function retarget_upload( array &$upload, $new_path, $mime ) {
		$old_path = $upload['file'] ?? '';
		$upload['file'] = $new_path;
		$upload['type'] = $mime;

		if ( ! empty( $upload['url'] ) && $old_path ) {
			$upload['url'] = str_replace( wp_basename( $old_path ), wp_basename( $new_path ), $upload['url'] );
		}
	}

	/**
	 * Update an existing attachment to a new file path and mime type.
	 *
	 * @param int    $attachment_id Attachment ID.
	 * @param string $new_path      Absolute path.
	 * @param string $mime_type     MIME type.
	 * @return bool
	 */
	public function sync_attachment_path( $attachment_id, $new_path, $mime_type ) {
		$attachment_id = absint( $attachment_id );
		if ( ! $attachment_id || ! $new_path || ! file_exists( $new_path ) ) {
			return false;
		}

		update_attached_file( $attachment_id, $new_path );

		$uploads  = wp_upload_dir();
		$relative = _wp_relative_upload_path( $new_path );
		$new_url  = trailingslashit( $uploads['baseurl'] ) . str_replace( DIRECTORY_SEPARATOR, '/', ltrim( $relative, '/' ) );

		wp_update_post(
			array(
				'ID'             => $attachment_id,
				'post_mime_type' => $mime_type,
				'guid'           => $new_url,
			)
		);

		$metadata = wp_get_attachment_metadata( $attachment_id );
		if ( is_array( $metadata ) && $relative ) {
			$metadata['file'] = $relative;
			wp_update_attachment_metadata( $attachment_id, $metadata );
		}

		return true;
	}

	/**
	 * Replace attachment original with generated WebP/AVIF when delete_original is on.
	 *
	 * @param int   $attachment_id Attachment ID.
	 * @param array $result        Processor result (sidecar key is removed if the alt file becomes the original).
	 * @return bool True if the attached file changed.
	 */
	public function replace_attachment_with_alt_format( $attachment_id, array &$result ) {
		$alt = $this->settings->get( 'alt_format', 'webp' );
		$key = in_array( $alt, array( 'webp', 'avif' ), true ) ? $alt : '';

		if ( ! $key || empty( $result['paths'][ $key ] ) || ! file_exists( $result['paths'][ $key ] ) ) {
			return false;
		}

		$modern   = $result['paths'][ $key ];
		$original = $result['paths']['original'] ?? get_attached_file( $attachment_id );
		$mime     = 'avif' === $key ? 'image/avif' : 'image/webp';

		$changed = $this->sync_attachment_path( $attachment_id, $modern, $mime );

		if ( $original && $original !== $modern && file_exists( $original ) ) {
			wp_delete_file( $original );
		}

		if ( $changed ) {
			$result['paths']['original'] = $modern;
			unset( $result['paths'][ $key ] );
		}

		return $changed;
	}

	/**
	 * Replace original with modern format if delete_original is enabled.
	 *
	 * @param array $upload Upload array.
	 * @param array $result Processing result.
	 */
	private function maybe_replace_with_alt_format( array &$upload, array &$result ) {
		$alt = $this->settings->get( 'alt_format', 'webp' );
		$key = in_array( $alt, array( 'webp', 'avif' ), true ) ? $alt : '';

		if ( ! $key || empty( $result['paths'][ $key ] ) ) {
			return;
		}

		$original = $result['paths']['original'] ?? ( $upload['file'] ?? '' );
		$modern   = $result['paths'][ $key ];

		if ( ! $modern || ! file_exists( $modern ) ) {
			return;
		}

		$mime = 'avif' === $key ? 'image/avif' : 'image/webp';
		$this->retarget_upload( $upload, $modern, $mime );
		$result['paths']['original'] = $modern;
		unset( $result['paths'][ $key ] );

		if ( $original && $original !== $modern && file_exists( $original ) ) {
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
