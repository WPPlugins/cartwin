<?php
/**
 * List table: rules of the rule engine.
 *
 * @package CartWin
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

final class CartWin_List_Table_Rules extends CartWin_List_Table {

	public function __construct() {
		parent::__construct(
			array(
				'plural'   => 'cartwin-rules',
				'singular' => 'cartwin-rule',
			)
		);
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_columns() {
		return array(
			'name'       => __( 'Rule', 'cartwin' ),
			'priority'   => __( 'Priority', 'cartwin' ),
			'status'     => __( 'Status', 'cartwin' ),
		);
	}

	/**
	 * Shows the rules.
	 *
	 * @param array $rules Rules.
	 */
	public function prepare_items( array $rules = array() ) {
		$this->_column_headers = array( $this->get_columns(), array(), array() );
		$this->items           = $rules;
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
	 * @param array  $rule   Rule.
	 * @param string $column Column name.
	 * @return string
	 */
	protected function column_default( $rule, $column ) {
		switch ( $column ) {
			case 'name':
				$conditions = array();
				foreach ( (array) $rule['conditions'] as $condition ) {
					if ( is_array( $condition ) && CartWin_Rules::has_value( $condition ) ) {
						$conditions[] = $condition;
					}
				}
				$out = '<strong><a class="row-title" href="' . esc_url( CartWin_Admin::url( 'rules', array( CartWin_Admin::EDIT => (int) $rule['id'] ) ) ) . '">' . esc_html( $rule['name'] ) . '</a></strong>';
				if ( ! $conditions ) {
					$out .= '<div class="cartwin-failed">' . esc_html__( 'This rule has no conditions and never matches.', 'cartwin' ) . '</div>';
				}
				$actions = CartWin_Rules::actions();
				$out    .= '<div class="cartwin-muted">' . esc_html( isset( $actions[ $rule['action'] ] ) ? $actions[ $rule['action'] ] : $rule['action'] ) . '</div>';

				return $out;
			case 'priority':
				return (string) (int) $rule['priority'];
			case 'status':
				$on = ! empty( $rule['is_active'] );
				$alt = $on ? __( 'Yes', 'cartwin' ) : __( 'No', 'cartwin' );

				return sprintf(
					'<a href="%1$s" class="cartwin-toggle %2$s" aria-label="%3$s">%4$s</a>',
					esc_url( CartWin_Admin::action_url( 'rule_toggle', array( 'id' => (int) $rule['id'] ), 'rules' ) ),
					$on ? 'cartwin-on' : 'cartwin-off',
					esc_attr( $alt ),
					$on ? '&#10003;' : '&mdash;'
				);
		}

		return '';
	}

	/**
	 * {@inheritdoc}
	 */
	protected function handle_row_actions( $rule, $column, $primary ) {
		if ( $primary !== $column ) {
			return '';
		}

		$id = (int) $rule['id'];

		return $this->row_actions(
			array(
				'edit'   => sprintf( '<a href="%s">%s</a>', esc_url( CartWin_Admin::url( 'rules', array( CartWin_Admin::EDIT => $id ) ) ), esc_html__( 'Edit', 'cartwin' ) ),
				'toggle' => sprintf(
					'<a href="%s">%s</a>',
					esc_url( CartWin_Admin::action_url( 'rule_toggle', array( 'id' => $id ), 'rules' ) ),
					$rule['is_active'] ? esc_html__( 'Deactivate', 'cartwin' ) : esc_html__( 'Activate', 'cartwin' )
				),
				'delete' => sprintf( '<a href="%s" class="cartwin-confirm">%s</a>', esc_url( CartWin_Admin::action_url( 'rule_delete', array( 'id' => $id ), 'rules' ) ), esc_html__( 'Delete', 'cartwin' ) ),
			)
		);
	}
}
