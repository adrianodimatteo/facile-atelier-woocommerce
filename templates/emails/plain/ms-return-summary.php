<?php
/**
 * Riepilogo della richiesta di reso, solo testo.
 *
 * @package FacileAtelier\WooCommerce
 *
 * @var WC_Order $order
 * @var array    $request
 * @var bool     $sent_to_admin
 */

use FacileAtelier\WooCommerce\Returns;

defined( 'ABSPATH' ) || exit;

$ms_items = $order->get_items();
echo esc_html__( 'Capi', 'facile-atelier-woocommerce' ) . ":\n";
foreach ( (array) $request['items'] as $ms_item_id => $ms_qty ) {
	if ( isset( $ms_items[ $ms_item_id ] ) ) {
		$ms_product = $ms_items[ $ms_item_id ]->get_product();
		$ms_sku     = $sent_to_admin && $ms_product ? $ms_product->get_sku() : '';
		echo '- ' . esc_html( $ms_items[ $ms_item_id ]->get_name() . ( $ms_sku ? ' (' . $ms_sku . ')' : '' ) . ( $ms_qty > 1 ? ' × ' . $ms_qty : '' ) ) . "\n";
	}
}
echo esc_html__( 'Motivo', 'facile-atelier-woocommerce' ) . ': ' . esc_html( Returns::reasons()[ $request['reason'] ] ?? __( 'Non indicato', 'facile-atelier-woocommerce' ) ) . "\n";
if ( '' !== (string) $request['note'] ) {
	echo esc_html__( 'Nota', 'facile-atelier-woocommerce' ) . ': ' . esc_html( $request['note'] ) . "\n";
}
echo esc_html__( 'Riconsegna', 'facile-atelier-woocommerce' ) . ': ' . esc_html( Returns::methods()[ $request['method'] ]['label'] ?? $request['method'] ) . "\n";
