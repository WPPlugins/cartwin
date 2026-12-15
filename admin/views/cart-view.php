<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound,WordPress.WP.GlobalVariablesOverride.Prohibited -- this file is included inside a method (CartWin_Admin::view() or one like it); its variables are local to that method, not global.
// phpcs:disable WordPress.WP.I18n.MissingTranslatorsComment -- every placeholder on this screen is described in the text around it.
/**
 * One cart.
 *
 * Expects: $cart (array), $messages (array), $order (WC_Order|false).
 *
 * @package CartWin
 */

defined( 'ABSPATH' ) || exit;

$is_open  = in_array( $cart['status'], array( CartWin_Data::STATUS_NORMAL, CartWin_Data::STATUS_ABANDONED ), true );
$name     = trim( $cart['first_name'] . ' ' . $cart['last_name'] );
$labels   = array(
	CartWin_Data::STATUS_NORMAL    => __( 'Active', 'cartwin' ),
	CartWin_Data::STATUS_ABANDONED => __( 'Abandoned', 'cartwin' ),
	CartWin_Data::STATUS_COMPLETED => __( 'Completed', 'cartwin' ),
	CartWin_Data::STATUS_LOST      => __( 'Lost', 'cartwin' ),
);
$user     = $cart['user_id'] ? get_userdata( (int) $cart['user_id'] ) : false;
$fields   = array( 'company', 'address_1', 'address_2', 'city', 'state', 'postcode', 'country' );
$statuses = array(
	CartWin_Data::MSG_PENDING   => __( 'Queued', 'cartwin' ),
	CartWin_Data::MSG_SENT      => __( 'Sent', 'cartwin' ),
	CartWin_Data::MSG_FAILED    => __( 'Failed', 'cartwin' ),
	CartWin_Data::MSG_SKIPPED   => __( 'Skipped', 'cartwin' ),
	CartWin_Data::MSG_CANCELLED => __( 'Cancelled', 'cartwin' ),
);
?>
<a href="<?php echo esc_url( CartWin_Admin::url( 'carts' ) ); ?>" class="cartwin-back"><?php CartWin_Admin::icon( 'back' ); ?><?php esc_html_e( 'Back to carts', 'cartwin' ); ?></a>
<div class="cartwin-page-head">
	<h1 class="cartwin-page-title"><?php
		/* translators: %d: cart number. */
		printf( esc_html__( 'Cart #%d', 'cartwin' ), (int) $cart['id'] ); ?></h1>
	<?php if ( $cart['recovered'] ) : ?>
		<span class="cartwin-badge cartwin-recovered"><?php esc_html_e( 'Recovered', 'cartwin' ); ?></span>
	<?php else : ?>
		<span class="cartwin-badge cartwin-<?php echo esc_attr( $cart['status'] ); ?>"><?php echo esc_html( isset( $labels[ $cart['status'] ] ) ? $labels[ $cart['status'] ] : $cart['status'] ); ?></span>
	<?php endif; ?>
	<?php if ( $cart['unsubscribed'] ) : ?>
		<span class="cartwin-badge cartwin-cancelled"><?php esc_html_e( 'Unsubscribed', 'cartwin' ); ?></span>
	<?php endif; ?>
</div>

<div class="cartwin-grid cartwin-grid-side">
	<div class="cartwin-stack">
		<div class="cartwin-card">
			<div class="cartwin-card-head">
				<h2 class="cartwin-card-title"><?php esc_html_e( 'Cart contents', 'cartwin' ); ?></h2>
			</div>
				<div class="cartwin-card-body">
					<div class="cartwin-table-wrap">
						<table class="cartwin-table cartwin-table-items">
							<thead><tr>
								<th><?php esc_html_e( 'Product', 'cartwin' ); ?></th>
								<th class="cartwin-num"><?php esc_html_e( 'Quantity', 'cartwin' ); ?></th>
								<th class="cartwin-num"><?php esc_html_e( 'Value when captured', 'cartwin' ); ?></th>
							</tr></thead>
							<tbody>
								<?php foreach ( (array) $cart['items'] as $item ) : ?>
									<?php
									if ( ! is_array( $item ) ) {
										continue;
									}
									$product = wc_get_product( ! empty( $item['variation_id'] ) ? (int) $item['variation_id'] : ( isset( $item['product_id'] ) ? (int) $item['product_id'] : 0 ) );
									/* translators: placeholders are replaced with the values shown on the screen. */
									$title   = $product ? $product->get_name() : ( isset( $item['name'] ) ? (string) $item['name'] : sprintf( __( 'Product #%d (deleted)', 'cartwin' ), isset( $item['product_id'] ) ? (int) $item['product_id'] : 0 ) );
									$link    = $product && ! empty( $item['product_id'] ) ? get_edit_post_link( (int) $item['product_id'] ) : '';
									$image   = $product ? $product->get_image( array( 44, 44 ) ) : '';
									?>
									<tr>
										<td>
											<div class="cartwin-item">
												<?php if ( $image ) : ?>
													<span class="cartwin-item-media"><?php echo $image; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the image HTML of the product. ?></span>
												<?php endif; ?>
												<span class="cartwin-item-name">
													<?php echo $link ? '<a href="' . esc_url( $link ) . '">' . esc_html( cartwin_clean_name( $title ) ) . '</a>' : esc_html( cartwin_clean_name( $title ) ); ?>
													<?php echo $product && $product->get_sku() ? '<span class="cartwin-muted">' . esc_html( $product->get_sku() ) . '</span>' : ''; ?>
												</span>
											</div>
										</td>
										<td class="cartwin-num"><?php echo esc_html( (string) ( isset( $item['quantity'] ) ? (int) $item['quantity'] : 1 ) ); ?></td>
										<td class="cartwin-num"><?php echo esc_html( cartwin_price( ( isset( $item['line_total'] ) ? (float) $item['line_total'] : 0 ) + ( isset( $item['line_tax'] ) ? (float) $item['line_tax'] : 0 ), $cart['currency'] ) ); ?></td>
									</tr>
								<?php endforeach; ?>
							<tr class="cartwin-table-total">
								<td><?php esc_html_e( 'Cart value', 'cartwin' ); ?></td>
								<td class="cartwin-num"></td>
								<td class="cartwin-num"><?php echo esc_html( cartwin_price( $cart['cart_total'], $cart['currency'] ) ); ?></td>
							</tr>
						</tbody>
					</table>
				</div>
			</div>
		</div>

		<div class="cartwin-card">
			<div class="cartwin-card-head">
				<h2 class="cartwin-card-title"><?php esc_html_e( 'Follow-ups', 'cartwin' ); ?></h2>
			</div>
			<div class="cartwin-card-body">
				<?php if ( ! $messages ) : ?>
					<?php if ( $is_open && CartWin_Data::STATUS_ABANDONED === $cart['status'] ) : ?>
						<p class="cartwin-card-text"><?php esc_html_e( 'No follow-up is planned for this cart yet. The engine queues them on its next run.', 'cartwin' ); ?></p>
					<?php elseif ( $is_open ) : ?>
						<p class="cartwin-card-text"><?php esc_html_e( 'This cart is still active. Follow-ups are queued when it is abandoned.', 'cartwin' ); ?></p>
					<?php else : ?>
						<p class="cartwin-card-text"><?php esc_html_e( 'No follow-ups were sent for this cart.', 'cartwin' ); ?></p>
					<?php endif; ?>
				<?php else : ?>
					<div class="cartwin-table-wrap">
						<table class="cartwin-table">
							<thead><tr>
								<th><?php esc_html_e( 'Subject', 'cartwin' ); ?></th>
								<th><?php esc_html_e( 'Channel', 'cartwin' ); ?></th>
								<th><?php esc_html_e( 'Status', 'cartwin' ); ?></th>
								<th><?php esc_html_e( 'Sent / due', 'cartwin' ); ?></th>
								<th class="cartwin-num"><?php esc_html_e( 'Opens', 'cartwin' ); ?></th>
								<th class="cartwin-num"><?php esc_html_e( 'Clicks', 'cartwin' ); ?></th>
								<th><?php esc_html_e( 'Notes', 'cartwin' ); ?></th>
							</tr></thead>
							<tbody>
								<?php foreach ( $messages as $message ) : ?>
									<?php
									// The subject the customer received, as in the Message Log; the template's name under it.
									$template_name = '' !== $message['title'] ? $message['title'] : __( 'Out-of-stock notice', 'cartwin' );
									$real_subject  = (string) $message['subject'];
									?>
									<tr>
										<td>
											<?php if ( '' !== $real_subject ) : ?>
												<strong><?php echo esc_html( $real_subject ); ?></strong><?php echo $template_name !== $real_subject ? '<div class="cartwin-muted">' . esc_html( $template_name ) . '</div>' : ''; ?>
											<?php else : ?>
												<?php echo esc_html( $template_name ); ?>
											<?php endif; ?>
											<?php /* translators: %s: coupon code. */ ?>
											<?php echo $message['coupon_code'] ? '<div class="cartwin-muted">' . sprintf( esc_html__( 'Coupon: %s', 'cartwin' ), esc_html( $message['coupon_code'] ) ) . '</div>' : ''; ?></td>
										<td><?php echo esc_html( CartWin_Channel::get( $message['channel'] ) ? CartWin_Channel::get( $message['channel'] )->get_label() : $message['channel'] ); ?></td>
										<td><span class="cartwin-badge cartwin-<?php echo esc_attr( $message['status'] ); ?>"><?php echo esc_html( isset( $statuses[ $message['status'] ] ) ? $statuses[ $message['status'] ] : $message['status'] ); ?></span></td>
										<td><?php echo esc_html( cartwin_local_date( '' !== $message['sent_at'] ? $message['sent_at'] : ( $message['scheduled_at'] ? $message['scheduled_at'] : '' ) ) ); ?></td>
										<td class="cartwin-num"><?php echo esc_html( (string) (int) $message['open_count'] ); ?></td>
										<td class="cartwin-num"><?php echo esc_html( (string) (int) $message['click_count'] ); ?></td>
										<td class="cartwin-muted"><?php echo esc_html( $message['note'] ); ?></td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				<?php endif; ?>
			</div>
		</div>
	</div>

	<div class="cartwin-stack">
		<div class="cartwin-card">
			<div class="cartwin-card-head">
				<h2 class="cartwin-card-title"><?php esc_html_e( 'Customer', 'cartwin' ); ?></h2>
			</div>
			<div class="cartwin-card-body">
				<dl class="cartwin-facts">
					<div class="cartwin-fact"><dt><?php esc_html_e( 'Email', 'cartwin' ); ?></dt><dd><?php echo $cart['email'] ? '<a href="' . esc_url( 'mailto:' . $cart['email'] ) . '">' . esc_html( $cart['email'] ) . '</a>' : '&mdash;'; ?></dd></div>
					<div class="cartwin-fact"><dt><?php esc_html_e( 'Phone', 'cartwin' ); ?></dt><dd><?php echo $cart['phone'] ? esc_html( $cart['phone'] ) : '&mdash;'; ?></dd></div>
					<div class="cartwin-fact"><dt><?php esc_html_e( 'Name', 'cartwin' ); ?></dt><dd><?php echo '' !== $name ? esc_html( $name ) : '&mdash;'; ?></dd></div>
					<div class="cartwin-fact"><dt><?php esc_html_e( 'Account', 'cartwin' ); ?></dt><dd><?php echo $user && ! is_wp_error( $user ) ? esc_html( $user->user_login ) : esc_html__( 'Guest', 'cartwin' ); ?></dd></div>
					<div class="cartwin-fact"><dt><?php esc_html_e( 'Captured', 'cartwin' ); ?></dt><dd><?php echo esc_html( cartwin_local_date( $cart['cart_time'] ) ); ?></dd></div>
					<div class="cartwin-fact"><dt><?php esc_html_e( 'Abandoned', 'cartwin' ); ?></dt><dd><?php echo esc_html( cartwin_local_date( $cart['abandoned_at'] ) ); ?></dd></div>
					<?php if ( '' !== $cart['completed_at'] ) : ?>
						<div class="cartwin-fact"><dt><?php esc_html_e( 'Completed', 'cartwin' ); ?></dt><dd><?php echo esc_html( cartwin_local_date( $cart['completed_at'] ) ); ?></dd></div>
					<?php endif; ?>
				</dl>
				<?php
				foreach ( array( 'billing' => __( 'Billing address', 'cartwin' ), 'shipping' => __( 'Shipping address', 'cartwin' ) ) as $group => $label ) {
					$lines = array();
					foreach ( $fields as $field ) {
						if ( ! empty( $cart['fields'][ $group ][ $field ] ) ) {
							$lines[] = $cart['fields'][ $group ][ $field ];
						}
					}
					if ( $lines ) {
						echo '<div class="cartwin-fact cartwin-fact-block"><dt>' . esc_html( $label ) . '</dt><dd>' . esc_html( implode( ', ', $lines ) ) . '</dd></div>';
					}
				}
				?>
			</div>
		</div>

		<?php if ( $order ) : ?>
			<div class="cartwin-card">
				<div class="cartwin-card-head">
					<h2 class="cartwin-card-title"><?php esc_html_e( 'Recovered order', 'cartwin' ); ?></h2>
				</div>
				<div class="cartwin-card-body">
					<p class="cartwin-card-text"><a href="<?php echo esc_url( $order->get_edit_order_url() ); ?>"><?php
						/* translators: %s: order number. */
						echo esc_html( sprintf( __( 'Order %s', 'cartwin' ), '#' . $order->get_id() ) ); ?></a></p>
					<p class="cartwin-card-amount"><?php echo wp_kses_post( $order->get_formatted_order_total() ); ?></p>
				</div>
			</div>
		<?php endif; ?>

		<div class="cartwin-card">
			<div class="cartwin-card-head">
				<h2 class="cartwin-card-title"><?php esc_html_e( 'Actions', 'cartwin' ); ?></h2>
			</div>
			<div class="cartwin-card-body">
				<?php if ( $is_open ) : ?>
					<p class="cartwin-card-text"><strong><?php esc_html_e( 'Checkout link', 'cartwin' ); ?></strong></p>
					<p class="cartwin-card-note"><?php esc_html_e( 'Opens the checkout with this cart restored. Send it to the customer by hand if you like.', 'cartwin' ); ?></p>
					<input type="text" id="cartwin_checkout_link" class="large-text code" readonly value="<?php echo esc_url( CartWin_Links::restore_url( $cart['token'] ) ); ?>"/>
					<div class="cartwin-actions">
						<button type="button" class="button cartwin-copy" data-copy="cartwin_checkout_link"><?php esc_html_e( 'Copy link', 'cartwin' ); ?></button>
						<a href="<?php echo esc_url( CartWin_Admin::action_url( 'cart_lost', array( 'id' => (int) $cart['id'] ), 'carts' ) ); ?>" class="button"><?php esc_html_e( 'Mark as lost', 'cartwin' ); ?></a>
					</div>
					<p class="cartwin-card-note"><?php esc_html_e( 'A lost cart gets no more follow-ups.', 'cartwin' ); ?></p>
				<?php endif; ?>
				<div class="cartwin-actions">
					<a href="<?php echo esc_url( CartWin_Admin::action_url( 'cart_delete', array( 'id' => (int) $cart['id'] ), 'carts' ) ); ?>" class="button cartwin-confirm cartwin-delete"><?php esc_html_e( 'Delete this cart', 'cartwin' ); ?></a>
				</div>
			</div>
		</div>
	</div>
</div>
