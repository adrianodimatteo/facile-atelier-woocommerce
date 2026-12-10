<?php
/**
 * Resi: la cliente chiede il reso dal suo account, l'atelier lo gestisce dall'ordine.
 *
 *  - Nel dettaglio di un ordine completato compare "Richiedi un reso" per 14 giorni dalla
 *    consegna (data di completamento dell'ordine). La richiesta si fa nella pagina
 *    /mio-account/richiedi-reso/<id ordine>/: capi, motivo, nota, modalità di riconsegna.
 *  - La richiesta si salva sull'ordine (meta _ms_return + nota d'ordine); stati:
 *    richiesto → accettato → ricevuto → rimborsato, oppure rifiutato.
 *  - L'atelier riceve un'email, cambia lo stato dal riquadro "Reso" dell'ordine in admin e
 *    rimborsa con il rimborso standard di WooCommerce (Stripe e PayPal restituiscono da soli):
 *    un rimborso su un reso accettato o ricevuto lo segna come rimborsato.
 *  - La cliente riceve un'email a ogni cambio di stato e vede lo stato nel suo account.
 *  - Il capo non torna in vendita da solo: è un pezzo unico sincronizzato da Facile Atelier,
 *    che riscriverebbe le scorte. Per questo "Ripristina articoli rimborsati" parte spento.
 *
 * @package FacileAtelier\WooCommerce
 */

namespace FacileAtelier\WooCommerce;

defined( 'ABSPATH' ) || exit;

final class Returns {

	public const META         = '_ms_return';
	public const ENDPOINT     = 'richiedi-reso';
	public const DAYS         = 14;
	public const NONCE        = 'ms_return_request';
	public const ADMIN_NONCE  = 'ms_return_admin';
	public const METHOD_SHIP  = 'spedizione';
	public const METHOD_STORE = 'special-store';

	private const RULES_OPTION = 'ms_shop_returns_rules_version';
	private const RULES_VER    = '1';
	private const NOTE_MAX     = 1000;

	/** Valori inviati dal modulo, per ripresentarli dopo un errore. */
	private static array $posted = array();

	public static function init(): void {
		add_filter( 'woocommerce_get_query_vars', array( self::class, 'query_vars' ) );
		add_action( 'init', array( self::class, 'maybe_flush_rules' ), 20 );
		add_filter( 'woocommerce_endpoint_' . self::ENDPOINT . '_title', fn() => __( 'Richiedi un reso', 'facile-atelier-woocommerce' ) );
		add_action( 'woocommerce_account_' . self::ENDPOINT . '_endpoint', array( self::class, 'render_form' ) );
		add_action( 'template_redirect', array( self::class, 'handle_request' ) );
		add_action( 'woocommerce_view_order', array( self::class, 'render_order_section' ), 5 );
		add_filter( 'woocommerce_my_account_my_orders_actions', array( self::class, 'order_actions' ), 10, 2 );

		add_filter( 'woocommerce_email_classes', array( self::class, 'email_classes' ) );
		add_action( 'woocommerce_order_refunded', array( self::class, 'on_refund' ), 10, 1 );
		// Il capo rientra in vendita da Facile Atelier, non dal rimborso.
		add_filter( 'woocommerce_restock_refunded_items', '__return_false' );

		if ( is_admin() ) {
			add_action( 'add_meta_boxes', array( self::class, 'add_meta_box' ), 30, 2 );
			add_action( 'woocommerce_process_shop_order_meta', array( self::class, 'save_meta_box' ), 50, 2 );
			add_filter( 'manage_woocommerce_page_wc-orders_columns', array( self::class, 'admin_column' ), 20 );
			add_action( 'manage_woocommerce_page_wc-orders_custom_column', array( self::class, 'admin_column_value' ), 10, 2 );
			add_filter( 'manage_edit-shop_order_columns', array( self::class, 'admin_column' ), 20 );
			add_action( 'manage_shop_order_posts_custom_column', array( self::class, 'admin_column_value' ), 10, 2 );
		}
	}

	/* ------------------------------------------------------------------ Dati */

	/**
	 * Stati della richiesta: etichetta (admin, email, cronologia), titolo della sezione "Reso"
	 * nel dettaglio dell'ordine e spiegazione per la cliente.
	 *
	 * @return array<string, array{label: string, title: string, text: string}>
	 */
	public static function statuses(): array {
		return array(
			'requested' => array(
				'label' => __( 'Richiesta inviata', 'facile-atelier-woocommerce' ),
				'title' => __( 'Richiesta di reso inviata', 'facile-atelier-woocommerce' ),
				'text'  => __( 'L\'atelier sta valutando la tua richiesta: ti scriviamo appena è pronta la risposta.', 'facile-atelier-woocommerce' ),
			),
			'accepted'  => array(
				'label' => __( 'Reso accettato', 'facile-atelier-woocommerce' ),
				'title' => __( 'Reso accettato', 'facile-atelier-woocommerce' ),
				'text'  => __( 'Riconsegna il capo come indicato qui sotto. Quando arriva in atelier lo controlliamo e ti rimborsiamo.', 'facile-atelier-woocommerce' ),
			),
			'received'  => array(
				'label' => __( 'Capo ricevuto', 'facile-atelier-woocommerce' ),
				'title' => __( 'Capo ricevuto in atelier', 'facile-atelier-woocommerce' ),
				'text'  => __( 'Il capo è arrivato in atelier. Dopo il controllo ricevi il rimborso.', 'facile-atelier-woocommerce' ),
			),
			'refunded'  => array(
				'label' => __( 'Rimborsato', 'facile-atelier-woocommerce' ),
				'title' => __( 'Reso rimborsato', 'facile-atelier-woocommerce' ),
				'text'  => __( 'Il rimborso è stato inviato sul metodo di pagamento che hai usato. I tempi di accredito dipendono dalla banca o da PayPal.', 'facile-atelier-woocommerce' ),
			),
			'rejected'  => array(
				'label' => __( 'Reso non accettato', 'facile-atelier-woocommerce' ),
				'title' => __( 'Reso non accettato', 'facile-atelier-woocommerce' ),
				'text'  => __( 'Per qualsiasi dubbio rispondi all\'email che ti abbiamo inviato o chiamaci.', 'facile-atelier-woocommerce' ),
			),
		);
	}

	public static function status_label( string $status ): string {
		return self::statuses()[ $status ]['label'] ?? $status;
	}

	/**
	 * @return array<string, string>
	 */
	public static function reasons(): array {
		return array(
			'taglia'      => __( 'La taglia non è giusta', 'facile-atelier-woocommerce' ),
			'descrizione' => __( 'Non corrisponde alla descrizione o alle foto', 'facile-atelier-woocommerce' ),
			'difetto'     => __( 'È arrivato danneggiato o con un difetto', 'facile-atelier-woocommerce' ),
			'ripensato'   => __( 'Ho cambiato idea', 'facile-atelier-woocommerce' ),
			'altro'       => __( 'Altro (spiegalo nella nota)', 'facile-atelier-woocommerce' ),
		);
	}

	/**
	 * Modalità di riconsegna.
	 *
	 * @return array<string, array{label: string, text: string}>
	 */
	public static function methods(): array {
		$methods = array(
			self::METHOD_STORE => array(
				'label' => __( 'Consegna di persona in negozio: gratuita', 'facile-atelier-woocommerce' ),
				'text'  => self::store_address(),
			),
			self::METHOD_SHIP  => array(
				'label' => __( 'Spedizione con corriere: a tuo carico', 'facile-atelier-woocommerce' ),
				/* translators: %s: indirizzo del negozio. */
				'text'  => sprintf( __( 'Spedisci a %s. Meglio una spedizione tracciata e assicurata.', 'facile-atelier-woocommerce' ), self::shop_address() ),
			),
		);

		/**
		 * Etichette e testi delle modalità di riconsegna (le chiavi restano quelle salvate nei resi).
		 *
		 * @param array<string, array{label: string, text: string}> $methods Modalità.
		 */
		$filtered = (array) apply_filters( 'ms_shop_return_methods', $methods );
		foreach ( $methods as $key => $default ) {
			$methods[ $key ] = array(
				'label' => (string) ( $filtered[ $key ]['label'] ?? $default['label'] ),
				'text'  => (string) ( $filtered[ $key ]['text'] ?? $default['text'] ),
			);
		}
		return $methods;
	}

	/**
	 * Dove riportare il capo di persona. Di default l'indirizzo del negozio nelle impostazioni
	 * di WooCommerce; con più sedi si elencano con il filtro.
	 */
	public static function store_address(): string {
		/**
		 * Indirizzo, o indirizzi, per la riconsegna di persona.
		 *
		 * @param string $address Indirizzo.
		 */
		return (string) apply_filters( 'ms_shop_return_store_address', self::shop_address() );
	}

	/**
	 * Nome del sito e indirizzo del negozio dalle impostazioni di WooCommerce:
	 * "Atelier Rossi, Via Roma 1, 00100 Roma (RM)".
	 */
	private static function shop_address(): string {
		$state = explode( ':', (string) get_option( 'woocommerce_default_country', '' ) )[1] ?? '';
		$city  = trim( get_option( 'woocommerce_store_postcode', '' ) . ' ' . get_option( 'woocommerce_store_city', '' ) );
		if ( '' !== $city && '' !== $state ) {
			$city .= ' (' . $state . ')';
		}
		$parts = array( get_bloginfo( 'name' ), get_option( 'woocommerce_store_address', '' ), get_option( 'woocommerce_store_address_2', '' ), $city );
		return implode( ', ', array_filter( array_map( 'trim', array_map( 'strval', $parts ) ) ) );
	}

	public static function days(): int {
		/**
		 * Giorni dalla consegna entro cui si può chiedere il reso.
		 *
		 * @param int $days Giorni.
		 */
		return max( 1, (int) apply_filters( 'ms_shop_return_days', self::DAYS ) );
	}

	/**
	 * La richiesta di reso dell'ordine, se c'è.
	 *
	 * @return array{status: string, items: array<int, int>, reason: string, note: string, method: string, created: int, history: array}|null
	 */
	public static function get( \WC_Order $order ): ?array {
		$data = $order->get_meta( self::META );
		return is_array( $data ) && ! empty( $data['status'] ) ? $data : null;
	}

	/**
	 * Ultimo giorno utile per chiedere il reso: consegna (ordine completato) + 14 giorni.
	 */
	public static function deadline( \WC_Order $order ): ?\WC_DateTime {
		$completed = $order->get_date_completed();
		if ( ! $completed ) {
			return null;
		}
		$deadline = clone $completed;
		$transit = 0;
		foreach ( $order->get_shipping_methods() as $method ) {
			if ( ! in_array( $method->get_method_id(), array( 'pickup_location', 'local_pickup' ), true ) ) {
				/** Giorni di viaggio del corriere: l'ordine si completa alla partenza, il termine corre dalla consegna. */
				$transit = (int) apply_filters( 'ms_shop_return_transit_days', 5, $order );
			}
		}
		$deadline->modify( '+' . ( self::days() + $transit ) . ' days' );
		return $deadline;
	}

	/**
	 * I capi dell'ordine che si possono ancora rendere (non già rimborsati).
	 *
	 * @return array<int, \WC_Order_Item_Product>
	 */
	public static function returnable_items( \WC_Order $order ): array {
		$items = array();
		foreach ( $order->get_items() as $item_id => $item ) {
			if ( ! $item instanceof \WC_Order_Item_Product ) {
				continue;
			}
			$qty = $item->get_quantity() + $order->get_qty_refunded_for_item( $item_id ); // I rimborsi sono negativi.
			if ( $qty > 0 ) {
				$items[ (int) $item_id ] = $item;
			}
		}
		return $items;
	}

	/**
	 * L'ordine è della cliente collegata?
	 */
	public static function owns( \WC_Order $order, int $user_id ): bool {
		return $user_id > 0 && $order->get_customer_id() === $user_id && current_user_can( 'view_order', $order->get_id() );
	}

	/**
	 * Si può chiedere il reso ora?
	 */
	public static function can_request( \WC_Order $order, int $user_id ): bool {
		if ( ! self::owns( $order, $user_id ) || ! $order->has_status( 'completed' ) || self::get( $order ) ) {
			return false;
		}
		$deadline = self::deadline( $order );
		if ( ! $deadline || time() > $deadline->getTimestamp() ) {
			return false;
		}
		return (bool) self::returnable_items( $order );
	}

	public static function form_url( \WC_Order $order ): string {
		return wc_get_endpoint_url( self::ENDPOINT, (string) $order->get_id(), wc_get_page_permalink( 'myaccount' ) );
	}

	/* ------------------------------------------------------------------ Endpoint */

	/**
	 * @param array $vars Query vars dell'account.
	 */
	public static function query_vars( array $vars ): array {
		$vars[ self::ENDPOINT ] = self::ENDPOINT;
		return $vars;
	}

	public static function maybe_flush_rules(): void {
		if ( get_option( self::RULES_OPTION ) !== self::RULES_VER ) {
			flush_rewrite_rules( false );
			update_option( self::RULES_OPTION, self::RULES_VER, false );
		}
	}

	/* ------------------------------------------------------------------ Lato cliente */

	/**
	 * Ordine richiesto nella pagina del modulo, solo se della cliente collegata.
	 */
	private static function requested_order(): ?\WC_Order {
		global $wp;
		$order_id = absint( $wp->query_vars[ self::ENDPOINT ] ?? 0 );
		$order    = $order_id ? wc_get_order( $order_id ) : null;
		if ( ! $order instanceof \WC_Order || $order instanceof \WC_Order_Refund || ! self::owns( $order, get_current_user_id() ) ) {
			return null;
		}
		return $order;
	}

	/**
	 * Invio del modulo: controlli, salvataggio, email, ritorno al dettaglio dell'ordine.
	 */
	public static function handle_request(): void {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! isset( $_POST['ms_return_order'] ) || ! is_user_logged_in() ) {
			return;
		}

		$order_id = absint( wp_unslash( $_POST['ms_return_order'] ) );
		$nonce    = sanitize_text_field( wp_unslash( $_POST['_ms_return_nonce'] ?? '' ) );
		if ( ! wp_verify_nonce( $nonce, self::NONCE . '_' . $order_id ) ) {
			wc_add_notice( __( 'La sessione è scaduta: ricarica la pagina e riprova.', 'facile-atelier-woocommerce' ), 'error' );
			return;
		}

		$order = wc_get_order( $order_id );
		if ( ! $order instanceof \WC_Order || $order instanceof \WC_Order_Refund || ! self::can_request( $order, get_current_user_id() ) ) {
			wc_add_notice( __( 'Per questo ordine non è possibile chiedere un reso.', 'facile-atelier-woocommerce' ), 'error' );
			return;
		}

		$returnable   = self::returnable_items( $order );
		$chosen       = array_map( 'absint', (array) wp_unslash( $_POST['ms_return_items'] ?? array() ) );
		$chosen       = array_values( array_intersect( $chosen, array_keys( $returnable ) ) );
		$reason       = sanitize_key( wp_unslash( $_POST['ms_return_reason'] ?? '' ) );
		$method       = sanitize_key( wp_unslash( $_POST['ms_return_method'] ?? '' ) );
		$note         = trim( sanitize_textarea_field( wp_unslash( $_POST['ms_return_note'] ?? '' ) ) );
		self::$posted = compact( 'chosen', 'reason', 'method', 'note' );

		$errors = array();
		if ( ! $chosen ) {
			$errors[] = __( 'Scegli almeno un capo da rendere.', 'facile-atelier-woocommerce' );
		}
		if ( '' !== $reason && ! isset( self::reasons()[ $reason ] ) ) {
			$errors[] = __( 'Il motivo scelto non è valido.', 'facile-atelier-woocommerce' );
		}
		if ( 'altro' === $reason && '' === $note ) {
			$errors[] = __( 'Con il motivo "Altro" scrivi due righe nella nota.', 'facile-atelier-woocommerce' );
		}
		if ( ! isset( self::methods()[ $method ] ) ) {
			$errors[] = __( 'Scegli come riconsegnare il capo.', 'facile-atelier-woocommerce' );
		}
		if ( mb_strlen( $note ) > self::NOTE_MAX ) {
			/* translators: %d: numero massimo di caratteri */
			$errors[] = sprintf( __( 'La nota può avere al massimo %d caratteri.', 'facile-atelier-woocommerce' ), self::NOTE_MAX );
		}
		if ( $errors ) {
			foreach ( $errors as $error ) {
				wc_add_notice( $error, 'error' );
			}
			return;
		}

		$items = array();
		foreach ( $chosen as $item_id ) {
			$item              = $returnable[ $item_id ];
			$items[ $item_id ] = (int) ( $item->get_quantity() + $order->get_qty_refunded_for_item( $item_id ) );
		}

		$now = time();
		$order->update_meta_data(
			self::META,
			array(
				'status'  => 'requested',
				'source'  => 'account',
				'items'   => $items,
				'reason'  => $reason,
				'note'    => $note,
				'method'  => $method,
				'created' => $now,
				'history' => array(
					array(
						'status'  => 'requested',
						'time'    => $now,
						'message' => '',
					),
				),
			)
		);
		$order->save();

		$names = array_map( fn( $id ) => $returnable[ $id ]->get_name(), $chosen );
		$order->add_order_note(
			sprintf(
				/* translators: 1: capi, 2: motivo, 3: modalità di riconsegna */
				__( 'Richiesta di reso dalla cliente. Capi: %1$s. Motivo: %2$s. Riconsegna: %3$s.', 'facile-atelier-woocommerce' ),
				implode( ', ', $names ),
				self::reasons()[ $reason ] ?? __( 'non indicato', 'facile-atelier-woocommerce' ),
				self::methods()[ $method ]['label']
			) . ( '' !== $note ? "\n" . __( 'Nota:', 'facile-atelier-woocommerce' ) . ' ' . $note : '' )
		);

		WC()->mailer();
		do_action( 'ms_shop_return_requested_notification', $order->get_id() );
		do_action( 'ms_shop_return_status_notification', $order->get_id(), 'requested', '' );

		wc_add_notice( __( 'Abbiamo ricevuto la tua richiesta di reso. Ti abbiamo mandato una conferma per email.', 'facile-atelier-woocommerce' ) );
		wp_safe_redirect( $order->get_view_order_url() . '#reso' );
		exit;
	}

	/**
	 * Pagina /mio-account/richiedi-reso/<id>/.
	 */
	public static function render_form(): void {
		$order = self::requested_order();
		if ( ! $order ) {
			echo '<p>' . esc_html__( 'Ordine non trovato.', 'facile-atelier-woocommerce' ) . '</p>';
			return;
		}

		$back = sprintf(
			'<p class="ms-return__back"><a href="%s">%s</a></p>',
			esc_url( $order->get_view_order_url() ),
			/* translators: %s: numero d'ordine */
			esc_html( sprintf( __( '← Torna all\'ordine #%s', 'facile-atelier-woocommerce' ), $order->get_order_number() ) )
		);

		if ( ! self::can_request( $order, get_current_user_id() ) ) {
			echo $back; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo '<p>' . esc_html(
				self::get( $order )
					? __( 'Per questo ordine hai già chiesto un reso: trovi lo stato nel dettaglio dell\'ordine.', 'facile-atelier-woocommerce' )
					/* translators: %d: giorni */
					: sprintf( __( 'Per questo ordine non è possibile chiedere un reso: il reso si chiede entro %d giorni dalla consegna di un ordine completato.', 'facile-atelier-woocommerce' ), self::days() )
			) . '</p>';
			return;
		}

		$posted   = self::$posted;
		$items    = self::returnable_items( $order );
		$chosen   = $posted['chosen'] ?? ( 1 === count( $items ) ? array_keys( $items ) : array() );
		$deadline = self::deadline( $order );
		?>
		<div class="ms-return">
			<?php echo $back; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<p class="ms-return__intro">
				<?php
				printf(
					/* translators: 1: numero d'ordine, 2: data di consegna, 3: ultimo giorno utile */
					esc_html__( 'Ordine #%1$s, evaso il %2$s. Puoi chiedere il reso fino al %3$s.', 'facile-atelier-woocommerce' ),
					esc_html( $order->get_order_number() ),
					esc_html( wc_format_datetime( $order->get_date_completed() ) ),
					esc_html( wc_format_datetime( $deadline ) )
				);
				?>
			</p>

			<form class="ms-return__form" method="post" action="<?php echo esc_url( self::form_url( $order ) ); ?>">
				<fieldset class="ms-return__group">
					<legend class="ms-return__legend"><?php esc_html_e( 'Quali capi vuoi rendere?', 'facile-atelier-woocommerce' ); ?></legend>
					<ul class="ms-return__items">
						<?php foreach ( $items as $item_id => $item ) : ?>
							<?php $product = $item->get_product(); ?>
							<li class="ms-return__item">
								<label class="ms-return__item-label">
									<input type="checkbox" name="ms_return_items[]" value="<?php echo esc_attr( (string) $item_id ); ?>" <?php checked( in_array( $item_id, $chosen, true ) ); ?>>
									<span class="ms-return__thumb"><?php echo $product ? wp_kses_post( $product->get_image( 'woocommerce_thumbnail', array( 'alt' => '' ) ) ) : ''; ?></span>
									<span class="ms-return__item-text">
										<span class="ms-return__item-name"><?php echo esc_html( $item->get_name() ); ?></span>
										<span class="ms-return__item-price"><?php echo wp_kses_post( $order->get_formatted_line_subtotal( $item ) ); ?></span>
									</span>
								</label>
							</li>
						<?php endforeach; ?>
					</ul>
				</fieldset>

				<p class="ms-return__field">
					<label for="ms-return-reason"><?php esc_html_e( 'Motivo (facoltativo)', 'facile-atelier-woocommerce' ); ?></label>
					<select id="ms-return-reason" name="ms_return_reason">
						<option value=""><?php esc_html_e( 'Scegli…', 'facile-atelier-woocommerce' ); ?></option>
						<?php foreach ( self::reasons() as $key => $label ) : ?>
							<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $posted['reason'] ?? '', $key ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</p>

				<p class="ms-return__field">
					<label for="ms-return-note"><?php esc_html_e( 'Nota per l\'atelier (facoltativa)', 'facile-atelier-woocommerce' ); ?></label>
					<textarea id="ms-return-note" name="ms_return_note" rows="4" maxlength="<?php echo esc_attr( (string) self::NOTE_MAX ); ?>" aria-describedby="ms-return-note-hint"><?php echo esc_textarea( $posted['note'] ?? '' ); ?></textarea>
					<span id="ms-return-note-hint" class="ms-return__hint"><?php esc_html_e( 'Raccontaci cosa non va: ci aiuta a risponderti meglio.', 'facile-atelier-woocommerce' ); ?></span>
				</p>

				<fieldset class="ms-return__group">
					<legend class="ms-return__legend"><?php esc_html_e( 'Come ci riconsegni il capo?', 'facile-atelier-woocommerce' ); ?></legend>
					<?php foreach ( self::methods() as $key => $method ) : ?>
						<label class="ms-return__method">
							<input type="radio" name="ms_return_method" value="<?php echo esc_attr( $key ); ?>" required <?php checked( $posted['method'] ?? '', $key ); ?>>
							<span>
								<span class="ms-return__method-label"><?php echo esc_html( $method['label'] ); ?></span>
								<span class="ms-return__method-text"><?php echo esc_html( $method['text'] ); ?></span>
							</span>
						</label>
					<?php endforeach; ?>
				</fieldset>

				<p class="ms-return__terms"><?php esc_html_e( 'Quando il capo arriva in atelier lo controlliamo e ti rimborsiamo sullo stesso metodo di pagamento che hai usato.', 'facile-atelier-woocommerce' ); ?></p>

				<input type="hidden" name="ms_return_order" value="<?php echo esc_attr( (string) $order->get_id() ); ?>">
				<?php wp_nonce_field( self::NONCE . '_' . $order->get_id(), '_ms_return_nonce' ); ?>
				<button type="submit" class="button ms-return__submit"><?php esc_html_e( 'Invia la richiesta', 'facile-atelier-woocommerce' ); ?></button>
			</form>
		</div>
		<?php
	}

	/**
	 * Nel dettaglio dell'ordine: stato del reso, oppure il pulsante per chiederlo.
	 *
	 * @param int $order_id ID ordine.
	 */
	public static function render_order_section( $order_id ): void {
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof \WC_Order || ! self::owns( $order, get_current_user_id() ) || ! $order->has_status( array( 'completed', 'refunded' ) ) ) {
			return;
		}

		$request  = self::get( $order );
		$deadline = self::deadline( $order );

		if ( ! $request ) {
			if ( self::can_request( $order, get_current_user_id() ) ) {
				?>
				<section id="reso" class="ms-return-status" aria-labelledby="ms-return-title">
					<h2 id="ms-return-title" class="ms-return-status__title"><?php esc_html_e( 'Il capo non ti convince?', 'facile-atelier-woocommerce' ); ?></h2>
					<p>
						<?php
						printf(
							/* translators: %s: data */
							esc_html__( 'Puoi chiedere il reso fino al %s.', 'facile-atelier-woocommerce' ),
							'<strong>' . esc_html( wc_format_datetime( $deadline ) ) . '</strong>' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						);
						?>
					</p>
					<a class="button button--ghost" href="<?php echo esc_url( self::form_url( $order ) ); ?>"><?php esc_html_e( 'Richiedi un reso', 'facile-atelier-woocommerce' ); ?></a>
				</section>
				<?php
			}
			return;
		}

		$statuses = self::statuses();
		$status   = $request['status'];
		// Il messaggio dell'atelier che accompagna lo stato attuale (non quelli dei passaggi precedenti).
		$history = (array) ( $request['history'] ?? array() );
		$last    = $history ? end( $history ) : array();
		$message = (string) ( $last['message'] ?? '' );
		$items = $order->get_items();
		?>
		<section id="reso" class="ms-return-status ms-return-status--<?php echo esc_attr( $status ); ?>" aria-labelledby="ms-return-title">
			<h2 id="ms-return-title" class="ms-return-status__title"><?php echo esc_html( $statuses[ $status ]['title'] ?? self::status_label( $status ) ); ?></h2>
			<p><?php echo esc_html( $statuses[ $status ]['text'] ?? '' ); ?></p>
			<?php if ( 'accepted' === $status ) : ?>
				<p><strong><?php echo esc_html( self::methods()[ $request['method'] ]['label'] ?? '' ); ?></strong><br><?php echo esc_html( self::methods()[ $request['method'] ]['text'] ?? '' ); ?></p>
			<?php endif; ?>
			<?php if ( '' !== $message ) : ?>
				<blockquote class="ms-return-status__message">
					<p class="ms-return-status__message-label"><?php esc_html_e( 'Messaggio dell\'atelier', 'facile-atelier-woocommerce' ); ?></p>
					<?php echo wp_kses_post( wpautop( esc_html( $message ) ) ); ?>
				</blockquote>
			<?php endif; ?>

			<dl class="ms-return-status__facts">
				<div>
					<dt><?php esc_html_e( 'Capi', 'facile-atelier-woocommerce' ); ?></dt>
					<dd>
						<?php
						$names = array();
						foreach ( array_keys( (array) $request['items'] ) as $item_id ) {
							if ( isset( $items[ $item_id ] ) ) {
								$names[] = $items[ $item_id ]->get_name();
							}
						}
						echo esc_html( implode( ', ', $names ) );
						?>
					</dd>
				</div>
				<div>
					<dt><?php esc_html_e( 'Motivo', 'facile-atelier-woocommerce' ); ?></dt>
					<dd><?php echo esc_html( self::reasons()[ $request['reason'] ] ?? __( 'Non indicato', 'facile-atelier-woocommerce' ) ); ?></dd>
				</div>
				<div>
					<dt><?php esc_html_e( 'Riconsegna', 'facile-atelier-woocommerce' ); ?></dt>
					<dd><?php echo esc_html( self::methods()[ $request['method'] ]['label'] ?? $request['method'] ); ?></dd>
				</div>
			</dl>

			<ol class="ms-return-status__history">
				<?php foreach ( (array) ( $request['history'] ?? array() ) as $step ) : ?>
					<li>
						<span><?php echo esc_html( self::status_label( (string) $step['status'] ) ); ?></span>
						<time datetime="<?php echo esc_attr( gmdate( 'c', (int) $step['time'] ) ); ?>"><?php echo esc_html( wp_date( get_option( 'date_format' ), (int) $step['time'] ) ); ?></time>
					</li>
				<?php endforeach; ?>
			</ol>
		</section>
		<?php
	}

	/**
	 * Nell'elenco degli ordini: "Richiedi un reso" oppure lo stato del reso.
	 *
	 * @param array     $actions Azioni.
	 * @param \WC_Order $order   Ordine.
	 */
	public static function order_actions( $actions, $order ): array {
		$actions = (array) $actions;
		// Nel dettaglio dell'ordine c'è già la sezione "Reso": niente doppione nella riga "Azioni".
		if ( ! $order instanceof \WC_Order || is_wc_endpoint_url( 'view-order' ) ) {
			return $actions;
		}
		$request = self::get( $order );
		if ( $request ) {
			$label                = sprintf(
				/* translators: %s: stato del reso */
				__( 'Reso: %s', 'facile-atelier-woocommerce' ),
				mb_strtolower( self::status_label( $request['status'] ) )
			);
			$actions['ms-return'] = array(
				'url'        => $order->get_view_order_url() . '#reso',
				'name'       => $label,
				/* translators: 1: stato del reso, 2: numero d'ordine */
				'aria-label' => sprintf( __( '%1$s, ordine %2$s', 'facile-atelier-woocommerce' ), $label, $order->get_order_number() ),
			);
		} elseif ( self::can_request( $order, get_current_user_id() ) ) {
			$actions['ms-return'] = array(
				'url'        => self::form_url( $order ),
				'name'       => __( 'Richiedi un reso', 'facile-atelier-woocommerce' ),
				/* translators: %s: numero d'ordine */
				'aria-label' => sprintf( __( 'Richiedi un reso per l\'ordine %s', 'facile-atelier-woocommerce' ), $order->get_order_number() ),
			);
		}
		return $actions;
	}

	/* ------------------------------------------------------------------ Stati */

	/**
	 * Cambia lo stato del reso, con nota d'ordine ed email alla cliente.
	 *
	 * @param string $message Messaggio facoltativo per la cliente.
	 */
	public static function set_status( \WC_Order $order, string $status, string $message = '' ): bool {
		$request = self::get( $order );
		if ( ! $request || ! isset( self::statuses()[ $status ] ) ) {
			return false;
		}
		if ( $request['status'] === $status && '' === $message ) {
			return false;
		}

		$request['status']    = $status;
		$request['history'][] = array(
			'status'  => $status,
			'time'    => time(),
			'message' => $message,
		);
		$order->update_meta_data( self::META, $request );
		$order->save();

		$note = sprintf(
			/* translators: %s: stato del reso */
			__( 'Reso: %s.', 'facile-atelier-woocommerce' ),
			self::status_label( $status )
		);
		if ( '' !== $message ) {
			$note .= "\n" . __( 'Messaggio alla cliente:', 'facile-atelier-woocommerce' ) . ' ' . $message;
		}
		$order->add_order_note( $note, 0, true );

		WC()->mailer();
		do_action( 'ms_shop_return_status_notification', $order->get_id(), $status, $message );
		return true;
	}

	/**
	 * Un rimborso su un reso accettato o ricevuto chiude il reso come rimborsato.
	 *
	 * @param int $order_id ID ordine.
	 */
	public static function on_refund( $order_id ): void {
		$order   = wc_get_order( $order_id );
		$request = $order instanceof \WC_Order ? self::get( $order ) : null;
		if ( $request && in_array( $request['status'], array( 'accepted', 'received' ), true ) && self::items_refunded( $order, $request ) ) {
			self::set_status( $order, 'refunded' );
		}
	}

	/**
	 * I capi del reso sono rimborsati per intero (per quantità o per importo), oppure lo è
	 * tutto l'ordine? Un rimborso parziale, per esempio delle sole spese di spedizione,
	 * non chiude il reso.
	 *
	 * @param array $request Richiesta di reso.
	 */
	private static function items_refunded( \WC_Order $order, array $request ): bool {
		if ( $order->has_status( 'refunded' ) || (float) $order->get_remaining_refund_amount() <= 0 ) {
			return true;
		}
		$items = $order->get_items();
		foreach ( array_keys( (array) $request['items'] ) as $item_id ) {
			$item = $items[ $item_id ] ?? null;
			if ( ! $item instanceof \WC_Order_Item_Product ) {
				continue;
			}
			$qty_left   = $item->get_quantity() + $order->get_qty_refunded_for_item( $item_id ); // I rimborsi sono negativi.
			$total_left = (float) $item->get_total() - (float) $order->get_total_refunded_for_item( $item_id );
			if ( $qty_left > 0 && $total_left > 0.009 ) {
				return false;
			}
		}
		return true;
	}

	/* ------------------------------------------------------------------ Email */

	/**
	 * @param array $emails Classi email di WooCommerce.
	 */
	public static function email_classes( array $emails ): array {
		require_once FA_WC_DIR . '/includes/emails/class-return-emails.php';
		$emails['MS_Email_Return_Requested'] = new Emails\ReturnRequested();
		$emails['MS_Email_Return_Status']    = new Emails\ReturnStatus();
		return $emails;
	}

	/* ------------------------------------------------------------------ Admin */

	/**
	 * Riquadro "Reso" nella schermata dell'ordine, solo se c'è una richiesta.
	 *
	 * @param string          $screen_id      Schermata.
	 * @param \WP_Post|object $post_or_order  Post o ordine.
	 */
	public static function add_meta_box( $screen_id, $post_or_order = null ): void {
		if ( ! function_exists( 'wc_get_page_screen_id' ) || wc_get_page_screen_id( 'shop-order' ) !== $screen_id ) {
			return;
		}
		$order = $post_or_order instanceof \WP_Post ? wc_get_order( $post_or_order->ID ) : $post_or_order;
		if ( ! $order instanceof \WC_Order || ! self::get( $order ) ) {
			return;
		}
		add_meta_box( 'ms-return', __( 'Reso', 'facile-atelier-woocommerce' ), array( self::class, 'render_meta_box' ), $screen_id, 'normal', 'high' );
	}

	/**
	 * @param \WP_Post|\WC_Order $post_or_order Post o ordine.
	 */
	public static function render_meta_box( $post_or_order ): void {
		$order   = $post_or_order instanceof \WP_Post ? wc_get_order( $post_or_order->ID ) : $post_or_order;
		$request = $order instanceof \WC_Order ? self::get( $order ) : null;
		if ( ! $request ) {
			return;
		}
		$items = $order->get_items();
		wp_nonce_field( self::ADMIN_NONCE, '_ms_return_admin_nonce' );
		?>
		<table class="widefat striped" style="margin-bottom:12px">
			<tbody>
				<tr><th style="width:12em"><?php esc_html_e( 'Stato', 'facile-atelier-woocommerce' ); ?></th><td><strong><?php echo esc_html( self::status_label( $request['status'] ) ); ?></strong></td></tr>
				<tr><th><?php esc_html_e( 'Richiesto il', 'facile-atelier-woocommerce' ); ?></th><td><?php echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $request['created'] ) ); ?></td></tr>
				<tr><th><?php esc_html_e( 'Capi', 'facile-atelier-woocommerce' ); ?></th><td>
					<?php
					foreach ( (array) $request['items'] as $item_id => $qty ) {
						if ( ! isset( $items[ $item_id ] ) ) {
							continue;
						}
						$product = $items[ $item_id ]->get_product();
						$sku     = $product ? $product->get_sku() : '';
						echo esc_html( $items[ $item_id ]->get_name() . ( $sku ? ' (' . $sku . ')' : '' ) . ( $qty > 1 ? ' × ' . $qty : '' ) ) . '<br>';
					}
					?>
				</td></tr>
				<tr><th><?php esc_html_e( 'Motivo', 'facile-atelier-woocommerce' ); ?></th><td><?php echo esc_html( self::reasons()[ $request['reason'] ] ?? __( 'Non indicato', 'facile-atelier-woocommerce' ) ); ?></td></tr>
				<tr><th><?php esc_html_e( 'Nota della cliente', 'facile-atelier-woocommerce' ); ?></th><td><?php echo '' !== $request['note'] ? nl2br( esc_html( $request['note'] ) ) : '—'; ?></td></tr>
				<tr><th><?php esc_html_e( 'Riconsegna', 'facile-atelier-woocommerce' ); ?></th><td><?php echo esc_html( self::methods()[ $request['method'] ]['label'] ?? $request['method'] ); ?></td></tr>
			</tbody>
		</table>

		<p>
			<label for="ms-return-status"><strong><?php esc_html_e( 'Nuovo stato', 'facile-atelier-woocommerce' ); ?></strong></label><br>
			<select id="ms-return-status" name="ms_return_status">
				<?php foreach ( self::statuses() as $key => $status ) : ?>
					<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $request['status'], $key ); ?>><?php echo esc_html( $status['label'] ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>
		<p>
			<label for="ms-return-message"><strong><?php esc_html_e( 'Messaggio alla cliente (facoltativo)', 'facile-atelier-woocommerce' ); ?></strong></label><br>
			<textarea id="ms-return-message" name="ms_return_message" rows="3" style="width:100%" placeholder="<?php esc_attr_e( 'Es. le istruzioni per la spedizione, o il motivo se il reso non è accettato', 'facile-atelier-woocommerce' ); ?>"></textarea>
		</p>
		<p class="description">
			<?php esc_html_e( 'Salvando l\'ordine la cliente riceve un\'email con il nuovo stato e il messaggio. Per rimborsare usa "Rimborso" sotto gli articoli: Stripe e PayPal restituiscono l\'importo in automatico e il reso passa a "Rimborsato". Il capo non torna in vendita da solo: rimettilo disponibile da Facile Atelier.', 'facile-atelier-woocommerce' ); ?>
		</p>
		<?php if ( count( (array) $request['history'] ) > 1 ) : ?>
			<p><strong><?php esc_html_e( 'Storico', 'facile-atelier-woocommerce' ); ?></strong></p>
			<ul>
				<?php foreach ( (array) $request['history'] as $step ) : ?>
					<li><?php echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $step['time'] ) . ' — ' . self::status_label( (string) $step['status'] ) . ( ! empty( $step['message'] ) ? ': ' . $step['message'] : '' ) ); ?></li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
		<?php
	}

	/**
	 * @param int                $order_id      ID ordine.
	 * @param \WP_Post|\WC_Order $post_or_order Post o ordine.
	 */
	public static function save_meta_box( $order_id, $post_or_order = null ): void {
		if ( ! isset( $_POST['_ms_return_admin_nonce'], $_POST['ms_return_status'] ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_ms_return_admin_nonce'] ) ), self::ADMIN_NONCE ) || ! current_user_can( 'edit_shop_orders' ) || ! current_user_can( 'edit_shop_order', $order_id ) ) {
			return;
		}
		$order = $post_or_order instanceof \WC_Order ? $post_or_order : wc_get_order( $order_id );
		if ( ! $order instanceof \WC_Order ) {
			return;
		}
		$status  = sanitize_key( wp_unslash( $_POST['ms_return_status'] ) );
		$message = trim( sanitize_textarea_field( wp_unslash( $_POST['ms_return_message'] ?? '' ) ) );
		self::set_status( $order, $status, $message );
	}

	/**
	 * Colonna "Reso" nell'elenco ordini.
	 *
	 * @param array $columns Colonne.
	 */
	public static function admin_column( $columns ): array {
		$out = array();
		foreach ( (array) $columns as $key => $label ) {
			$out[ $key ] = $label;
			if ( 'order_status' === $key ) {
				$out['ms_return'] = __( 'Reso', 'facile-atelier-woocommerce' );
			}
		}
		return $out;
	}

	/**
	 * @param string              $column        Colonna.
	 * @param int|\WC_Order|mixed $order_or_id   Ordine (HPOS) o ID (post).
	 */
	public static function admin_column_value( $column, $order_or_id ): void {
		if ( 'ms_return' !== $column ) {
			return;
		}
		$order   = $order_or_id instanceof \WC_Order ? $order_or_id : wc_get_order( $order_or_id );
		$request = $order instanceof \WC_Order ? self::get( $order ) : null;
		echo $request ? esc_html( self::status_label( $request['status'] ) ) : '<span aria-hidden="true">—</span>';
	}
}
