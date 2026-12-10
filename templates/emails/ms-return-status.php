<?php
/**
 * Email alla cliente: stato del suo reso.
 *
 * Si può sovrascrivere dal tema in woocommerce/emails/ms-return-status.php.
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

$ms_statuses = Returns::statuses();
$ms_method   = Returns::methods()[ $request['method'] ] ?? null;

do_action( 'woocommerce_email_header', $email_heading, $email );
?>
<p>
	<?php
	if ( $order->get_billing_first_name() ) {
		/* translators: %s: nome della cliente */
		printf( esc_html__( 'Ciao %s,', 'facile-atelier-woocommerce' ), esc_html( $order->get_billing_first_name() ) );
	} else {
		esc_html_e( 'Ciao,', 'facile-atelier-woocommerce' );
	}
	?>
</p>
<p>
	<?php
	printf(
		/* translators: 1: numero d'ordine, 2: stato del reso */
		esc_html__( 'il reso dell\'ordine #%1$s ora è: %2$s.', 'facile-atelier-woocommerce' ),
		esc_html( $order->get_order_number() ),
		'<strong>' . esc_html( Returns::status_label( $return_status ) ) . '</strong>' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	);
	?>
</p>
<p><?php echo esc_html( $ms_statuses[ $return_status ]['text'] ?? '' ); ?></p>

<?php if ( '' !== $return_message ) : ?>
	<p><strong><?php esc_html_e( 'Messaggio dell\'atelier', 'facile-atelier-woocommerce' ); ?></strong></p>
	<?php echo wp_kses_post( wpautop( esc_html( $return_message ) ) ); ?>
<?php endif; ?>

<?php if ( 'accepted' === $return_status && $ms_method ) : ?>
	<p><strong><?php echo esc_html( $ms_method['label'] ); ?></strong><br><?php echo esc_html( $ms_method['text'] ); ?></p>
<?php endif; ?>

<?php
wc_get_template( 'emails/ms-return-summary.php', compact( 'order', 'request', 'sent_to_admin' ), '', FA_WC_DIR . '/templates/' );

if ( $order->get_customer_id() ) {
	printf(
		'<p><a href="%s">%s</a></p>',
		esc_url( $order->get_view_order_url() . '#reso' ),
		esc_html__( 'Segui il reso dal tuo account', 'facile-atelier-woocommerce' )
	);
}

if ( $additional_content ) {
	echo wp_kses_post( wpautop( wptexturize( $additional_content ) ) );
}

do_action( 'woocommerce_email_footer', $email );
