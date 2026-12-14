<?php
/**
 * Customer email with the tracking code.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Order_Rest_Fields_Tracking_Email extends WC_Email {

	/** @var string */
	public $tracking_code = '';

	/** @var string */
	public $tracking_url = '';

	public function __construct() {
		$this->id             = 'customer_tracking_code';
		$this->customer_email = true;
		$this->title          = __( 'Tracking code', 'order-rest-fields' );
		$this->description    = __( 'Sent to the customer when the tracking code is added to the order.', 'order-rest-fields' );
		$this->template_html  = 'emails/customer-tracking-code.php';
		$this->template_plain = 'emails/plain/customer-tracking-code.php';
		$this->template_base  = plugin_dir_path( ORDER_REST_FIELDS_FILE ) . 'templates/';
		$this->placeholders   = array(
			'{order_date}'   => '',
			'{order_number}' => '',
		);

		parent::__construct();

		$this->enabled = $this->multimail_state() ? 'yes' : 'no';
	}

	/**
	 * Whether the email is on. MultiMail decides when it is active, otherwise the
	 * WooCommerce setting does. Off by default in both.
	 *
	 * @return bool
	 */
	private function multimail_state() {
		if ( function_exists( 'wc_multimail_get_override' ) ) {
			$override = wc_multimail_get_override( $this->id );

			return '1' !== (string) $override['disabled'];
		}

		return 'yes' === $this->get_option( 'enabled', 'no' );
	}

	public function init_form_fields() {
		parent::init_form_fields();

		if ( isset( $this->form_fields['enabled'] ) ) {
			$this->form_fields['enabled']['default'] = 'no';
		}
	}

	public function get_default_subject() {
		return __( 'Your order #{order_number} is on its way', 'order-rest-fields' );
	}

	public function get_default_heading() {
		return __( 'Track your order', 'order-rest-fields' );
	}

	public function get_default_additional_content() {
		return '';
	}

	/**
	 * @param int           $order_id Order id.
	 * @param WC_Order|bool $order    Order.
	 */
	public function trigger( $order_id, $order = false ) {
		$this->setup_locale();

		if ( $order_id && ! is_a( $order, 'WC_Order' ) ) {
			$order = wc_get_order( $order_id );
		}

		if ( is_a( $order, 'WC_Order' ) ) {
			$this->object                         = $order;
			$this->recipient                      = $order->get_billing_email();
			$this->tracking_code                  = order_rest_fields_get_tracking_code( $order );
			$this->tracking_url                   = order_rest_fields_tracking_url( $this->tracking_code );
			$this->placeholders['{order_date}']   = wc_format_datetime( $order->get_date_created() );
			$this->placeholders['{order_number}'] = $order->get_order_number();
		}

		if (
			$this->is_enabled()
			&& $this->get_recipient()
			&& '' !== $this->tracking_code
			&& $this->tracking_code !== (string) $order->get_meta( ORDER_REST_FIELDS_TRACKING_SENT )
		) {
			$sent = $this->send( $this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments() );

			if ( $sent ) {
				$order->update_meta_data( ORDER_REST_FIELDS_TRACKING_SENT, $this->tracking_code );
				$order->save_meta_data();
			}
		}

		$this->restore_locale();
	}

	public function get_content_html() {
		return wc_get_template_html(
			$this->template_html,
			$this->template_args( false ),
			'',
			$this->template_base
		);
	}

	public function get_content_plain() {
		return wc_get_template_html(
			$this->template_plain,
			$this->template_args( true ),
			'',
			$this->template_base
		);
	}

	private function template_args( $plain_text ) {
		return array(
			'order'              => $this->object,
			'email_heading'      => $this->get_heading(),
			'additional_content' => $this->get_additional_content(),
			'tracking_code'      => $this->tracking_code,
			'tracking_url'       => $this->tracking_url,
			'sent_to_admin'      => false,
			'plain_text'         => $plain_text,
			'email'              => $this,
		);
	}
}
