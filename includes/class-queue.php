<?php
/**
 * Processing queue and scheduled compression.
 *
 * @package WebsilaImageCompressor
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class WSIC_Queue
 */
class WSIC_Queue {

	const TABLE_SUFFIX   = 'wsic_queue';
	const STATE_OPTION   = 'wsic_queue_state';
	const CRON_HOOK      = 'wsic_process_queue_cron';
	const CRON_CONTINUE  = 'wsic_process_queue_continue';
	const DB_VERSION_KEY = 'wsic_queue_db_version';
	const DB_VERSION     = '1.0';
	const MAX_BATCH_SIZE = 200;

	/**
	 * Singleton instance.
	 *
	 * @var WSIC_Queue|null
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
	 * When true, process_row runs inline (no Action Scheduler / WP-Cron deferral).
	 *
	 * @var bool
	 */
	private $force_sync = false;

	/**
	 * Get singleton instance.
	 *
	 * @return WSIC_Queue
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Default runtime state.
	 *
	 * @return array
	 */
	public static function get_default_state() {
		return array(
			'paused'         => false,
			'last_run'       => 0,
			'last_processed' => 0,
			'last_failed'    => 0,
			'last_message'   => '',
		);
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		$this->settings = WSIC_Settings::instance();
		$this->logger   = WSIC_Logger::instance();

		add_action( 'init', array( $this, 'maybe_upgrade_db' ) );
		add_action( self::CRON_HOOK, array( $this, 'cron_process' ), 10, 1 );
		add_action( self::CRON_CONTINUE, array( $this, 'cron_process' ) );

		add_action( 'wp_ajax_wsic_queue_status', array( $this, 'ajax_status' ) );
		add_action( 'wp_ajax_wsic_queue_process', array( $this, 'ajax_process' ) );
		add_action( 'wp_ajax_wsic_queue_pause', array( $this, 'ajax_pause' ) );
		add_action( 'wp_ajax_wsic_queue_resume', array( $this, 'ajax_resume' ) );
		add_action( 'wp_ajax_wsic_queue_clear', array( $this, 'ajax_clear' ) );
		add_action( 'wp_ajax_wsic_queue_retry_failed', array( $this, 'ajax_retry_failed' ) );
		add_action( 'wp_ajax_wsic_queue_remove_item', array( $this, 'ajax_remove_item' ) );
		add_action( 'wp_ajax_wsic_queue_set_priority', array( $this, 'ajax_set_priority' ) );
		add_action( 'wp_ajax_wsic_queue_enqueue_unprocessed', array( $this, 'ajax_enqueue_unprocessed' ) );
		add_action( 'wp_ajax_wsic_queue_list', array( $this, 'ajax_list' ) );
	}

	/**
	 * Queue table name.
	 *
	 * @return string
	 */
	public function table_name() {
		global $wpdb;
		return $wpdb->prefix . self::TABLE_SUFFIX;
	}

	/**
	 * Create or upgrade queue table.
	 */
	public function create_table() {
		global $wpdb;

		$table           = $this->table_name();
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			attachment_id bigint(20) unsigned NOT NULL,
			status varchar(20) NOT NULL DEFAULT 'pending',
			priority int(11) NOT NULL DEFAULT 10,
			attempts smallint(5) unsigned NOT NULL DEFAULT 0,
			error_message text NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			processed_at datetime NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY attachment_id (attachment_id),
			KEY status_priority (status, priority, id),
			KEY status (status)
		) {$charset_collate};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );

		update_option( self::DB_VERSION_KEY, self::DB_VERSION );
	}

	/**
	 * Ensure DB schema exists.
	 */
	public function maybe_upgrade_db() {
		if ( get_option( self::DB_VERSION_KEY ) !== self::DB_VERSION ) {
			$this->create_table();
		}

		$this->maybe_migrate_cron_args();
	}

	/**
	 * Register each schedule time as its own WP-Cron event (unique args).
	 *
	 * WordPress will not store two events with the same hook and empty args.
	 * Also migrates legacy empty-arg events and non-padded HH:MM args.
	 */
	private function maybe_migrate_cron_args() {
		if ( ! $this->settings->get( 'queue_schedule_enabled', false ) ) {
			return;
		}

		// Legacy event without args must be replaced with per-time events.
		if ( wp_next_scheduled( self::CRON_HOOK ) ) {
			$this->reschedule_cron();
			return;
		}

		$needs_reschedule = false;
		foreach ( $this->get_schedule_times() as $time ) {
			if ( ! wp_next_scheduled( self::CRON_HOOK, array( $time ) ) ) {
				$needs_reschedule = true;
				break;
			}
		}

		if ( $needs_reschedule ) {
			$this->reschedule_cron();
		}
	}

	/**
	 * Whether queue mode is enabled (defer upload processing).
	 *
	 * @return bool
	 */
	public function is_enabled() {
		return (bool) $this->settings->get( 'queue_enabled', false );
	}

	/**
	 * Whether queue processing is paused.
	 *
	 * @return bool
	 */
	public function is_paused() {
		$state = $this->get_state();
		return ! empty( $state['paused'] );
	}

	/**
	 * Get runtime state.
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
	 * Update runtime state.
	 *
	 * @param array $state Partial state.
	 */
	public function update_state( array $state ) {
		$merged = wp_parse_args( $state, $this->get_state() );
		update_option( self::STATE_OPTION, $merged, false );
	}

	/**
	 * Enqueue an attachment for later processing.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @param int $priority      Higher = sooner. Default 10.
	 * @return bool|WP_Error
	 */
	public function enqueue( $attachment_id, $priority = 10 ) {
		global $wpdb;

		$attachment_id = absint( $attachment_id );
		if ( ! $attachment_id ) {
			return new WP_Error( 'wsic_queue_invalid', __( 'شناسه پیوست نامعتبر است.', 'websila-image-compressor' ) );
		}

		if ( get_post_meta( $attachment_id, '_wsic_processed', true ) ) {
			return true;
		}

		$table   = $this->table_name();
		$now     = current_time( 'mysql' );
		$existing = $wpdb->get_row(
			$wpdb->prepare( "SELECT id, status FROM {$table} WHERE attachment_id = %d", $attachment_id ),
			ARRAY_A
		);

		if ( $existing ) {
			if ( in_array( $existing['status'], array( 'pending', 'processing' ), true ) ) {
				return true;
			}

			$wpdb->update(
				$table,
				array(
					'status'        => 'pending',
					'priority'      => (int) $priority,
					'attempts'      => 0,
					'error_message' => null,
					'updated_at'    => $now,
					'processed_at'  => null,
				),
				array( 'id' => (int) $existing['id'] ),
				array( '%s', '%d', '%d', '%s', '%s', '%s' ),
				array( '%d' )
			);

			update_post_meta( $attachment_id, '_wsic_queue_status', 'pending' );
			return true;
		}

		$inserted = $wpdb->insert(
			$table,
			array(
				'attachment_id' => $attachment_id,
				'status'        => 'pending',
				'priority'      => (int) $priority,
				'attempts'      => 0,
				'created_at'    => $now,
				'updated_at'    => $now,
			),
			array( '%d', '%s', '%d', '%d', '%s', '%s' )
		);

		if ( false === $inserted ) {
			$this->logger->error(
				'Queue enqueue failed',
				$wpdb->last_error,
				array( 'attachment_id' => $attachment_id, 'step' => 'queue' )
			);
			return new WP_Error( 'wsic_queue_insert', __( 'افزودن به صف ناموفق بود.', 'websila-image-compressor' ) );
		}

		update_post_meta( $attachment_id, '_wsic_queue_status', 'pending' );

		$this->logger->info(
			'Queued attachment',
			sprintf( 'Attachment #%d added to queue', $attachment_id ),
			array( 'attachment_id' => $attachment_id, 'step' => 'queue' )
		);

		return true;
	}

	/**
	 * Count items by status.
	 *
	 * @param string|null $status Optional status filter.
	 * @return int|array
	 */
	public function count( $status = null ) {
		global $wpdb;
		$table = $this->table_name();

		if ( null !== $status ) {
			return (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM {$table} WHERE status = %s",
					$status
				)
			);
		}

		$rows = $wpdb->get_results(
			"SELECT status, COUNT(*) AS cnt FROM {$table} GROUP BY status",
			ARRAY_A
		);

		$counts = array(
			'pending'    => 0,
			'processing' => 0,
			'completed'  => 0,
			'failed'     => 0,
			'cancelled'  => 0,
			'total'      => 0,
		);

		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$key = $row['status'];
				$cnt = (int) $row['cnt'];
				if ( isset( $counts[ $key ] ) ) {
					$counts[ $key ] = $cnt;
				}
				$counts['total'] += $cnt;
			}
		}

		return $counts;
	}

	/**
	 * Fetch queue items for admin UI.
	 *
	 * @param array $args Query args.
	 * @return array{items: array, total: int}
	 */
	public function get_items( array $args = array() ) {
		global $wpdb;

		$defaults = array(
			'status'   => '',
			'page'     => 1,
			'per_page' => 20,
			'orderby'  => 'priority',
			'order'    => 'DESC',
		);
		$args     = wp_parse_args( $args, $defaults );

		$table    = $this->table_name();
		$where    = '1=1';
		$params   = array();
		$per_page = min( 100, max( 1, (int) $args['per_page'] ) );
		$page     = max( 1, (int) $args['page'] );
		$offset   = ( $page - 1 ) * $per_page;

		if ( $args['status'] ) {
			$where   .= ' AND status = %s';
			$params[] = sanitize_key( $args['status'] );
		}

		$allowed_orderby = array( 'priority', 'id', 'created_at', 'updated_at', 'attempts', 'status' );
		$orderby         = in_array( $args['orderby'], $allowed_orderby, true ) ? $args['orderby'] : 'priority';
		$order           = 'ASC' === strtoupper( $args['order'] ) ? 'ASC' : 'DESC';

		$count_sql = "SELECT COUNT(*) FROM {$table} WHERE {$where}";
		$total     = empty( $params )
			? (int) $wpdb->get_var( $count_sql )
			: (int) $wpdb->get_var( $wpdb->prepare( $count_sql, $params ) );

		$sql = "SELECT * FROM {$table} WHERE {$where} ORDER BY {$orderby} {$order}, id ASC LIMIT %d OFFSET %d";
		$params[] = $per_page;
		$params[] = $offset;

		$items = $wpdb->get_results( $wpdb->prepare( $sql, $params ), ARRAY_A );

		return array(
			'items' => is_array( $items ) ? $items : array(),
			'total' => $total,
		);
	}

	/**
	 * Reset processing rows stuck longer than the timeout back to pending.
	 *
	 * @param int $minutes Stale threshold.
	 * @return int Rows reclaimed.
	 */
	public function reclaim_stale_processing( $minutes = 15 ) {
		global $wpdb;

		$minutes = max( 5, (int) $minutes );
		$table   = $this->table_name();
		$cutoff  = wp_date( 'Y-m-d H:i:s', time() - ( $minutes * MINUTE_IN_SECONDS ) );

		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT attachment_id FROM {$table} WHERE status = 'processing' AND updated_at < %s",
				$cutoff
			)
		);

		if ( empty( $ids ) ) {
			return 0;
		}

		$updated = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table}
				SET status = 'pending', updated_at = %s
				WHERE status = 'processing' AND updated_at < %s",
				current_time( 'mysql' ),
				$cutoff
			)
		);

		foreach ( $ids as $attachment_id ) {
			update_post_meta( (int) $attachment_id, '_wsic_queue_status', 'pending' );
		}

		if ( $updated ) {
			$this->logger->warning(
				'Queue reclaim',
				sprintf( 'Reclaimed %d stale processing item(s)', (int) $updated ),
				array( 'step' => 'queue', 'count' => (int) $updated )
			);
		}

		return (int) $updated;
	}

	/**
	 * Claim next pending batch for processing.
	 *
	 * @param int $limit Batch size.
	 * @return array
	 */
	public function claim_batch( $limit = 5 ) {
		global $wpdb;

		if ( $this->is_paused() ) {
			return array();
		}

		$this->reclaim_stale_processing();

		$table = $this->table_name();
		$limit = min( self::MAX_BATCH_SIZE, max( 1, (int) $limit ) );
		$now   = current_time( 'mysql' );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT id FROM {$table}
				WHERE status = 'pending'
				ORDER BY priority DESC, id ASC
				LIMIT %d",
				$limit
			)
		);

		if ( empty( $ids ) ) {
			return array();
		}

		$claimed = array();
		foreach ( $ids as $id ) {
			$updated = $wpdb->update(
				$table,
				array(
					'status'     => 'processing',
					'updated_at' => $now,
				),
				array(
					'id'     => (int) $id,
					'status' => 'pending',
				),
				array( '%s', '%s' ),
				array( '%d', '%s' )
			);

			if ( $updated ) {
				$row = $wpdb->get_row(
					$wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ),
					ARRAY_A
				);
				if ( $row ) {
					$claimed[] = $row;
					update_post_meta( (int) $row['attachment_id'], '_wsic_queue_status', 'processing' );
				}
			}
		}

		return $claimed;
	}

	/**
	 * Process a claimed queue row.
	 *
	 * @param array $row Queue row.
	 * @return bool
	 */
	public function process_row( array $row ) {
		global $wpdb;

		$table         = $this->table_name();
		$attachment_id = (int) $row['attachment_id'];
		$row_id        = (int) $row['id'];

		$bg = WSIC_Background_Processor::instance();
		if ( ! $this->force_sync && $bg->is_enabled() ) {
			// If AS is saturated, process sync so the row does not stay in "processing".
			if ( $bg->schedule( $attachment_id, 'queue', $row_id ) ) {
				return true;
			}
		}

		$attempts    = (int) $row['attempts'] + 1;
		$max_retries = max( 1, (int) $this->settings->get( 'queue_max_retries', 3 ) );
		$now         = current_time( 'mysql' );

		$wpdb->update(
			$table,
			array(
				'attempts'   => $attempts,
				'updated_at' => $now,
			),
			array( 'id' => $row_id ),
			array( '%d', '%s' ),
			array( '%d' )
		);

		$result = WSIC_Batch_Optimizer::instance()->process_attachment( $attachment_id );

		if ( is_wp_error( $result ) ) {
			$message = $result->get_error_message();
			$status  = $attempts >= $max_retries ? 'failed' : 'pending';

			$wpdb->update(
				$table,
				array(
					'status'        => $status,
					'error_message' => $message,
					'updated_at'    => $now,
					'processed_at'  => 'failed' === $status ? $now : null,
				),
				array( 'id' => $row_id ),
				array( '%s', '%s', '%s', '%s' ),
				array( '%d' )
			);

			update_post_meta( $attachment_id, '_wsic_queue_status', $status );
			update_post_meta( $attachment_id, '_wsic_last_error', array(
				'message' => $message,
				'context' => 'queue',
				'time'    => time(),
			) );

			$this->logger->warning(
				'Queue item failed',
				$message,
				array(
					'attachment_id' => $attachment_id,
					'attempts'      => $attempts,
					'status'        => $status,
					'step'          => 'queue',
				)
			);

			return false;
		}

		$wpdb->update(
			$table,
			array(
				'status'        => 'completed',
				'error_message' => null,
				'updated_at'    => $now,
				'processed_at'  => $now,
			),
			array( 'id' => $row_id ),
			array( '%s', '%s', '%s', '%s' ),
			array( '%d' )
		);

		update_post_meta( $attachment_id, '_wsic_queue_status', 'completed' );
		return true;
	}

	/**
	 * Complete a queue row after background processing.
	 *
	 * @param int $queue_row_id Queue row ID.
	 * @param int $attachment_id Attachment ID.
	 */
	public function complete_background_row( $queue_row_id, $attachment_id ) {
		global $wpdb;

		$table         = $this->table_name();
		$queue_row_id  = absint( $queue_row_id );
		$attachment_id = absint( $attachment_id );
		$now           = current_time( 'mysql' );

		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $queue_row_id ),
			ARRAY_A
		);

		if ( ! $row ) {
			WSIC_Batch_Optimizer::instance()->process_attachment( $attachment_id );
			return;
		}

		$attempts    = (int) $row['attempts'] + 1;
		$max_retries = max( 1, (int) $this->settings->get( 'queue_max_retries', 3 ) );

		$wpdb->update(
			$table,
			array(
				'attempts'   => $attempts,
				'updated_at' => $now,
			),
			array( 'id' => $queue_row_id ),
			array( '%d', '%s' ),
			array( '%d' )
		);

		$result = WSIC_Batch_Optimizer::instance()->process_attachment( $attachment_id );

		if ( is_wp_error( $result ) ) {
			$message = $result->get_error_message();
			$status  = $attempts >= $max_retries ? 'failed' : 'pending';

			$wpdb->update(
				$table,
				array(
					'status'        => $status,
					'error_message' => $message,
					'updated_at'    => $now,
					'processed_at'  => 'failed' === $status ? $now : null,
				),
				array( 'id' => $queue_row_id ),
				array( '%s', '%s', '%s', '%s' ),
				array( '%d' )
			);

			update_post_meta( $attachment_id, '_wsic_queue_status', $status );
			WSIC_Background_Processor::instance()->record_failure( $attachment_id, $message, 'queue' );
			return;
		}

		$wpdb->update(
			$table,
			array(
				'status'        => 'completed',
				'error_message' => null,
				'updated_at'    => $now,
				'processed_at'  => $now,
			),
			array( 'id' => $queue_row_id ),
			array( '%s', '%s', '%s', '%s' ),
			array( '%d' )
		);

		update_post_meta( $attachment_id, '_wsic_queue_status', 'completed' );
	}

	/**
	 * Process next batch of queue items.
	 *
	 * Claims one row at a time so a short cron budget / timeout cannot leave a
	 * whole claimed batch stuck in "processing".
	 *
	 * @param int|null $limit Optional override for batch size.
	 * @param bool     $update_state Whether to persist runtime state after this batch.
	 * @return array{processed:int,failed:int,remaining:int,paused:bool}
	 */
	public function process_batch( $limit = null, $update_state = true ) {
		if ( $this->is_paused() ) {
			return array(
				'processed' => 0,
				'failed'    => 0,
				'remaining' => $this->count( 'pending' ),
				'paused'    => true,
			);
		}

		if ( null === $limit ) {
			$limit = (int) $this->settings->get( 'queue_batch_size', 20 );
		}

		$limit     = min( self::MAX_BATCH_SIZE, max( 1, (int) $limit ) );
		$processed = 0;
		$failed    = 0;

		for ( $i = 0; $i < $limit; $i++ ) {
			if ( $this->is_paused() ) {
				break;
			}

			$rows = $this->claim_batch( 1 );
			if ( empty( $rows ) ) {
				break;
			}

			if ( $this->process_row( $rows[0] ) ) {
				$processed++;
			} else {
				$failed++;
			}
		}

		$remaining = $this->count( 'pending' );

		if ( $update_state ) {
			$this->update_state( array(
				'last_run'       => time(),
				'last_processed' => $processed,
				'last_failed'    => $failed,
				'last_message'   => sprintf(
					/* translators: 1: processed count, 2: failed count */
					__( 'آخرین اجرا: %1$d موفق، %2$d ناموفق', 'websila-image-compressor' ),
					$processed,
					$failed
				),
			) );
		}

		return array(
			'processed' => $processed,
			'failed'    => $failed,
			'remaining' => $remaining,
			'paused'    => false,
		);
	}

	/**
	 * Runtime budget for WP-Cron ticks so Action Scheduler / host cron stay healthy.
	 *
	 * Long sync sessions (e.g. 600s) monopolize the same PHP worker that runs
	 * action_scheduler_run_queue when DISABLE_WP_CRON is set.
	 *
	 * @return int Seconds (0 = unlimited, only when explicitly configured as 0 and no AS).
	 */
	public function get_cron_runtime_budget() {
		$configured = (int) $this->settings->get( 'queue_max_runtime', 600 );

		/**
		 * Max seconds a scheduled/continue queue tick may run.
		 *
		 * @param int $seconds Cooperative cap.
		 */
		$cap = (int) apply_filters( 'wsic_cron_runtime_budget', 20 );

		if ( $configured <= 0 ) {
			// "Unlimited" in settings still must not starve Action Scheduler on cron.
			return max( 5, $cap );
		}

		return max( 5, min( $configured, max( 5, $cap ) ) );
	}

	/**
	 * Delay before queue auto-continue so other cron/AS work can run.
	 *
	 * @return int Seconds.
	 */
	public function get_cron_continue_delay() {
		$default = function_exists( 'as_enqueue_async_action' ) ? 120 : 60;

		/**
		 * Seconds to wait before scheduling wsic_process_queue_continue.
		 *
		 * @param int $seconds Delay.
		 */
		return max( 30, (int) apply_filters( 'wsic_cron_continue_delay', $default ) );
	}

	/**
	 * Process queue in a loop until empty or session limits are reached.
	 *
	 * @param bool     $respect_limits   Apply queue_max_runtime and queue_max_items_per_run.
	 * @param int|null $runtime_override Optional seconds cap (used by cooperative cron).
	 * @return array{processed:int,failed:int,remaining:int,paused:bool,stopped_reason:string}
	 */
	public function process_session( $respect_limits = true, $runtime_override = null ) {
		if ( $this->is_paused() ) {
			return array(
				'processed'      => 0,
				'failed'         => 0,
				'remaining'      => $this->count( 'pending' ),
				'paused'         => true,
				'stopped_reason' => 'paused',
			);
		}

		$max_runtime = $respect_limits ? (int) $this->settings->get( 'queue_max_runtime', 600 ) : 0;
		if ( null !== $runtime_override ) {
			$max_runtime = max( 0, (int) $runtime_override );
		}
		$max_items = $respect_limits ? (int) $this->settings->get( 'queue_max_items_per_run', 500 ) : 0;

		if ( $max_runtime > 0 ) {
			$time_limit = max( 30, $max_runtime + 15 );
			if ( function_exists( 'set_time_limit' ) ) {
				@set_time_limit( $time_limit );
			}
			@ini_set( 'max_execution_time', (string) $time_limit );
		} elseif ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 0 );
		}

		$started_at      = microtime( true );
		$total_processed = 0;
		$total_failed    = 0;
		$stopped_reason  = 'empty';
		$previous_sync   = $this->force_sync;
		$this->force_sync = true;

		try {
			while ( true ) {
				if ( $this->is_paused() ) {
					$stopped_reason = 'paused';
					break;
				}

				if ( $max_runtime > 0 && ( microtime( true ) - $started_at ) >= $max_runtime ) {
					$stopped_reason = 'time';
					break;
				}

				if ( $max_items > 0 && ( $total_processed + $total_failed ) >= $max_items ) {
					$stopped_reason = 'items';
					break;
				}

				if ( 0 === $this->count( 'pending' ) ) {
					$stopped_reason = 'empty';
					break;
				}

				$batch = $this->process_batch( null, false );
				$total_processed += $batch['processed'];
				$total_failed    += $batch['failed'];

				if ( 0 === $batch['processed'] && 0 === $batch['failed'] ) {
					$stopped_reason = 'stalled';
					break;
				}
			}
		} finally {
			$this->force_sync = $previous_sync;
		}

		$remaining = $this->count( 'pending' );
		$message   = $this->format_session_message( $total_processed, $total_failed, $remaining, $stopped_reason );

		$this->update_state( array(
			'last_run'       => time(),
			'last_processed' => $total_processed,
			'last_failed'    => $total_failed,
			'last_message'   => $message,
		) );

		return array(
			'processed'      => $total_processed,
			'failed'         => $total_failed,
			'remaining'      => $remaining,
			'paused'         => 'paused' === $stopped_reason,
			'stopped_reason' => $stopped_reason,
		);
	}

	/**
	 * Build admin message for a queue session result.
	 *
	 * @param int    $processed Processed count.
	 * @param int    $failed    Failed count.
	 * @param int    $remaining Remaining pending count.
	 * @param string $reason    Stop reason.
	 * @return string
	 */
	private function format_session_message( $processed, $failed, $remaining, $reason ) {
		if ( 'empty' === $reason ) {
			return sprintf(
				/* translators: 1: processed count, 2: failed count */
				__( 'صف خالی شد: %1$d موفق، %2$d ناموفق', 'websila-image-compressor' ),
				$processed,
				$failed
			);
		}

		if ( 'time' === $reason ) {
			return sprintf(
				/* translators: 1: processed, 2: failed, 3: remaining */
				__( 'محدودیت زمان: %1$d موفق، %2$d ناموفق، %3$d باقی‌مانده', 'websila-image-compressor' ),
				$processed,
				$failed,
				$remaining
			);
		}

		if ( 'items' === $reason ) {
			return sprintf(
				/* translators: 1: processed, 2: failed, 3: remaining */
				__( 'محدودیت تعداد: %1$d موفق، %2$d ناموفق، %3$d باقی‌مانده', 'websila-image-compressor' ),
				$processed,
				$failed,
				$remaining
			);
		}

		if ( 'paused' === $reason ) {
			return __( 'صف متوقف شد.', 'websila-image-compressor' );
		}

		return sprintf(
			/* translators: 1: processed, 2: failed, 3: remaining */
			__( 'پردازش متوقف شد: %1$d موفق، %2$d ناموفق، %3$d باقی‌مانده', 'websila-image-compressor' ),
			$processed,
			$failed,
			$remaining
		);
	}

	/**
	 * Cron callback.
	 *
	 * @param string $scheduled_time Optional HH:MM from a unique daily event.
	 */
	public function cron_process( $scheduled_time = '' ) {
		$scheduled_time = is_string( $scheduled_time ) ? self::normalize_schedule_time( $scheduled_time ) : '';

		if ( $this->is_paused() ) {
			return;
		}

		// Day-of-week gate only for the main daily schedule.
		if ( current_action() === self::CRON_HOOK && ! $this->is_allowed_day_today() ) {
			$this->logger->info( 'Queue cron skipped', 'Today is not in allowed schedule days', array( 'step' => 'queue' ) );
			return;
		}

		// Allow continue hook even if schedule was disabled mid-run; main daily requires schedule.
		if ( current_action() === self::CRON_HOOK && ! $this->settings->get( 'queue_schedule_enabled', false ) ) {
			return;
		}

		$this->logger->info(
			'Queue cron started',
			$scheduled_time ? sprintf( 'Scheduled slot %s', $scheduled_time ) : 'Continue tick',
			array( 'step' => 'queue', 'slot' => $scheduled_time )
		);

		// Pull pre-existing library images into the queue before processing.
		$enqueue_limit = (int) $this->settings->get( 'queue_max_items_per_run', 500 );
		if ( $enqueue_limit <= 0 ) {
			$enqueue_limit = 500;
		}
		$enqueued = $this->enqueue_unprocessed( $enqueue_limit );
		if ( $enqueued > 0 ) {
			$this->logger->info(
				'Queue cron enqueued library images',
				sprintf( 'Added %d unprocessed attachment(s)', $enqueued ),
				array( 'step' => 'queue', 'count' => $enqueued )
			);
		}

		// Short cooperative budget: leave the shared host cron free for Action Scheduler.
		$budget = $this->get_cron_runtime_budget();
		$result = $this->process_session( true, $budget );

		$auto_continue = (bool) $this->settings->get( 'queue_auto_continue', true );
		if ( $auto_continue && $result['remaining'] > 0 && ! $this->is_paused()
			&& in_array( $result['stopped_reason'], array( 'time', 'items', 'stalled' ), true ) ) {
			if ( ! wp_next_scheduled( self::CRON_CONTINUE ) ) {
				wp_schedule_single_event( time() + $this->get_cron_continue_delay(), self::CRON_CONTINUE );
			}
		}
	}

	/**
	 * Normalize HH:MM to zero-padded 24h form (e.g. 2:00 → 02:00).
	 *
	 * @param string $time Raw time.
	 * @return string Empty string if invalid.
	 */
	public static function normalize_schedule_time( $time ) {
		$time = trim( (string) $time );
		if ( ! preg_match( '/^([01]?\d|2[0-3]):([0-5]\d)$/', $time, $m ) ) {
			return '';
		}

		return sprintf( '%02d:%02d', (int) $m[1], (int) $m[2] );
	}

	/**
	 * Configured schedule times (HH:MM).
	 *
	 * @return array
	 */
	public function get_schedule_times() {
		$times = $this->settings->get( 'queue_schedule_times' );
		if ( ! is_array( $times ) || empty( $times ) ) {
			$fallback = self::normalize_schedule_time( $this->settings->get( 'queue_schedule_time', '02:00' ) );
			return array( $fallback ? $fallback : '02:00' );
		}

		$valid = array();
		foreach ( $times as $time ) {
			$normalized = self::normalize_schedule_time( $time );
			if ( $normalized ) {
				$valid[] = $normalized;
			}
		}

		return ! empty( $valid ) ? array_values( array_unique( $valid ) ) : array( '02:00' );
	}

	/**
	 * Whether today is allowed for scheduled runs.
	 *
	 * @return bool
	 */
	public function is_allowed_day_today() {
		$days = $this->settings->get( 'queue_schedule_days', array( 0, 1, 2, 3, 4, 5, 6 ) );
		if ( empty( $days ) || ! is_array( $days ) ) {
			return true;
		}

		$days    = array_map( 'intval', $days );
		$weekday = (int) wp_date( 'w' ); // 0=Sunday … 6=Saturday in site timezone.

		return in_array( $weekday, $days, true );
	}

	/**
	 * Next timestamp for scheduled daily run (site timezone).
	 *
	 * @return int
	 */
	public function next_scheduled_timestamp( $time = null ) {
		if ( null === $time ) {
			$times = $this->get_schedule_times();
			$time  = $times[0];
		}

		$normalized = self::normalize_schedule_time( $time );
		if ( ! $normalized ) {
			$normalized = '02:00';
		}
		$parts = array_map( 'intval', explode( ':', $normalized ) );

		$tz        = wp_timezone();
		$now       = new DateTimeImmutable( 'now', $tz );
		$today     = $now->setTime( $parts[0], $parts[1], 0 );
		$candidate = $today;

		if ( $candidate <= $now ) {
			$candidate = $today->modify( '+1 day' );
		}

		// Advance until an allowed weekday.
		for ( $i = 0; $i < 8; $i++ ) {
			$w = (int) $candidate->format( 'w' );
			$days = $this->settings->get( 'queue_schedule_days', array( 0, 1, 2, 3, 4, 5, 6 ) );
			if ( empty( $days ) || in_array( $w, array_map( 'intval', (array) $days ), true ) ) {
				break;
			}
			$candidate = $candidate->modify( '+1 day' );
		}

		return $candidate->getTimestamp();
	}

	/**
	 * Schedule or clear WP-Cron based on settings.
	 */
	public function reschedule_cron() {
		$this->unschedule_cron();

		if ( ! $this->settings->get( 'queue_schedule_enabled', false ) ) {
			return;
		}

		foreach ( $this->get_schedule_times() as $time ) {
			$timestamp = $this->next_scheduled_timestamp( $time );
			wp_schedule_event( $timestamp, 'daily', self::CRON_HOOK, array( $time ) );
		}
	}

	/**
	 * Clear scheduled cron events.
	 */
	public function unschedule_cron() {
		wp_unschedule_hook( self::CRON_HOOK );
		wp_unschedule_hook( self::CRON_CONTINUE );
	}

	/**
	 * Next cron timestamp for display.
	 *
	 * @return int|false
	 */
	public function get_next_cron_time() {
		$next = false;

		foreach ( $this->get_schedule_times() as $time ) {
			$timestamp = wp_next_scheduled( self::CRON_HOOK, array( $time ) );
			if ( $timestamp && ( false === $next || $timestamp < $next ) ) {
				$next = (int) $timestamp;
			}
		}

		if ( false === $next ) {
			$legacy = wp_next_scheduled( self::CRON_HOOK );
			if ( $legacy ) {
				$next = (int) $legacy;
			}
		}

		return $next;
	}

	/**
	 * Pause queue processing.
	 */
	public function pause() {
		$this->update_state( array( 'paused' => true ) );
	}

	/**
	 * Resume queue processing.
	 */
	public function resume() {
		$this->update_state( array( 'paused' => false ) );
	}

	/**
	 * Clear pending (and optionally processing) items.
	 *
	 * @param bool $include_processing Also clear processing rows.
	 * @return int Rows affected.
	 */
	public function clear_pending( $include_processing = true ) {
		global $wpdb;

		$table = $this->table_name();

		if ( $include_processing ) {
			$ids = $wpdb->get_col(
				"SELECT attachment_id FROM {$table} WHERE status IN ('pending','processing')"
			);
			$deleted = $wpdb->query(
				"DELETE FROM {$table} WHERE status IN ('pending','processing')"
			);
		} else {
			$ids = $wpdb->get_col(
				"SELECT attachment_id FROM {$table} WHERE status = 'pending'"
			);
			$deleted = $wpdb->query(
				"DELETE FROM {$table} WHERE status = 'pending'"
			);
		}

		if ( is_array( $ids ) ) {
			foreach ( $ids as $attachment_id ) {
				delete_post_meta( (int) $attachment_id, '_wsic_queue_status' );
			}
		}

		return (int) $deleted;
	}

	/**
	 * Retry all failed items.
	 *
	 * @return int
	 */
	public function retry_failed() {
		global $wpdb;

		$table = $this->table_name();
		$now   = current_time( 'mysql' );

		$ids = $wpdb->get_col( "SELECT attachment_id FROM {$table} WHERE status = 'failed'" );

		$updated = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table}
				SET status = 'pending', attempts = 0, error_message = NULL, updated_at = %s, processed_at = NULL
				WHERE status = 'failed'",
				$now
			)
		);

		if ( is_array( $ids ) ) {
			foreach ( $ids as $attachment_id ) {
				update_post_meta( (int) $attachment_id, '_wsic_queue_status', 'pending' );
			}
		}

		return (int) $updated;
	}

	/**
	 * Remove a single queue item.
	 *
	 * @param int $id Queue row ID.
	 * @return bool
	 */
	public function remove_item( $id ) {
		global $wpdb;

		$table = $this->table_name();
		$row   = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ),
			ARRAY_A
		);

		if ( ! $row ) {
			return false;
		}

		$wpdb->delete( $table, array( 'id' => (int) $id ), array( '%d' ) );
		delete_post_meta( (int) $row['attachment_id'], '_wsic_queue_status' );
		return true;
	}

	/**
	 * Remove multiple queue items by row ID.
	 *
	 * @param array $ids Queue row IDs.
	 * @return int Number removed.
	 */
	public function remove_items( array $ids ) {
		$n = 0;
		foreach ( array_unique( array_map( 'absint', $ids ) ) as $id ) {
			if ( $id && $this->remove_item( $id ) ) {
				$n++;
			}
		}
		return $n;
	}

	/**
	 * Retry specific queue rows (any status → pending).
	 *
	 * @param array $ids Queue row IDs.
	 * @return int Number updated.
	 */
	public function retry_items( array $ids ) {
		global $wpdb;

		$ids = array_values( array_filter( array_unique( array_map( 'absint', $ids ) ) ) );
		if ( empty( $ids ) ) {
			return 0;
		}

		$table = $this->table_name();
		$now   = current_time( 'mysql' );
		$n     = 0;

		foreach ( $ids as $id ) {
			$row = $wpdb->get_row(
				$wpdb->prepare( "SELECT attachment_id FROM {$table} WHERE id = %d", $id ),
				ARRAY_A
			);
			if ( ! $row ) {
				continue;
			}

			$updated = $wpdb->update(
				$table,
				array(
					'status'        => 'pending',
					'attempts'      => 0,
					'error_message' => null,
					'updated_at'    => $now,
					'processed_at'  => null,
				),
				array( 'id' => $id ),
				array( '%s', '%d', '%s', '%s', '%s' ),
				array( '%d' )
			);

			if ( false !== $updated ) {
				update_post_meta( (int) $row['attachment_id'], '_wsic_queue_status', 'pending' );
				$n++;
			}
		}

		return $n;
	}

	/**
	 * Set priority for multiple queue rows.
	 *
	 * @param array $ids      Queue row IDs.
	 * @param int   $priority Priority 0–100.
	 * @return int Number updated.
	 */
	public function set_items_priority( array $ids, $priority = 100 ) {
		$n = 0;
		foreach ( array_unique( array_map( 'absint', $ids ) ) as $id ) {
			if ( $id && $this->set_priority( $id, $priority ) ) {
				$n++;
			}
		}
		return $n;
	}

	/**
	 * Set item priority.
	 *
	 * @param int $id       Queue row ID.
	 * @param int $priority Priority value.
	 * @return bool
	 */
	public function set_priority( $id, $priority ) {
		global $wpdb;

		$priority = max( 0, min( 100, (int) $priority ) );
		$updated  = $wpdb->update(
			$this->table_name(),
			array(
				'priority'   => $priority,
				'updated_at' => current_time( 'mysql' ),
			),
			array( 'id' => absint( $id ) ),
			array( '%d', '%s' ),
			array( '%d' )
		);

		return false !== $updated;
	}

	/**
	 * Enqueue unprocessed media library images not already pending/processing.
	 *
	 * @param int $limit Max to enqueue in one call.
	 * @return int Number newly enqueued.
	 */
	public function enqueue_unprocessed( $limit = 200 ) {
		global $wpdb;

		$limit = max( 1, (int) $limit );
		$table = $this->table_name();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$active = $wpdb->get_col(
			"SELECT attachment_id FROM {$table} WHERE status IN ('pending','processing')"
		);
		$active = array_map( 'intval', (array) $active );
		$active_lookup = array_fill_keys( $active, true );

		// Fetch extra rows so already-queued IDs do not consume the limit.
		$fetch = $limit + count( $active );
		$ids   = WSIC_Batch_Optimizer::instance()->get_unprocessed_batch( $fetch, 0 );
		$n     = 0;

		foreach ( $ids as $id ) {
			if ( $n >= $limit ) {
				break;
			}
			if ( isset( $active_lookup[ $id ] ) ) {
				continue;
			}

			$result = $this->enqueue( $id );
			if ( ! is_wp_error( $result ) ) {
				$n++;
				$active_lookup[ $id ] = true;
			}
		}

		return $n;
	}

	/**
	 * Limit used when manually enqueueing unprocessed images (from settings).
	 *
	 * @return int
	 */
	public function get_enqueue_limit() {
		$limit = (int) $this->settings->get( 'queue_max_items_per_run', 500 );
		if ( $limit <= 0 ) {
			return 1000;
		}

		return min( 5000, $limit );
	}

	/**
	 * Summary payload for admin/AJAX.
	 *
	 * @return array
	 */
	public function get_summary() {
		$counts   = $this->count();
		$state    = $this->get_state();
		$next     = $this->get_next_cron_time();
		$settings = $this->settings->get_all();
		$times    = $this->get_schedule_times();

		return array(
			'enabled'           => $this->is_enabled(),
			'schedule_enabled'  => ! empty( $settings['queue_schedule_enabled'] ),
			'schedule_time'     => implode( ', ', $times ),
			'schedule_times'    => $times,
			'schedule_days'     => $settings['queue_schedule_days'] ?? array( 0, 1, 2, 3, 4, 5, 6 ),
			'batch_size'        => (int) ( $settings['queue_batch_size'] ?? 20 ),
			'max_runtime'       => (int) ( $settings['queue_max_runtime'] ?? 600 ),
			'max_items_per_run' => (int) ( $settings['queue_max_items_per_run'] ?? 500 ),
			'max_retries'       => (int) ( $settings['queue_max_retries'] ?? 3 ),
			'auto_continue'     => ! empty( $settings['queue_auto_continue'] ),
			'paused'            => $this->is_paused(),
			'counts'            => $counts,
			'state'             => $state,
			'next_cron'         => $next ? (int) $next : 0,
			'next_cron_human'   => $next ? wp_date( 'Y-m-d H:i', $next ) : '',
			'wp_cron_disabled'  => defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON,
		);
	}

	/**
	 * Capability + nonce check for AJAX.
	 *
	 * @return true|void
	 */
	private function assert_ajax() {
		check_ajax_referer( 'wsic_queue_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'دسترسی غیرمجاز.', 'websila-image-compressor' ) ) );
		}

		return true;
	}

	/**
	 * AJAX: queue summary.
	 */
	public function ajax_status() {
		$this->assert_ajax();
		wp_send_json_success( $this->get_summary() );
	}

	/**
	 * AJAX: process one chunk manually.
	 */
	public function ajax_process() {
		$this->assert_ajax();

		$result = $this->process_session();
		wp_send_json_success( array_merge( $result, array(
			'summary' => $this->get_summary(),
			'message' => $result['paused']
				? __( 'صف متوقف است.', 'websila-image-compressor' )
				: $this->format_session_message(
					$result['processed'],
					$result['failed'],
					$result['remaining'],
					$result['stopped_reason']
				),
		) ) );
	}

	/**
	 * AJAX: pause.
	 */
	public function ajax_pause() {
		$this->assert_ajax();
		$this->pause();
		wp_send_json_success( array(
			'message' => __( 'صف متوقف شد.', 'websila-image-compressor' ),
			'summary' => $this->get_summary(),
		) );
	}

	/**
	 * AJAX: resume.
	 */
	public function ajax_resume() {
		$this->assert_ajax();
		$this->resume();
		wp_send_json_success( array(
			'message' => __( 'صف از سر گرفته شد.', 'websila-image-compressor' ),
			'summary' => $this->get_summary(),
		) );
	}

	/**
	 * AJAX: clear pending.
	 */
	public function ajax_clear() {
		$this->assert_ajax();
		$deleted = $this->clear_pending( true );
		wp_send_json_success( array(
			'message' => sprintf(
				/* translators: %d: deleted count */
				__( '%d آیتم از صف حذف شد.', 'websila-image-compressor' ),
				$deleted
			),
			'summary' => $this->get_summary(),
		) );
	}

	/**
	 * AJAX: retry failed.
	 */
	public function ajax_retry_failed() {
		$this->assert_ajax();
		$n = $this->retry_failed();
		wp_send_json_success( array(
			'message' => sprintf(
				/* translators: %d: count */
				__( '%d آیتم ناموفق دوباره در صف قرار گرفت.', 'websila-image-compressor' ),
				$n
			),
			'summary' => $this->get_summary(),
		) );
	}

	/**
	 * AJAX: remove one item.
	 */
	public function ajax_remove_item() {
		$this->assert_ajax();
		$id = absint( $_POST['id'] ?? 0 );
		$ok = $this->remove_item( $id );
		if ( ! $ok ) {
			wp_send_json_error( array( 'message' => __( 'آیتم یافت نشد.', 'websila-image-compressor' ) ) );
		}
		wp_send_json_success( array(
			'message' => __( 'آیتم حذف شد.', 'websila-image-compressor' ),
			'summary' => $this->get_summary(),
		) );
	}

	/**
	 * AJAX: set priority.
	 */
	public function ajax_set_priority() {
		$this->assert_ajax();
		$id       = absint( $_POST['id'] ?? 0 );
		$priority = absint( $_POST['priority'] ?? 10 );
		$ok       = $this->set_priority( $id, $priority );
		if ( ! $ok ) {
			wp_send_json_error( array( 'message' => __( 'به‌روزرسانی اولویت ناموفق بود.', 'websila-image-compressor' ) ) );
		}
		wp_send_json_success( array(
			'message' => __( 'اولویت به‌روز شد.', 'websila-image-compressor' ),
			'summary' => $this->get_summary(),
		) );
	}

	/**
	 * AJAX: enqueue unprocessed media.
	 */
	public function ajax_enqueue_unprocessed() {
		$this->assert_ajax();
		$limit = $this->get_enqueue_limit();
		$n     = $this->enqueue_unprocessed( $limit );
		wp_send_json_success( array(
			'message' => sprintf(
				/* translators: %d: count */
				__( '%d تصویر به صف اضافه شد.', 'websila-image-compressor' ),
				$n
			),
			'summary' => $this->get_summary(),
		) );
	}

	/**
	 * AJAX: list items.
	 */
	public function ajax_list() {
		$this->assert_ajax();

		$status = sanitize_key( $_POST['status'] ?? '' );
		$page   = absint( $_POST['page'] ?? 1 );
		$result = $this->get_items( array(
			'status'   => $status,
			'page'     => $page,
			'per_page' => 20,
		) );

		$items = array();
		foreach ( $result['items'] as $row ) {
			$attachment_id = (int) $row['attachment_id'];
			$title         = get_the_title( $attachment_id );
			$items[]       = array(
				'id'            => (int) $row['id'],
				'attachment_id' => $attachment_id,
				'title'         => $title ? $title : sprintf( '#%d', $attachment_id ),
				'edit_link'     => get_edit_post_link( $attachment_id, 'raw' ),
				'status'        => $row['status'],
				'priority'      => (int) $row['priority'],
				'attempts'      => (int) $row['attempts'],
				'error_message' => $row['error_message'],
				'created_at'    => $row['created_at'],
				'updated_at'    => $row['updated_at'],
				'processed_at'  => $row['processed_at'],
			);
		}

		wp_send_json_success( array(
			'items'   => $items,
			'total'   => $result['total'],
			'summary' => $this->get_summary(),
		) );
	}
}
