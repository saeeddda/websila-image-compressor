<?php
/**
 * WP_List_Table for duplicate image scan results.
 *
 * @package WebsilaImageCompressor
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Class WSIC_Duplicates_List_Table
 */
class WSIC_Duplicates_List_Table extends WP_List_Table {

	/**
	 * Stored duplicate groups.
	 *
	 * @var array
	 */
	private $groups = array();

	/**
	 * Constructor.
	 *
	 * @param array $groups Duplicate groups from stored scan results.
	 */
	public function __construct( array $groups = array() ) {
		parent::__construct(
			array(
				'singular' => 'wsic_duplicate',
				'plural'   => 'wsic_duplicates',
				'ajax'     => false,
			)
		);

		$this->groups = $groups;
	}

	/**
	 * Column definitions.
	 *
	 * @return array
	 */
	public function get_columns() {
		return array(
			'cb'      => '<input type="checkbox" />',
			'thumb'   => __( 'پیش‌نمایش', 'websila-image-compressor' ),
			'title'   => __( 'تصویر', 'websila-image-compressor' ),
			'matches' => __( 'تکراری‌ها', 'websila-image-compressor' ),
			'hash'    => __( 'هش', 'websila-image-compressor' ),
		);
	}

	/**
	 * Sortable columns.
	 *
	 * @return array
	 */
	protected function get_sortable_columns() {
		return array(
			'title' => array( 'title', false ),
		);
	}

	/**
	 * Checkbox column.
	 *
	 * @param array $item Row.
	 * @return string
	 */
	protected function column_cb( $item ) {
		return sprintf(
			'<input type="checkbox" name="attachment_ids[]" value="%d" />',
			(int) ( $item['attachment_id'] ?? 0 )
		);
	}

	/**
	 * Thumbnail column.
	 *
	 * @param array $item Row.
	 * @return string
	 */
	protected function column_thumb( $item ) {
		$id = (int) ( $item['attachment_id'] ?? 0 );
		if ( ! $id ) {
			return '&mdash;';
		}

		$thumb = wp_get_attachment_image( $id, array( 48, 48 ), true );
		return $thumb ? $thumb : '&mdash;';
	}

	/**
	 * Title column with row actions.
	 *
	 * @param array $item Row.
	 * @return string
	 */
	protected function column_title( $item ) {
		$id    = (int) ( $item['attachment_id'] ?? 0 );
		$title = $item['title'] ?? sprintf( '#%d', $id );
		$link  = $item['edit_link'] ?? get_edit_post_link( $id, 'raw' );

		if ( $link ) {
			$label = sprintf(
				'<strong><a href="%s">%s</a></strong>',
				esc_url( $link ),
				esc_html( $title )
			);
		} else {
			$label = '<strong>' . esc_html( $title ) . '</strong>';
		}

		$label .= '<br><span class="description">#' . esc_html( (string) $id ) . '</span>';

		$delete_url = wp_nonce_url(
			add_query_arg(
				array(
					'page'          => 'wsic-duplicates',
					'action'        => 'delete',
					'attachment_id' => $id,
				),
				admin_url( 'admin.php' )
			),
			'wsic_delete_duplicate_' . $id
		);

		$actions = array(
			'edit'   => $link
				? sprintf( '<a href="%s">%s</a>', esc_url( $link ), esc_html__( 'ویرایش', 'websila-image-compressor' ) )
				: '',
			'delete' => sprintf(
				'<a href="%s" class="submitdelete" onclick="return confirm(%s);">%s</a>',
				esc_url( $delete_url ),
				wp_json_encode( __( 'این تصویر از کتابخانه رسانه حذف شود؟', 'websila-image-compressor' ) ),
				esc_html__( 'حذف', 'websila-image-compressor' )
			),
		);

		$actions = array_filter( $actions );

		return $label . $this->row_actions( $actions );
	}

	/**
	 * Matches column.
	 *
	 * @param array $item Row.
	 * @return string
	 */
	protected function column_matches( $item ) {
		$matches = $item['matches'] ?? array();
		if ( empty( $matches ) || ! is_array( $matches ) ) {
			return '&mdash;';
		}

		$parts = array();
		foreach ( $matches as $match ) {
			$mid    = (int) ( $match['id'] ?? 0 );
			$mtitle = $match['title'] ?? sprintf( '#%d', $mid );
			$mlink  = $match['edit_link'] ?? '';
			if ( $mlink ) {
				$parts[] = sprintf( '<a href="%s">%s</a>', esc_url( $mlink ), esc_html( $mtitle ) );
			} else {
				$parts[] = esc_html( $mtitle );
			}
		}

		return implode( '، ', $parts );
	}

	/**
	 * Hash column.
	 *
	 * @param array $item Row.
	 * @return string
	 */
	protected function column_hash( $item ) {
		$hash = (string) ( $item['hash'] ?? '' );
		if ( ! $hash ) {
			$id   = (int) ( $item['attachment_id'] ?? 0 );
			$hash = (string) get_post_meta( $id, WSIC_Duplicate_Detector::META_HASH, true );
		}

		if ( ! $hash ) {
			return '&mdash;';
		}

		return '<code title="' . esc_attr( $hash ) . '">' . esc_html( substr( $hash, 0, 12 ) ) . '…</code>';
	}

	/**
	 * Default column renderer.
	 *
	 * @param array  $item        Row.
	 * @param string $column_name Column.
	 * @return string
	 */
	protected function column_default( $item, $column_name ) {
		return isset( $item[ $column_name ] ) ? esc_html( (string) $item[ $column_name ] ) : '&mdash;';
	}

	/**
	 * Bulk actions.
	 *
	 * @return array
	 */
	protected function get_bulk_actions() {
		return array(
			'delete' => __( 'حذف', 'websila-image-compressor' ),
		);
	}

	/**
	 * Prepare items for display.
	 */
	public function prepare_items() {
		$columns               = $this->get_columns();
		$hidden                = array();
		$sortable              = $this->get_sortable_columns();
		$this->_column_headers = array( $columns, $hidden, $sortable );

		$per_page     = 20;
		$current_page = $this->get_pagenum();
		$total_items  = count( $this->groups );

		$orderby = isset( $_REQUEST['orderby'] ) ? sanitize_key( wp_unslash( $_REQUEST['orderby'] ) ) : 'title'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$order   = isset( $_REQUEST['order'] ) ? strtoupper( sanitize_key( wp_unslash( $_REQUEST['order'] ) ) ) : 'ASC'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! in_array( $order, array( 'ASC', 'DESC' ), true ) ) {
			$order = 'ASC';
		}

		$items = $this->groups;
		if ( 'title' === $orderby ) {
			usort(
				$items,
				function ( $a, $b ) use ( $order ) {
					$ta  = (string) ( $a['title'] ?? '' );
					$tb  = (string) ( $b['title'] ?? '' );
					$cmp = strcasecmp( $ta, $tb );
					return 'DESC' === $order ? -$cmp : $cmp;
				}
			);
		}

		$this->items = array_slice( $items, ( $current_page - 1 ) * $per_page, $per_page );

		$this->set_pagination_args(
			array(
				'total_items' => $total_items,
				'per_page'    => $per_page,
				'total_pages' => $per_page > 0 ? (int) ceil( $total_items / $per_page ) : 1,
			)
		);
	}

	/**
	 * Message when no items.
	 */
	public function no_items() {
		esc_html_e( 'هنوز تصویر تکراری ذخیره‌شده‌ای وجود ندارد. اسکن را اجرا کنید.', 'websila-image-compressor' );
	}
}
