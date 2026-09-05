<?php
/**
 * Batch optimization for existing media library images.
 *
 * @package WebsilaImageCompressor
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class WSIC_Batch_Optimizer
 */
class WSIC_Batch_Optimizer {

	const STATE_OPTION = 'wsic_batch_state';

	/**
	 * Singleton instance.
	 *
	 * @var WSIC_Batch_Optimizer|null
	 */
	private static $instance = null;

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
	 * Get singleton instance.
	 *
	 * @return WSIC_Batch_Optimizer
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Default batch state.
	 *
	 * @return array
	 */
	public static function get_default_state() {
		return array(
			'status'     => 'idle',
			'total'      => 0,
			'processed'  => 0,
			'failed'     => 0,
			'offset'     => 0,
			'started_at' => 0,
			'failures'   => array(),
		);
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		$this->processor  = new WSIC_Image_Processor();
		$this->statistics = WSIC_Statistics::instance();
		$this->settings   = WSIC_Settings::instance();
		$this->logger     = WSIC_Logger::instance();

		add_action( 'wp_ajax_wsic_start_batch', array( $this, 'ajax_start_batch' ) );
		add_action( 'wp_ajax_wsic_process_batch', array( $this, 'ajax_process_batch' ) );
		add_action( 'wp_ajax_wsic_stop_batch', array( $this, 'ajax_stop_batch' ) );
		add_action( 'wp_ajax_wsic_batch_status', array( $this, 'ajax_batch_status' ) );
		add_action( 'wp_ajax_wsic_batch_failures', array( $this, 'ajax_batch_failures' ) );
		add_action( 'wp_ajax_wsic_clear_batch_failures', array( $this, 'ajax_clear_batch_failures' ) );
	}

	/**
	 * Get current batch state.
	 *
	 * @return array
	 */
	public function get_state() {
		return wp_parse_args(
			get_option( self::STATE_OPTION, array() ),
			self::get_default_state()
		);
	}

	/**
	 * Update batch state.
	 *
	 * @param array $state New state values.
	 */
	private function update_state( array $state ) {
		$current = $this->get_state();
		update_option( self::STATE_OPTION, wp_parse_args( $state, $current ) );
	}

	/**
	 * Record a batch failure for admin display.
	 *
	 * @param int               $attachment_id Attachment ID.
	 * @param string|WP_Error   $error         Error message or object.
	 */
	private function record_failure( $attachment_id, $error ) {
		$message = is_wp_error( $error ) ? $error->get_error_message() : (string) $error;

		update_post_meta( $attachment_id, '_wsic_last_error', array(
			'message' => $message,
			'context' => 'batch',
			'time'    => time(),
		) );

		$state    = $this->get_state();
		$failures = isset( $state['failures'] ) && is_array( $state['failures'] ) ? $state['failures'] : array();

		array_unshift(
			$failures,
			array(
				'attachment_id' => $attachment_id,
				'title'         => get_the_title( $attachment_id ) ?: sprintf( '#%d', $attachment_id ),
				'message'       => $message,
				'time'          => time(),
				'edit_link'     => get_edit_post_link( $attachment_id, 'raw' ),
			)
		);

		$this->update_state( array( 'failures' => array_slice( $failures, 0, 100 ) ) );
	}

	/**
	 * Get batch failures for admin UI.
	 *
	 * @return array
	 */
	public function get_failures() {
		$state = $this->get_state();
		return isset( $state['failures'] ) && is_array( $state['failures'] ) ? $state['failures'] : array();
	}

	/**
	 * Clear batch failure log.
	 */
	public function clear_failures() {
		$this->update_state( array( 'failures' => array() ) );
	}

	/**
	 * Count unprocessed images in media library.
	 *
	 * @return int
	 */
	public function count_unprocessed() {
		global $wpdb;

		$count = $wpdb->get_var(
			"SELECT COUNT(DISTINCT p.ID)
			FROM {$wpdb->posts} p
			LEFT JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_wsic_processed'
			LEFT JOIN {$wpdb->postmeta} sk ON p.ID = sk.post_id AND sk.meta_key = '_wsic_skipped'
			WHERE p.post_type = 'attachment'
			AND p.post_mime_type LIKE 'image/%'
			AND pm.meta_id IS NULL
			AND sk.meta_id IS NULL"
		);

		return (int) $count;
	}

	/**
	 * Count images marked as processed (_wsic_processed).
	 *
	 * @return int
	 */
	public function count_processed() {
		global $wpdb;

		$count = $wpdb->get_var(
			"SELECT COUNT(DISTINCT p.ID)
			FROM {$wpdb->posts} p
			INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_wsic_processed'
			WHERE p.post_type = 'attachment'
			AND p.post_mime_type LIKE 'image/%'"
		);

		return (int) $count;
	}

	/**
	 * Count all image attachments in the media library.
	 *
	 * @return int
	 */
	public function count_total_images() {
		global $wpdb;

		$count = $wpdb->get_var(
			"SELECT COUNT(*)
			FROM {$wpdb->posts} p
			WHERE p.post_type = 'attachment'
			AND p.post_mime_type LIKE 'image/%'"
		);

		return (int) $count;
	}

	/**
	 * Get batch of unprocessed attachment IDs.
	 *
	 * @param int $limit  Number of items.
	 * @param int $offset Offset.
	 * @return array
	 */
	public function get_unprocessed_batch( $limit, $offset = 0 ) {
		global $wpdb;

		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT p.ID
				FROM {$wpdb->posts} p
				LEFT JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_wsic_processed'
				LEFT JOIN {$wpdb->postmeta} sk ON p.ID = sk.post_id AND sk.meta_key = '_wsic_skipped'
				WHERE p.post_type = 'attachment'
				AND p.post_mime_type LIKE 'image/%'
				AND pm.meta_id IS NULL
				AND sk.meta_id IS NULL
				ORDER BY p.ID ASC
				LIMIT %d OFFSET %d",
				$limit,
				$offset
			)
		);

		return array_map( 'intval', $ids );
	}

	/**
	 * Process a single attachment.
	 *
	 * @param int  $attachment_id      Attachment ID.
	 * @param bool $skip_unprocessable Mark unsupported files skipped instead of erroring.
	 * @return bool|WP_Error
	 */
	public function process_attachment( $attachment_id, $skip_unprocessable = true ) {
		try {
			return $this->do_process_attachment( $attachment_id, $skip_unprocessable );
		} catch ( Exception $e ) {
			$this->logger->exception( $e, 'Batch attachment exception', array(
				'attachment_id' => $attachment_id,
				'step'          => 'batch',
			) );
			$this->statistics->record_failure();
			$error = new WP_Error( 'wsic_batch_exception', $e->getMessage() );
			$this->record_failure( $attachment_id, $error );
			return $error;
		} catch ( Throwable $e ) {
			$this->logger->exception( $e, 'Batch attachment exception', array(
				'attachment_id' => $attachment_id,
				'step'          => 'batch',
			) );
			$this->statistics->record_failure();
			$error = new WP_Error( 'wsic_batch_exception', $e->getMessage() );
			$this->record_failure( $attachment_id, $error );
			return $error;
		}
	}

	/**
	 * Internal attachment processing.
	 *
	 * @param int  $attachment_id      Attachment ID.
	 * @param bool $skip_unprocessable Skip unsupported files.
	 * @return bool|WP_Error
	 */
	private function do_process_attachment( $attachment_id, $skip_unprocessable = true ) {
		return WSIC_Upload_Handler::with_immediate_processing( function () use ( $attachment_id, $skip_unprocessable ) {
			return $this->do_process_attachment_inner( $attachment_id, $skip_unprocessable );
		} );
	}

	/**
	 * Internal attachment processing (always immediate).
	 *
	 * @param int  $attachment_id      Attachment ID.
	 * @param bool $skip_unprocessable Skip unsupported files.
	 * @return bool|WP_Error
	 */
	private function do_process_attachment_inner( $attachment_id, $skip_unprocessable = true ) {
		$file_path = get_attached_file( $attachment_id );

		if ( ! $file_path || ! file_exists( $file_path ) ) {
			$error = new WP_Error( 'wsic_no_file', __( 'فایل پیوست یافت نشد.', 'websila-image-compressor' ) );
			$this->logger->wp_error( $error, 'Batch: file missing', array(
				'attachment_id' => $attachment_id,
				'step'          => 'batch',
			) );
			$this->statistics->record_failure();
			$this->record_failure( $attachment_id, $error );
			return $error;
		}

		$validator = new WSIC_Validator();
		if ( ! $validator->is_processable( $file_path ) ) {
			if ( $skip_unprocessable ) {
				update_post_meta( $attachment_id, '_wsic_skipped', time() );
				return true;
			}

			$error = new WP_Error( 'wsic_not_processable', __( 'این فایل برای فشرده‌سازی پشتیبانی نمی‌شود.', 'websila-image-compressor' ) );
			$this->record_failure( $attachment_id, $error );
			return $error;
		}

		$original_size = filesize( $file_path );
		$result        = $this->processor->process( $file_path, $original_size, true );

		if ( is_wp_error( $result ) ) {
			$this->statistics->record_failure();
			$this->logger->wp_error( $result, 'Batch processing failed', array(
				'attachment_id' => $attachment_id,
				'file'          => $file_path,
				'step'          => 'batch',
			) );
			$this->record_failure( $attachment_id, $result );
			return $result;
		}

		if ( ! empty( $result['has_errors'] ) ) {
			foreach ( $result['errors'] as $ignored ) {
				$this->statistics->record_failure();
			}
		}

		$this->statistics->record_success( $result['original_size'], $result['final_size'] );

		$handler        = WSIC_Upload_Handler::instance();
		$new_path       = $result['paths']['original'] ?? $file_path;
		$need_full_regen = false;

		if ( $new_path && $new_path !== $file_path ) {
			$mime = wp_get_image_mime( $new_path );
			$handler->sync_attachment_path( $attachment_id, $new_path, $mime ? $mime : 'image/jpeg' );
			$file_path        = $new_path;
			$need_full_regen  = true;
		}

		if ( $this->settings->get( 'delete_original', false ) ) {
			if ( $handler->replace_attachment_with_alt_format( $attachment_id, $result ) ) {
				$file_path       = get_attached_file( $attachment_id );
				$need_full_regen = true;
				if ( ! empty( $result['paths']['original'] ) ) {
					$result['paths']['original'] = $file_path;
				}
			}
		}

		update_post_meta( $attachment_id, '_wsic_paths', $result['paths'] );
		update_post_meta( $attachment_id, '_wsic_processed', time() );
		delete_post_meta( $attachment_id, '_wsic_skipped' );

		if ( $need_full_regen && $file_path && file_exists( $file_path ) ) {
			require_once ABSPATH . 'wp-admin/includes/image.php';
			$metadata = wp_generate_attachment_metadata( $attachment_id, $file_path );
			if ( ! is_wp_error( $metadata ) ) {
				if ( ! empty( $result['paths']['webp'] ) ) {
					$metadata['wsic_webp'] = basename( $result['paths']['webp'] );
				}
				if ( ! empty( $result['paths']['avif'] ) ) {
					$metadata['wsic_avif'] = basename( $result['paths']['avif'] );
				}
				wp_update_attachment_metadata( $attachment_id, $metadata );
			}
		} else {
			$metadata = wp_get_attachment_metadata( $attachment_id );
			if ( is_array( $metadata ) ) {
				if ( ! empty( $result['paths']['webp'] ) ) {
					$metadata['wsic_webp'] = basename( $result['paths']['webp'] );
				}
				if ( ! empty( $result['paths']['avif'] ) ) {
					$metadata['wsic_avif'] = basename( $result['paths']['avif'] );
				}
				wp_update_attachment_metadata( $attachment_id, $metadata );
			}

			$handler->process_attachment_thumbnails( $attachment_id, $file_path );
		}

		return true;
	}

	/**
	 * AJAX: Start batch optimization.
	 */
	public function ajax_start_batch() {
		check_ajax_referer( 'wsic_batch_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'دسترسی غیرمجاز.', 'websila-image-compressor' ) ) );
		}

		$total = $this->count_unprocessed();

		$this->update_state( array(
			'status'     => 'running',
			'total'      => $total,
			'processed'  => 0,
			'failed'     => 0,
			'offset'     => 0,
			'started_at' => time(),
			'failures'   => array(),
		) );

		wp_send_json_success( array(
			'total'   => $total,
			'message' => sprintf(
				/* translators: %d: number of images */
				__( '%d تصویر برای پردازش یافت شد.', 'websila-image-compressor' ),
				$total
			),
		) );
	}

	/**
	 * AJAX: Process next batch chunk.
	 */
	public function ajax_process_batch() {
		check_ajax_referer( 'wsic_batch_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'دسترسی غیرمجاز.', 'websila-image-compressor' ) ) );
		}

		$state = $this->get_state();

		if ( 'running' !== $state['status'] ) {
			wp_send_json_error( array( 'message' => __( 'پردازش گروهی فعال نیست.', 'websila-image-compressor' ) ) );
		}

		$batch_size = (int) $this->settings->get( 'batch_size', 10 );
		$ids        = $this->get_unprocessed_batch( $batch_size, 0 );

		if ( empty( $ids ) ) {
			$this->update_state( array( 'status' => 'completed' ) );
			wp_send_json_success( array(
				'completed' => true,
				'progress'  => 100,
				'state'     => $this->get_state(),
			) );
		}

		$processed = 0;
		$failed    = 0;

		foreach ( $ids as $id ) {
			$result = $this->process_attachment( $id );
			if ( is_wp_error( $result ) ) {
				$failed++;
			} else {
				$processed++;
			}
		}

		$new_processed = $state['processed'] + $processed;
		$new_failed    = $state['failed'] + $failed;
		$new_offset    = $state['offset'] + count( $ids );

		$total    = $state['total'];
		$progress = $total > 0 ? round( ( $new_offset / $total ) * 100, 1 ) : 100;

		$is_complete = $new_offset >= $total || empty( $this->get_unprocessed_batch( 1, 0 ) );

		$this->update_state( array(
			'processed' => $new_processed,
			'failed'    => $new_failed,
			'offset'    => $new_offset,
			'status'    => $is_complete ? 'completed' : 'running',
		) );

		wp_send_json_success( array(
			'completed' => $is_complete,
			'progress'  => min( 100, $progress ),
			'processed' => $processed,
			'failed'    => $failed,
			'state'     => $this->get_state(),
		) );
	}

	/**
	 * AJAX: Stop batch optimization.
	 */
	public function ajax_stop_batch() {
		check_ajax_referer( 'wsic_batch_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'دسترسی غیرمجاز.', 'websila-image-compressor' ) ) );
		}

		$this->update_state( array( 'status' => 'stopped' ) );

		wp_send_json_success( array(
			'message' => __( 'پردازش گروهی متوقف شد.', 'websila-image-compressor' ),
			'state'   => $this->get_state(),
		) );
	}

	/**
	 * AJAX: Get batch status.
	 */
	public function ajax_batch_status() {
		check_ajax_referer( 'wsic_batch_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'دسترسی غیرمجاز.', 'websila-image-compressor' ) ) );
		}

		$state    = $this->get_state();
		$progress = $state['total'] > 0
			? round( ( $state['offset'] / $state['total'] ) * 100, 1 )
			: 0;

		wp_send_json_success( array(
			'state'    => $state,
			'progress' => min( 100, $progress ),
			'failures' => $this->get_failures(),
		) );
	}

	/**
	 * AJAX: Get batch failure details.
	 */
	public function ajax_batch_failures() {
		check_ajax_referer( 'wsic_batch_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'دسترسی غیرمجاز.', 'websila-image-compressor' ) ) );
		}

		wp_send_json_success( array(
			'failures' => $this->get_failures(),
			'state'    => $this->get_state(),
		) );
	}

	/**
	 * AJAX: Clear batch failure log.
	 */
	public function ajax_clear_batch_failures() {
		check_ajax_referer( 'wsic_batch_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'دسترسی غیرمجاز.', 'websila-image-compressor' ) ) );
		}

		$this->clear_failures();
		wp_send_json_success( array( 'message' => __( 'لیست خطاها پاک شد.', 'websila-image-compressor' ) ) );
	}
}
