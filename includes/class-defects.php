<?php
/**
 * Imperfezioni dichiarate dei capi outlet e loro accettazione al momento dell'acquisto.
 *
 * L'art. 130, comma 4, del Codice del Consumo esclude il difetto di conformità solo se la cliente
 * è stata informata in modo specifico di quella imperfezione e l'ha accettata espressamente e
 * separatamente quando compra. Per questo:
 *  - la casella compare solo se nel carrello c'è un capo con imperfezioni scritte, le elenca capo
 *    per capo, non è mai preselezionata ed è distinta dall'accettazione delle condizioni di vendita;
 *  - il server rifiuta l'ordine senza accettazione (anche dai pagamenti rapidi) e controlla che il
 *    testo accettato sia quello attuale;
 *  - testo, data e ora restano sull'ordine, in admin, nella conferma e nelle email.
 *
 * Testo delle imperfezioni: meta `facile_defects` (contratto con Facile Atelier, ancora da
 * implementare lì), altrimenti il campo «Imperfezioni dichiarate» del prodotto (`_ms_defects`,
 * che la sincronizzazione non tocca). Su una variazione vale il suo meta, poi quello del prodotto.
 *
 * @package FacileAtelier\WooCommerce
 */

namespace FacileAtelier\WooCommerce;

defined( 'ABSPATH' ) || exit;

final class Defects {

	public const META        = 'facile_defects';
	public const META_MANUAL = '_ms_defects';
	public const ORDER_META  = '_ms_defects_accepted';
	private const NS         = 'facile-atelier';

	public static function init(): void {
		add_action( 'woocommerce_product_options_general_product_data', array( self::class, 'admin_field' ) );
		add_action( 'woocommerce_admin_process_product_object', array( self::class, 'save_field' ) );

		add_action( 'woocommerce_blocks_loaded', array( self::class, 'register_store_api' ) );
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( self::class, 'validate_order' ), 10, 2 );
		add_filter( 'render_block_woocommerce/checkout-terms-block', array( self::class, 'insert_block' ) );
		add_action( 'wp_enqueue_scripts', array( self::class, 'enqueue' ) );

		add_action( 'woocommerce_order_details_after_order_table', array( self::class, 'render_order' ), 5 );
		add_action( 'woocommerce_email_after_order_table', array( self::class, 'render_email' ), 10, 3 );
		add_action( 'woocommerce_admin_order_data_after_billing_address', array( self::class, 'render_order' ) );
	}

	/** La frase che la cliente accetta. */
	public static function statement(): string {
		return __( 'Dichiaro di aver preso visione e di accettare espressamente le specifiche imperfezioni sopra indicate, delle quali si è tenuto conto nella determinazione del prezzo di vendita.', 'facile-atelier-woocommerce' );
	}

	/** Imperfezioni del prodotto o della variazione, '' se non ce ne sono. */
	public static function text( \WC_Product $product ): string {
		foreach ( array( self::META, self::META_MANUAL ) as $key ) {
			$text = trim( wp_strip_all_tags( (string) $product->get_meta( $key ) ) );
			if ( '' !== $text ) {
				return $text;
			}
		}
		if ( $product->is_type( 'variation' ) ) {
			$parent = wc_get_product( $product->get_parent_id() );
			return $parent ? self::text( $parent ) : '';
		}
		return '';
	}

	/** @return array<int, array{name: string, condition: string, text: string}> Capi del carrello con imperfezioni. */
	private static function cart_items(): array {
		$out = array();
		foreach ( WC()->cart ? WC()->cart->get_cart() : array() as $row ) {
			$product = $row['data'] ?? null;
			$text    = $product instanceof \WC_Product ? self::text( $product ) : '';
			if ( '' === $text ) {
				continue;
			}
			$parent = $product->is_type( 'variation' ) ? wc_get_product( $product->get_parent_id() ) : $product;
			$out[]  = array(
				'name'      => wp_strip_all_tags( $product->get_name() ),
				'condition' => $parent ? trim( (string) $parent->get_meta( Piece::META_CONDITION ) ) : '',
				'text'      => $text,
			);
		}
		return $out;
	}

	/** Impronta dell'elenco mostrato: se il testo cambia, l'accettazione di prima non vale. */
	private static function hash( array $items ): string {
		return $items ? md5( (string) wp_json_encode( $items ) ) : '';
	}

	/* ------------------------------------------------------------------ Admin */

	public static function admin_field(): void {
		woocommerce_wp_textarea_input(
			array(
				'id'          => self::META_MANUAL,
				'label'       => __( 'Imperfezioni dichiarate', 'facile-atelier-woocommerce' ),
				'description' => __( 'Descrivi in modo preciso difetti, segni d\'uso e accessori mancanti. Compaiono sulla scheda e nel checkout, dove la cliente deve accettarli. Lascia vuoto se non ce ne sono.', 'facile-atelier-woocommerce' ),
				'desc_tip'    => false,
				'rows'        => 4,
			)
		);
	}

	public static function save_field( \WC_Product $product ): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- il nonce lo verifica WooCommerce.
		if ( isset( $_POST[ self::META_MANUAL ] ) ) {
			$product->update_meta_data( self::META_MANUAL, sanitize_textarea_field( wp_unslash( $_POST[ self::META_MANUAL ] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		}
	}

	/* ------------------------------------------------------------------ Checkout a blocchi */

	public static function register_store_api(): void {
		if ( ! function_exists( 'woocommerce_store_api_register_endpoint_data' ) ) {
			return;
		}
		woocommerce_store_api_register_endpoint_data(
			array(
				'endpoint'        => 'cart',
				'namespace'       => self::NS,
				'data_callback'   => function () {
					$items = self::cart_items();
					return array(
						'defects' => $items,
						'hash'    => self::hash( $items ),
					);
				},
				'schema_callback' => fn() => array(
					'defects' => array(
						'description' => 'Capi con imperfezioni dichiarate.',
						'type'        => 'array',
						'readonly'    => true,
					),
					'hash'    => array(
						'description' => 'Impronta dell\'elenco.',
						'type'        => 'string',
						'readonly'    => true,
					),
				),
			)
		);
		woocommerce_store_api_register_endpoint_data(
			array(
				'endpoint'        => 'checkout',
				'namespace'       => self::NS,
				'schema_callback' => fn() => array(
					'accept_defects' => array(
						'description' => 'Impronta delle imperfezioni accettate.',
						'type'        => 'string',
						'context'     => array( 'view', 'edit' ),
						'optional'    => true,
					),
				),
			)
		);
	}

	/**
	 * @param \WC_Order        $order   Ordine in creazione.
	 * @param \WP_REST_Request $request Richiesta di checkout.
	 */
	public static function validate_order( $order, $request ): void {
		if ( 'POST' !== $request->get_method() ) {
			return; // Aggiornamenti intermedi del checkout: l'accettazione si pretende all'ordine.
		}
		$items = self::cart_items();
		if ( ! $items ) {
			$order->delete_meta_data( self::ORDER_META );
			return;
		}
		$accepted = (string) ( $request['extensions'][ self::NS ]['accept_defects'] ?? '' );
		if ( ! hash_equals( self::hash( $items ), $accepted ) ) {
			throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException(
				'ms_defects_not_accepted',
				esc_html__( 'Per acquistare questo capo devi leggere e accettare le imperfezioni indicate in «Condizioni dell\'articolo».', 'facile-atelier-woocommerce' ),
				400
			);
		}
		$order->update_meta_data(
			self::ORDER_META,
			array(
				'statement' => self::statement(),
				'items'     => $items,
				'time'      => time(),
			)
		);
	}

	/** Il blocco sta subito prima di condizioni di vendita e pulsante d'ordine. */
	public static function insert_block( $content ): string {
		return '<div data-block-name="facile-atelier/imperfezioni" class="wp-block-facile-atelier-imperfezioni"></div>' . $content;
	}

	public static function enqueue(): void {
		if ( ! is_checkout() || is_wc_endpoint_url() ) {
			return;
		}
		wp_enqueue_script(
			'ms-shop-defects',
			FA_WC_URL . 'assets/defects-checkout.js',
			array( 'wc-blocks-checkout', 'wc-blocks-components', 'wp-element', 'wp-data' ),
			(string) filemtime( FA_WC_DIR . '/assets/defects-checkout.js' ),
			true
		);
		wp_add_inline_script(
			'ms-shop-defects',
			'window.msDefects=' . wp_json_encode(
				array(
					'title'     => __( 'Condizioni dell\'articolo', 'facile-atelier-woocommerce' ),
					'found'     => __( 'Imperfezioni riscontrate:', 'facile-atelier-woocommerce' ),
					'statement' => self::statement(),
					'required'  => __( 'Accettazione necessaria per procedere all\'acquisto.', 'facile-atelier-woocommerce' ),
				)
			) . ';',
			'before'
		);
	}

	/* ------------------------------------------------------------------ Sull'ordine */

	private static function accepted_html( \WC_Order $order ): string {
		$data = $order->get_meta( self::ORDER_META );
		if ( ! is_array( $data ) || empty( $data['items'] ) ) {
			return '';
		}
		$html = '<div class="ms-defects-accepted"><h3>' . esc_html__( 'Imperfezioni accettate al momento dell\'acquisto', 'facile-atelier-woocommerce' ) . '</h3>';
		foreach ( $data['items'] as $item ) {
			$html .= '<p><strong>' . esc_html( $item['name'] ) . '</strong><br>' . nl2br( esc_html( $item['text'] ) ) . '</p>';
		}
		return $html . '<p>' . esc_html( $data['statement'] ) . '<br>' . esc_html( wp_date( 'j F Y, H:i', (int) $data['time'] ) ) . '</p></div>';
	}

	public static function render_order( $order ): void {
		if ( $order instanceof \WC_Order ) {
			echo wp_kses_post( self::accepted_html( $order ) );
		}
	}

	public static function render_email( $order, $sent_to_admin = false, $plain_text = false ): void {
		if ( ! $order instanceof \WC_Order ) {
			return;
		}
		$html = self::accepted_html( $order );
		if ( $plain_text ) {
			echo $html ? "\n" . esc_html( wp_strip_all_tags( str_replace( array( '<br>', '</p>', '</h3>' ), "\n", $html ) ) ) . "\n" : '';
			return;
		}
		echo wp_kses_post( $html );
	}
}
