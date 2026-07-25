<?php
/**
 * Media Library UI: compression status column.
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
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_styles' ) );
		add_action( 'pre_get_posts', array( $this, 'sort_by_processed' ) );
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
			if ( ! empty( $paths['webp'] ) ) {
				$formats[] = 'WebP';
			}
			if ( ! empty( $paths['avif'] ) ) {
				$formats[] = 'AVIF';
			}
		}

		// Fallback to attachment metadata.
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
	 * Enqueue styles on media library.
	 *
	 * @param string $hook Hook.
	 */
	public function enqueue_styles( $hook ) {
		if ( 'upload.php' !== $hook ) {
			return;
		}

		wp_enqueue_style(
			'wsic-admin',
			WSIC_PLUGIN_URL . 'admin/css/admin.css',
			array(),
			WSIC_VERSION
		);
	}
}
