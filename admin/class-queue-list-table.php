<?php
/**
 * WP_List_Table for processing queue items.
 *
 * @package WebsilaImageCompressor
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Class WSIC_Queue_List_Table
 */
class WSIC_Queue_List_Table extends WP_List_Table {

	/**
	 * Current status filter.
	 *
	 * @var string
	 */
	private $status = '';

	/**
	 * Queue counts by status.
	 *
	 * @var array
	 */
	private $counts = array();

	/**
	 * Constructor.
	 *
	 * @param array $args {
	 *     @type string $status Status filter.
	 *     @type array  $counts Status counts.
	 * }
	 */
	public function __construct( $args = array() ) {
		parent::__construct(
			array(
				'singular' => 'wsic_queue_item',
				'plural'   => 'wsic_queue_items',
				'ajax'     => false,
			)
		);

		$this->status = isset( $args['status'] ) ? sanitize_key( $args['status'] ) : '';
		$this->counts = isset( $args['counts'] ) && is_array( $args['counts'] ) ? $args['counts'] : array();
	}

	/**
	 * Current status filter.
	 *
	 * @return string
	 */
	public function get_status_filter() {
		return $this->status;
	}

	/**
	 * Column definitions.
	 *
	 * @return array
	 */
	public function get_columns() {
		return array(
			'cb'       => '<input type="checkbox" />',
			'title'    => __( 'تصویر', 'websila-image-compressor' ),
			'status'   => __( 'وضعیت', 'websila-image-compressor' ),
			'priority' => __( 'اولویت', 'websila-image-compressor' ),
			'attempts' => __( 'تلاش', 'websila-image-compressor' ),
			'error'    => __( 'خطا', 'websila-image-compressor' ),
			'created'  => __( 'ایجاد', 'websila-image-compressor' ),
		);
	}

	/**
	 * Sortable columns.
	 *
	 * @return array
	 */
	protected function get_sortable_columns() {
		return array(
			'priority' => array( 'priority', true ),
			'status'   => array( 'status', false ),
			'attempts' => array( 'attempts', false ),
			'created'  => array( 'created_at', false ),
		);
	}

	/**
	 * Status filter views.
	 *
	 * @return array
	 */
	protected function get_views() {
		$current = $this->status;
		$base    = admin_url( 'admin.php?page=wsic-queue' );
		$total   = (int) ( $this->counts['total'] ?? 0 );

		$links = array(
			'all' => array(
				'url'   => $base,
				'label' => __( 'همه', 'websila-image-compressor' ),
				'count' => $total,
			),
			'pending' => array(
				'url'   => add_query_arg( 'status', 'pending', $base ),
				'label' => __( 'در انتظار', 'websila-image-compressor' ),
				'count' => (int) ( $this->counts['pending'] ?? 0 ),
			),
			'processing' => array(
				'url'   => add_query_arg( 'status', 'processing', $base ),
				'label' => __( 'در حال پردازش', 'websila-image-compressor' ),
				'count' => (int) ( $this->counts['processing'] ?? 0 ),
			),
			'completed' => array(
				'url'   => add_query_arg( 'status', 'completed', $base ),
				'label' => __( 'انجام‌شده', 'websila-image-compressor' ),
				'count' => (int) ( $this->counts['completed'] ?? 0 ),
			),
			'failed' => array(
				'url'   => add_query_arg( 'status', 'failed', $base ),
				'label' => __( 'ناموفق', 'websila-image-compressor' ),
				'count' => (int) ( $this->counts['failed'] ?? 0 ),
			),
		);

		$views = array();
		foreach ( $links as $key => $link ) {
			$class = ( ( '' === $current && 'all' === $key ) || $current === $key ) ? 'current' : '';
			$views[ $key ] = sprintf(
				'<a href="%s"%s>%s <span class="count">(%s)</span></a>',
				esc_url( $link['url'] ),
				$class ? ' class="current"' : '',
				esc_html( $link['label'] ),
				esc_html( number_format_i18n( $link['count'] ) )
			);
		}

		return $views;
	}

	/**
	 * Bulk actions.
	 *
	 * @return array
	 */
	protected function get_bulk_actions() {
		return array(
			'remove'       => __( 'حذف از صف', 'websila-image-compressor' ),
			'retry'        => __( 'تلاش مجدد', 'websila-image-compressor' ),
			'priority_high'=> __( 'اولویت بالا', 'websila-image-compressor' ),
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
			'<input type="checkbox" name="queue_ids[]" value="%d" />',
			(int) ( $item['id'] ?? 0 )
		);
	}

	/**
	 * Title column with row actions.
	 *
	 * @param array $item Row.
	 * @return string
	 */
	protected function column_title( $item ) {
		$queue_id      = (int) ( $item['id'] ?? 0 );
		$attachment_id = (int) ( $item['attachment_id'] ?? 0 );
		$title         = get_the_title( $attachment_id );
		if ( ! $title ) {
			$title = sprintf( '#%d', $attachment_id );
		}
		$edit_link = get_edit_post_link( $attachment_id, 'raw' );

		$label = $edit_link
			? sprintf( '<strong><a href="%s">%s</a></strong>', esc_url( $edit_link ), esc_html( $title ) )
			: '<strong>' . esc_html( $title ) . '</strong>';
		$label .= '<span class="description">#' . esc_html( (string) $attachment_id ) . '</span>';

		$actions = array();

		if ( $edit_link ) {
			$actions['edit'] = sprintf(
				'<a href="%s">%s</a>',
				esc_url( $edit_link ),
				esc_html__( 'ویرایش', 'websila-image-compressor' )
			);
		}

		if ( 'failed' === ( $item['status'] ?? '' ) ) {
			$actions['retry'] = sprintf(
				'<a href="%s">%s</a>',
				esc_url(
					wp_nonce_url(
						add_query_arg(
							array(
								'page'     => 'wsic-queue',
								'action'   => 'retry',
								'queue_id' => $queue_id,
								'status'   => $this->status,
							),
							admin_url( 'admin.php' )
						),
						'wsic_queue_item_' . $queue_id
					)
				),
				esc_html__( 'تلاش مجدد', 'websila-image-compressor' )
			);
		}

		$actions['priority_high'] = sprintf(
			'<a href="%s">%s</a>',
			esc_url(
				wp_nonce_url(
					add_query_arg(
						array(
							'page'     => 'wsic-queue',
							'action'   => 'priority_high',
							'queue_id' => $queue_id,
							'status'   => $this->status,
						),
						admin_url( 'admin.php' )
					),
					'wsic_queue_item_' . $queue_id
				)
			),
			esc_html__( 'اولویت بالا', 'websila-image-compressor' )
		);

		$actions['remove'] = sprintf(
			'<a href="%s" class="submitdelete" onclick="return confirm(%s);">%s</a>',
			esc_url(
				wp_nonce_url(
					add_query_arg(
						array(
							'page'     => 'wsic-queue',
							'action'   => 'remove',
							'queue_id' => $queue_id,
							'status'   => $this->status,
						),
						admin_url( 'admin.php' )
					),
					'wsic_queue_item_' . $queue_id
				)
			),
			wp_json_encode( __( 'این آیتم از صف حذف شود؟', 'websila-image-compressor' ) ),
			esc_html__( 'حذف', 'websila-image-compressor' )
		);

		return $label . $this->row_actions( $actions );
	}

	/**
	 * Status column.
	 *
	 * @param array $item Row.
	 * @return string
	 */
	protected function column_status( $item ) {
		$status = sanitize_key( $item['status'] ?? '' );
		$labels = array(
			'pending'    => __( 'در انتظار', 'websila-image-compressor' ),
			'processing' => __( 'در حال پردازش', 'websila-image-compressor' ),
			'completed'  => __( 'انجام‌شده', 'websila-image-compressor' ),
			'failed'     => __( 'ناموفق', 'websila-image-compressor' ),
		);

		return esc_html( $labels[ $status ] ?? $status );
	}

	/**
	 * Priority column.
	 *
	 * @param array $item Row.
	 * @return string
	 */
	protected function column_priority( $item ) {
		return esc_html( (string) (int) ( $item['priority'] ?? 0 ) );
	}

	/**
	 * Attempts column.
	 *
	 * @param array $item Row.
	 * @return string
	 */
	protected function column_attempts( $item ) {
		return esc_html( (string) (int) ( $item['attempts'] ?? 0 ) );
	}

	/**
	 * Error column.
	 *
	 * @param array $item Row.
	 * @return string
	 */
	protected function column_error( $item ) {
		$error = (string) ( $item['error_message'] ?? '' );
		if ( '' === $error ) {
			return '&mdash;';
		}

		return '<span class="wsic-queue-error" title="' . esc_attr( $error ) . '">' . esc_html( $error ) . '</span>';
	}

	/**
	 * Created column.
	 *
	 * @param array $item Row.
	 * @return string
	 */
	protected function column_created( $item ) {
		$created = (string) ( $item['created_at'] ?? '' );
		return $created ? esc_html( $created ) : '&mdash;';
	}

	/**
	 * Default column.
	 *
	 * @param array  $item        Row.
	 * @param string $column_name Column.
	 * @return string
	 */
	protected function column_default( $item, $column_name ) {
		return isset( $item[ $column_name ] ) ? esc_html( (string) $item[ $column_name ] ) : '&mdash;';
	}

	/**
	 * Always render bulk actions + core pagination (even when the current page is empty).
	 *
	 * @param string $which top|bottom.
	 */
	protected function display_tablenav( $which ) {
		if ( 'top' === $which ) {
			wp_nonce_field( 'bulk-' . $this->_args['plural'] );
		}
		?>
		<div class="tablenav <?php echo esc_attr( $which ); ?>">
			<div class="alignleft actions bulkactions">
				<?php $this->bulk_actions( $which ); ?>
			</div>
			<?php
			$this->extra_tablenav( $which );
			$this->pagination( $which );
			?>
			<br class="clear" />
		</div>
		<?php
	}

	/**
	 * Prepare items.
	 */
	public function prepare_items() {
		$columns               = $this->get_columns();
		$hidden                = array();
		$sortable              = $this->get_sortable_columns();
		$this->_column_headers = array( $columns, $hidden, $sortable );

		$per_page = 20;
		$page     = $this->get_pagenum();
		$orderby  = isset( $_REQUEST['orderby'] ) ? sanitize_key( wp_unslash( $_REQUEST['orderby'] ) ) : 'priority'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$order    = isset( $_REQUEST['order'] ) ? sanitize_key( wp_unslash( $_REQUEST['order'] ) ) : 'desc'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		$result = WSIC_Queue::instance()->get_items(
			array(
				'status'   => $this->status,
				'page'     => $page,
				'per_page' => $per_page,
				'orderby'  => $orderby,
				'order'    => $order,
			)
		);

		$this->items = $result['items'];
		$total       = (int) $result['total'];

		$this->set_pagination_args(
			array(
				'total_items' => $total,
				'per_page'    => $per_page,
				'total_pages' => max( 1, (int) ceil( $total / $per_page ) ),
			)
		);
	}

	/**
	 * Empty message.
	 */
	public function no_items() {
		esc_html_e( 'آیتمی در صف یافت نشد.', 'websila-image-compressor' );
	}
}
