<?php
/**
 * Merge tags: {{customer.firstname}}, {{cart.product.table}}, {{cart.checkout_url}} and friends.
 *
 * The tag names follow the common {{customer.x}} / {{cart.x}} conventions, so
 * templates written for other cart-recovery plugins keep working.
 *
 * @package CartWin
 */

defined( 'ABSPATH' ) || exit;

final class CartWin_Merge_Tags {

	/**
	 * Tags available in templates, grouped for the editor.
	 *
	 * @return array
	 */
	public static function tags() {
		return array(
			__( 'Customer', 'cartwin' )       => array(
				'{{customer.firstname}}' => __( 'First name (falls back to "there")', 'cartwin' ),
				'{{customer.lastname}}'  => __( 'Last name', 'cartwin' ),
				'{{customer.fullname}}'  => __( 'Full name', 'cartwin' ),
				'{{customer.email}}'     => __( 'Email address', 'cartwin' ),
				'{{customer.phone}}'     => __( 'Phone number', 'cartwin' ),
			),
			__( 'Cart', 'cartwin' )           => array(
				'{{cart.product.names}}'  => __( 'Item names, comma separated', 'cartwin' ),
				'{{cart.product.table}}'  => __( 'Item list with images and prices (plain names in SMS and WhatsApp)', 'cartwin' ),
				'{{cart.total}}'          => __( 'Cart value', 'cartwin' ),
				'{{cart.item_count}}'     => __( 'Number of items', 'cartwin' ),
				'{{cart.abandoned_date}}' => __( 'Date the cart was abandoned', 'cartwin' ),
				'{{cart.checkout_url}}'   => __( 'Link that restores the cart and opens the checkout', 'cartwin' ),
				'{{cart.token}}'          => __( 'The code inside the checkout link (for WhatsApp URL buttons)', 'cartwin' ),
				'{{cart.coupon_code}}'    => __( 'Coupon code for this cart', 'cartwin' ),
				'{{cart.coupon_expiry}}'  => __( 'Date the coupon expires', 'cartwin' ),
			),
			__( 'Site', 'cartwin' )           => array(
				'{{site.title}}' => __( 'Site name', 'cartwin' ),
				'{{site.url}}'   => __( 'Site address', 'cartwin' ),
			),
			__( 'Store owner', 'cartwin' )    => array(
				'{{admin.firstname}}' => __( 'First name of the shop owner (falls back to "Admin")', 'cartwin' ),
				'{{admin.company}}'   => __( 'The shop name, for signing the email', 'cartwin' ),
			),
			__( 'Compliance', 'cartwin' )     => array(
				'{{cart.unsubscribe}}' => __( 'Unsubscribe link', 'cartwin' ),
			),
		);
	}

	/**
	 * Replaces every merge tag in a text.
	 *
	 * "{{#if tag}} ... {{/if}}" keeps its content only when the tag has a value.
	 *
	 * @param string $text    Text with merge tags.
	 * @param array  $cart    Cart.
	 * @param array  $context Optional: plain (bool), coupon_code, coupon_expiry.
	 * @return string
	 */
	public static function render( $text, array $cart, array $context = array() ) {
		$values = self::values( $cart, $context );

		$text = preg_replace_callback(
			'/\{\{#if\s+([a-z_.]+)\}\}(.*?)\{\{\/if\}\}/s',
			function ( $matches ) use ( $values ) {
				$key = '{{' . $matches[1] . '}}';

				return isset( $values[ $key ] ) && '' !== trim( $values[ $key ] ) ? $matches[2] : '';
			},
			(string) $text
		);

		return strtr( $text, $values );
	}

	/**
	 * The value of every merge tag for a cart.
	 *
	 * @param array $cart    Cart.
	 * @param array $context See render().
	 * @return array Tag => value.
	 */
	private static function values( array $cart, array $context ) {
		$plain   = ! empty( $context['plain'] );
		$first   = trim( (string) $cart['first_name'] );
		$last    = trim( (string) $cart['last_name'] );
		$date    = ! empty( $cart['abandoned_at'] ) ? $cart['abandoned_at'] : (string) $cart['cart_time'];
		$items   = isset( $cart['items'] ) && is_array( $cart['items'] ) ? $cart['items'] : array();
		$count   = 0;
		$currency    = ! empty( $cart['currency'] ) ? $cart['currency'] : get_woocommerce_currency();
		$date_format = get_option( 'date_format' );

		foreach ( $items as $item ) {
			$count += isset( $item['quantity'] ) ? (int) $item['quantity'] : 1;
		}

		// Text a shopper typed in is escaped in emails. SMS and WhatsApp are plain text and get it unchanged.
		$text  = function ( $value ) use ( $plain ) {
			return $plain ? (string) $value : esc_html( (string) $value );
		};
		$names = self::item_names( $items );
		$title = cartwin_clean_name( get_bloginfo( 'name' ) );

		return array(
			'{{customer.firstname}}'  => $text( '' !== $first ? $first : __( 'there', 'cartwin' ) ),
			'{{customer.lastname}}'   => $text( $last ),
			'{{customer.fullname}}'   => $text( trim( $first . ' ' . $last ) ),
			'{{customer.email}}'      => $text( $cart['email'] ),
			'{{customer.phone}}'      => $text( $cart['phone'] ),
			'{{cart.product.names}}'  => $text( $names ),
			'{{cart.product.table}}'  => $plain ? $names : self::item_table( $items, $context ),
			'{{cart.total}}'          => $text( cartwin_price( $cart['cart_total'], $currency ) ),
			'{{cart.item_count}}'     => (string) $count,
			'{{cart.abandoned_date}}' => $text( cartwin_local_date( $date, $date_format ) ),
			'{{cart.checkout_url}}'   => CartWin_Links::restore_url( $cart['token'] ),
			'{{cart.token}}'          => (string) $cart['token'],
			'{{cart.coupon_code}}'    => $text( isset( $context['coupon_code'] ) ? $context['coupon_code'] : '' ),
			'{{cart.coupon_expiry}}'  => empty( $context['coupon_expiry'] ) ? '' : $text( cartwin_local_date( $context['coupon_expiry'], $date_format ) ),
			'{{cart.unsubscribe}}'    => CartWin_Links::unsubscribe_url( $cart['token'] ),
			'{{site.title}}'          => $text( $title ),
			'{{site.name}}'           => $text( $title ),
			'{{site.url}}'            => home_url( '/' ),
			'{{admin.firstname}}'     => $text( self::admin_first_name() ),
			'{{admin.company}}'       => $text( $title ),
		);
	}

	/**
	 * The first name of the shop owner, for signing emails.
	 *
	 * @return string
	 */
	private static function admin_first_name() {
		$owner = get_user_by( 'email', (string) get_option( 'admin_email' ) );
		if ( ! $owner ) {
			$admins = get_users( array( 'role' => 'administrator', 'number' => 1, 'orderby' => 'ID', 'order' => 'ASC' ) );
			$owner  = $admins ? $admins[0] : null;
		}

		$name = $owner ? trim( (string) get_user_meta( $owner->ID, 'first_name', true ) ) : '';
		if ( '' === $name && $owner ) {
			$name = trim( (string) $owner->display_name );
		}

		return '' !== $name ? $name : __( 'Admin', 'cartwin' );
	}

	/**
	 * Resolves the live product of a stored cart item.
	 *
	 * @param array $item Cart item.
	 * @return WC_Product|null Null when the product was deleted.
	 */
	private static function product( array $item ) {
		$id      = ! empty( $item['variation_id'] ) ? (int) $item['variation_id'] : (int) $item['product_id'];
		$product = $id ? wc_get_product( $id ) : false;

		return ( $product instanceof WC_Product && $product->exists() ) ? $product : null;
	}

	/**
	 * "Blue T-shirt x 2, Mug x 1".
	 *
	 * @param array $items Cart items.
	 * @return string
	 */
	private static function item_names( array $items ) {
		$names = array();
		foreach ( $items as $item ) {
			$product = self::product( $item );
			$name    = cartwin_clean_name( $product ? $product->get_name() : ( isset( $item['name'] ) ? (string) $item['name'] : '' ) );
			$qty     = isset( $item['quantity'] ) ? (int) $item['quantity'] : 1;
			if ( '' !== $name ) {
				$names[] = $name . ' x ' . $qty;
			}
		}

		return implode( ', ', $names );
	}

	/**
	 * The columns the product table shows, from the template's settings.
	 *
	 * @param array $context Render context.
	 * @return array image, name, quantity, price, subtotal in that order, and the table options.
	 */
	private static function table_columns( array $context ) {
		$known    = array( 'image', 'name', 'quantity', 'price', 'subtotal' );
		$chosen   = isset( $context['table']['columns'] ) && is_string( $context['table']['columns'] ) && '' !== trim( $context['table']['columns'] )
			? array_intersect( $known, array_map( 'trim', explode( ',', strtolower( (string) $context['table']['columns'] ) ) ) )
			: array();
		$columns  = $chosen ? array_values( $chosen ) : $known;
		$size     = isset( $context['table']['image_size'] ) && in_array( $context['table']['image_size'], array( 'thumbnail', 'medium', 'large' ), true ) ? $context['table']['image_size'] : 'thumbnail';
		$widths   = array( 'thumbnail' => 56, 'medium' => 100, 'large' => 140 );
		$tax      = isset( $context['table']['tax'] ) && in_array( $context['table']['tax'], array( 'incl', 'excl' ), true ) ? $context['table']['tax'] : '';
		if ( '' === $tax ) {
			$tax = 'yes' === get_option( 'woocommerce_prices_include_tax' ) && 'incl' === get_option( 'woocommerce_tax_display_cart' ) ? 'incl' : ( 'excl' === get_option( 'woocommerce_tax_display_cart' ) ? 'excl' : 'incl' );
		}

		return array(
			'columns'    => $columns,
			'image_size' => $size,
			'image_px'   => isset( $widths[ $size ] ) ? $widths[ $size ] : 56,
			'tax'        => $tax,
		);
	}

	/**
	 * Renders the item list as an HTML table with inline styles for email clients.
	 *
	 * The columns, the image size and how prices with tax are shown follow the
	 * template's settings; without any, the table looks like it always has.
	 *
	 * @param array $items   Cart items.
	 * @param array $context Render context.
	 * @return string Empty when the cart has no items.
	 */
	private static function item_table( array $items, array $context = array() ) {
		$options     = self::table_columns( $context );
		$with_image  = in_array( 'image', $options['columns'], true );
		$with_price  = in_array( 'price', $options['columns'], true );
		$with_sub    = in_array( 'subtotal', $options['columns'], true );
		$cell_style  = 'padding:12px 8px;font-size:15px;color:#3d3d3d;';
		$head_style  = 'padding:0 8px 8px 0;font-size:13px;color:#7f8c8d;text-transform:uppercase;letter-spacing:.5px;';
		$rows        = '';

		foreach ( $items as $item ) {
			$product = self::product( $item );
			$name    = cartwin_clean_name( $product ? $product->get_name() : ( isset( $item['name'] ) ? (string) $item['name'] : '' ) );
			if ( '' === $name ) {
				continue;
			}

			// A very long name would wrap over many lines in its column: keep its head and dots.
			if ( mb_strlen( $name ) > 64 ) {
				$name = mb_substr( $name, 0, 64 ) . '...';
			}

			$quantity = isset( $item['quantity'] ) ? (int) $item['quantity'] : 1;
			$net      = isset( $item['line_total'] ) ? (float) $item['line_total'] : 0;
			$gross    = $net + ( isset( $item['line_tax'] ) ? (float) $item['line_tax'] : 0 );
			$one      = $quantity ? $gross / $quantity : $gross;
			$one_net  = $quantity ? $net / $quantity : $net;

			if ( $product ) {
				$price_html = $product->get_price_html();
			} elseif ( ! empty( $item['price'] ) ) {
				$price_html = cartwin_price_html( (float) $item['price'] );
			} else {
				$price_html = '';
			}

			$image_id = $product ? $product->get_image_id() : 0;
			$image    = $image_id ? wp_get_attachment_image_url( $image_id, $options['image_size'] ) : ( isset( $item['image'] ) ? (string) $item['image'] : '' );

			$image_cell = $image
				? '<img src="' . esc_url( $image ) . '" alt="" width="' . (int) $options['image_px'] . '" height="' . (int) $options['image_px'] . '" style="display:inline-block;border-radius:4px;max-width:100%;" />'
				: '';
			$label      = $product ? '<a href="' . esc_url( $product->get_permalink() ) . '" style="color:inherit;text-decoration:none;">' . esc_html( $name ) . '</a>' : esc_html( $name );

			$rows .= '<tr style="border-top:1px solid #ececec;">';
			if ( $with_image ) {
				$rows .= '<td width="' . ( (int) $options['image_px'] + 16 ) . '" valign="middle" style="width:' . ( (int) $options['image_px'] + 16 ) . 'px;padding:12px 0;">' . $image_cell . '</td>';
			}
			// The name column carries an explicit width: email clients otherwise size it to its longest word.
			$rows .= '<td width="48%" valign="middle" style="width:48%;' . $cell_style . '">' . $label . '</td>';
			if ( in_array( 'quantity', $options['columns'], true ) ) {
				$rows .= '<td width="48" valign="middle" align="center" style="width:48px;' . $cell_style . '">' . (string) $quantity . '</td>';
			}
			if ( $with_price ) {
				$rows .= '<td width="96" valign="middle" align="right" style="width:96px;' . $cell_style . '">'
					. ( $price_html && 'excl' !== $options['tax'] ? $price_html : cartwin_price( 'excl' === $options['tax'] ? $one_net : $one ) )
					. '</td>';
			}
			if ( $with_sub ) {
				$rows .= '<td width="96" valign="middle" align="right" style="width:96px;' . $cell_style . '">' . cartwin_price( 'incl' === $options['tax'] ? $gross : $net ) . '</td>';
			}
			$rows .= '</tr>';
		}

		if ( '' === $rows ) {
			return '';
		}

		$head = '';
		if ( $with_image ) {
			$head .= '<th scope="col" align="left" style="' . $head_style . '"></th>';
		}
		$head .= '<th scope="col" width="48%" align="left" style="width:48%;' . $head_style . '">' . esc_html__( 'Product', 'cartwin' ) . '</th>';
		if ( in_array( 'quantity', $options['columns'], true ) ) {
			$head .= '<th scope="col" width="48" align="center" style="width:48px;' . $head_style . '">' . esc_html__( 'Qty', 'cartwin' ) . '</th>';
		}
		if ( $with_price ) {
			$head .= '<th scope="col" width="96" align="right" style="width:96px;' . $head_style . '">' . esc_html__( 'Price', 'cartwin' ) . '</th>';
		}
		if ( $with_sub ) {
			$head .= '<th scope="col" width="96" align="right" style="width:96px;' . $head_style . '">' . esc_html__( 'Subtotal', 'cartwin' ) . '</th>';
		}

		return '<table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="border-collapse:collapse;width:100%;margin:8px 0 28px;">'
			. '<thead><tr>' . $head . '</tr></thead>'
			. '<tbody>' . $rows . '</tbody>'
			. '</table>';
	}

	/**
	 * A made-up cart used for previews and test messages.
	 *
	 * @return array
	 */
	public static function sample_cart() {
		$items    = array();
		$product_ids = (array) wc_get_products(
			array(
				'limit'   => 2,
				'status'  => 'publish',
				'orderby' => 'date',
				'order'   => 'DESC',
				'return'  => 'ids',
			)
		);

		foreach ( array_slice( $product_ids, 0, 2 ) as $product_id ) {
			$product = wc_get_product( $product_id );
			if ( ! $product || ! $product->is_purchasable() ) {
				continue;
			}
			$image_id = $product->get_image_id();
			$items[]  = array(
				'product_id'   => $product->is_type( 'variation' ) ? $product->get_parent_id() : $product->get_id(),
				'variation_id' => $product->is_type( 'variation' ) ? $product->get_id() : 0,
				'quantity'     => 1,
				'name'         => $product->get_name(),
				'price'        => (float) $product->get_price(),
				'image'        => $image_id ? (string) wp_get_attachment_image_url( $image_id, 'thumbnail' ) : '',
				'url'          => $product->get_permalink(),
			);
		}

		if ( ! $items ) {
			$items[] = array(
				'product_id'   => 0,
				'variation_id' => 0,
				'quantity'     => 1,
				'name'         => __( 'Sample product', 'cartwin' ),
				'price'        => 25,
				'image'        => '',
				'url'          => '',
			);
		}

		$total = 0;
		foreach ( $items as $item ) {
			$total += ( isset( $item['price'] ) ? (float) $item['price'] : 0 ) * $item['quantity'];
		}

		return array(
			'id'                 => 0,
			'token'              => '',
			'user_id'            => 0,
			'email'              => '',
			'phone'              => '',
			'first_name'         => __( 'Alex', 'cartwin' ),
			'last_name'          => __( 'Sample', 'cartwin' ),
			'cart_total'         => $total,
			'currency'           => get_woocommerce_currency(),
			'language'           => '',
			'status'             => CartWin_Data::STATUS_ABANDONED,
			'recovered'          => 0,
			'recovered_order_id' => 0,
			'recovered_total'    => 0,
			'unsubscribed'       => 0,
			'consent'            => 1,
			'coupon_code'        => '',
			'legacy_id'          => '',
			'cart_time'          => cartwin_now(),
			'abandoned_at'       => cartwin_now(),
			'completed_at'       => '',
			'unsubscribed_at'    => '',
			'items'              => $items,
			'fields'             => array(),
		);
	}
}
