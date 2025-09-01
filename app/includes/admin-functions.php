<?php
/**
 * Functions running in the admin area for the Polls Block plugin.
 *
 * @package PollsBlock
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
	do_action( 'qm/debug', 'WP_List_Table class loaded' );
}

/**
 * Custom WP_List_Table class for displaying Polls data.
 */
class Poll_List_Table extends WP_List_Table {

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'poll',
				'plural'   => 'polls',
				'ajax'     => false,
			)
		);
	}

	/**
	 * Get columns for the table.
	 *
	 * @return array
	 */
	public function get_columns() {
		return array(
			'cb'         => '<input type="checkbox" />',
			'post_title' => __( 'Post Title', 'polls-block' ),
			'meta_key'   => __( 'Poll Key', 'polls-block' ),
			'meta_value' => __( 'Votes', 'polls-block' ),
		);
	}

	/**
	 * Get sortable columns.
	 *
	 * @return array
	 */
	public function get_sortable_columns() {
		return array(
			'post_title' => array( 'post_title', true ),
			'meta_key'   => array( 'meta_key', true ),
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
		$total_items  = btwp_polls_get_total_items();

		$this->set_pagination_args(
			array(
				'total_items' => $total_items,
				'per_page'    => $per_page,
				'total_pages' => ceil( $total_items / $per_page ),
			)
		);

		$this->items = btwp_polls_get_data( $per_page, $current_page );
	}

	/**
	 * Default column display.
	 *
	 * @param array  $item Column item data.
	 * @param string $column_name Column name.
	 * @return string
	 */
	public function column_default( $item, $column_name ) {
		switch ( $column_name ) {
			case 'post_title':
				return esc_html( $item[ $column_name ] );
			case 'meta_key':
				return esc_html( $item[ $column_name ] );
			case 'meta_value':
				return '<pre>' . esc_html( $item[ $column_name ] ) . '</pre>';
			default:
				return esc_html( $item[ $column_name ] );
		}
	}

	/**
	 * Checkbox column.
	 *
	 * @param array $item Column item data.
	 * @return string
	 */
	public function column_cb( $item ) {
		return sprintf(
			'<input type="checkbox" name="polls[]" value="%s" />',
			esc_attr( $item['post_id'] . '_' . $item['meta_key'] )
		);
	}
}

/**
 * Get Polls data from database.
 *
 * @param int $per_page Number of items per page.
 * @param int $page_number Current page number.
 * @return array
 */
function btwp_polls_get_data( $per_page = 20, $page_number = 1 ) {
	global $wpdb;

	$orderby = ! empty( $_REQUEST['orderby'] ) ? sanitize_sql_orderby( wp_unslash( $_REQUEST['orderby'] ) ) : 'post_id';
	$order   = ! empty( $_REQUEST['order'] ) && 'desc' === strtolower( wp_unslash( $_REQUEST['order'] ) ) ? 'DESC' : 'ASC';
	$offset  = ( $page_number - 1 ) * $per_page;

	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$results = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT pm.post_id, pm.meta_key, pm.meta_value, p.post_title
			FROM {$wpdb->postmeta} pm
			LEFT JOIN {$wpdb->posts} p ON pm.post_id = p.ID
			WHERE pm.meta_value LIKE %s
			ORDER BY {$orderby} {$order}
			LIMIT %d OFFSET %d",
			'%a:%', // Serialized data starts with 'a:'
			$per_page,
			$offset
		),
		ARRAY_A
	);
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

	// Unserialize the data.
	foreach ( $results as &$result ) {
		$unserialized = maybe_unserialize( $result['meta_value'] );

		if ( is_array( $unserialized ) || is_object( $unserialized ) ) {
			$data = json_decode( wp_json_encode( $unserialized ), true );

			$output = '';

			if ( isset( $data['options'] ) && is_array( $data['options'] ) ) {
				foreach ( $data['options'] as $index => $option ) {
					$output .= sprintf(
						"\nOption %d: %s (Votes: %d)",
						$index + 1,
						esc_html( $option['option'] ?? '' ),
						absint( $option['votes'] ?? 0 )
					);
				}
			}

			if ( isset( $data['totalVotes'] ) ) {
				$output .= sprintf(
					"\nTotal Votes: %d",
					absint( $data['totalVotes'] )
				);
			}

			$result['meta_value'] = $output;
		}
	}

	return $results;
}

/**
 * Get total number of items (procedural function).
 *
 * @return int
 */
function btwp_polls_get_total_items() {
	global $wpdb;

	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$count = $wpdb->get_var(
		$wpdb->prepare(
			"SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_value LIKE %s",
			'%a:%'
		)
	);
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

	return absint( $count );
}

/**
 * Add admin menu item.
 */
function btwp_polls_add_admin_menu() {
	add_management_page(
		__( 'Polls', 'polls-block' ),
		__( 'Polls', 'polls-block' ),
		'manage_options',
		'btwp-polls-display',
		'btwp_polls_display_admin_page'
	);
}
add_action( 'admin_menu', 'btwp_polls_add_admin_menu' );

/**
 * Display the admin page.
 */
function btwp_polls_display_admin_page() {
	$list_table = new Poll_List_Table();
	$list_table->prepare_items();
	?>
	<div class="wrap">
		<h1 class="wp-heading-inline"><?php esc_html_e( 'Polls', 'polls-block' ); ?></h1>

		<form method="post">
			<?php
			$list_table->display();
			?>
		</form>
	</div>
	<?php
}
