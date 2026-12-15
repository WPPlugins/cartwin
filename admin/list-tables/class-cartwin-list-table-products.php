<?php
/**
 * List table: abandoned and recovered carts per product.
 *
 * @package CartWin
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

final class CartWin_List_Table_Products extends CartWin_List_Table {

	/**
	 * The filters as the visitor chose them (period, from, to, s).
	 *
	 * @var array
	 */
	private $view = array();

	public function __construct() {
		parent::__construct(
			array(
				'plural'   => 'cartwin-products',
				'singular' => 'cartwin-product',
			)
		);
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_columns() {
		return array(
			'product' => __( 'Product', 'cartwin' ),
			'abandoned' => __( 'Abandoned', 'cartwin' ),
			'recovered' => __( 'Recovered', 'cartwin' ),
			'rate'      => __( 'Recovery rate', 'cartwin' ),
			'lost'      => __( 'Lost', 'cartwin' ),
			'revenue'   => __( 'Recovered revenue', 'cartwin' ),
		);
	}

	/**
	 * {@inheritdoc}
	 */
	protected function get_sortable_columns() {
		return array(
			'product'   => array( 'name', true ),
			'abandoned' => array( 'abandoned', false ),
			'recovered' => array( 'recovered', false ),
			'lost'      => array( 'lost', false ),
			'revenue'   => array( 'revenue', false ),
		);
	}

	/**
	 * Loads one page of products.
	 *
	 * WordPress calls prepare_items() without arguments, so they are all optional.
	 *
	 * @param string $from    GMT datetime.
	 * @param string $to      GMT datetime.
	 * @param string $search  Product title fragment.
	 * @param string $orderby abandoned|recovered|lost|revenue|name.
	 * @param string $order   ASC or DESC.
	 * @param array  $view    The period and search as the visitor chose them.
	 */
	public function prepare_items( $from = '', $to = '', $search = '', $orderby = 'abandoned', $order = 'DESC', array $view = array() ) {
		if ( ! $from || ! $to ) {
			list( $from, $to ) = CartWin_Reports::range( 30 );
			$view = array( 'period' => '30' );
		}

		$per_page            = 20;
		$this->view          = $view;
		$total               = CartWin_Reports::count_products( $from, $to, $search );

		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns() );
		$this->items           = CartWin_Reports::get_products( $from, $to, $search, $orderby, $order, $this->get_pagenum() > 1 ? ( $this->get_pagenum() - 1 ) * $per_page : 0, $per_page );

		$this->set_pagination_args(
			array(
				'total_items' => $total,
				'per_page'    => $per_page,
				'total_pages' => (int) ceil( $total / $per_page ),
			)
		);
	}

	/**
	 * {@inheritdoc}
	 */
	protected function get_bulk_actions() {
		return array();
	}

	/**
	 * Renders a column.
	 *
	 * @param array  $row    Row with product_id, name, abandoned, recovered, lost, revenue.
	 * @param string $column Column name.
	 * @return string
	 */
	protected function column_default( $row, $column ) {
		switch ( $column ) {
			case 'product':
				$name = cartwin_clean_name( $row['name'] );
				$link = get_edit_post_link( (int) $row['product_id'] );
				/* translators: placeholders are replaced with the values shown on the screen. */
				$out  = '' !== $name ? $name : sprintf( __( 'Product #%d (deleted)', 'cartwin' ), (int) $row['product_id'] );

				return $link ? '<a href="' . esc_url( $link ) . '">' . esc_html( $out ) . '</a>' : esc_html( $out );
			case 'abandoned':
				return '<strong>' . (string) (int) $row['abandoned'] . '</strong>';
			case 'recovered':
				return (string) (int) $row['recovered'];
			case 'rate':
				return $this->percent( $row['recovered'], $row['abandoned'] );
			case 'lost':
				return (string) (int) $row['lost'];
			case 'revenue':
				return esc_html( cartwin_price( $row['revenue'] ) );
		}

		return '';
	}

	/**
	 * {@inheritdoc}
	 */
	protected function extra_tablenav( $which ) {
		if ( 'top' !== $which ) {
			return;
		}

		$this->filters( $this->view, array(), array( 'page' => CartWin_Admin::PAGE, CartWin_Admin::TAB => 'products' ) );

		$args = array(
			'type'   => 'products',
			'period' => isset( $this->view['period'] ) ? $this->view['period'] : '30',
			's'      => isset( $this->view['s'] ) ? $this->view['s'] : '',
			'from'   => isset( $this->view['from'] ) ? $this->view['from'] : '',
			'to'     => isset( $this->view['to'] ) ? $this->view['to'] : '',
		);
		printf(
			'<a href="%s" class="button">%s</a>',
			esc_url( CartWin_Admin::action_url( 'export', $args, 'products' ) ),
			esc_html__( 'Export to CSV', 'cartwin' )
		);
	}
}
