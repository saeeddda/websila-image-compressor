<?php
/**
 * Regenerate thumbnails when registered image sizes change.
 *
 * @package WebsilaImageCompressor
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class WSIC_Thumbnail_Regenerator
 */
class WSIC_Thumbnail_Regenerator {

	const SIZES_HASH_OPTION = 'wsic_image_sizes_hash';
	const PENDING_OPTION    = 'wsic_thumbnail_regen_pending';
	const REGEN_META        = '_wsic_pending_thumb_regen';
	const REGEN_CRON        = 'wsic_regen_thumbs_cron';

	/**
	 * Singleton instance.
	 *
	 * @var WSIC_Thumbnail_Regenerator|null
	 */
	private static $instance = null;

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
	 * @return WSIC_Thumbnail_Regenerator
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
		$this->settings = WSIC_Settings::instance();
		$this->logger   = WSIC_Logger::instance();

		add_action( 'after_setup_theme', array( $this, 'detect_size_changes' ), 9999 );
		add_action( self::REGEN_CRON, array( $this, 'cron_regen_batch' ) );
		add_action( 'wp_ajax_wsic_regen_thumbnails', array( $this, 'ajax_regen_batch' ) );
		add_action( 'wp_ajax_wsic_regen_thumbnails_status', array( $this, 'ajax_regen_status' ) );
	}

	/**
	 * Build a fingerprint of all registered image sizes.
	 *
	 * @return string
	 */
	public function get_sizes_hash() {
		global $_wp_additional_image_sizes;

		$sizes = array();

		foreach ( get_intermediate_image_sizes() as $size_name ) {
			if ( isset( $_wp_additional_image_sizes[ $size_name ] ) ) {
				$sizes[ $size_name ] = $_wp_additional_image_sizes[ $size_name ];
			} elseif ( in_array( $size_name, array( 'thumbnail', 'medium', 'medium_large', 'large' ), true ) ) {
				$sizes[ $size_name ] = array(
					'width'  => (int) get_option( $size_name . '_size_w', 0 ),
					'height' => (int) get_option( $size_name . '_size_h', 0 ),
					'crop'   => (bool) get_option( $size_name . '_crop', false ),
				);
			}
		}

		ksort( $sizes );
		return md5( wp_json_encode( $sizes ) );
	}

	/**
	 * Detect when theme/plugins register new image sizes.
	 */
	public function detect_size_changes() {
		$current = $this->get_sizes_hash();
		$stored  = get_option( self::SIZES_HASH_OPTION, '' );

		if ( '' === $stored ) {
			update_option( self::SIZES_HASH_OPTION, $current, false );
			return;
		}

		if ( $current === $stored ) {
			return;
		}

		update_option( self::SIZES_HASH_OPTION, $current, false );

		$count = $this->count_processed_attachments();
		update_option(
			self::PENDING_OPTION,
			array(
				'detected_at' => time(),
				'count'       => $count,
				'new_hash'    => $current,
				'old_hash'    => $stored,
			),
			false
		);

		$this->logger->info(
			'Image sizes changed',
			sprintf( 'Registered sizes changed; %d attachments may need thumbnail regeneration', $count ),
			array( 'step' => 'thumbnail_regen' )
		);

		if ( $this->settings->get( 'thumbnail_regen_auto', false ) && $count > 0 ) {
			$this->enqueue_all_for_regeneration();
		}
	}

	/**
	 * Count processed image attachments.
	 *
	 * @return int
	 */
	public function count_processed_attachments() {
		global $wpdb;

		return (int) $wpdb->get_var(
			"SELECT COUNT(DISTINCT p.ID)
			FROM {$wpdb->posts} p
			INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_wsic_processed'
			WHERE p.post_type = 'attachment'
			AND p.post_mime_type LIKE 'image/%'"
		);
	}

	/**
	 * Get pending regeneration info.
	 *
	 * @return array|null
	 */
	public function get_pending() {
		$pending = get_option( self::PENDING_OPTION, null );
		return is_array( $pending ) ? $pending : null;
	}

	/**
	 * Clear pending flag after regeneration.
	 */
	public function clear_pending() {
		delete_option( self::PENDING_OPTION );
	}

	/**
	 * Enqueue all processed attachments for thumbnail regeneration.
	 *
	 * @return int Number enqueued.
	 */
	public function enqueue_all_for_regeneration() {
		global $wpdb;

		$ids = $wpdb->get_col(
			"SELECT DISTINCT p.ID
			FROM {$wpdb->posts} p
			INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_wsic_processed'
			WHERE p.post_type = 'attachment'
			AND p.post_mime_type LIKE 'image/%'
			ORDER BY p.ID ASC
			LIMIT 5000"
		);

		$bg = WSIC_Background_Processor::instance();
		$n  = 0;

		foreach ( $ids as $id ) {
			$id = (int) $id;
			update_post_meta( $id, self::REGEN_META, 1 );
			$n++;

			if ( $bg->is_enabled() ) {
				$bg->schedule( $id, 'regen_thumbs', 0 );
			}
		}

		if ( $n > 0 && ! $bg->is_enabled() && ! wp_next_scheduled( self::REGEN_CRON ) ) {
			wp_schedule_single_event( time() + 5, self::REGEN_CRON );
		}

		return $n;
	}

	/**
	 * Regenerate thumbnails for one attachment.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return bool|WP_Error
	 */
	public function regenerate_attachment( $attachment_id ) {
		$file = get_attached_file( $attachment_id );
		if ( ! $file || ! file_exists( $file ) ) {
			delete_post_meta( $attachment_id, self::REGEN_META );
			return new WP_Error( 'wsic_regen_no_file', __( 'فایل پیوست یافت نشد.', 'websila-image-compressor' ) );
		}

		require_once ABSPATH . 'wp-admin/includes/image.php';

		$result = WSIC_Upload_Handler::with_immediate_processing(
			function () use ( $attachment_id, $file ) {
				$metadata = wp_generate_attachment_metadata( $attachment_id, $file );
				if ( is_wp_error( $metadata ) ) {
					return $metadata;
				}

				wp_update_attachment_metadata( $attachment_id, $metadata );
				return true;
			}
		);

		delete_post_meta( $attachment_id, self::REGEN_META );

		return $result;
	}

	/**
	 * Get batch of processed attachment IDs for regeneration.
	 *
	 * @param int $limit  Batch size.
	 * @param int $offset Offset.
	 * @return array
	 */
	public function get_regen_batch( $limit, $offset = 0 ) {
		global $wpdb;

		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT p.ID
				FROM {$wpdb->posts} p
				INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_wsic_processed'
				WHERE p.post_type = 'attachment'
				AND p.post_mime_type LIKE 'image/%'
				ORDER BY p.ID ASC
				LIMIT %d OFFSET %d",
				$limit,
				$offset
			)
		);

		return array_map( 'intval', $ids );
	}

	/**
	 * Cron callback: regenerate a small batch of flagged attachments.
	 */
	public function cron_regen_batch() {
		global $wpdb;

		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s ORDER BY post_id ASC LIMIT %d",
				self::REGEN_META,
				10
			)
		);

		if ( empty( $ids ) ) {
			$this->clear_pending();
			return;
		}

		foreach ( $ids as $id ) {
			$this->regenerate_attachment( (int) $id );
		}

		$remaining = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = %s",
				self::REGEN_META
			)
		);

		if ( $remaining > 0 ) {
			if ( ! wp_next_scheduled( self::REGEN_CRON ) ) {
				wp_schedule_single_event( time() + 15, self::REGEN_CRON );
			}
		} else {
			$this->clear_pending();
		}
	}

	/**
	 * AJAX: regenerate a batch of thumbnails.
	 */
	public function ajax_regen_batch() {
		check_ajax_referer( 'wsic_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'دسترسی غیرمجاز.', 'websila-image-compressor' ) ) );
		}

		$offset = absint( $_POST['offset'] ?? 0 );
		$limit  = min( 10, max( 1, (int) $this->settings->get( 'batch_size', 10 ) ) );
		$ids    = $this->get_regen_batch( $limit, $offset );

		if ( empty( $ids ) ) {
			$this->clear_pending();
			wp_send_json_success( array(
				'completed' => true,
				'processed' => 0,
				'failed'    => 0,
				'message'   => __( 'بازسازی thumbnailها کامل شد.', 'websila-image-compressor' ),
			) );
		}

		$processed = 0;
		$failed    = 0;

		foreach ( $ids as $id ) {
			$result = $this->regenerate_attachment( $id );
			if ( is_wp_error( $result ) ) {
				$failed++;
			} else {
				$processed++;
			}
		}

		$new_offset = $offset + count( $ids );
		$total      = $this->count_processed_attachments();
		$remaining  = max( 0, $total - $new_offset );
		$completed  = $remaining <= 0 || count( $ids ) < $limit;

		if ( $completed ) {
			$this->clear_pending();
		}

		wp_send_json_success( array(
			'completed' => $completed,
			'processed' => $processed,
			'failed'    => $failed,
			'offset'    => $new_offset,
			'remaining' => $remaining,
			'total'     => $total,
			'progress'  => $total > 0 ? min( 100, round( ( $new_offset / $total ) * 100, 1 ) ) : 100,
		) );
	}

	/**
	 * AJAX: get regeneration status.
	 */
	public function ajax_regen_status() {
		check_ajax_referer( 'wsic_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'دسترسی غیرمجاز.', 'websila-image-compressor' ) ) );
		}

		$pending = $this->get_pending();

		wp_send_json_success( array(
			'pending' => $pending,
			'total'   => $this->count_processed_attachments(),
		) );
	}
}
