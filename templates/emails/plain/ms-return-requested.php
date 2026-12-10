<?php
/**
 * Email all'atelier, solo testo: nuova richiesta di reso.
 *
 * @package FacileAtelier\WooCommerce
 *
 * @var WC_Order $order
 * @var array    $request
 * @var string   $email_heading
 * @var string   $additional_content
 * @var bool     $sent_to_admin
 * @var bool     $plain_text
 * @var WC_Email $email
 */

defined( 'ABSPATH' ) || exit;

echo '= ' . esc_html( wp_strip_all_tags( $email_heading ) ) . " =\n\n";
printf(
	/* translators: 1: nome della cliente, 2: numero d'ordine */
	esc_html__( '%1$s ha chiesto il reso di uno o più capi dell\'ordine #%2$s.', 'facile-atelier-woocommerce' ),
	esc_html( $order->get_formatted_billing_full_name() ),
	esc_html( $order->get_order_number() )
);
echo "\n\n";
require __DIR__ . '/ms-return-summary.php';
echo "\n" . esc_html__( 'Apri l\'ordine per accettare o rifiutare il reso dal riquadro "Reso":', 'facile-atelier-woocommerce' ) . "\n" . esc_url_raw( $order->get_edit_order_url() ) . "\n\n";
if ( $additional_content ) {
	echo esc_html( wp_strip_all_tags( wptexturize( $additional_content ) ) ) . "\n\n";
}
echo wp_kses_post( apply_filters( 'woocommerce_email_footer_text', get_option( 'woocommerce_email_footer_text' ) ) );
