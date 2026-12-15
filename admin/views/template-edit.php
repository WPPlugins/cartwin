<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound,WordPress.WP.GlobalVariablesOverride.Prohibited -- this file is included inside a method (CartWin_Admin::view() or one like it); its variables are local to that method, not global.
// phpcs:disable WordPress.WP.I18n.MissingTranslatorsComment -- every placeholder on this screen is described in the text around it.
/**
 * Template editor.
 *
 * Expects: $template (array), $channel (CartWin_Channel), $tags (array of tag groups).
 *
 * @package CartWin
 */

defined( 'ABSPATH' ) || exit;

$is_new   = empty( $template['id'] );
$kind     = $template['channel'];
$label    = $channel->get_label();
$units    = array( 'minute' => __( 'minutes', 'cartwin' ), 'hour' => __( 'hours', 'cartwin' ), 'day' => __( 'days', 'cartwin' ) );
$meta     = isset( $template['meta'] ) && is_array( $template['meta'] ) ? $template['meta'] : array();
$test_to  = 'email' === $kind ? (string) wp_get_current_user()->user_email : '';
$token    = wp_create_nonce( 'cartwin_ajax' );
$value    = function ( $key, $fallback = '' ) use ( $meta ) {
	return isset( $meta[ $key ] ) && is_scalar( $meta[ $key ] ) ? (string) $meta[ $key ] : $fallback;
};
$wa_mode  = 'text' === $value( 'wa_mode' ) ? 'text' : 'template';
$channels = CartWin_Admin::channels();
?>
<a href="<?php echo esc_url( CartWin_Admin::url( 'templates', CartWin_Admin::templates_args( $kind ) ) ); ?>" class="cartwin-back"><?php CartWin_Admin::icon( 'back' ); ?><?php esc_html_e( 'Back to templates', 'cartwin' ); ?></a>
<div class="cartwin-page-head">
	<h1 class="cartwin-page-title"><?php
		/* translators: %s: template type (email, SMS or WhatsApp). */
		echo esc_html( $is_new ? sprintf( __( 'Add %s Template', 'cartwin' ), $label ) : sprintf( __( 'Edit %s Template', 'cartwin' ), $label ) ); ?></h1>
</div>

<form method="post" action="<?php echo esc_url( CartWin_Admin::url( 'templates', array( CartWin_Admin::EDIT => $is_new ? 'new' : (int) $template['id'] ) ) ); ?>" id="cartwin-template-form">
	<?php wp_nonce_field( CartWin_Admin::NONCE_ACTION ); ?>
	<input type="hidden" name="page" value="<?php echo esc_attr( CartWin_Admin::PAGE ); ?>"/>
	<input type="hidden" name="<?php echo esc_attr( CartWin_Admin::TAB ); ?>" value="templates"/>
	<input type="hidden" name="id" value="<?php echo esc_attr( (int) $template['id'] ); ?>"/>
	<?php if ( ! ( $is_new && count( $channels ) > 1 ) ) : ?>
		<input type="hidden" name="<?php echo esc_attr( CartWin_Admin::CHANNEL ); ?>" value="<?php echo esc_attr( $kind ); ?>"/>
	<?php endif; ?>

	<div class="cartwin-grid cartwin-grid-side">
		<div class="cartwin-stack">
			<div class="cartwin-card">
				<div class="cartwin-card-head">
					<h2 class="cartwin-card-title"><?php esc_html_e( 'Template', 'cartwin' ); ?></h2>
					<?php if ( $is_new && count( $channels ) > 1 ) : ?>
						<label for="cartwin_template_channel" class="cartwin-inline-label"><?php esc_html_e( 'Channel', 'cartwin' ); ?></label>
						<select name="<?php echo esc_attr( CartWin_Admin::CHANNEL ); ?>" id="cartwin_template_channel">
							<?php foreach ( $channels as $channel_id => $channel_label ) : ?>
								<option value="<?php echo esc_attr( $channel_id ); ?>" <?php selected( $kind, $channel_id ); ?>><?php echo esc_html( $channel_label ); ?></option>
							<?php endforeach; ?>
						</select>
					<?php endif; ?>
				</div>
				<div class="cartwin-card-body">
					<table class="form-table cartwin-form" role="presentation">
						<tr>
							<th scope="row"><label for="cartwin_name"><?php esc_html_e( 'Name', 'cartwin' ); ?></label></th>
							<td><input type="text" name="name" id="cartwin_name" class="regular-text" value="<?php echo esc_attr( $template['name'] ); ?>" required="required" autocomplete="off"/>
								<p class="description"><?php esc_html_e( 'Only you can see this name, for example "First reminder".', 'cartwin' ); ?></p></td>
						</tr>

						<?php if ( 'email' === $kind ) : ?>
							<tr>
								<th scope="row"><label for="cartwin_subject"><?php esc_html_e( 'Subject', 'cartwin' ); ?></label></th>
								<td><input type="text" name="subject" id="cartwin_subject" class="large-text" value="<?php echo esc_attr( $template['subject'] ); ?>" autocomplete="off"/></td>
							</tr>
							<tr>
								<th scope="row"><label for="cartwin_heading"><?php esc_html_e( 'Heading', 'cartwin' ); ?></label></th>
								<td><input type="text" name="heading" id="cartwin_heading" class="large-text" value="<?php echo esc_attr( $value( 'heading' ) ); ?>" autocomplete="off"/>
									<p class="description"><?php esc_html_e( 'Shown above the content in the WooCommerce email layout. Leave empty to use the subject.', 'cartwin' ); ?></p></td>
							</tr>
						<?php endif; ?>

						<?php if ( 'whatsapp' === $kind ) : ?>
							<tr>
								<th scope="row"><label for="cartwin_wa_mode"><?php esc_html_e( 'Message type', 'cartwin' ); ?></label></th>
								<td>
									<select name="wa_mode" id="cartwin_wa_mode" class="cartwin-wa-mode">
										<option value="template" <?php selected( $wa_mode, 'template' ); ?>><?php esc_html_e( 'Approved WhatsApp template', 'cartwin' ); ?></option>
										<option value="text" <?php selected( $wa_mode, 'text' ); ?>><?php esc_html_e( 'Free text', 'cartwin' ); ?></option>
									</select>
									<p class="description"><?php esc_html_e( 'Meta only delivers free text within 24 hours after the customer messaged you. Use an approved template otherwise.', 'cartwin' ); ?></p></td>
							</tr>
						<?php endif; ?>

						<tr>
							<th scope="row"><label for="<?php echo 'email' === $kind ? 'cartwin_body' : 'cartwin_body_text'; ?>"><?php esc_html_e( 'Message', 'cartwin' ); ?></label></th>
							<td>
								<?php if ( 'email' === $kind ) : ?>
									<?php wp_editor( (string) $template['body'], 'cartwin_body', array( 'textarea_name' => 'body', 'textarea_rows' => 16, 'media_buttons' => false, 'teeny' => true, 'quicktags' => true ) ); ?>
								<?php else : ?>
									<textarea name="body" id="cartwin_body_text" class="large-text code cartwin-tag-target" rows="10"><?php echo esc_textarea( (string) $template['body'] ); ?></textarea>
									<?php if ( 'whatsapp' === $kind ) : ?>
										<p class="description cartwin-wa-template-note"><?php esc_html_e( 'For a template message this text is only your own reference of the approved WhatsApp template. What is sent is built from the fields below.', 'cartwin' ); ?></p>
									<?php endif; ?>
								<?php endif; ?>
							</td>
						</tr>

						<?php if ( 'whatsapp' === $kind ) : ?>
							<tr class="cartwin-wa-template-only">
								<th scope="row"><label for="cartwin_wa_name"><?php esc_html_e( 'WhatsApp template name', 'cartwin' ); ?></label></th>
								<td><input type="text" name="wa_name" id="cartwin_wa_name" class="regular-text" value="<?php echo esc_attr( $value( 'wa_name' ) ); ?>" autocomplete="off"/></td>
							</tr>
							<tr class="cartwin-wa-template-only">
								<th scope="row"><label for="cartwin_wa_language"><?php esc_html_e( 'Template language', 'cartwin' ); ?></label></th>
								<td><input type="text" name="wa_language" id="cartwin_wa_language" class="regular-text" value="<?php echo esc_attr( $value( 'wa_language', 'en_US' ) ); ?>" placeholder="en_US" autocomplete="off"/></td>
							</tr>
							<tr class="cartwin-wa-template-only">
								<th scope="row"><label for="cartwin_wa_params"><?php esc_html_e( 'Template values', 'cartwin' ); ?></label></th>
								<td>
									<textarea name="wa_params" id="cartwin_wa_params" class="large-text code cartwin-tag-target" rows="5"><?php echo esc_textarea( $value( 'wa_params' ) ); ?></textarea>
									<p class="description"><?php esc_html_e( 'One value per line, in the order of the {{1}}, {{2}} … placeholders of your WhatsApp template.', 'cartwin' ); ?></p>
								</td>
							</tr>
							<tr class="cartwin-wa-template-only">
								<th scope="row"><label for="cartwin_wa_url_param"><?php esc_html_e( 'Button link value', 'cartwin' ); ?></label></th>
								<td><input type="text" name="wa_url_param" id="cartwin_wa_url_param" class="regular-text" value="<?php echo esc_attr( $value( 'wa_url_param' ) ); ?>" placeholder="{{cart.token}}" autocomplete="off"/>
									<p class="description"><?php echo esc_html__( 'Only for templates with a URL button such as https://yoursite/?cartwin_restore={{1}} : the value that replaces {{1}}.', 'cartwin' ); ?></p></td>
							</tr>
						<?php endif; ?>
					</table>
				</div>
			</div>

			<div class="cartwin-card">
				<div class="cartwin-card-head">
					<h2 class="cartwin-card-title"><?php esc_html_e( 'When it is sent', 'cartwin' ); ?></h2>
				</div>
				<div class="cartwin-card-body">
					<table class="form-table cartwin-form" role="presentation">
						<tr>
							<th scope="row"><?php esc_html_e( 'Send after', 'cartwin' ); ?></th>
							<td>
								<input type="number" name="frequency" value="<?php echo esc_attr( (string) (int) $template['frequency'] ); ?>" min="0" max="44640" step="1" class="small-text"/>
								<select name="frequency_unit">
									<?php foreach ( $units as $unit => $unit_label ) : ?>
										<option value="<?php echo esc_attr( $unit ); ?>" <?php selected( $template['frequency_unit'], $unit ); ?>><?php echo esc_html( $unit_label ); ?></option>
									<?php endforeach; ?>
								</select>
								<p class="description"><?php esc_html_e( 'Templates are sent in this order, counted from the moment the cart is abandoned.', 'cartwin' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Active', 'cartwin' ); ?></th>
							<td><label class="cartwin-switch"><input type="checkbox" name="is_active" value="1" <?php checked( (bool) $template['is_active'] ); ?>/><span class="cartwin-switch-track"></span><span class="cartwin-switch-text"><?php esc_html_e( 'Schedule this template for abandoned carts', 'cartwin' ); ?></span></label></td>
						</tr>
					</table>
				</div>
			</div>

			<?php if ( 'email' === $kind ) : ?>
				<div class="cartwin-card">
					<div class="cartwin-card-head">
						<h2 class="cartwin-card-title"><?php esc_html_e( 'Settings of this template only', 'cartwin' ); ?></h2>
					</div>
					<div class="cartwin-card-body">
						<table class="form-table cartwin-form" role="presentation">
							<tr>
								<th scope="row"><label for="cartwin_email_style"><?php esc_html_e( 'Email layout', 'cartwin' ); ?></label></th>
								<td>
									<select name="email_style" id="cartwin_email_style">
										<option value=""><?php esc_html_e( 'As the store settings say', 'cartwin' ); ?></option>
										<option value="cartwin" <?php selected( $value( 'email_style' ), 'cartwin' ); ?>><?php esc_html_e( 'CartWin layout — recommended', 'cartwin' ); ?></option>
										<option value="woo" <?php selected( $value( 'email_style' ), 'woo' ); ?>><?php esc_html_e( 'In the WooCommerce email design', 'cartwin' ); ?></option>
										<option value="plain" <?php selected( $value( 'email_style' ), 'plain' ); ?>><?php esc_html_e( 'Simple layout, without the store design', 'cartwin' ); ?></option>
									</select>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Copy to the store owner', 'cartwin' ); ?></th>
								<td>
									<select name="admin_copy">
										<option value=""><?php esc_html_e( 'As the store settings say', 'cartwin' ); ?></option>
										<option value="none" <?php selected( $value( 'admin_copy' ), 'none' ); ?>><?php esc_html_e( 'No copy for this template', 'cartwin' ); ?></option>
										<option value="bcc" <?php selected( $value( 'admin_copy' ), 'bcc' ); ?>><?php esc_html_e( 'Blind copy (Bcc)', 'cartwin' ); ?></option>
										<option value="cc" <?php selected( $value( 'admin_copy' ), 'cc' ); ?>><?php esc_html_e( 'Visible copy (Cc)', 'cartwin' ); ?></option>
									</select>
									<input type="text" name="admin_copy_address" class="regular-text" value="<?php echo esc_attr( $value( 'admin_copy_address' ) ); ?>" placeholder="<?php esc_attr_e( 'Address, if not the store one', 'cartwin' ); ?>"/>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Coupon', 'cartwin' ); ?></th>
								<td>
									<label><input type="checkbox" name="coupon_override" value="1" <?php checked( (bool) $value( 'coupon_override' ) ); ?>/> <?php esc_html_e( 'Use coupon settings of its own for this template', 'cartwin' ); ?></label>
									<table class="cartwin-coupon-override" role="presentation">
										<tr><td>
											<select name="coupon_type">
												<option value="percent" <?php selected( $value( 'coupon_type', 'percent' ), 'percent' ); ?>><?php esc_html_e( 'Percent discount', 'cartwin' ); ?></option>
												<option value="fixed_cart" <?php selected( $value( 'coupon_type', 'percent' ), 'fixed_cart' ); ?>><?php esc_html_e( 'Fixed discount', 'cartwin' ); ?></option>
											</select>
											<input type="number" name="coupon_amount" value="<?php echo esc_attr( $value( 'coupon_amount', '10' ) ); ?>" min="0" step="0.01" class="small-text"/>
											<?php esc_html_e( 'off,', 'cartwin' ); ?>
											<input type="number" name="coupon_expiry" value="<?php echo esc_attr( $value( 'coupon_expiry', '0' ) ); ?>" min="0" step="1" class="small-text"/>
											<select name="coupon_expiry_unit">
												<option value="hour" <?php selected( $value( 'coupon_expiry_unit', 'day' ), 'hour' ); ?>><?php esc_html_e( 'hours', 'cartwin' ); ?></option>
												<option value="day" <?php selected( $value( 'coupon_expiry_unit', 'day' ), 'day' ); ?>><?php esc_html_e( 'days', 'cartwin' ); ?></option>
												<option value="week" <?php selected( $value( 'coupon_expiry_unit', 'day' ), 'week' ); ?>><?php esc_html_e( 'weeks', 'cartwin' ); ?></option>
											</select>
											<?php esc_html_e( 'until it expires (0 = never)', 'cartwin' ); ?>
										</td></tr>
										<tr><td>
											<label><input type="checkbox" name="coupon_free_shipping" value="1" <?php checked( (bool) $value( 'coupon_free_shipping' ) ); ?>/> <?php esc_html_e( 'Free shipping', 'cartwin' ); ?></label>
											&nbsp;&nbsp;<label><input type="checkbox" name="coupon_individual" value="1" <?php checked( (bool) $value( 'coupon_individual' ) ); ?>/> <?php esc_html_e( 'Only usable on its own (not with other coupons)', 'cartwin' ); ?></label>
										</td></tr>
									</table>
									<p class="description"><?php esc_html_e( 'Without its own settings the coupon settings of the store are used.', 'cartwin' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Product table', 'cartwin' ); ?></th>
								<td>
									<?php
									$columns = array_filter( array_map( 'trim', explode( ',', $value( 'table_columns', 'image,name,quantity,price,subtotal' ) ) ) );
									foreach ( array( 'image' => __( 'Pictures', 'cartwin' ), 'name' => __( 'Names', 'cartwin' ), 'quantity' => __( 'Quantities', 'cartwin' ), 'price' => __( 'Prices', 'cartwin' ), 'subtotal' => __( 'Subtotals', 'cartwin' ) ) as $column => $column_label ) :
										?>
										<label class="cartwin-check"><input type="checkbox" name="table_columns[]" value="<?php echo esc_attr( $column ); ?>" <?php checked( in_array( $column, $columns, true ) ); ?>/> <?php echo esc_html( $column_label ); ?></label>
									<?php endforeach; ?>
									<p class="cartwin-inline">
										<select name="table_image_size">
											<?php foreach ( array( 'thumbnail' => __( 'Small pictures', 'cartwin' ), 'medium' => __( 'Medium pictures', 'cartwin' ), 'large' => __( 'Large pictures', 'cartwin' ) ) as $size => $size_label ) : ?>
												<option value="<?php echo esc_attr( $size ); ?>" <?php selected( $value( 'table_image_size' ), $size ); ?>><?php echo esc_html( $size_label ); ?></option>
											<?php endforeach; ?>
										</select>
										<select name="table_tax">
											<option value=""><?php esc_html_e( 'Prices as the store shows them', 'cartwin' ); ?></option>
											<option value="incl" <?php selected( $value( 'table_tax' ), 'incl' ); ?>><?php esc_html_e( 'Prices with tax', 'cartwin' ); ?></option>
											<option value="excl" <?php selected( $value( 'table_tax' ), 'excl' ); ?>><?php esc_html_e( 'Prices without tax', 'cartwin' ); ?></option>
										</select>
									</p>
								</td>
							</tr>
						</table>
					</div>
				</div>
			<?php endif; ?>
		</div>

		<div class="cartwin-stack">
			<div class="cartwin-card">
				<div class="cartwin-card-head">
					<h2 class="cartwin-card-title"><?php esc_html_e( 'Save', 'cartwin' ); ?></h2>
				</div>
				<div class="cartwin-card-body">
					<p>
						<button type="submit" name="<?php echo esc_attr( CartWin_Admin::ACTION ); ?>" value="template_save" class="button button-primary button-hero"><?php esc_html_e( 'Save Template', 'cartwin' ); ?></button>
					</p>
					<?php if ( ! $is_new ) : ?>
						<p class="cartwin-card-text"><strong><?php esc_html_e( 'Send a test', 'cartwin' ); ?></strong></p>
						<p class="cartwin-card-note"><?php esc_html_e( 'Sends the saved version with sample data.', 'cartwin' ); ?></p>
						<p class="cartwin-test-row">
							<input type="text" name="to" id="cartwin_test_to" class="regular-text" value="<?php echo esc_attr( $test_to ); ?>" placeholder="<?php echo 'email' === $kind ? esc_attr__( 'Email address', 'cartwin' ) : esc_attr__( 'Phone number', 'cartwin' ); ?>"/>
							<button type="submit" name="<?php echo esc_attr( CartWin_Admin::ACTION ); ?>" value="template_send_test" class="button"><?php esc_html_e( 'Send test', 'cartwin' ); ?></button>
						</p>
					<?php endif; ?>
				</div>
			</div>

			<?php if ( 'email' === $kind && ! $is_new ) : ?>
				<div class="cartwin-card">
					<div class="cartwin-card-head">
						<h2 class="cartwin-card-title"><?php esc_html_e( 'Preview', 'cartwin' ); ?></h2>
					</div>
					<div class="cartwin-card-body">
						<p><button type="button" class="button" id="cartwin-preview-button" data-id="<?php echo esc_attr( (int) $template['id'] ); ?>" data-nonce="<?php echo esc_attr( $token ); ?>"><?php esc_html_e( 'Preview saved template', 'cartwin' ); ?></button>
							<span class="cartwin-muted"><?php esc_html_e( 'Uses sample data.', 'cartwin' ); ?></span></p>
					</div>
				</div>
				<div class="cartwin-modal" id="cartwin-preview-modal" hidden>
					<div class="cartwin-modal-backdrop" data-cartwin-modal-close></div>
					<div class="cartwin-modal-box" role="dialog" aria-modal="true" aria-label="<?php esc_attr_e( 'Email preview', 'cartwin' ); ?>">
						<button type="button" class="cartwin-modal-close" data-cartwin-modal-close aria-label="<?php esc_attr_e( 'Close', 'cartwin' ); ?>">&#10005;</button>
						<iframe id="cartwin-preview-frame" class="cartwin-preview" title="<?php esc_attr_e( 'Email preview', 'cartwin' ); ?>"></iframe>
					</div>
				</div>
			<?php endif; ?>

			<div class="cartwin-card">
				<div class="cartwin-card-head">
					<h2 class="cartwin-card-title"><?php esc_html_e( 'Merge tags', 'cartwin' ); ?></h2>
				</div>
				<div class="cartwin-card-body cartwin-tags">
					<p class="cartwin-muted"><?php esc_html_e( 'Click a tag to insert it where your cursor is.', 'cartwin' ); ?></p>
					<?php foreach ( $tags as $group => $items ) : ?>
						<h3><?php echo esc_html( $group ); ?></h3>
						<ul>
							<?php foreach ( $items as $tag => $description ) : ?>
								<li><a href="#" class="cartwin-tag" data-tag="<?php echo esc_attr( $tag ); ?>"><code><?php echo esc_html( $tag ); ?></code></a><br/><span class="cartwin-muted"><?php echo esc_html( $description ); ?></span></li>
							<?php endforeach; ?>
						</ul>
					<?php endforeach; ?>
					<h3><?php esc_html_e( 'Optional block', 'cartwin' ); ?></h3>
					<p class="cartwin-muted"><?php echo esc_html__( 'Show a block only when a tag has a value:', 'cartwin' ); ?><br/><code>{{#if cart.coupon_code}} … {{/if}}</code></p>
				</div>
			</div>
		</div>
	</div>
</form>
