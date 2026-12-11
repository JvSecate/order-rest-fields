# Order REST Fields

Exposes Brazilian checkout fields in the WooCommerce REST API, so ERPs and integrations can read them.

WooCommerce returns only its standard address fields. Fields added by checkout plugins are stored as protected meta (`_billing_cpf`, ...) and are left out of the API response. This plugin adds them.

## Fields

Orders (`/wc/v3/orders`, also used by order webhooks):

- `billing.number`, `billing.neighborhood`, `billing.persontype`, `billing.cpf`, `billing.cnpj`, `billing.cellphone`
- `shipping.number`, `shipping.neighborhood`

Customers (`/wc/v3/customers`) get the same keys, read from user meta.

Values come from the meta saved by the checkout plugin (`_billing_number`, `_billing_neighborhood`, `_billing_persontype`, `_billing_cpf`, `_billing_cnpj`, `_billing_cellphone`, `_shipping_number`, `_shipping_neighborhood`). A value already in the response is not overwritten.

## Shipping service alias

Bling maps the shipping service from `shipping_lines[].method_id`. WooCommerce repeats one method_id for every service of a shipping plugin, so SEDEX and PAC look the same. This plugin replaces `method_id` in order responses (REST and webhooks) with an alias built from the service title: "Correios - SEDEX (3 dias úteis)" becomes `WC_CORREIOS_SEDEX`. The original value stays in `method_id_original`. `flat_rate`, `free_shipping` and `local_pickup` are not changed.

In Bling, add the alias as an ID Logístico on the matching service (Central de Extensões > Minhas instalações > logistics integration > Serviços de Entrega > Ver Detalhes > IDs adicionados).

Filters: `order_rest_fields_shipping_alias_skip` (method ids left unchanged) and `order_rest_fields_shipping_alias` (change the alias).

## Filter

- `order_rest_fields_map`: change which fields are exposed. Format: `array( 'billing' => array( 'response_key' => 'meta_suffix' ) )`.

## Requirements

WordPress 6.0, PHP 8.0, WooCommerce.
