<?php
/**
 * Customer tracking code email (plain text).
 */

defined( 'ABSPATH' ) || exit;

echo '= ' . esc_html( wp_strip_all_tags( $email_heading ) ) . " =\n\n";

/* translators: %s: customer first name */
echo sprintf( esc_html__( 'Hi %s,', 'order-rest-fields' ), esc_html( $order->get_billing_first_name() ) ) . "\n\n";
/* translators: %s: order number */
echo sprintf( esc_html__( 'Your order #%s has been shipped. Use the code below to follow the delivery.', 'order-rest-fields' ), esc_html( $order->get_order_number() ) ) . "\n\n";
echo esc_html__( 'Tracking code:', 'order-rest-fields' ) . ' ' . esc_html( $tracking_code ) . "\n";
echo esc_url_raw( $tracking_url ) . "\n\n";

if ( $additional_content ) {
	echo esc_html( wp_strip_all_tags( wptexturize( $additional_content ) ) ) . "\n\n";
}

echo wp_kses_post( apply_filters( 'woocommerce_email_footer_text', get_option( 'woocommerce_email_footer_text' ) ) );
