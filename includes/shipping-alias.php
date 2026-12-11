<?php
/**
 * Distinct logistics alias per shipping service in order REST responses.
 *
 * ERPs such as Bling map the shipping service from `shipping_lines[].method_id`.
 * WooCommerce repeats the same method_id for every service of a shipping plugin
 * (the id identifies the method class, not the service), so the ERP cannot tell
 * SEDEX from PAC. This replaces method_id with an alias built from the service
 * title, e.g. "Correios - SEDEX (3 dias úteis)" becomes "WC_CORREIOS_SEDEX".
 * When the line carries the Melhor Envio `me_service_id` meta, the legacy id of
 * that service is used instead (see order_rest_fields_service_alias_map()).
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
 * Legacy method ids per Melhor Envio service id (meta `me_service_id`).
 *
 * @return array<int|string,string>
 */
function order_rest_fields_service_alias_map() {
	$map = apply_filters(
		'order_rest_fields_shipping_alias_map',
		array(
			1  => 'melhorenvio_correios_pac',
			2  => 'melhorenvio_correios_sedex',
			3  => 'melhorenvio_jadlog_package',
			22 => 'melhorenvio_buslog_rodoviario',
			31 => 'melhorenvio_loggi_express',
			33 => 'melhorenvio_jet_standard',
			35 => 'melhorenvio_totalexpress_standard',
		)
	);

	return is_array( $map ) ? $map : array();
}

/**
 * Reads the service id from the meta_data of a REST shipping line.
 *
 * @param array $line Shipping line.
 * @return string
 */
function order_rest_fields_line_service_id( $line ) {
	if ( empty( $line['meta_data'] ) || ! is_array( $line['meta_data'] ) ) {
		return '';
	}

	foreach ( $line['meta_data'] as $meta ) {
		$meta = is_object( $meta ) && method_exists( $meta, 'get_data' ) ? $meta->get_data() : (array) $meta;
		if ( isset( $meta['key'] ) && 'me_service_id' === $meta['key'] && is_scalar( $meta['value'] ) ) {
			return trim( (string) $meta['value'] );
		}
	}

	return '';
}

/**
 * Builds the alias for a shipping line.
 *
 * Returns an empty string when the line must keep its method_id.
 *
 * @param string $method_id    Original method id.
 * @param string $method_title Service title as shown at checkout.
 * @param string $service_id   Optional service id (meta `me_service_id`).
 * @return string
 */
function order_rest_fields_shipping_alias( $method_id, $method_title, $service_id = '' ) {
	if ( '' === $method_id || in_array( $method_id, order_rest_fields_alias_skip_methods(), true ) ) {
		return '';
	}

	if ( '' !== (string) $service_id ) {
		$map   = order_rest_fields_service_alias_map();
		$alias = isset( $map[ $service_id ] ) ? (string) $map[ $service_id ] : 'melhor_envio_' . $service_id;

		/** This filter is documented below. */
		return (string) apply_filters( 'order_rest_fields_shipping_alias', $alias, $method_id, $method_title );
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
				isset( $line['method_title'] ) ? (string) $line['method_title'] : '',
				order_rest_fields_line_service_id( $line )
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
