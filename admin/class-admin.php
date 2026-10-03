<?php
/**
 * Admin area handler.
 *
 * @package WebsilaImageCompressor
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class WSIC_Admin
 */
class WSIC_Admin {

	/**
	 * Singleton instance.
	 *
	 * @var WSIC_Admin|null
	 */
	private static $instance = null;

	/**
	 * Get singleton instance.
	 *
	 * @return WSIC_Admin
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
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'wp_ajax_wsic_save_settings', array( $this, 'ajax_save_settings' ) );
	}

	/**
	 * Register admin menu pages.
	 */
	public function register_menu() {
		add_menu_page(
			__( 'فشرده ساز وبسیلا', 'websila-image-compressor' ),
			__( 'فشرده ساز وبسیلا', 'websila-image-compressor' ),
			'manage_options',
			'websila-image-compressor',
			array( $this, 'render_dashboard_page' ),
			'dashicons-images-alt2',
			80
		);

		add_submenu_page(
			'websila-image-compressor',
			__( 'داشبورد', 'websila-image-compressor' ),
			__( 'داشبورد', 'websila-image-compressor' ),
			'manage_options',
			'websila-image-compressor',
			array( $this, 'render_dashboard_page' )
		);

		add_submenu_page(
			'websila-image-compressor',
			__( 'تنظیمات', 'websila-image-compressor' ),
			__( 'تنظیمات', 'websila-image-compressor' ),
			'manage_options',
			'wsic-settings',
			array( $this, 'render_settings_page' )
		);

		add_submenu_page(
			'websila-image-compressor',
			__( 'صف پردازش', 'websila-image-compressor' ),
			__( 'صف پردازش', 'websila-image-compressor' ),
			'manage_options',
			'wsic-queue',
			array( $this, 'render_queue_page' )
		);

		add_submenu_page(
			'websila-image-compressor',
			__( 'تصاویر تکراری', 'websila-image-compressor' ),
			__( 'تصاویر تکراری', 'websila-image-compressor' ),
			'manage_options',
			'wsic-duplicates',
			array( $this, 'render_duplicates_page' )
		);

		add_submenu_page(
			'websila-image-compressor',
			__( 'لاگ‌ها', 'websila-image-compressor' ),
			__( 'لاگ‌ها', 'websila-image-compressor' ),
			'manage_options',
			'wsic-logs',
			array( $this, 'render_logs_page' )
		);
	}

	/**
	 * Register plugin settings.
	 */
	public function register_settings() {
		register_setting(
			'wsic_settings_group',
			WSIC_Settings::OPTION_KEY,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( WSIC_Settings::instance(), 'sanitize' ),
			)
		);
	}

	/**
	 * Enqueue admin CSS and JS.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function enqueue_assets( $hook ) {
		if ( false === strpos( $hook, 'websila-image-compressor' ) && false === strpos( $hook, 'wsic-' ) ) {
			return;
		}

		wp_enqueue_style(
			'wsic-vazirmatn',
			WSIC_PLUGIN_URL . 'assets/fonts/vazirmatn/vazirmatn-font.css',
			array(),
			WSIC_VERSION
		);

		wp_enqueue_style(
			'wsic-admin',
			WSIC_PLUGIN_URL . 'assets/css/admin.css',
			array( 'wsic-vazirmatn' ),
			WSIC_VERSION
		);

		wp_enqueue_script(
			'wsic-admin',
			WSIC_PLUGIN_URL . 'assets/js/admin.js',
			array( 'jquery' ),
			WSIC_VERSION,
			true
		);

		if ( false !== strpos( $hook, 'wsic-settings' ) ) {
			wp_enqueue_media();
		}

		wp_localize_script(
			'wsic-admin',
			'wsicAdmin',
			array(
				'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
				'nonce'       => wp_create_nonce( 'wsic_admin_nonce' ),
				'batchNonce'  => wp_create_nonce( 'wsic_batch_nonce' ),
				'queueNonce'  => wp_create_nonce( 'wsic_queue_nonce' ),
				'i18n'        => array(
					'starting'          => __( 'در حال شروع...', 'websila-image-compressor' ),
					'processing'        => __( 'در حال پردازش...', 'websila-image-compressor' ),
					'completed'         => __( 'پردازش کامل شد!', 'websila-image-compressor' ),
					'stopped'           => __( 'پردازش متوقف شد.', 'websila-image-compressor' ),
					'error'             => __( 'خطا در پردازش.', 'websila-image-compressor' ),
					'confirmStop'       => __( 'آیا مطمئن هستید که می‌خواهید پردازش را متوقف کنید؟', 'websila-image-compressor' ),
					'compressing'       => __( 'در حال فشرده‌سازی...', 'websila-image-compressor' ),
					'compressDone'      => __( 'فشرده‌سازی انجام شد.', 'websila-image-compressor' ),
					'confirmDeleteWebp' => __( 'همه فایل‌های WebP تولیدشده حذف شوند؟ این عمل برگشت‌پذیر نیست.', 'websila-image-compressor' ),
					'confirmDeleteAvif' => __( 'همه فایل‌های AVIF تولیدشده حذف شوند؟ این عمل برگشت‌پذیر نیست.', 'websila-image-compressor' ),
					'deleting'          => __( 'در حال حذف...', 'websila-image-compressor' ),
					'confirmClearQueue' => __( 'همه آیتم‌های در انتظار از صف حذف شوند؟', 'websila-image-compressor' ),
					'confirmRemoveItem' => __( 'این آیتم از صف حذف شود؟', 'websila-image-compressor' ),
					'queueEmpty'        => __( 'صف خالی است.', 'websila-image-compressor' ),
					'queuePaused'       => __( 'صف متوقف است.', 'websila-image-compressor' ),
					'noItems'           => __( 'آیتمی یافت نشد.', 'websila-image-compressor' ),
					'priorityUpdated'   => __( 'اولویت به‌روز شد.', 'websila-image-compressor' ),
					'statusPending'     => __( 'در انتظار', 'websila-image-compressor' ),
					'statusProcessing'  => __( 'در حال پردازش', 'websila-image-compressor' ),
					'statusCompleted'   => __( 'انجام‌شده', 'websila-image-compressor' ),
					'statusFailed'      => __( 'ناموفق', 'websila-image-compressor' ),
					'remove'            => __( 'حذف', 'websila-image-compressor' ),
					'savePriority'      => __( 'ذخیره', 'websila-image-compressor' ),
					'page'              => __( 'صفحه', 'websila-image-compressor' ),
					'active'            => __( 'فعال', 'websila-image-compressor' ),
					'inactive'          => __( 'غیرفعال', 'websila-image-compressor' ),
					'ready'             => __( 'آماده', 'websila-image-compressor' ),
					'paused'            => __( 'متوقف', 'websila-image-compressor' ),
					'errorDetails'      => __( 'جزئیات خطا', 'websila-image-compressor' ),
					'clearFailures'     => __( 'پاک کردن خطاها', 'websila-image-compressor' ),
					'noFailures'        => __( 'خطایی ثبت نشده است.', 'websila-image-compressor' ),
					'regenThumbnails'   => __( 'بازسازی thumbnailها', 'websila-image-compressor' ),
					'regenStarting'     => __( 'در حال بازسازی thumbnailها...', 'websila-image-compressor' ),
					'regenCompleted'    => __( 'بازسازی thumbnailها کامل شد.', 'websila-image-compressor' ),
					'scanDuplicates'    => __( 'اسکن تصاویر تکراری', 'websila-image-compressor' ),
					'scanning'          => __( 'در حال اسکن...', 'websila-image-compressor' ),
					'scanCompleted'     => __( 'اسکن کامل شد. لیست به‌روزرسانی شد.', 'websila-image-compressor' ),
					'confirmClearDups'  => __( 'لیست ذخیره‌شده تصاویر تکراری پاک شود؟', 'websila-image-compressor' ),
					'confirmBulkDelete' => __( 'تصاویر انتخاب‌شده از کتابخانه رسانه حذف شوند؟', 'websila-image-compressor' ),
					'selectWatermark'   => __( 'انتخاب تصویر واترمارک', 'websila-image-compressor' ),
					'removeWatermark'   => __( 'حذف', 'websila-image-compressor' ),
					'savingSettings'    => __( 'در حال ذخیره...', 'websila-image-compressor' ),
					'settingsSaved'     => __( 'تنظیمات ذخیره شد.', 'websila-image-compressor' ),
					'settingsError'     => __( 'ذخیره تنظیمات ناموفق بود.', 'websila-image-compressor' ),
				),
			)
		);
	}

	/**
	 * Render dashboard page.
	 */
	public function render_dashboard_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$statistics             = WSIC_Statistics::instance();
		$stats                  = $statistics->get_all();
		$batch                  = WSIC_Batch_Optimizer::instance();
		$batch_state            = $batch->get_state();
		$unprocessed            = $batch->count_unprocessed();
		$processed_attachments  = $batch->count_processed();
		$total_images           = $batch->count_total_images();
		$cleaner                = WSIC_Format_Cleaner::instance();
		$webp_count             = $cleaner->count_attachments_with_format( 'webp' );
		$avif_count             = $cleaner->count_attachments_with_format( 'avif' );
		$queue_summary          = WSIC_Queue::instance()->get_summary();
		$batch_failures         = $batch->get_failures();
		$thumbnail_pending      = WSIC_Thumbnail_Regenerator::instance()->get_pending();
		$background_label       = WSIC_Background_Processor::instance()->get_driver_label();

		include WSIC_PLUGIN_DIR . 'admin/views/dashboard-page.php';
	}

	/**
	 * Render duplicates scan page.
	 */
	public function render_duplicates_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		require_once WSIC_PLUGIN_DIR . 'admin/class-duplicates-list-table.php';

		$detector = WSIC_Duplicate_Detector::instance();
		$notice   = $this->process_duplicates_actions( $detector );

		if ( '' === $notice && ! empty( $_GET['wsic_notice'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$notice = sanitize_text_field( wp_unslash( $_GET['wsic_notice'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}

		$stored     = $detector->get_stored_results();
		$list_table = new WSIC_Duplicates_List_Table( $stored['groups'] ?? array() );

		include WSIC_PLUGIN_DIR . 'admin/views/duplicates-page.php';
	}

	/**
	 * Handle single/bulk delete actions on the duplicates page.
	 *
	 * @param WSIC_Duplicate_Detector $detector Detector instance.
	 * @return string Notice message.
	 */
	private function process_duplicates_actions( WSIC_Duplicate_Detector $detector ) {
		$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ( ! $action || '-1' === $action ) && isset( $_REQUEST['action2'] ) ) {
			$action = sanitize_key( wp_unslash( $_REQUEST['action2'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}

		if ( 'delete' !== $action ) {
			return '';
		}

		$ids = array();

		if ( isset( $_GET['attachment_id'] ) ) {
			$attachment_id = absint( $_GET['attachment_id'] );
			if ( ! $attachment_id || ! check_admin_referer( 'wsic_delete_duplicate_' . $attachment_id ) ) {
				return '';
			}
			$ids[] = $attachment_id;
		} else {
			check_admin_referer( 'bulk-wsic_duplicates' );
			if ( ! empty( $_POST['attachment_ids'] ) && is_array( $_POST['attachment_ids'] ) ) {
				$ids = array_map( 'absint', wp_unslash( $_POST['attachment_ids'] ) );
			}
		}

		$ids = array_filter( $ids );
		if ( empty( $ids ) ) {
			return '';
		}

		$deleted = $detector->delete_attachments( $ids );
		$message = $deleted < 1
			? __( 'حذف تصویر ناموفق بود.', 'websila-image-compressor' )
			: sprintf(
				/* translators: %d: deleted count */
				_n( '%d تصویر حذف شد.', '%d تصویر حذف شد.', $deleted, 'websila-image-compressor' ),
				$deleted
			);

		// Avoid reprocessing on refresh after a single-item GET delete.
		if ( isset( $_GET['attachment_id'] ) ) {
			wp_safe_redirect(
				add_query_arg(
					array(
						'page'        => 'wsic-duplicates',
						'wsic_notice' => rawurlencode( $message ),
					),
					admin_url( 'admin.php' )
				)
			);
			exit;
		}

		return $message;
	}

	/**
	 * Render settings page.
	 */
	public function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings  = WSIC_Settings::instance()->get_all();
		$processor = new WSIC_Image_Processor();

		if ( isset( $_POST['wsic_save_settings'] ) && check_admin_referer( 'wsic_settings_nonce' ) ) {
			$input = isset( $_POST['wsic'] ) && is_array( $_POST['wsic'] ) ? wp_unslash( $_POST['wsic'] ) : array();
			WSIC_Settings::instance()->update( $input );
			$settings = WSIC_Settings::instance()->get_all();
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'تنظیمات ذخیره شد.', 'websila-image-compressor' ) . '</p></div>';
		}

		include WSIC_PLUGIN_DIR . 'admin/views/settings-page.php';
	}

	/**
	 * AJAX handler: save settings without a full page reload.
	 */
	public function ajax_save_settings() {
		check_ajax_referer( 'wsic_settings_nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'دسترسی غیرمجاز.', 'websila-image-compressor' ) ) );
		}

		$input = isset( $_POST['wsic'] ) && is_array( $_POST['wsic'] ) ? wp_unslash( $_POST['wsic'] ) : array();
		WSIC_Settings::instance()->update( $input );

		wp_send_json_success(
			array(
				'message' => __( 'تنظیمات ذخیره شد.', 'websila-image-compressor' ),
			)
		);
	}

	/**
	 * Render queue page.
	 */
	public function render_queue_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		require_once WSIC_PLUGIN_DIR . 'admin/class-queue-list-table.php';

		$queue   = WSIC_Queue::instance();
		$notice  = $this->process_queue_list_actions( $queue );
		$summary = $queue->get_summary();
		$settings = WSIC_Settings::instance()->get_all();

		if ( '' === $notice && ! empty( $_GET['wsic_notice'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$notice = sanitize_text_field( wp_unslash( $_GET['wsic_notice'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}

		$status = isset( $_REQUEST['status'] ) ? sanitize_key( wp_unslash( $_REQUEST['status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! in_array( $status, array( 'pending', 'processing', 'completed', 'failed' ), true ) ) {
			$status = '';
		}

		$list_table = new WSIC_Queue_List_Table(
			array(
				'status' => $status,
				'counts' => $summary['counts'] ?? array(),
			)
		);

		include WSIC_PLUGIN_DIR . 'admin/views/queue-page.php';
	}

	/**
	 * Handle queue list row/bulk actions.
	 *
	 * @param WSIC_Queue $queue Queue instance.
	 * @return string Notice message.
	 */
	private function process_queue_list_actions( WSIC_Queue $queue ) {
		$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ( ! $action || '-1' === $action ) && isset( $_REQUEST['action2'] ) ) {
			$action = sanitize_key( wp_unslash( $_REQUEST['action2'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}

		if ( ! in_array( $action, array( 'remove', 'retry', 'priority_high' ), true ) ) {
			return '';
		}

		$ids     = array();
		$is_get  = isset( $_GET['queue_id'] );

		if ( $is_get ) {
			$queue_id = absint( $_GET['queue_id'] );
			if ( ! $queue_id || ! check_admin_referer( 'wsic_queue_item_' . $queue_id ) ) {
				return '';
			}
			$ids[] = $queue_id;
		} else {
			check_admin_referer( 'bulk-wsic_queue_items' );
			if ( ! empty( $_POST['queue_ids'] ) && is_array( $_POST['queue_ids'] ) ) {
				$ids = array_map( 'absint', wp_unslash( $_POST['queue_ids'] ) );
			}
		}

		$ids = array_values( array_filter( $ids ) );
		if ( empty( $ids ) ) {
			return '';
		}

		if ( 'remove' === $action ) {
			$n       = $queue->remove_items( $ids );
			$message = sprintf(
				/* translators: %d: count */
				_n( '%d آیتم از صف حذف شد.', '%d آیتم از صف حذف شد.', $n, 'websila-image-compressor' ),
				$n
			);
		} elseif ( 'retry' === $action ) {
			$n       = $queue->retry_items( $ids );
			$message = sprintf(
				/* translators: %d: count */
				_n( '%d آیتم دوباره در صف قرار گرفت.', '%d آیتم دوباره در صف قرار گرفت.', $n, 'websila-image-compressor' ),
				$n
			);
		} else {
			$n       = $queue->set_items_priority( $ids, 100 );
			$message = sprintf(
				/* translators: %d: count */
				_n( 'اولویت %d آیتم افزایش یافت.', 'اولویت %d آیتم افزایش یافت.', $n, 'websila-image-compressor' ),
				$n
			);
		}

		$status = isset( $_REQUEST['status'] ) ? sanitize_key( wp_unslash( $_REQUEST['status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$args   = array(
			'page'        => 'wsic-queue',
			'wsic_notice' => rawurlencode( $message ),
		);
		if ( in_array( $status, array( 'pending', 'processing', 'completed', 'failed' ), true ) ) {
			$args['status'] = $status;
		}

		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Render logs page.
	 */
	public function render_logs_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$logger = WSIC_Logger::instance();
		$notice = '';

		if ( isset( $_POST['wsic_log_action'] ) && check_admin_referer( 'wsic_logs_nonce' ) ) {
			$action = sanitize_key( wp_unslash( $_POST['wsic_log_action'] ) );

			if ( 'delete' === $action && ! empty( $_POST['log_date'] ) ) {
				$date = preg_replace( '/[^0-9\-]/', '', wp_unslash( $_POST['log_date'] ) );
				$logger->delete_log( $date );
				$notice = __( 'لاگ روز انتخاب‌شده حذف شد.', 'websila-image-compressor' );
			} elseif ( 'clear_all' === $action ) {
				$count  = $logger->clear_all();
				$notice = sprintf(
					/* translators: %d: number of deleted files */
					__( '%d فایل لاگ حذف شد.', 'websila-image-compressor' ),
					$count
				);
			} elseif ( 'cleanup' === $action ) {
				$logger->maybe_cleanup( true );
				$notice = __( 'لاگ‌های منقضی‌شده پاک‌سازی شدند.', 'websila-image-compressor' );
			}
		}

		if ( $notice ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $notice ) . '</p></div>';
		}

		$logs        = $logger->list_logs();
		$selected    = isset( $_GET['log_date'] ) ? preg_replace( '/[^0-9\-]/', '', wp_unslash( $_GET['log_date'] ) ) : '';
		if ( '' === $selected && ! empty( $logs[0]['date'] ) ) {
			$selected = $logs[0]['date'];
		}
		$entries     = $selected ? $logger->read_log( $selected, 300 ) : array();
		$settings    = WSIC_Settings::instance()->get_all();

		include WSIC_PLUGIN_DIR . 'admin/views/logs-page.php';
	}
}
