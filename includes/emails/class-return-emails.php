<?php
/**
 * Email dei resi (WooCommerce > Impostazioni > Email):
 *  - "Richiesta di reso" all'atelier quando la cliente la invia;
 *  - "Aggiornamento del reso" alla cliente a ogni stato (anche la conferma della richiesta).
 *
 * I testi si possono cambiare dalle impostazioni; i template stanno in
 * facile-atelier-woocommerce/templates/emails/ e si possono sovrascrivere dal tema in
 * woocommerce/emails/.
 *
 * @package FacileAtelier\WooCommerce
 */

namespace FacileAtelier\WooCommerce\Emails;

use FacileAtelier\WooCommerce\Returns;

defined( 'ABSPATH' ) || exit;

abstract class ReturnEmail extends \WC_Email {

	protected string $return_status = '';
	protected string $return_message = '';

	protected function setup_order( $order_id ): bool {
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof \WC_Order || ! Returns::get( $order ) ) {
			return false;
		}
		$this->object                         = $order;
		$this->placeholders['{order_number}'] = $order->get_order_number();
		$this->placeholders['{order_date}']   = wc_format_datetime( $order->get_date_created() );
		return true;
	}

	protected function template_args( bool $plain ): array {
		return array(
			'order'              => $this->object,
			'request'            => Returns::get( $this->object ),
			'return_status'      => $this->return_status,
			'return_message'     => $this->return_message,
			'email_heading'      => $this->get_heading(),
			'additional_content' => $this->get_additional_content(),
			'sent_to_admin'      => ! $this->is_customer_email(),
			'plain_text'         => $plain,
			'email'              => $this,
		);
	}

	public function get_content_html() {
		return wc_get_template_html( $this->template_html, $this->template_args( false ), '', $this->template_base );
	}

	public function get_content_plain() {
		return wc_get_template_html( $this->template_plain, $this->template_args( true ), '', $this->template_base );
	}

	protected function send_now(): void {
		if ( $this->is_enabled() && $this->get_recipient() ) {
			$this->send( $this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments() );
		}
	}
}

final class ReturnRequested extends ReturnEmail {

	public function __construct() {
		$this->id             = 'ms_return_requested';
		$this->customer_email = false;
		$this->title          = __( 'Richiesta di reso', 'facile-atelier-woocommerce' );
		$this->description    = __( 'All\'atelier, quando una cliente chiede un reso dal suo account.', 'facile-atelier-woocommerce' );
		$this->template_html  = 'emails/ms-return-requested.php';
		$this->template_plain = 'emails/plain/ms-return-requested.php';
		$this->template_base  = FA_WC_DIR . '/templates/';
		$this->placeholders   = array(
			'{order_number}' => '',
			'{order_date}'   => '',
		);

		add_action( 'ms_shop_return_requested_notification', array( $this, 'trigger' ) );

		parent::__construct();

		$this->recipient = $this->get_option( 'recipient', get_option( 'admin_email' ) );
	}

	public function get_default_subject() {
		return __( '[{site_title}] Richiesta di reso per l\'ordine #{order_number}', 'facile-atelier-woocommerce' );
	}

	public function get_default_heading() {
		return __( 'Richiesta di reso', 'facile-atelier-woocommerce' );
	}

	public function get_default_additional_content() {
		return '';
	}

	/**
	 * @param int $order_id ID ordine.
	 */
	public function trigger( $order_id ): void {
		$this->setup_locale();
		if ( $this->setup_order( $order_id ) ) {
			$this->return_status = 'requested';
			$this->send_now();
		}
		$this->restore_locale();
	}

	public function init_form_fields() {
		parent::init_form_fields();
		$this->form_fields = array_merge(
			array_slice( $this->form_fields, 0, 1, true ),
			array(
				'recipient' => array(
					'title'       => __( 'Destinatari', 'facile-atelier-woocommerce' ),
					'type'        => 'text',
					/* translators: %s: email dell'amministratore */
					'description' => sprintf( __( 'Separati da virgola. Se vuoto: %s.', 'facile-atelier-woocommerce' ), esc_html( get_option( 'admin_email' ) ) ),
					'placeholder' => '',
					'default'     => '',
					'desc_tip'    => true,
				),
			),
			array_slice( $this->form_fields, 1, null, true )
		);
	}
}

final class ReturnStatus extends ReturnEmail {

	public function __construct() {
		$this->id             = 'ms_return_status';
		$this->customer_email = true;
		$this->title          = __( 'Aggiornamento del reso', 'facile-atelier-woocommerce' );
		$this->description    = __( 'Alla cliente, quando invia una richiesta di reso e a ogni cambio di stato (accettato, ricevuto, rimborsato, non accettato).', 'facile-atelier-woocommerce' );
		$this->template_html  = 'emails/ms-return-status.php';
		$this->template_plain = 'emails/plain/ms-return-status.php';
		$this->template_base  = FA_WC_DIR . '/templates/';
		$this->placeholders   = array(
			'{order_number}'  => '',
			'{order_date}'    => '',
			'{return_status}' => '',
		);

		add_action( 'ms_shop_return_status_notification', array( $this, 'trigger' ), 10, 3 );

		parent::__construct();
	}

	public function get_default_subject() {
		return __( 'Il tuo reso per l\'ordine #{order_number}: {return_status}', 'facile-atelier-woocommerce' );
	}

	public function get_default_heading() {
		return __( 'Il tuo reso', 'facile-atelier-woocommerce' );
	}

	public function get_default_additional_content() {
		return __( 'Per qualsiasi domanda rispondi a questa email.', 'facile-atelier-woocommerce' );
	}

	/**
	 * Titolo diverso per ogni stato, se non è stato personalizzato.
	 */
	public function get_heading() {
		if ( '' !== (string) $this->get_option( 'heading', '' ) ) {
			return parent::get_heading();
		}
		$headings = array(
			'requested' => __( 'Abbiamo ricevuto la tua richiesta di reso', 'facile-atelier-woocommerce' ),
			'accepted'  => __( 'Il tuo reso è stato accettato', 'facile-atelier-woocommerce' ),
			'received'  => __( 'Il capo è arrivato in atelier', 'facile-atelier-woocommerce' ),
			'refunded'  => __( 'Il rimborso è stato inviato', 'facile-atelier-woocommerce' ),
			'rejected'  => __( 'Il tuo reso non è stato accettato', 'facile-atelier-woocommerce' ),
		);
		return $this->format_string( $headings[ $this->return_status ] ?? $this->get_default_heading() );
	}

	/**
	 * @param int    $order_id ID ordine.
	 * @param string $status   Nuovo stato.
	 * @param string $message  Messaggio dell'atelier.
	 */
	public function trigger( $order_id, $status = '', $message = '' ): void {
		$this->setup_locale();
		if ( $this->setup_order( $order_id ) ) {
			$this->return_status                   = (string) $status;
			$this->return_message                  = (string) $message;
			$this->recipient                       = $this->object->get_billing_email();
			$this->placeholders['{return_status}'] = mb_strtolower( Returns::status_label( (string) $status ) );
			$this->send_now();
		}
		$this->restore_locale();
	}
}
