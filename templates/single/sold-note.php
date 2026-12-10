<?php
/**
 * Scheda di un capo venduto (ancora pubblicato): lo dice e porta agli altri capi della sua categoria.
 *
 * Sostituibile dal tema in facile-atelier-woocommerce/single/sold-note.php.
 *
 * @package FacileAtelier\WooCommerce
 *
 * @var array $args {
 *     product:  WC_Product;
 *     data:     array Piece::data();
 *     category: WP_Term|null La categoria dello Shop più specifica del capo.
 * }
 */

defined( 'ABSPATH' ) || exit;

$fa_category = $args['category'] ?? null;
$fa_link     = $fa_category instanceof WP_Term ? get_term_link( $fa_category ) : '';
?>
<p class="facile-sold-note" role="status">
	<?php esc_html_e( 'Questo pezzo unico è stato venduto.', 'facile-atelier-woocommerce' ); ?>
	<?php if ( $fa_link && ! is_wp_error( $fa_link ) ) : ?>
		<a href="<?php echo esc_url( $fa_link ); ?>">
			<?php
			/* translators: %s: nome della categoria */
			printf( esc_html__( 'Guarda gli altri capi di %s', 'facile-atelier-woocommerce' ), esc_html( $fa_category->name ) );
			?>
		</a>
	<?php endif; ?>
</p>
