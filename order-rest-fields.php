<?php
/**
 * Plugin Name: Order REST Fields
 * Description: Exposes Brazilian checkout fields (CPF, CNPJ, person type, number, neighborhood, cellphone) in the WooCommerce REST API order and customer responses, so ERPs and other integrations can read them. Also turns the Bling tracking code order note into a customer email and a My Account link.
 * Version: 0.3.0
 * Author: Jv Secate
 * Requires at least: 6.0
 * Requires PHP: 8.0
 * Text Domain: order-rest-fields
 * Domain Path: /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ORDER_REST_FIELDS_VERSION', '0.3.0' );
define( 'ORDER_REST_FIELDS_FILE', __FILE__ );

require_once __DIR__ . '/includes/shipping-alias.php';
require_once __DIR__ . '/includes/tracking.php';

/**
 * Fields exposed per address type.
 *
 * Response key => meta key (without the address prefix).
 * Orders read `_{type}_{meta}`; customers read `{type}_{meta}`.
 *
 * @return array{billing: string[], shipping: string[]}
 */
function order_rest_fields_map() {
	$map = array(
		'billing'  => array(
			'number'       => 'number',
			'neighborhood' => 'neighborhood',
			'persontype'   => 'persontype',
			'cpf'          => 'cpf',
			'cnpj'         => 'cnpj',
			'cellphone'    => 'cellphone',
		),
		'shipping' => array(
			'number'       => 'number',
			'neighborhood' => 'neighborhood',
		),
	);

	/**
	 * Filters the fields exposed in REST responses.
	 *
	 * @param array $map Address type => response key => meta key.
	 */
	$map = apply_filters( 'order_rest_fields_map', $map );

	return is_array( $map ) ? $map : array();
}

/**
 * Adds the fields to the address parts of a REST response data array.
 *
 * Values already present in the response are kept.
 *
 * @param array    $data     Response data.
 * @param callable $get_meta Receives the full meta key, returns its value.
 * @return array
 */
function order_rest_fields_apply( array $data, callable $get_meta, $meta_prefix ) {
	foreach ( order_rest_fields_map() as $type => $fields ) {
		if ( ! isset( $data[ $type ] ) || ! is_array( $data[ $type ] ) ) {
			continue;
		}

		foreach ( $fields as $key => $meta ) {
			if ( isset( $data[ $type ][ $key ] ) && '' !== $data[ $type ][ $key ] ) {
				continue;
			}

			$data[ $type ][ $key ] = (string) $get_meta( $meta_prefix . $type . '_' . $meta );
		}
	}

	return $data;
}

add_filter(
	'woocommerce_rest_prepare_shop_order_object',
	function ( $response, $order ) {
		if ( ! $response instanceof WP_REST_Response || ! $order instanceof WC_Order ) {
			return $response;
		}

		$response->set_data(
			order_rest_fields_apply(
				(array) $response->get_data(),
				static function ( $key ) use ( $order ) {
					return $order->get_meta( $key );
				},
				'_'
			)
		);

		return $response;
	},
	20,
	2
);

add_filter(
	'woocommerce_rest_prepare_customer',
	function ( $response, $user ) {
		if ( ! $response instanceof WP_REST_Response || ! $user instanceof WP_User ) {
			return $response;
		}

		$response->set_data(
			order_rest_fields_apply(
				(array) $response->get_data(),
				static function ( $key ) use ( $user ) {
					return get_user_meta( $user->ID, $key, true );
				},
				''
			)
		);

		return $response;
	},
	20,
	2
);
