<?php
/**
 * Email all'atelier: nuova richiesta di reso.
 *
 * Si può sovrascrivere dal tema in woocommerce/emails/ms-return-requested.php.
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

do_action( 'woocommerce_email_header', $email_heading, $email );
?>
<p>
	<?php
	printf(
		/* translators: 1: nome della cliente, 2: numero d'ordine */
		esc_html__( '%1$s ha chiesto il reso di uno o più capi dell\'ordine #%2$s.', 'facile-atelier-woocommerce' ),
		esc_html( $order->get_formatted_billing_full_name() ),
		esc_html( $order->get_order_number() )
	);
	?>
</p>
<?php
wc_get_template( 'emails/ms-return-summary.php', compact( 'order', 'request', 'sent_to_admin' ), '', FA_WC_DIR . '/templates/' );
?>
<p>
	<?php esc_html_e( 'Apri l\'ordine per accettare o rifiutare il reso dal riquadro "Reso". Il rimborso si fa con il pulsante "Rimborso" sotto gli articoli.', 'facile-atelier-woocommerce' ); ?>
	<br><a href="<?php echo esc_url( $order->get_edit_order_url() ); ?>"><?php esc_html_e( 'Apri l\'ordine', 'facile-atelier-woocommerce' ); ?></a>
</p>
<?php
do_action( 'woocommerce_email_customer_details', $order, $sent_to_admin, $plain_text, $email );

if ( $additional_content ) {
	echo wp_kses_post( wpautop( wptexturize( $additional_content ) ) );
}

do_action( 'woocommerce_email_footer', $email );
