<?php
/**
 * Imperfezioni dichiarate del capo (art. 130 c. 4 Codice del consumo): la cliente le legge qui e
 * le accetta con una casella separata nel checkout (class-defects.php).
 *
 * Sostituibile dal tema in facile-atelier-woocommerce/single/defects.php: il testo va mostrato
 * per intero, senza riassumerlo.
 *
 * @package FacileAtelier\WooCommerce
 *
 * @var array $args { product: WC_Product; data: array Piece::data(); text: string Testo delle imperfezioni }
 */

defined( 'ABSPATH' ) || exit;
?>
<section class="facile-defects" aria-labelledby="facile-defects-title">
	<h2 class="facile-defects__title" id="facile-defects-title"><?php esc_html_e( 'Imperfezioni dichiarate', 'facile-atelier-woocommerce' ); ?></h2>
	<p class="facile-defects__text"><?php echo nl2br( esc_html( $args['text'] ) ); ?></p>
	<p class="facile-defects__note"><?php esc_html_e( 'Il prezzo ne tiene conto. Prima di pagare ti chiediamo di accettarle.', 'facile-atelier-woocommerce' ); ?></p>
</section>
