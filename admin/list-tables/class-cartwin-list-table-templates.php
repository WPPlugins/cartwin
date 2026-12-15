<?php
/**
 * List table: follow-up templates of one channel.
 *
 * @package CartWin
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

final class CartWin_List_Table_Templates extends CartWin_List_Table {

	/**
	 * @var string
	 */
	private $channel = 'email';

	/**
	 * Lifetime numbers per template: template id => row from CartWin_Reports::insights().
	 *
	 * @var array
	 */
	private $stats = array();

	/**
	 * Constructor.
	 *
	 * @param string $channel email, sms or whatsapp.
	 * @param array  $stats   Rows from CartWin_Reports::insights().
	 */
	public function __construct( $channel, array $stats = array() ) {
		$this->channel = in_array( $channel, CartWin_Data::CHANNELS, true ) ? $channel : 'email';
		foreach ( $stats as $row ) {
			$this->stats[ (int) $row['template_id'] ] = $row;
		}

		parent::__construct(
			array(
				'plural'   => 'cartwin-templates',
				'singular' => 'cartwin-template',
			)
		);
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_columns() {
		$columns = array( 'name' => __( 'Template', 'cartwin' ) );
		if ( 'email' === $this->channel ) {
			$columns['subject'] = __( 'Subject', 'cartwin' );
		}
		$columns['timing'] = __( 'Send after', 'cartwin' );
		$columns['sent']   = __( 'Sent', 'cartwin' );
		if ( 'email' === $this->channel ) {
			$columns['opened']        = __( 'Opened', 'cartwin' );
			$columns['clicked']       = __( 'Clicked', 'cartwin' );
			$columns['unsubscribed']  = __( 'Unsubscribed', 'cartwin' );
		}
		$columns['active'] = __( 'Active', 'cartwin' );
		$columns['actions'] = __( 'Actions', 'cartwin' );

		return $columns;
	}

	/**
	 * Shows the templates of the channel.
	 *
	 * @param array $templates Templates.
	 */
	public function prepare_items( array $templates = array() ) {
		$this->_column_headers = array( $this->get_columns(), array(), array() );
		$this->items           = $templates;
	}

	/**
	 * {@inheritdoc}
	 */
	protected function get_bulk_actions() {
		return array();
	}

	/**
	 * How long after abandonment a template is sent.
	 *
	 * @param array $template Template.
	 * @return string
	 */
	private function timing( array $template ) {
		switch ( $template['frequency_unit'] ) {
			case 'hour':
				/* translators: placeholders are replaced with the values shown on the screen. */
				$text = sprintf( _n( '%d hour', '%d hours', $template['frequency'], 'cartwin' ), (int) $template['frequency'] );
				break;
			case 'day':
				/* translators: placeholders are replaced with the values shown on the screen. */
				$text = sprintf( _n( '%d day', '%d days', $template['frequency'], 'cartwin' ), (int) $template['frequency'] );
				break;
			default:
				/* translators: placeholders are replaced with the values shown on the screen. */
				$text = sprintf( _n( '%d minute', '%d minutes', $template['frequency'], 'cartwin' ), (int) $template['frequency'] );
		}

		return $text;
	}

	/**
	 * Renders a column.
	 *
	 * @param array  $template Template.
	 * @param string $column   Column name.
	 * @return string
	 */
	protected function column_default( $template, $column ) {
		$stats = isset( $this->stats[ $template['id'] ] ) ? $this->stats[ $template['id'] ] : null;

		switch ( $column ) {
			case 'name':
				return sprintf( '<strong><a class="row-title" href="%1$s">%2$s</a></strong>', esc_url( CartWin_Admin::url( 'templates', array( CartWin_Admin::EDIT => (int) $template['id'] ) ) ), esc_html( $template['name'] ) );
			case 'subject':
				return esc_html( $template['subject'] );
			case 'timing':
				return esc_html( $this->timing( $template ) );
			case 'sent':
				return $stats ? (string) (int) $stats['sent'] : '0';
			case 'opened':
				return $stats ? $this->count_and_rate( $stats['opened'], $stats['sent'] ) : '&mdash;';
			case 'clicked':
				return $stats ? $this->count_and_rate( $stats['clicked'], $stats['sent'] ) : '&mdash;';
			case 'unsubscribed':
				return $stats ? (string) (int) $stats['unsubscribed'] : '0';
			case 'active':
				$on  = ! empty( $template['is_active'] );
				$alt = $on ? __( 'Yes', 'cartwin' ) : __( 'No', 'cartwin' );

				return sprintf(
					'<a href="%1$s" class="cartwin-toggle %2$s" aria-label="%3$s">%4$s</a>',
					esc_url( CartWin_Admin::action_url( 'template_toggle', array( 'id' => (int) $template['id'] ), 'templates' ) ),
					$on ? 'cartwin-on' : 'cartwin-off',
					esc_attr( $alt ),
					$on ? '&#10003;' : '&mdash;'
				);
			case 'actions':
				$id  = (int) $template['id'];
				$out = '<a class="button button-small" href="' . esc_url( CartWin_Admin::url( 'templates', array( CartWin_Admin::EDIT => $id ) ) ) . '">' . esc_html__( 'Edit', 'cartwin' ) . '</a>';
				$out .= ' <a class="button button-small" href="' . esc_url( CartWin_Admin::url( 'templates', array( CartWin_Admin::EDIT => $id, 'test' => 1 ) ) . '#cartwin_test_to' ) . '" title="' . esc_attr__( 'Send a test email', 'cartwin' ) . '">' . esc_html__( 'Test', 'cartwin' ) . '</a>';
				$out .= ' <a class="button button-small" href="' . esc_url( CartWin_Admin::action_url( 'template_duplicate', array( 'id' => $id ), 'templates' ) ) . '">' . esc_html__( 'Duplicate', 'cartwin' ) . '</a>';
				$out .= ' <a class="button button-small" href="' . esc_url( CartWin_Admin::action_url( 'template_toggle', array( 'id' => $id ), 'templates' ) ) . '">' . esc_html( $template['is_active'] ? __( 'Deactivate', 'cartwin' ) : __( 'Activate', 'cartwin' ) ) . '</a>';
				$out .= ' <a class="button button-small cartwin-confirm" href="' . esc_url( CartWin_Admin::action_url( 'template_delete', array( 'id' => $id ), 'templates' ) ) . '">' . esc_html__( 'Delete', 'cartwin' ) . '</a>';

				return $out;
		}

		return '';
	}

	/**
	 * A count with its rate underneath.
	 *
	 * @param int $part Part.
	 * @param int $whole Whole.
	 * @return string
	 */
	private function count_and_rate( $part, $whole ) {
		$out = (string) (int) $part;
		if ( $whole ) {
			$out .= '<div class="cartwin-muted">' . esc_html( $this->percent( $part, $whole ) ) . '</div>';
		}

		return $out;
	}

	/**
	 * {@inheritdoc}
	 */
	protected function handle_row_actions( $template, $column, $primary ) {
		// The actions sit in their own column; nothing hangs under the name any more.
		return '';
	}
}
