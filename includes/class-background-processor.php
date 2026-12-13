<?php
/**
 * True background processing via Action Scheduler or WP-Cron fallback.
 *
 * @package WebsilaImageCompressor
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class WSIC_Background_Processor
 */
class WSIC_Background_Processor {

	const ACTION_HOOK     = 'wsic_background_process_attachment';
	const CRON_HOOK       = 'wsic_background_cron_process';
	const AS_GROUP        = 'wsic';
	const FAILURES_OPTION = 'wsic_background_failures';

	/**
	 * Singleton instance.
	 *
	 * @var WSIC_Background_Processor|null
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
	 * @return WSIC_Background_Processor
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

		add_action( self::ACTION_HOOK, array( $this, 'run_action' ), 10, 3 );
		add_action( self::CRON_HOOK, array( $this, 'run_cron' ), 10, 3 );
	}

	/**
	 * Whether Action Scheduler is available.
	 *
	 * @return bool
	 */
	public function has_action_scheduler() {
		return function_exists( 'as_enqueue_async_action' );
	}

	/**
	 * Whether background mode is enabled in settings.
	 *
	 * @return bool
	 */
	public function is_enabled() {
		return (bool) $this->settings->get( 'background_processing_enabled', false );
	}

	/**
	 * Human-readable processor label.
	 *
	 * @return string
	 */
	public function get_driver_label() {
		if ( ! $this->is_enabled() ) {
			return __( 'غیرفعال (پردازش در همان درخواست)', 'websila-image-compressor' );
		}

		if ( $this->has_action_scheduler() ) {
			return __( 'Action Scheduler', 'websila-image-compressor' );
		}

		return __( 'WP-Cron (fallback)', 'websila-image-compressor' );
	}

	/**
	 * Schedule attachment processing outside the current request.
	 *
	 * @param int    $attachment_id Attachment ID.
	 * @param string $context       queue|batch|upload.
	 * @param int    $queue_row_id  Optional queue table row ID.
	 * @return bool True if scheduled.
	 */
	public function schedule( $attachment_id, $context = 'queue', $queue_row_id = 0 ) {
		if ( ! $this->is_enabled() ) {
			return false;
		}

		$attachment_id = absint( $attachment_id );
		if ( ! $attachment_id ) {
			return false;
		}

		$args = array(
			'attachment_id' => $attachment_id,
			'context'       => sanitize_key( $context ),
			'queue_row_id'  => absint( $queue_row_id ),
		);

		if ( $this->has_action_scheduler() ) {
			// Cap pending WSIC actions so heavy image jobs cannot starve WooCommerce / Rocket / etc.
			if ( $this->count_pending_actions() >= $this->get_pending_limit() ) {
				return false;
			}

			as_enqueue_async_action( self::ACTION_HOOK, $args, self::AS_GROUP );
			return true;
		}

		wp_schedule_single_event(
			time() + 5,
			self::CRON_HOOK,
			array( $attachment_id, absint( $queue_row_id ), sanitize_key( $context ) )
		);
		return true;
	}

	/**
	 * Max pending Action Scheduler jobs allowed for this plugin.
	 *
	 * @return int
	 */
	public function get_pending_limit() {
		/**
		 * Limit concurrent pending WSIC Action Scheduler actions.
		 *
		 * @param int $limit Max pending actions in the wsic group.
		 */
		return max( 1, (int) apply_filters( 'wsic_as_pending_limit', 10 ) );
	}

	/**
	 * Count pending (and in-progress) WSIC Action Scheduler actions.
	 *
	 * @return int
	 */
	public function count_pending_actions() {
		if ( ! function_exists( 'as_get_scheduled_actions' ) ) {
			return 0;
		}

		$statuses = array( 'pending' );
		if ( class_exists( 'ActionScheduler_Store' ) ) {
			$statuses = array(
				ActionScheduler_Store::STATUS_PENDING,
				ActionScheduler_Store::STATUS_RUNNING,
			);
		}

		$count = 0;
		foreach ( $statuses as $status ) {
			$ids = as_get_scheduled_actions(
				array(
					'hook'     => self::ACTION_HOOK,
					'status'   => $status,
					'per_page' => $this->get_pending_limit() + 1,
					'group'    => self::AS_GROUP,
				),
				'ids'
			);
			$count += is_array( $ids ) ? count( $ids ) : 0;
			if ( $count >= $this->get_pending_limit() ) {
				return $count;
			}
		}

		return $count;
	}

	/**
	 * Action Scheduler callback.
	 *
	 * Action Scheduler unpacks the args array into separate parameters.
	 *
	 * @param int|array $attachment_id Attachment ID or legacy args array.
	 * @param string    $context       queue|batch|upload|regen_thumbs.
	 * @param int       $queue_row_id  Optional queue table row ID.
	 */
	public function run_action( $attachment_id, $context = 'queue', $queue_row_id = 0 ) {
		if ( is_array( $attachment_id ) ) {
			$args          = $attachment_id;
			$attachment_id = absint( $args['attachment_id'] ?? 0 );
			$context       = sanitize_key( $args['context'] ?? 'queue' );
			$queue_row_id  = absint( $args['queue_row_id'] ?? 0 );
		} else {
			$attachment_id = absint( $attachment_id );
			$context       = sanitize_key( $context );
			$queue_row_id  = absint( $queue_row_id );
		}

		if ( ! $attachment_id ) {
			return;
		}

		$this->process( $attachment_id, $queue_row_id, $context );
	}

	/**
	 * WP-Cron fallback callback.
	 *
	 * @param int    $attachment_id Attachment ID.
	 * @param int    $queue_row_id  Queue row ID.
	 * @param string $context       queue|batch|upload|regen_thumbs.
	 */
	public function run_cron( $attachment_id, $queue_row_id = 0, $context = 'queue' ) {
		$context = sanitize_key( $context );
		if ( ! $context ) {
			$context = 'queue';
		}

		$this->process( absint( $attachment_id ), absint( $queue_row_id ), $context );
	}

	/**
	 * Process one attachment in background context.
	 *
	 * @param int    $attachment_id Attachment ID.
	 * @param int    $queue_row_id  Queue row ID (0 if not from queue).
	 * @param string $context       Context label.
	 */
	public function process( $attachment_id, $queue_row_id = 0, $context = 'queue' ) {
		if ( 'regen_thumbs' === $context ) {
			$result = WSIC_Thumbnail_Regenerator::instance()->regenerate_attachment( $attachment_id );
			delete_post_meta( $attachment_id, WSIC_Thumbnail_Regenerator::REGEN_META );
			if ( is_wp_error( $result ) ) {
				$this->record_failure( $attachment_id, $result->get_error_message(), $context );
			}
			return;
		}

		if ( $queue_row_id > 0 ) {
			WSIC_Queue::instance()->complete_background_row( $queue_row_id, $attachment_id );
			return;
		}

		$result = WSIC_Batch_Optimizer::instance()->process_attachment( $attachment_id );

		if ( is_wp_error( $result ) ) {
			$this->record_failure( $attachment_id, $result->get_error_message(), $context );
		}
	}

	/**
	 * Record a background failure for admin display.
	 *
	 * @param int    $attachment_id Attachment ID.
	 * @param string $message       Error message.
	 * @param string $context       Context.
	 */
	public function record_failure( $attachment_id, $message, $context = 'background' ) {
		update_post_meta( $attachment_id, '_wsic_last_error', array(
			'message' => $message,
			'context' => $context,
			'time'    => time(),
		) );

		$failures = get_option( self::FAILURES_OPTION, array() );
		if ( ! is_array( $failures ) ) {
			$failures = array();
		}

		array_unshift(
			$failures,
			array(
				'attachment_id' => $attachment_id,
				'title'         => get_the_title( $attachment_id ) ?: sprintf( '#%d', $attachment_id ),
				'message'       => $message,
				'context'       => $context,
				'time'          => time(),
			)
		);

		$failures = array_slice( $failures, 0, 100 );
		update_option( self::FAILURES_OPTION, $failures, false );
	}

	/**
	 * Get recent failures for admin UI.
	 *
	 * @param int $limit Max items.
	 * @return array
	 */
	public function get_failures( $limit = 50 ) {
		$failures = get_option( self::FAILURES_OPTION, array() );
		if ( ! is_array( $failures ) ) {
			return array();
		}

		return array_slice( $failures, 0, $limit );
	}

	/**
	 * Clear stored failure log.
	 */
	public function clear_failures() {
		delete_option( self::FAILURES_OPTION );
	}
}
