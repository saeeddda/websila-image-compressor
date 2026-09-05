<?php
/**
 * Media Library UI: status column, metabox, and bulk compress.
 *
 * @package WebsilaImageCompressor
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class WSIC_Media_Library
 */
class WSIC_Media_Library {

	/**
	 * Singleton instance.
	 *
	 * @var WSIC_Media_Library|null
	 */
	private static $instance = null;

	/**
	 * Get singleton instance.
	 *
	 * @return WSIC_Media_Library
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
		add_filter( 'manage_upload_columns', array( $this, 'add_column' ) );
		add_action( 'manage_media_custom_column', array( $this, 'render_column' ), 10, 2 );
		add_filter( 'manage_upload_sortable_columns', array( $this, 'sortable_column' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'pre_get_posts', array( $this, 'sort_by_processed' ) );

		add_action( 'add_meta_boxes', array( $this, 'register_metabox' ) );
		add_filter( 'bulk_actions-upload', array( $this, 'register_bulk_actions' ) );
		add_filter( 'handle_bulk_actions-upload', array( $this, 'handle_bulk_actions' ), 10, 3 );
		add_action( 'admin_notices', array( $this, 'bulk_admin_notice' ) );

		add_action( 'wp_ajax_wsic_compress_attachment', array( $this, 'ajax_compress_attachment' ) );
	}

	/**
	 * Add compression column.
	 *
	 * @param array $columns Columns.
	 * @return array
	 */
	public function add_column( $columns ) {
		$new = array();
		foreach ( $columns as $key => $label ) {
			$new[ $key ] = $label;
			if ( 'title' === $key ) {
				$new['wsic_status'] = __( 'بهینه‌سازی', 'websila-image-compressor' );
			}
		}

		if ( ! isset( $new['wsic_status'] ) ) {
			$new['wsic_status'] = __( 'بهینه‌سازی', 'websila-image-compressor' );
		}

		return $new;
	}

	/**
	 * Make column sortable.
	 *
	 * @param array $columns Sortable columns.
	 * @return array
	 */
	public function sortable_column( $columns ) {
		$columns['wsic_status'] = 'wsic_processed';
		return $columns;
	}

	/**
	 * Sort media by processed meta.
	 *
	 * @param WP_Query $query Query.
	 */
	public function sort_by_processed( $query ) {
		if ( ! is_admin() || ! $query->is_main_query() ) {
			return;
		}

		if ( 'wsic_processed' !== $query->get( 'orderby' ) ) {
			return;
		}

		$query->set(
			'meta_query',
			array(
				'relation' => 'OR',
				array(
					'key'     => '_wsic_processed',
					'compare' => 'EXISTS',
				),
				array(
					'key'     => '_wsic_processed',
					'compare' => 'NOT EXISTS',
				),
			)
		);
		$query->set( 'meta_key', '_wsic_processed' );
		$query->set( 'orderby', 'meta_value_num' );
	}

	/**
	 * Render compression status cell.
	 *
	 * @param string $column_name Column name.
	 * @param int    $post_id     Attachment ID.
	 */
	public function render_column( $column_name, $post_id ) {
		if ( 'wsic_status' !== $column_name ) {
			return;
		}

		if ( ! wp_attachment_is_image( $post_id ) ) {
			echo '<span class="wsic-media-na">—</span>';
			return;
		}

		$processed = get_post_meta( $post_id, '_wsic_processed', true );
		$paths     = get_post_meta( $post_id, '_wsic_paths', true );
		$formats   = array();

		if ( is_array( $paths ) ) {
			if ( ! empty( $paths['webp'] ) && file_exists( $paths['webp'] ) ) {
				$formats[] = 'WebP';
			}
			if ( ! empty( $paths['avif'] ) && file_exists( $paths['avif'] ) ) {
				$formats[] = 'AVIF';
			}
		}

		if ( empty( $formats ) ) {
			$meta = wp_get_attachment_metadata( $post_id );
			if ( ! empty( $meta['wsic_webp'] ) ) {
				$formats[] = 'WebP';
			}
			if ( ! empty( $meta['wsic_avif'] ) ) {
				$formats[] = 'AVIF';
			}
		}

		if ( ! $processed && empty( $formats ) ) {
			$skipped = get_post_meta( $post_id, '_wsic_skipped', true );
			if ( $skipped ) {
				echo '<span class="wsic-media-badge wsic-media-pending">' . esc_html__( 'نادیده', 'websila-image-compressor' ) . '</span>';
				return;
			}

			$queue_status = get_post_meta( $post_id, '_wsic_queue_status', true );
			if ( in_array( $queue_status, array( 'pending', 'processing' ), true ) ) {
				$label = 'processing' === $queue_status
					? __( 'در صف (پردازش)', 'websila-image-compressor' )
					: __( 'در صف', 'websila-image-compressor' );
				echo '<span class="wsic-media-badge wsic-queue-processing">' . esc_html( $label ) . '</span>';
				return;
			}
			if ( 'failed' === $queue_status ) {
				echo '<span class="wsic-media-badge wsic-queue-failed">' . esc_html__( 'صف: ناموفق', 'websila-image-compressor' ) . '</span>';
				return;
			}
			echo '<span class="wsic-media-badge wsic-media-pending">' . esc_html__( 'پردازش‌نشده', 'websila-image-compressor' ) . '</span>';
			return;
		}

		echo '<span class="wsic-media-badge wsic-media-done">' . esc_html__( 'فشرده‌شده', 'websila-image-compressor' ) . '</span>';

		if ( ! empty( $formats ) ) {
			echo '<div class="wsic-media-formats">';
			foreach ( $formats as $format ) {
				echo '<span class="wsic-media-format">' . esc_html( $format ) . '</span>';
			}
			echo '</div>';
		} else {
			echo '<div class="wsic-media-formats"><span class="wsic-media-format wsic-media-format-muted">' . esc_html__( 'اصلی', 'websila-image-compressor' ) . '</span></div>';
		}

		if ( $processed ) {
			echo '<div class="wsic-media-date">' . esc_html( wp_date( 'Y/m/d H:i', (int) $processed ) ) . '</div>';
		}
	}

	/**
	 * Register attachment edit metabox.
	 */
	public function register_metabox() {
		add_meta_box(
			'wsic_compress_metabox',
			__( 'Websila Image Compressor', 'websila-image-compressor' ),
			array( $this, 'render_metabox' ),
			'attachment',
			'side',
			'default'
		);
	}

	/**
	 * Render compress metabox.
	 *
	 * @param WP_Post $post Attachment post.
	 */
	public function render_metabox( $post ) {
		if ( ! wp_attachment_is_image( $post->ID ) ) {
			echo '<p>' . esc_html__( 'فقط برای تصاویر قابل استفاده است.', 'websila-image-compressor' ) . '</p>';
			return;
		}

		$mime = get_post_mime_type( $post->ID );
		if ( ! in_array( $mime, WSIC_Validator::ALLOWED_MIMES, true ) ) {
			echo '<p>' . esc_html__( 'این فرمت تصویر پشتیبانی نمی‌شود.', 'websila-image-compressor' ) . '</p>';
			return;
		}

		$processed = get_post_meta( $post->ID, '_wsic_processed', true );
		$paths     = get_post_meta( $post->ID, '_wsic_paths', true );
		$alt       = WSIC_Settings::instance()->get( 'alt_format', 'webp' );

		echo '<div class="wsic-metabox" data-attachment-id="' . esc_attr( (string) $post->ID ) . '">';

		if ( $processed ) {
			echo '<p><span class="wsic-media-badge wsic-media-done">' . esc_html__( 'فشرده‌شده', 'websila-image-compressor' ) . '</span></p>';
			echo '<p class="description">' . esc_html( wp_date( 'Y/m/d H:i', (int) $processed ) ) . '</p>';
		} else {
			echo '<p><span class="wsic-media-badge wsic-media-pending">' . esc_html__( 'پردازش‌نشده', 'websila-image-compressor' ) . '</span></p>';
		}

		if ( is_array( $paths ) ) {
			$bits = array();
			if ( ! empty( $paths['webp'] ) && file_exists( $paths['webp'] ) ) {
				$bits[] = 'WebP';
			}
			if ( ! empty( $paths['avif'] ) && file_exists( $paths['avif'] ) ) {
				$bits[] = 'AVIF';
			}
			if ( $bits ) {
				echo '<p class="description">' . esc_html( implode( ' / ', $bits ) ) . '</p>';
			}
		}

		echo '<p class="description">';
		printf(
			/* translators: %s: selected alt format */
			esc_html__( 'فرمت جایگزین فعلی: %s', 'websila-image-compressor' ),
			esc_html( 'none' === $alt ? __( 'هیچکدام', 'websila-image-compressor' ) : strtoupper( $alt ) )
		);
		echo '</p>';

		echo '<p><button type="button" class="button button-primary wsic-compress-single">';
		echo esc_html( $processed ? __( 'فشرده‌سازی مجدد', 'websila-image-compressor' ) : __( 'فشرده‌سازی این تصویر', 'websila-image-compressor' ) );
		echo '</button></p>';
		echo '<p class="wsic-metabox-message" style="display:none;"></p>';
		echo '</div>';
	}

	/**
	 * Register media list bulk actions.
	 *
	 * @param array $actions Actions.
	 * @return array
	 */
	public function register_bulk_actions( $actions ) {
		$actions['wsic_compress'] = __( 'فشرده‌سازی (WSIC)', 'websila-image-compressor' );
		return $actions;
	}

	/**
	 * Handle media list bulk compress.
	 *
	 * @param string $redirect_url Redirect URL.
	 * @param string $action       Action.
	 * @param array  $post_ids     IDs.
	 * @return string
	 */
	public function handle_bulk_actions( $redirect_url, $action, $post_ids ) {
		if ( 'wsic_compress' !== $action ) {
			return $redirect_url;
		}

		if ( ! current_user_can( 'upload_files' ) ) {
			return $redirect_url;
		}

		$batch     = WSIC_Batch_Optimizer::instance();
		$success   = 0;
		$failed    = 0;
		$skipped   = 0;

		foreach ( $post_ids as $post_id ) {
			$post_id = (int) $post_id;
			if ( ! wp_attachment_is_image( $post_id ) ) {
				$skipped++;
				continue;
			}

			$mime = get_post_mime_type( $post_id );
			if ( ! in_array( $mime, WSIC_Validator::ALLOWED_MIMES, true ) ) {
				$skipped++;
				continue;
			}

			$result = $batch->process_attachment( $post_id, false );
			if ( is_wp_error( $result ) ) {
				$failed++;
			} else {
				$success++;
			}
		}

		return add_query_arg(
			array(
				'wsic_bulk'    => 1,
				'wsic_ok'      => $success,
				'wsic_fail'    => $failed,
				'wsic_skipped' => $skipped,
			),
			$redirect_url
		);
	}

	/**
	 * Show bulk compress admin notice.
	 */
	public function bulk_admin_notice() {
		if ( empty( $_GET['wsic_bulk'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}

		$ok      = isset( $_GET['wsic_ok'] ) ? absint( $_GET['wsic_ok'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$fail    = isset( $_GET['wsic_fail'] ) ? absint( $_GET['wsic_fail'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$skipped = isset( $_GET['wsic_skipped'] ) ? absint( $_GET['wsic_skipped'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		echo '<div class="notice notice-success is-dismissible"><p>';
		printf(
			/* translators: 1: success, 2: failed, 3: skipped */
			esc_html__( 'فشرده‌سازی گروهی: %1$d موفق، %2$d ناموفق، %3$d نادیده.', 'websila-image-compressor' ),
			$ok,
			$fail,
			$skipped
		);
		echo '</p></div>';
	}

	/**
	 * AJAX: compress a single attachment.
	 */
	public function ajax_compress_attachment() {
		check_ajax_referer( 'wsic_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'upload_files' ) ) {
			wp_send_json_error( array( 'message' => __( 'دسترسی غیرمجاز.', 'websila-image-compressor' ) ) );
		}

		$attachment_id = isset( $_POST['attachment_id'] ) ? absint( $_POST['attachment_id'] ) : 0;
		if ( ! $attachment_id || ! wp_attachment_is_image( $attachment_id ) ) {
			wp_send_json_error( array( 'message' => __( 'شناسه تصویر نامعتبر است.', 'websila-image-compressor' ) ) );
		}

		$result = WSIC_Batch_Optimizer::instance()->process_attachment( $attachment_id, false );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		$processed = (int) get_post_meta( $attachment_id, '_wsic_processed', true );
		$paths     = get_post_meta( $attachment_id, '_wsic_paths', true );
		$formats   = array();

		if ( is_array( $paths ) ) {
			if ( ! empty( $paths['webp'] ) && file_exists( $paths['webp'] ) ) {
				$formats[] = 'WebP';
			}
			if ( ! empty( $paths['avif'] ) && file_exists( $paths['avif'] ) ) {
				$formats[] = 'AVIF';
			}
		}

		wp_send_json_success(
			array(
				'message'   => __( 'تصویر با موفقیت فشرده شد.', 'websila-image-compressor' ),
				'processed' => $processed ? wp_date( 'Y/m/d H:i', $processed ) : '',
				'formats'   => $formats,
			)
		);
	}

	/**
	 * Enqueue styles/scripts on media screens.
	 *
	 * @param string $hook Hook.
	 */
	public function enqueue_assets( $hook ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$is_media_list = ( 'upload.php' === $hook );
		$is_attachment = $screen && 'attachment' === $screen->post_type && in_array( $hook, array( 'post.php', 'post-new.php' ), true );

		if ( ! $is_media_list && ! $is_attachment ) {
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

		wp_localize_script(
			'wsic-admin',
			'wsicAdmin',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'wsic_admin_nonce' ),
				'batchNonce' => wp_create_nonce( 'wsic_batch_nonce' ),
				'i18n'    => array(
					'starting'         => __( 'در حال شروع...', 'websila-image-compressor' ),
					'processing'       => __( 'در حال پردازش...', 'websila-image-compressor' ),
					'completed'        => __( 'پردازش کامل شد!', 'websila-image-compressor' ),
					'stopped'          => __( 'پردازش متوقف شد.', 'websila-image-compressor' ),
					'error'            => __( 'خطا در پردازش.', 'websila-image-compressor' ),
					'confirmStop'      => __( 'آیا مطمئن هستید که می‌خواهید پردازش را متوقف کنید؟', 'websila-image-compressor' ),
					'compressing'      => __( 'در حال فشرده‌سازی...', 'websila-image-compressor' ),
					'compressDone'     => __( 'فشرده‌سازی انجام شد.', 'websila-image-compressor' ),
					'confirmDeleteWebp'=> __( 'همه فایل‌های WebP تولیدشده حذف شوند؟ این عمل برگشت‌پذیر نیست.', 'websila-image-compressor' ),
					'confirmDeleteAvif'=> __( 'همه فایل‌های AVIF تولیدشده حذف شوند؟ این عمل برگشت‌پذیر نیست.', 'websila-image-compressor' ),
					'deleting'         => __( 'در حال حذف...', 'websila-image-compressor' ),
				),
			)
		);
	}
}
