<?php
/**
 * Contratto degli ordini con Facile Atelier: il campo `ms_shop` nella REST di WooCommerce.
 *
 * Il gestionale legge gli ordini da `wc/v3/orders` e dai webhook «Ordine creato» / «Ordine aggiornato»
 * (stesso corpo della REST). Qui riceve, in un oggetto stabile e versionato, quello che il plugin aggiunge
 * all'ordine e che altrimenti starebbe in meta grezze dal formato interno: consegna o ritiro (e in quale
 * sede), dati per la fattura, reso, imperfezioni accettate. Il gestionale scrive solo lo stato del reso:
 * `PUT wc/v3/orders/<id>` con `{"ms_shop":{"return":{"status":"received","message":"..."}}}`, che passa da
 * `Returns::set_status()` (nota d'ordine ed email alla cliente, come dall'amministrazione).
 *
 * Un cambio di stato del reso salva l'ordine, quindi parte anche il webhook «Ordine aggiornato».
 *
 * @package FacileAtelier\WooCommerce
 */

namespace FacileAtelier\WooCommerce;

defined( 'ABSPATH' ) || exit;

final class ChannelApi {

	public const FIELD   = 'ms_shop';
	public const VERSION = 1;

	/**
	 * Stati del reso che il gestionale può impostare. `requested` nasce solo dalla cliente, `refunded` solo
	 * da un rimborso vero in WooCommerce (`Returns::on_refund()`): l'email «rimborso inviato» non deve partire
	 * senza denaro restituito.
	 */
	private const WRITABLE_RETURN_STATUSES = array( 'accepted', 'received', 'rejected' );

	/**
	 * Il reso va solo avanti: da ogni stato, quelli raggiungibili. Una richiesta che porterebbe indietro
	 * (per esempio «Capo rientrato» dopo un rimborso già fatto) non cambia niente e non è un errore.
	 */
	private const FORWARD = array(
		'requested' => array( 'accepted', 'received', 'rejected' ),
		'accepted'  => array( 'received', 'rejected' ),
		'received'  => array( 'rejected' ),
		'refunded'  => array(),
		'rejected'  => array(),
	);

	public static function init(): void {
		add_action( 'rest_api_init', array( self::class, 'register_field' ) );
		// WooCommerce ignora gli errori dei campi aggiuntivi (update_callback): si valida prima del salvataggio.
		add_filter( 'woocommerce_rest_pre_insert_shop_order_object', array( self::class, 'validate_request' ), 10, 2 );
	}

	public static function register_field(): void {
		register_rest_field(
			'shop_order',
			self::FIELD,
			array(
				'get_callback'    => array( self::class, 'get_value' ),
				'update_callback' => array( self::class, 'update_value' ),
				'schema'          => array(
					'description' => __( 'Dati del connettore Facile Atelier per il gestionale: consegna, fattura, reso, imperfezioni.', 'facile-atelier-woocommerce' ),
					'type'        => 'object',
					'context'     => array( 'view', 'edit' ),
				),
			)
		);
	}

	/**
	 * @param array $data Risposta REST dell'ordine (serve l'id).
	 */
	public static function get_value( $data ): ?array {
		$order = wc_get_order( (int) ( $data['id'] ?? 0 ) );
		return $order instanceof \WC_Order ? self::describe( $order ) : null;
	}

	/**
	 * Oggetto `ms_shop` di un ordine.
	 */
	public static function describe( \WC_Order $order ): array {
		// Etichette nella lingua del sito, non in quella dell'utente della chiave REST.
		$switched = switch_to_locale( get_locale() );
		$data     = array(
			'version'          => self::VERSION,
			'fulfillment'      => self::fulfillment( $order ),
			'invoice'          => self::invoice( $order ),
			'return'           => self::return_data( $order ),
			'defects_accepted' => self::defects( $order ),
		);
		if ( $switched ) {
			restore_previous_locale();
		}
		return $data;
	}

	/**
	 * Consegna: spedizione, ritiro in una sede (blocco «Ritiro in negozio» di WooCommerce) o niente.
	 */
	private static function fulfillment( \WC_Order $order ): array {
		$methods = $order->get_shipping_methods();
		$method  = $methods ? reset( $methods ) : null;
		if ( ! $method instanceof \WC_Order_Item_Shipping ) {
			return array(
				'type'            => 'none',
				'method_id'       => '',
				'method_title'    => '',
				'pickup_location' => null,
				'pickup_address'  => null,
			);
		}

		$id     = (string) $method->get_method_id();
		$pickup = in_array( $id, array( 'pickup_location', 'local_pickup' ), true );

		return array(
			'type'            => $pickup ? 'pickup' : 'shipping',
			'method_id'       => $id,
			'method_title'    => (string) $method->get_method_title(),
			'pickup_location' => $pickup ? ( (string) $method->get_meta( 'pickup_location' ) ?: null ) : null,
			'pickup_address'  => $pickup ? ( (string) $method->get_meta( 'pickup_address' ) ?: null ) : null,
		);
	}

	/**
	 * Dati per la fattura dai campi del checkout a blocchi (sezione «altro» dell'ordine).
	 */
	private static function invoice( \WC_Order $order ): array {
		$read = fn( string $field ) => trim( (string) $order->get_meta( '_wc_other/' . $field ) );

		$data = array(
			'tax_code'   => strtoupper( $read( InvoiceFields::id( InvoiceFields::CF ) ) ),
			'vat_number' => $read( InvoiceFields::id( InvoiceFields::PIVA ) ),
			'pec'        => strtolower( $read( InvoiceFields::id( InvoiceFields::PEC ) ) ),
			'sdi'        => strtoupper( $read( InvoiceFields::id( InvoiceFields::SDI ) ) ),
		);

		return array( 'requested' => '' !== implode( '', $data ) ) + $data;
	}

	/**
	 * Reso, con le righe per id riga di WooCommerce (lo stesso `id` di `line_items`).
	 */
	private static function return_data( \WC_Order $order ): ?array {
		$request = Returns::get( $order );
		if ( ! $request ) {
			return null;
		}

		$items = array();
		foreach ( (array) ( $request['items'] ?? array() ) as $line_id => $quantity ) {
			$items[] = array(
				'line_id'  => (string) $line_id,
				'quantity' => (int) $quantity,
			);
		}

		$history = (array) ( $request['history'] ?? array() );
		$last    = $history ? end( $history ) : array();
		$reason  = (string) ( $request['reason'] ?? '' );

		return array(
			'status'       => (string) $request['status'],
			'status_label' => Returns::status_label( (string) $request['status'] ),
			'source'       => self::return_source( $order, $request ),
			'items'        => $items,
			'reason'       => $reason,
			'reason_label' => '' !== $reason ? ( Returns::reasons()[ $reason ] ?? $reason ) : '',
			'note'         => (string) ( $request['note'] ?? '' ),
			'method'       => Returns::METHOD_STORE === ( $request['method'] ?? '' ) ? 'store' : 'ship',
			'created_at'   => self::iso( (int) ( $request['created'] ?? 0 ) ),
			'updated_at'   => self::iso( (int) ( $last['time'] ?? $request['created'] ?? 0 ) ),
		);
	}

	/**
	 * Da dove viene il reso. I resi nati prima della 0.5.0 non hanno `source`: un recesso dal modulo online
	 * si riconosce dalla nota d'ordine che il modulo scrive sempre.
	 */
	private static function return_source( \WC_Order $order, array $request ): string {
		if ( ! empty( $request['source'] ) ) {
			return (string) $request['source'];
		}
		$marker = __( 'Dichiarazione di recesso dal contratto di acquisto', 'facile-atelier-woocommerce' );
		foreach ( wc_get_order_notes( array( 'order_id' => $order->get_id() ) ) as $note ) {
			if ( str_starts_with( (string) $note->content, $marker ) ) {
				return 'withdrawal';
			}
		}
		return 'account';
	}

	private static function defects( \WC_Order $order ): ?array {
		$data = $order->get_meta( Defects::ORDER_META );
		if ( ! is_array( $data ) || empty( $data['statement'] ) ) {
			return null;
		}
		return array(
			'statement'   => (string) $data['statement'],
			'accepted_at' => self::iso( (int) ( $data['time'] ?? 0 ) ),
		);
	}

	private static function iso( int $time ): ?string {
		return $time > 0 ? gmdate( 'Y-m-d\TH:i:s\Z', $time ) : null;
	}

	/**
	 * Controlla `ms_shop` prima che WooCommerce salvi l'ordine: un errore qui blocca tutta la richiesta (400).
	 *
	 * @param \WC_Order|\WP_Error $order   Ordine preparato da WooCommerce.
	 * @param \WP_REST_Request     $request Richiesta.
	 * @return \WC_Order|\WP_Error
	 */
	public static function validate_request( $order, $request ) {
		if ( ! $order instanceof \WC_Order || ! $request instanceof \WP_REST_Request || null === $request->get_param( self::FIELD ) ) {
			return $order;
		}
		$value = $request->get_param( self::FIELD );
		if ( ! is_array( $value ) || null === ( $value['return'] ?? null ) ) {
			return $order; // Senza `return` (o con null) non c'è niente da scrivere.
		}

		$status = is_array( $value['return'] ) ? sanitize_key( (string) ( $value['return']['status'] ?? '' ) ) : '';
		if ( ! in_array( $status, self::WRITABLE_RETURN_STATUSES, true ) ) {
			return new \WP_Error(
				'ms_shop_return_status',
				/* translators: %s: stati ammessi */
				sprintf( __( 'Stato del reso non valido. Ammessi: %s.', 'facile-atelier-woocommerce' ), implode( ', ', self::WRITABLE_RETURN_STATUSES ) ),
				array( 'status' => 400 )
			);
		}
		if ( ! Returns::get( $order ) ) {
			return new \WP_Error( 'ms_shop_no_return', __( 'L\'ordine non ha una richiesta di reso.', 'facile-atelier-woocommerce' ), array( 'status' => 400 ) );
		}
		return $order;
	}

	/**
	 * Scrittura (già validata da validate_request()): per ora solo lo stato del reso.
	 *
	 * @param mixed     $value Valore di `ms_shop` nella richiesta.
	 * @param \WC_Order $order Ordine appena salvato da WooCommerce con il resto della richiesta.
	 */
	public static function update_value( $value, $order ): bool {
		if ( ! $order instanceof \WC_Order || ! is_array( $value ) || ! is_array( $value['return'] ?? null ) ) {
			return true;
		}
		$status  = sanitize_key( (string) ( $value['return']['status'] ?? '' ) );
		$message = sanitize_textarea_field( (string) ( $value['return']['message'] ?? '' ) );
		$request = Returns::get( $order );
		if ( ! $request || ! in_array( $status, self::WRITABLE_RETURN_STATUSES, true ) ) {
			return true;
		}
		$current = (string) $request['status'];
		$forward = in_array( $status, self::FORWARD[ $current ] ?? array(), true );
		$same    = $current === $status && '' !== $message; // Stesso stato con un messaggio per la cliente.
		if ( $forward || $same ) {
			Returns::set_status( $order, $status, $message );
		}
		return true;
	}
}
