<?php
/**
 * Tracking code from Bling order notes.
 *
 * Bling writes the tracking code back to the order as a note such as
 * "Rastreamento: IME-6121526280220". This reads that note, saves the code on
 * the order, emails the customer once and shows the code in My Account.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const ORDER_REST_FIELDS_TRACKING_META = '_tracking_code';
const ORDER_REST_FIELDS_TRACKING_SENT = '_tracking_code_emailed';

add_action(
	'init',
	static function () {
		load_plugin_textdomain( 'order-rest-fields', false, dirname( plugin_basename( ORDER_REST_FIELDS_FILE ) ) . '/languages' );
	},
	0
);

/**
 * Finds a tracking code in a note text.
 *
 * @param string $text Note content.
 * @return string Empty when the note carries no code.
 */
function order_rest_fields_parse_tracking_code( $text ) {
	$text = wp_strip_all_tags( (string) $text );

	if ( ! preg_match( '/Rastreamento\s*:\s*([A-Za-z0-9][A-Za-z0-9\-]{5,39})/u', $text, $m ) ) {
		return '';
	}

	return strtoupper( $m[1] );
}

/**
 * Tracking page address for a code.
 *
 * @param string $code Tracking code.
 * @return string
 */
function order_rest_fields_tracking_url( $code ) {
	$url = 'https://melhorrastreio.com.br/rastreio/' . rawurlencode( $code );

	return (string) apply_filters( 'order_rest_fields_tracking_url', $url, $code );
}

/**
 * Tracking code saved on an order. Orders whose note arrived before this
 * feature existed are read from their notes once, without sending any email.
 *
 * @param WC_Order $order Order.
 * @return string
 */
function order_rest_fields_get_tracking_code( $order ) {
	$code = (string) $order->get_meta( ORDER_REST_FIELDS_TRACKING_META );
	if ( '' !== $code ) {
		return $code;
	}

	$notes = wc_get_order_notes( array( 'order_id' => $order->get_id() ) );
	foreach ( (array) $notes as $note ) {
		$code = order_rest_fields_parse_tracking_code( $note->content );
		if ( '' !== $code ) {
			$order->update_meta_data( ORDER_REST_FIELDS_TRACKING_META, $code );
			$order->save_meta_data();
			return $code;
		}
	}

	return '';
}

add_action(
	'woocommerce_order_note_added',
	static function ( $note_id, $order ) {
		if ( ! $order instanceof WC_Order ) {
			return;
		}

		$note = wc_get_order_note( $note_id );
		if ( ! $note ) {
			return;
		}

		$code = order_rest_fields_parse_tracking_code( $note->content );
		if ( '' === $code ) {
			return;
		}

		$order->update_meta_data( ORDER_REST_FIELDS_TRACKING_META, $code );
		$order->save_meta_data();

		order_rest_fields_send_tracking_email( $order );
	},
	10,
	2
);

/**
 * Sends the tracking email for an order, unless it is off or already sent for this code.
 *
 * @param WC_Order $order Order.
 */
function order_rest_fields_send_tracking_email( $order ) {
	$emails = WC()->mailer()->get_emails();
	if ( isset( $emails['customer_tracking_code'] ) ) {
		$emails['customer_tracking_code']->trigger( $order->get_id(), $order );
	}
}

add_filter(
	'woocommerce_email_classes',
	static function ( $emails ) {
		require_once __DIR__ . '/class-tracking-email.php';
		$emails['customer_tracking_code'] = new Order_Rest_Fields_Tracking_Email();

		return $emails;
	}
);

add_filter(
	'woocommerce_my_account_my_orders_actions',
	static function ( $actions, $order ) {
		$code = order_rest_fields_get_tracking_code( $order );
		if ( '' !== $code ) {
			$actions['track'] = array(
				'url'  => order_rest_fields_tracking_url( $code ),
				'name' => __( 'Track', 'order-rest-fields' ),
			);
		}

		return $actions;
	},
	10,
	2
);

add_action(
	'woocommerce_order_details_after_order_table',
	static function ( $order ) {
		if ( ! $order instanceof WC_Order ) {
			return;
		}

		$code = order_rest_fields_get_tracking_code( $order );
		if ( '' === $code ) {
			return;
		}

		printf(
			'<p class="order-tracking-code"><strong>%1$s</strong> %2$s <a class="button" href="%3$s" target="_blank" rel="noopener">%4$s</a></p>',
			esc_html__( 'Tracking code:', 'order-rest-fields' ),
			esc_html( $code ),
			esc_url( order_rest_fields_tracking_url( $code ) ),
			esc_html__( 'Track my order', 'order-rest-fields' )
		);
	}
);

/**
 * The tracking email starts switched off in MultiMail, so its style can be set
 * before anything is sent.
 */
add_filter(
	'wc_multimail_default_disabled_emails',
	static function ( $ids ) {
		$ids[] = 'customer_tracking_code';

		return $ids;
	}
);

/**
 * Sends the email for orders whose code arrived while the email was off.
 * Runs in small batches, a page of orders per scheduled event.
 */
function order_rest_fields_schedule_tracking_backlog() {
	if ( ! wp_next_scheduled( 'order_rest_fields_tracking_backlog', array( 1 ) ) ) {
		wp_schedule_single_event( time() + 5, 'order_rest_fields_tracking_backlog', array( 1 ) );
	}
}

add_action(
	'order_rest_fields_tracking_backlog',
	static function ( $page ) {
		$page   = max( 1, (int) $page );
		$orders = wc_get_orders(
			array(
				'limit'   => 20,
				'paged'   => $page,
				'orderby' => 'date',
				'order'   => 'ASC',
				'status'  => array( 'wc-processing', 'wc-completed', 'wc-on-hold' ),
				'type'    => 'shop_order',
			)
		);

		foreach ( $orders as $order ) {
			if ( '' !== order_rest_fields_get_tracking_code( $order ) ) {
				order_rest_fields_send_tracking_email( $order );
			}
		}

		if ( count( $orders ) === 20 ) {
			wp_schedule_single_event( time() + 30, 'order_rest_fields_tracking_backlog', array( $page + 1 ) );
		}
	}
);

/**
 * Whether the MultiMail settings have the tracking email switched on.
 * Without a saved entry the email counts as off.
 *
 * @param mixed $settings MultiMail settings.
 * @return bool
 */
function order_rest_fields_multimail_tracking_on( $settings ) {
	$row = is_array( $settings ) && isset( $settings['emails']['customer_tracking_code'] ) ? $settings['emails']['customer_tracking_code'] : null;

	return is_array( $row ) && '1' !== (string) ( isset( $row['disabled'] ) ? $row['disabled'] : '' );
}

add_action(
	'update_option_wc_multimail_settings',
	static function ( $old, $new ) {
		if ( ! order_rest_fields_multimail_tracking_on( $old ) && order_rest_fields_multimail_tracking_on( $new ) ) {
			order_rest_fields_schedule_tracking_backlog();
		}
	},
	10,
	2
);

add_action(
	'update_option_woocommerce_customer_tracking_code_settings',
	static function ( $old, $new ) {
		$was = is_array( $old ) && isset( $old['enabled'] ) && 'yes' === $old['enabled'];
		$is  = is_array( $new ) && isset( $new['enabled'] ) && 'yes' === $new['enabled'];
		if ( ! $was && $is ) {
			order_rest_fields_schedule_tracking_backlog();
		}
	},
	10,
	2
);
