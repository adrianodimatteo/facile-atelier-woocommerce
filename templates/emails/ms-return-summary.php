<?php
/**
 * Riepilogo della richiesta di reso (parte comune delle email HTML).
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
$ms_rows  = array();
foreach ( (array) $request['items'] as $ms_item_id => $ms_qty ) {
	if ( isset( $ms_items[ $ms_item_id ] ) ) {
		$ms_product = $ms_items[ $ms_item_id ]->get_product();
		$ms_sku     = $sent_to_admin && $ms_product ? $ms_product->get_sku() : '';
		$ms_rows[]  = $ms_items[ $ms_item_id ]->get_name() . ( $ms_sku ? ' (' . $ms_sku . ')' : '' ) . ( $ms_qty > 1 ? ' × ' . $ms_qty : '' );
	}
}
?>
<table class="td" cellspacing="0" cellpadding="6" border="1" style="width:100%;margin-bottom:24px" role="presentation">
	<tbody>
		<tr>
			<th class="td" scope="row" style="text-align:left;width:35%"><?php esc_html_e( 'Ordine', 'facile-atelier-woocommerce' ); ?></th>
			<td class="td" style="text-align:left">#<?php echo esc_html( $order->get_order_number() ); ?></td>
		</tr>
		<tr>
			<th class="td" scope="row" style="text-align:left"><?php esc_html_e( 'Capi', 'facile-atelier-woocommerce' ); ?></th>
			<td class="td" style="text-align:left"><?php echo wp_kses_post( implode( '<br>', array_map( 'esc_html', $ms_rows ) ) ); ?></td>
		</tr>
		<tr>
			<th class="td" scope="row" style="text-align:left"><?php esc_html_e( 'Motivo', 'facile-atelier-woocommerce' ); ?></th>
			<td class="td" style="text-align:left"><?php echo esc_html( Returns::reasons()[ $request['reason'] ] ?? __( 'Non indicato', 'facile-atelier-woocommerce' ) ); ?></td>
		</tr>
		<?php if ( '' !== (string) $request['note'] ) : ?>
			<tr>
				<th class="td" scope="row" style="text-align:left"><?php esc_html_e( 'Nota', 'facile-atelier-woocommerce' ); ?></th>
				<td class="td" style="text-align:left"><?php echo nl2br( esc_html( $request['note'] ) ); ?></td>
			</tr>
		<?php endif; ?>
		<tr>
			<th class="td" scope="row" style="text-align:left"><?php esc_html_e( 'Riconsegna', 'facile-atelier-woocommerce' ); ?></th>
			<td class="td" style="text-align:left"><?php echo esc_html( Returns::methods()[ $request['method'] ]['label'] ?? $request['method'] ); ?></td>
		</tr>
	</tbody>
</table>
