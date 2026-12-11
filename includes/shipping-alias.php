<?php
/**
 * Distinct logistics alias per shipping service in order REST responses.
 *
 * ERPs such as Bling map the shipping service from `shipping_lines[].method_id`.
 * WooCommerce repeats the same method_id for every service of a shipping plugin
 * (the id identifies the method class, not the service), so the ERP cannot tell
 * SEDEX from PAC. This replaces method_id with an alias built from the service
 * title, e.g. "Correios - SEDEX (3 dias úteis)" becomes "WC_CORREIOS_SEDEX".
 * The original value is kept in `method_id_original`.
 *
 * Because order webhooks are built from the REST response, the alias reaches
 * both the webhook payload and the REST API.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Method ids that are left untouched (one service per method).
 *
 * @return string[]
 */
function order_rest_fields_alias_skip_methods() {
	$skip = apply_filters( 'order_rest_fields_shipping_alias_skip', array( 'flat_rate', 'free_shipping', 'local_pickup' ) );

	return is_array( $skip ) ? $skip : array();
}

/**
 * Builds the alias for a shipping line.
 *
 * Returns an empty string when the line must keep its method_id.
 *
 * @param string $method_id    Original method id.
 * @param string $method_title Service title as shown at checkout.
 * @return string
 */
function order_rest_fields_shipping_alias( $method_id, $method_title ) {
	if ( '' === $method_id || in_array( $method_id, order_rest_fields_alias_skip_methods(), true ) ) {
		return '';
	}

	// Drop trailing details such as "(3 dias úteis)" or "(R$ 12,73)".
	$title = trim( preg_replace( '/\s*\([^)]*\)\s*$/u', '', (string) $method_title ) );
	if ( '' === $title ) {
		return '';
	}

	$slug = strtoupper( trim( preg_replace( '/[^A-Za-z0-9]+/', '_', remove_accents( $title ) ), '_' ) );
	if ( '' === $slug ) {
		return '';
	}

	$alias = 'WC_' . $slug;

	/**
	 * Filters the alias sent as method_id.
	 *
	 * @param string $alias        Alias, e.g. WC_CORREIOS_SEDEX.
	 * @param string $method_id    Original method id.
	 * @param string $method_title Service title.
	 */
	return (string) apply_filters( 'order_rest_fields_shipping_alias', $alias, $method_id, $method_title );
}

add_filter(
	'woocommerce_rest_prepare_shop_order_object',
	function ( $response, $order ) {
		if ( ! $response instanceof WP_REST_Response || ! $order instanceof WC_Order ) {
			return $response;
		}

		$data = (array) $response->get_data();
		if ( empty( $data['shipping_lines'] ) || ! is_array( $data['shipping_lines'] ) ) {
			return $response;
		}

		foreach ( $data['shipping_lines'] as $i => $line ) {
			if ( ! is_array( $line ) ) {
				continue;
			}

			$alias = order_rest_fields_shipping_alias(
				isset( $line['method_id'] ) ? (string) $line['method_id'] : '',
				isset( $line['method_title'] ) ? (string) $line['method_title'] : ''
			);
			if ( '' === $alias ) {
				continue;
			}

			$data['shipping_lines'][ $i ]['method_id_original'] = $line['method_id'];
			$data['shipping_lines'][ $i ]['method_id']          = $alias;
		}

		$response->set_data( $data );

		return $response;
	},
	30,
	2
);
