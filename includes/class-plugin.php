<?php
/**
 * Main plugin bootstrap.
 *
 * @package WebsilaImageCompressor
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class WSIC_Plugin
 */
class WSIC_Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var WSIC_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Get singleton instance.
	 *
	 * @return WSIC_Plugin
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
		$this->load_dependencies();
		$this->init_hooks();
	}

	/**
	 * Load required class files.
	 */
	private function load_dependencies() {
		require_once WSIC_PLUGIN_DIR . 'includes/class-settings.php';
		require_once WSIC_PLUGIN_DIR . 'includes/class-logger.php';
		require_once WSIC_PLUGIN_DIR . 'includes/class-statistics.php';
		require_once WSIC_PLUGIN_DIR . 'includes/class-validator.php';
		require_once WSIC_PLUGIN_DIR . 'includes/class-image-processor.php';
		require_once WSIC_PLUGIN_DIR . 'includes/class-upload-handler.php';
		require_once WSIC_PLUGIN_DIR . 'includes/class-batch-optimizer.php';
		require_once WSIC_PLUGIN_DIR . 'includes/class-queue.php';
		require_once WSIC_PLUGIN_DIR . 'includes/class-media-library.php';
		require_once WSIC_PLUGIN_DIR . 'includes/class-frontend-delivery.php';
		require_once WSIC_PLUGIN_DIR . 'includes/class-format-cleaner.php';
		require_once WSIC_PLUGIN_DIR . 'includes/class-thumbnail-regenerator.php';
		require_once WSIC_PLUGIN_DIR . 'includes/class-background-processor.php';
		require_once WSIC_PLUGIN_DIR . 'includes/class-duplicate-detector.php';

		if ( is_admin() ) {
			require_once WSIC_PLUGIN_DIR . 'admin/class-admin.php';
		}
	}

	/**
	 * Register WordPress hooks.
	 */
	private function init_hooks() {
		register_activation_hook( WSIC_PLUGIN_FILE, array( $this, 'activate' ) );
		register_deactivation_hook( WSIC_PLUGIN_FILE, array( $this, 'deactivate' ) );

		add_action( 'plugins_loaded', array( $this, 'load_textdomain' ) );

		WSIC_Settings::instance();
		WSIC_Logger::instance();
		WSIC_Statistics::instance();
		WSIC_Upload_Handler::instance();
		WSIC_Batch_Optimizer::instance();
		WSIC_Queue::instance();
		WSIC_Media_Library::instance();
		WSIC_Frontend_Delivery::instance();
		WSIC_Format_Cleaner::instance();
		WSIC_Thumbnail_Regenerator::instance();
		WSIC_Background_Processor::instance();
		WSIC_Duplicate_Detector::instance();

		if ( is_admin() ) {
			WSIC_Admin::instance();
		}
	}

	/**
	 * Plugin activation.
	 */
	public function activate() {
		if ( false === get_option( WSIC_Settings::OPTION_KEY ) ) {
			add_option( WSIC_Settings::OPTION_KEY, WSIC_Settings::get_defaults() );
		}

		if ( false === get_option( WSIC_Statistics::OPTION_KEY ) ) {
			add_option( WSIC_Statistics::OPTION_KEY, WSIC_Statistics::get_defaults() );
		}

		if ( false === get_option( WSIC_Batch_Optimizer::STATE_OPTION ) ) {
			add_option( WSIC_Batch_Optimizer::STATE_OPTION, WSIC_Batch_Optimizer::get_default_state() );
		}

		if ( false === get_option( WSIC_Queue::STATE_OPTION ) ) {
			add_option( WSIC_Queue::STATE_OPTION, WSIC_Queue::get_default_state() );
		}

		WSIC_Queue::instance()->create_table();
		WSIC_Queue::instance()->reschedule_cron();
		WSIC_Logger::instance()->ensure_log_dir();
	}

	/**
	 * Plugin deactivation — clear cron events only.
	 */
	public function deactivate() {
		WSIC_Queue::instance()->unschedule_cron();
		wp_clear_scheduled_hook( 'wsic_regen_thumbs_cron' );
		wp_clear_scheduled_hook( 'wsic_background_cron_process' );
	}

	/**
	 * Load plugin text domain.
	 */
	public function load_textdomain() {
		load_plugin_textdomain(
			'websila-image-compressor',
			false,
			dirname( WSIC_PLUGIN_BASENAME ) . '/languages'
		);
	}
}
