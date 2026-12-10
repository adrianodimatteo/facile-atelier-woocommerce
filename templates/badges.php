<?php
/**
 * Badge del capo: pezzo unico, venduto, sconto (Piece::badges(), filtro `ms_shop_badges`).
 *
 * Sostituibile dal tema in facile-atelier-woocommerce/badges.php. Le classi ms-badges e
 * ms-badge--<tipo> sono quelle di sempre: i temi che le stilizzano continuano a funzionare.
 *
 * @package FacileAtelier\WooCommerce
 *
 * @var array $args {
 *     product: WC_Product;
 *     badges:  array<string, string> tipo (unique | sold | discount) => etichetta;
 *     context: string loop (card) | single (scheda) | '' (chiamata diretta del tema).
 * }
 */

defined( 'ABSPATH' ) || exit;

$fa_class = 'ms-badges' . ( '' !== $args['context'] ? ' ms-badges--' . sanitize_html_class( $args['context'] ) : '' );
?>
<ul class="<?php echo esc_attr( $fa_class ); ?>" aria-label="<?php esc_attr_e( 'Caratteristiche del capo', 'facile-atelier-woocommerce' ); ?>"><?php foreach ( $args['badges'] as $fa_type => $fa_label ) : ?><li class="ms-badge ms-badge--<?php echo esc_attr( $fa_type ); ?>"><?php echo esc_html( $fa_label ); ?></li><?php endforeach; ?></ul>
