<?php
/**
 * Email alla cliente, solo testo: stato del suo reso.
 *
 * @package FacileAtelier\WooCommerce
 *
 * @var WC_Order $order
 * @var array    $request
 * @var string   $return_status
 * @var string   $return_message
 * @var string   $email_heading
 * @var string   $additional_content
 * @var bool     $sent_to_admin
 * @var bool     $plain_text
 * @var WC_Email $email
 */

use FacileAtelier\WooCommerce\Returns;

defined( 'ABSPATH' ) || exit;

$ms_method = Returns::methods()[ $request['method'] ] ?? null;

echo '= ' . esc_html( wp_strip_all_tags( $email_heading ) ) . " =\n\n";
printf(
	/* translators: 1: numero d'ordine, 2: stato del reso */
	esc_html__( 'Il reso dell\'ordine #%1$s ora è: %2$s.', 'facile-atelier-woocommerce' ),
	esc_html( $order->get_order_number() ),
	esc_html( Returns::status_label( $return_status ) )
);
echo "\n" . esc_html( Returns::statuses()[ $return_status ]['text'] ?? '' ) . "\n\n";
if ( '' !== $return_message ) {
	echo esc_html__( 'Messaggio dell\'atelier', 'facile-atelier-woocommerce' ) . ":\n" . esc_html( $return_message ) . "\n\n";
}
if ( 'accepted' === $return_status && $ms_method ) {
	echo esc_html( $ms_method['label'] ) . "\n" . esc_html( $ms_method['text'] ) . "\n\n";
}
require __DIR__ . '/ms-return-summary.php';
if ( $order->get_customer_id() ) {
	echo "\n" . esc_html__( 'Segui il reso dal tuo account:', 'facile-atelier-woocommerce' ) . ' ' . esc_url_raw( $order->get_view_order_url() ) . "\n";
}
if ( $additional_content ) {
	echo "\n" . esc_html( wp_strip_all_tags( wptexturize( $additional_content ) ) ) . "\n";
}
echo "\n" . wp_kses_post( apply_filters( 'woocommerce_email_footer_text', get_option( 'woocommerce_email_footer_text' ) ) );
