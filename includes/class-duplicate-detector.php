<?php
/**
 * Duplicate image detection by file content hash.
 *
 * @package WebsilaImageCompressor
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class WSIC_Duplicate_Detector
 */
class WSIC_Duplicate_Detector {

	const META_HASH        = '_wsic_file_hash';
	const META_DUPLICATES  = '_wsic_duplicate_of';
	const NOTICE_TRANSIENT = 'wsic_duplicate_notices';
	const RESULTS_OPTION   = 'wsic_duplicate_scan_results';

	/**
	 * Singleton instance.
	 *
	 * @var WSIC_Duplicate_Detector|null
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
	 * Hashes captured before compression, keyed by basename without extension.
	 *
	 * @var array
	 */
	private static $captured_hashes = array();

	/**
	 * Get singleton instance.
	 *
	 * @return WSIC_Duplicate_Detector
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

		add_filter( 'wp_handle_upload_prefilter', array( $this, 'check_upload_duplicate' ), 20 );
		add_filter( 'wp_handle_upload', array( $this, 'capture_hash_before_process' ), 5, 2 );
		add_action( 'add_attachment', array( $this, 'index_attachment' ), 20 );
		add_action( 'admin_notices', array( $this, 'render_duplicate_notices' ) );
		add_action( 'wp_ajax_wsic_duplicate_list', array( $this, 'ajax_list' ) );
		add_action( 'wp_ajax_wsic_duplicate_scan', array( $this, 'ajax_scan' ) );
		add_action( 'wp_ajax_wsic_duplicate_clear', array( $this, 'ajax_clear' ) );
	}

	/**
	 * Whether duplicate detection is enabled.
	 *
	 * @return bool
	 */
	public function is_enabled() {
		return (bool) $this->settings->get( 'duplicate_detection_enabled', false );
	}

	/**
	 * Compute SHA-256 hash of a file.
	 *
	 * @param string $file_path File path.
	 * @return string|false
	 */
	public function hash_file( $file_path ) {
		if ( ! $file_path || ! file_exists( $file_path ) ) {
			return false;
		}

		return hash_file( 'sha256', $file_path );
	}

	/**
	 * Find attachments with the same content hash.
	 *
	 * @param string $hash       File hash.
	 * @param int    $exclude_id Attachment ID to exclude.
	 * @return array Attachment IDs.
	 */
	public function find_by_hash( $hash, $exclude_id = 0 ) {
		global $wpdb;

		if ( ! $hash ) {
			return array();
		}

		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT post_id FROM {$wpdb->postmeta}
				WHERE meta_key = %s AND meta_value = %s AND post_id != %d",
				self::META_HASH,
				$hash,
				absint( $exclude_id )
			)
		);

		return array_map( 'intval', $ids );
	}

	/**
	 * Hash the uncompressed file before the processor mutates it.
	 *
	 * @param array  $upload  Upload result.
	 * @param string $context Context.
	 * @return array
	 */
	public function capture_hash_before_process( $upload, $context ) {
		unset( $context );

		if ( ! $this->is_enabled() ) {
			return $upload;
		}

		if ( empty( $upload['file'] ) || ! file_exists( $upload['file'] ) ) {
			return $upload;
		}

		$hash = $this->hash_file( $upload['file'] );
		if ( $hash ) {
			$key = strtolower( pathinfo( $upload['file'], PATHINFO_FILENAME ) );
			self::$captured_hashes[ $key ] = $hash;
			self::$captured_hashes[ $upload['file'] ] = $hash;
		}

		return $upload;
	}

	/**
	 * Index attachment hash after upload.
	 *
	 * @param int  $attachment_id Attachment ID.
	 * @param bool $force         Index even if detection is disabled (admin scan).
	 */
	public function index_attachment( $attachment_id, $force = false ) {
		if ( ! $force && ! $this->is_enabled() ) {
			return;
		}

		$file = get_attached_file( $attachment_id );
		$hash = false;

		if ( $file && isset( self::$captured_hashes[ $file ] ) ) {
			$hash = self::$captured_hashes[ $file ];
		} elseif ( $file ) {
			$key = strtolower( pathinfo( $file, PATHINFO_FILENAME ) );
			if ( isset( self::$captured_hashes[ $key ] ) ) {
				$hash = self::$captured_hashes[ $key ];
			}
		}

		if ( ! $hash ) {
			$hash = $this->hash_file( $file );
		}

		if ( ! $hash ) {
			return;
		}

		update_post_meta( $attachment_id, self::META_HASH, $hash );

		$duplicates = $this->find_by_hash( $hash, $attachment_id );
		if ( ! empty( $duplicates ) ) {
			update_post_meta( $attachment_id, self::META_DUPLICATES, $duplicates );

			$this->logger->info(
				'Duplicate image detected',
				sprintf( 'Attachment #%d matches #%s', $attachment_id, implode( ', #', $duplicates ) ),
				array(
					'attachment_id' => $attachment_id,
					'step'          => 'duplicate',
				)
			);
		} else {
			delete_post_meta( $attachment_id, self::META_DUPLICATES );
		}
	}

	/**
	 * Block or warn on duplicate upload.
	 *
	 * @param array $file Upload file array.
	 * @return array
	 */
	public function check_upload_duplicate( $file ) {
		if ( ! $this->is_enabled() ) {
			return $file;
		}

		$tmp = $file['tmp_name'] ?? '';
		if ( ! $tmp || ! is_uploaded_file( $tmp ) ) {
			return $file;
		}

		$hash = $this->hash_file( $tmp );
		if ( ! $hash ) {
			return $file;
		}

		$existing = $this->find_by_hash( $hash );
		if ( empty( $existing ) ) {
			return $file;
		}

		$action = $this->settings->get( 'duplicate_action', 'warn' );
		$message = sprintf(
			/* translators: %d: existing attachment ID */
			__( 'این تصویر قبلاً آپلود شده است (پیوست #%d).', 'websila-image-compressor' ),
			$existing[0]
		);

		if ( 'block' === $action ) {
			$file['error'] = $message;
			return $file;
		}

		if ( 'log' === $action || 'warn' === $action ) {
			$this->logger->warning(
				'Duplicate upload',
				$message,
				array(
					'step'      => 'duplicate',
					'existing'  => $existing,
					'file'      => $file['name'] ?? '',
				)
			);
		}

		if ( 'warn' === $action ) {
			$this->queue_duplicate_notice( $message );
		}

		return $file;
	}

	/**
	 * Store a duplicate warning for the current user.
	 *
	 * @param string $message Notice text.
	 */
	private function queue_duplicate_notice( $message ) {
		$user_id = get_current_user_id();
		$key     = self::NOTICE_TRANSIENT . '_' . $user_id;
		$notices = get_transient( $key );
		if ( ! is_array( $notices ) ) {
			$notices = array();
		}
		$notices[] = $message;
		set_transient( $key, array_slice( $notices, -10 ), 10 * MINUTE_IN_SECONDS );
	}

	/**
	 * Show queued duplicate warnings in wp-admin.
	 */
	public function render_duplicate_notices() {
		if ( ! is_admin() ) {
			return;
		}

		$key     = self::NOTICE_TRANSIENT . '_' . get_current_user_id();
		$notices = get_transient( $key );
		if ( empty( $notices ) || ! is_array( $notices ) ) {
			return;
		}

		delete_transient( $key );

		foreach ( $notices as $message ) {
			echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html( $message ) . '</p></div>';
		}
	}

	/**
	 * Count attachments flagged as duplicates.
	 *
	 * @return int
	 */
	public function count_duplicates() {
		global $wpdb;

		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(DISTINCT post_id) FROM {$wpdb->postmeta} WHERE meta_key = %s",
				self::META_DUPLICATES
			)
		);
	}

	/**
	 * Get duplicate groups for admin display.
	 *
	 * @param int  $limit Max groups (0 = no limit).
	 * @param bool $from_live Query post meta instead of stored scan.
	 * @return array
	 */
	public function get_duplicate_groups( $limit = 20, $from_live = true ) {
		if ( ! $from_live ) {
			$stored = $this->get_stored_results();
			$groups = $stored['groups'] ?? array();
			if ( $limit > 0 ) {
				return array_slice( $groups, 0, $limit );
			}
			return $groups;
		}

		global $wpdb;

		if ( $limit > 0 ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT post_id, meta_value FROM {$wpdb->postmeta}
					WHERE meta_key = %s
					ORDER BY post_id DESC
					LIMIT %d",
					self::META_DUPLICATES,
					$limit
				),
				ARRAY_A
			);
		} else {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT post_id, meta_value FROM {$wpdb->postmeta}
					WHERE meta_key = %s
					ORDER BY post_id DESC",
					self::META_DUPLICATES
				),
				ARRAY_A
			);
		}

		$groups = array();

		foreach ( (array) $rows as $row ) {
			$attachment_id = (int) $row['post_id'];
			$matches       = maybe_unserialize( $row['meta_value'] );
			if ( ! is_array( $matches ) ) {
				$matches = array();
			}

			$groups[] = array(
				'attachment_id' => $attachment_id,
				'title'         => get_the_title( $attachment_id ) ?: sprintf( '#%d', $attachment_id ),
				'edit_link'     => get_edit_post_link( $attachment_id, 'raw' ),
				'hash'          => (string) get_post_meta( $attachment_id, self::META_HASH, true ),
				'matches'       => array_map(
					function ( $id ) {
						return array(
							'id'        => (int) $id,
							'title'     => get_the_title( $id ) ?: sprintf( '#%d', $id ),
							'edit_link' => get_edit_post_link( $id, 'raw' ),
						);
					},
					$matches
				),
			);
		}

		return $groups;
	}

	/**
	 * Default structure for persisted scan results.
	 *
	 * @return array
	 */
	public static function get_default_results() {
		return array(
			'groups'       => array(),
			'count'        => 0,
			'last_scan'    => 0,
			'last_indexed' => 0,
		);
	}

	/**
	 * Get persisted scan results.
	 *
	 * @return array
	 */
	public function get_stored_results() {
		$stored = get_option( self::RESULTS_OPTION, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}

		return wp_parse_args( $stored, self::get_default_results() );
	}

	/**
	 * Persist current live duplicate groups after a full scan.
	 *
	 * @param int $indexed Total attachments indexed in the scan.
	 * @return array Stored payload.
	 */
	public function persist_scan_results( $indexed = 0 ) {
		$groups = $this->get_duplicate_groups( 0, true );
		$payload = array(
			'groups'       => $groups,
			'count'        => count( $groups ),
			'last_scan'    => time(),
			'last_indexed' => absint( $indexed ),
		);

		update_option( self::RESULTS_OPTION, $payload, false );

		return $payload;
	}

	/**
	 * Clear persisted scan results.
	 */
	public function clear_stored_results() {
		delete_option( self::RESULTS_OPTION );
	}

	/**
	 * Delete attachments and refresh stored duplicate results.
	 *
	 * @param array $attachment_ids Attachment IDs.
	 * @return int Number successfully deleted.
	 */
	public function delete_attachments( array $attachment_ids ) {
		$deleted = 0;
		$ids     = array_values( array_unique( array_filter( array_map( 'absint', $attachment_ids ) ) ) );

		foreach ( $ids as $attachment_id ) {
			if ( ! $attachment_id || 'attachment' !== get_post_type( $attachment_id ) ) {
				continue;
			}

			if ( ! current_user_can( 'delete_post', $attachment_id ) ) {
				continue;
			}

			$result = wp_delete_attachment( $attachment_id, true );
			if ( $result ) {
				$deleted++;
			}
		}

		if ( $deleted > 0 ) {
			$this->refresh_stored_results_after_delete( $ids );
		}

		return $deleted;
	}

	/**
	 * Remove deleted IDs from stored scan results and related meta.
	 *
	 * @param array $deleted_ids Deleted attachment IDs.
	 */
	private function refresh_stored_results_after_delete( array $deleted_ids ) {
		$deleted_lookup = array_fill_keys( array_map( 'absint', $deleted_ids ), true );
		$stored         = $this->get_stored_results();
		$groups         = $stored['groups'] ?? array();
		$new_groups     = array();

		foreach ( $groups as $group ) {
			$attachment_id = (int) ( $group['attachment_id'] ?? 0 );
			if ( isset( $deleted_lookup[ $attachment_id ] ) ) {
				continue;
			}

			$matches = array();
			foreach ( (array) ( $group['matches'] ?? array() ) as $match ) {
				$mid = (int) ( $match['id'] ?? 0 );
				if ( $mid && ! isset( $deleted_lookup[ $mid ] ) ) {
					$matches[] = $match;
				}
			}

			if ( empty( $matches ) ) {
				delete_post_meta( $attachment_id, self::META_DUPLICATES );
				continue;
			}

			$group['matches'] = $matches;
			$new_groups[]     = $group;

			$match_ids = array_map(
				static function ( $match ) {
					return (int) ( $match['id'] ?? 0 );
				},
				$matches
			);
			update_post_meta( $attachment_id, self::META_DUPLICATES, $match_ids );
		}

		$stored['groups'] = $new_groups;
		$stored['count']  = count( $new_groups );
		update_option( self::RESULTS_OPTION, $stored, false );
	}

	/**
	 * Scan all image attachments and build hash index.
	 *
	 * @param int $limit  Batch size.
	 * @param int $offset Offset.
	 * @return array{indexed:int,duplicates:int}
	 */
	public function scan_batch( $limit = 50, $offset = 0 ) {
		global $wpdb;

		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts}
				WHERE post_type = 'attachment'
				AND post_mime_type LIKE 'image/%'
				ORDER BY ID ASC
				LIMIT %d OFFSET %d",
				$limit,
				$offset
			)
		);

		$indexed    = 0;
		$duplicates = 0;

		foreach ( $ids as $id ) {
			$this->index_attachment( (int) $id, true );
			$indexed++;

			if ( get_post_meta( (int) $id, self::META_DUPLICATES, true ) ) {
				$duplicates++;
			}
		}

		return array(
			'indexed'    => $indexed,
			'duplicates' => $duplicates,
		);
	}

	/**
	 * AJAX: list duplicate groups (stored results preferred).
	 */
	public function ajax_list() {
		check_ajax_referer( 'wsic_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'دسترسی غیرمجاز.', 'websila-image-compressor' ) ) );
		}

		$stored = $this->get_stored_results();

		wp_send_json_success( array(
			'groups'    => $stored['groups'],
			'count'     => (int) $stored['count'],
			'last_scan' => (int) $stored['last_scan'],
		) );
	}

	/**
	 * AJAX: scan batch for duplicates.
	 */
	public function ajax_scan() {
		check_ajax_referer( 'wsic_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'دسترسی غیرمجاز.', 'websila-image-compressor' ) ) );
		}

		$offset = absint( $_POST['offset'] ?? 0 );
		$limit  = 50;
		$result = $this->scan_batch( $limit, $offset );

		global $wpdb;
		$total = (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM {$wpdb->posts}
			WHERE post_type = 'attachment' AND post_mime_type LIKE 'image/%'"
		);

		$new_offset = $offset + $result['indexed'];
		$completed  = $new_offset >= $total || $result['indexed'] < $limit;
		$stored     = null;

		if ( $completed ) {
			$stored = $this->persist_scan_results( $new_offset );
		}

		wp_send_json_success( array(
			'completed'  => $completed,
			'indexed'    => $result['indexed'],
			'duplicates' => $result['duplicates'],
			'offset'     => $new_offset,
			'total'      => $total,
			'progress'   => $total > 0 ? min( 100, round( ( $new_offset / $total ) * 100, 1 ) ) : 100,
			'count'      => $stored ? (int) $stored['count'] : $this->count_duplicates(),
			'reload'     => (bool) $completed,
		) );
	}

	/**
	 * AJAX: clear stored duplicate scan results.
	 */
	public function ajax_clear() {
		check_ajax_referer( 'wsic_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'دسترسی غیرمجاز.', 'websila-image-compressor' ) ) );
		}

		$this->clear_stored_results();

		wp_send_json_success( array(
			'message' => __( 'لیست تصاویر تکراری پاک شد.', 'websila-image-compressor' ),
		) );
	}
}
