<?php
/**
 * Customer tracking code email (HTML).
 *
 * @var WC_Order $order
 * @var string   $email_heading
 * @var string   $additional_content
 * @var string   $tracking_code
 * @var string   $tracking_url
 * @var WC_Email $email
 */

defined( 'ABSPATH' ) || exit;

do_action( 'woocommerce_email_header', $email_heading, $email );
?>

<p><?php printf( esc_html__( 'Hi %s,', 'order-rest-fields' ), esc_html( $order->get_billing_first_name() ) ); ?></p>
<p><?php printf( esc_html__( 'Your order #%s has been shipped. Use the code below to follow the delivery.', 'order-rest-fields' ), esc_html( $order->get_order_number() ) ); ?></p>
<p><strong><?php esc_html_e( 'Tracking code:', 'order-rest-fields' ); ?></strong> <?php echo esc_html( $tracking_code ); ?></p>
<p><a class="button" href="<?php echo esc_url( $tracking_url ); ?>" style="display:inline-block;padding:12px 24px;background:#000;color:#fff;text-decoration:none;border-radius:4px;"><?php esc_html_e( 'Track my order', 'order-rest-fields' ); ?></a></p>

<?php
do_action( 'woocommerce_email_order_details', $order, false, false, $email );

if ( $additional_content ) {
	echo wp_kses_post( wpautop( wptexturize( $additional_content ) ) );
}

do_action( 'woocommerce_email_footer', $email );
