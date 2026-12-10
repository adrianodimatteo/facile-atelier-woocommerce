<?php
/**
 * Condizione del capo (meta `facile_condition`), mostrata così come la scrive l'atelier.
 *
 * Sostituibile dal tema in facile-atelier-woocommerce/single/condition.php.
 *
 * @package FacileAtelier\WooCommerce
 *
 * @var array $args { product: WC_Product; data: array Piece::data() }
 */

defined( 'ABSPATH' ) || exit;
?>
<p class="facile-condition">
	<span class="facile-condition__label"><?php esc_html_e( 'Condizione', 'facile-atelier-woocommerce' ); ?></span>
	<span class="facile-condition__value"><?php echo esc_html( $args['data']['condition'] ); ?></span>
</p>
