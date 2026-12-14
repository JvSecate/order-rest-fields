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

When the shipping item has the `me_service_id` meta (Melhor Envio quote plugin), `method_id` is the legacy id of that service instead:

| me_service_id | method_id |
| --- | --- |
| 1 | `melhorenvio_correios_pac` |
| 2 | `melhorenvio_correios_sedex` |
| 3 | `melhorenvio_jadlog_package` |
| 22 | `melhorenvio_buslog_rodoviario` |
| 31 | `melhorenvio_loggi_express` |
| 33 | `melhorenvio_jet_standard` |
| 35 | `melhorenvio_totalexpress_standard` |

Any other service id becomes `melhor_envio_<me_service_id>` (for example `melhor_envio_36`). Without `me_service_id`, the title-based alias is used.

In Bling, add the alias as an ID Logístico on the matching service (Central de Extensões > Minhas instalações > logistics integration > Serviços de Entrega > Ver Detalhes > IDs adicionados).

Filters: `order_rest_fields_shipping_alias_skip` (method ids left unchanged), `order_rest_fields_shipping_alias_map` (me_service_id to method_id map) and `order_rest_fields_shipping_alias` (change the final alias).

## Tracking code

Bling writes the tracking code back to the order as a note like `Rastreamento: IME-6121526280220`. When that note is added the plugin:

- saves the code on the order (`_tracking_code`);
- sends the customer the "Tracking code" email once per code, with a button to the Melhor Envio tracking page (`https://melhorrastreio.com.br/rastreio/<code>`);
- adds a "Track" button to Minha Conta > Pedidos and the code with a button to the order page.

The email is a WooCommerce email (WooCommerce > Settings > Emails) and is listed in MultiMail, with the placeholders `{tracking_code}` and `{tracking_url}`. The email starts switched off, so its style can be set first. Switch it on in MultiMail ("Send this email") or in WooCommerce > Settings > Emails when MultiMail is not active. Turning it on also sends it for earlier orders that already have a tracking code, 20 orders every 30 seconds. The generic customer note email is not used. Orders whose note arrived before the plugin was active get the My Account link but no email.

Filter: `order_rest_fields_tracking_url` changes the tracking page address.

## Filter

- `order_rest_fields_map`: change which fields are exposed. Format: `array( 'billing' => array( 'response_key' => 'meta_suffix' ) )`.

## Requirements

WordPress 6.0, PHP 8.0, WooCommerce.
