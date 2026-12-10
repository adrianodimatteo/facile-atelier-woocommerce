<?php
/**
 * Recesso online (art. 54-bis del Codice del Consumo).
 *
 * Pagina con lo shortcode [ms_recesso], raggiungibile anche da chi ha comprato senza account,
 * in tre passi: dati (nome, numero d'ordine, email), riepilogo con «Conferma recesso», esito.
 * Alla conferma:
 *  - la cliente riceve subito per email il contenuto della dichiarazione con data e ora
 *    (avviso di ricevimento su supporto durevole);
 *  - l'atelier riceve la stessa dichiarazione;
 *  - se numero d'ordine ed email corrispondono, la dichiarazione finisce nelle note dell'ordine
 *    e apre il riquadro «Reso» (se non c'era già).
 * La dichiarazione vale anche quando l'ordine non si trova: non si scarta mai, la controlla l'atelier.
 *
 * @package FacileAtelier\WooCommerce
 */

namespace FacileAtelier\WooCommerce;

defined( 'ABSPATH' ) || exit;

final class Withdrawal {

	public const SHORTCODE   = 'ms_recesso';
	public const PAGE_OPTION = 'ms_shop_withdrawal_page';
	private const NONCE      = 'ms_withdrawal';
	private const LIMIT      = 5; // Dichiarazioni all'ora dallo stesso indirizzo.

	public static function init(): void {
		add_shortcode( self::SHORTCODE, array( self::class, 'render' ) );
		add_action( 'template_redirect', array( self::class, 'no_cache' ) );
		add_action( 'woocommerce_email_after_order_table', array( self::class, 'email_link' ), 30, 4 );
		add_action( 'woocommerce_order_details_after_order_table', array( self::class, 'order_link' ), 30 );
	}

	/** Indirizzo della pagina, '' se non è stata creata. */
	public static function url(): string {
		$id = (int) get_option( self::PAGE_OPTION );
		return $id && 'publish' === get_post_status( $id ) ? (string) get_permalink( $id ) : '';
	}

	public static function no_cache(): void {
		$id = (int) get_option( self::PAGE_OPTION );
		if ( $id && is_page( $id ) ) {
			do_action( 'litespeed_control_set_nocache', 'ms-shop: recesso' );
			nocache_headers();
		}
	}

	public static function render(): string {
		$data = array(
			'name'  => '',
			'order' => '',
			'email' => '',
			'items' => '',
		);

		if ( is_user_logged_in() ) {
			$user          = wp_get_current_user();
			$data['name']  = trim( $user->first_name . ' ' . $user->last_name );
			$data['email'] = $user->user_email;
		}
		$data['order'] = isset( $_GET['ordine'] ) ? sanitize_text_field( wp_unslash( $_GET['ordine'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		$step = isset( $_POST['ms_withdrawal_step'] ) ? sanitize_key( wp_unslash( $_POST['ms_withdrawal_step'] ) ) : '';
		if ( '' === $step ) {
			return self::form( $data, array() );
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_ms_withdrawal_nonce'] ?? '' ) ), self::NONCE ) ) {
			return self::form( $data, array( __( 'La sessione è scaduta: controlla i dati e riprova.', 'facile-atelier-woocommerce' ) ) );
		}

		$data   = array(
			'name'  => mb_substr( sanitize_text_field( wp_unslash( $_POST['ms_withdrawal_name'] ?? '' ) ), 0, 100 ),
			'order' => mb_substr( ltrim( sanitize_text_field( wp_unslash( $_POST['ms_withdrawal_order'] ?? '' ) ), '# ' ), 0, 30 ),
			'email' => sanitize_email( wp_unslash( $_POST['ms_withdrawal_email'] ?? '' ) ),
			'items' => mb_substr( trim( sanitize_textarea_field( wp_unslash( $_POST['ms_withdrawal_items'] ?? '' ) ) ), 0, 500 ),
		);
		$errors = array();
		if ( '' === $data['name'] ) {
			$errors[] = __( 'Scrivi il tuo nome e cognome.', 'facile-atelier-woocommerce' );
		}
		if ( '' === $data['order'] ) {
			$errors[] = __( 'Indica il numero dell\'ordine: lo trovi nell\'email di conferma.', 'facile-atelier-woocommerce' );
		}
		if ( ! is_email( $data['email'] ) ) {
			$errors[] = __( 'Scrivi un indirizzo email valido: lì ti mandiamo la ricevuta del recesso.', 'facile-atelier-woocommerce' );
		}
		if ( $errors || 'edit' === $step || ! empty( $_POST['ms_withdrawal_website'] ) ) {
			return self::form( $data, $errors );
		}
		if ( 'confirm' !== $step ) {
			return self::review( $data );
		}
		return self::submit( $data );
	}

	private static function form( array $data, array $errors ): string {
		ob_start();
		?>
		<div class="ms-withdrawal woocommerce">
			<?php if ( $errors ) : ?>
				<ul class="woocommerce-error" role="alert">
					<?php foreach ( $errors as $error ) : ?>
						<li><?php echo esc_html( $error ); ?></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
			<form class="ms-withdrawal__form" method="post" action="<?php echo esc_url( get_permalink() . '#ms-recesso' ); ?>" id="ms-recesso">
				<p class="form-row">
					<label for="ms-withdrawal-name"><?php esc_html_e( 'Nome e cognome', 'facile-atelier-woocommerce' ); ?></label>
					<input type="text" class="input-text" id="ms-withdrawal-name" name="ms_withdrawal_name" autocomplete="name" required value="<?php echo esc_attr( $data['name'] ); ?>">
				</p>
				<p class="form-row">
					<label for="ms-withdrawal-order"><?php esc_html_e( 'Numero dell\'ordine', 'facile-atelier-woocommerce' ); ?></label>
					<input type="text" class="input-text" id="ms-withdrawal-order" name="ms_withdrawal_order" required value="<?php echo esc_attr( $data['order'] ); ?>">
				</p>
				<p class="form-row">
					<label for="ms-withdrawal-email"><?php esc_html_e( 'Email a cui mandare la ricevuta', 'facile-atelier-woocommerce' ); ?></label>
					<input type="email" class="input-text" id="ms-withdrawal-email" name="ms_withdrawal_email" autocomplete="email" required value="<?php echo esc_attr( $data['email'] ); ?>">
				</p>
				<p class="form-row">
					<label for="ms-withdrawal-items"><?php esc_html_e( 'Quali articoli (facoltativo: lascia vuoto per tutto l\'ordine)', 'facile-atelier-woocommerce' ); ?></label>
					<textarea class="input-text" id="ms-withdrawal-items" name="ms_withdrawal_items" rows="3" maxlength="500"><?php echo esc_textarea( $data['items'] ); ?></textarea>
				</p>
				<p hidden>
					<label>Sito web<input type="text" name="ms_withdrawal_website" tabindex="-1" autocomplete="off"></label>
				</p>
				<input type="hidden" name="ms_withdrawal_step" value="review">
				<?php wp_nonce_field( self::NONCE, '_ms_withdrawal_nonce', false ); ?>
				<p><button type="submit" class="button"><?php esc_html_e( 'Continua', 'facile-atelier-woocommerce' ); ?></button></p>
			</form>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/** @return array<string, string> Etichetta => valore della dichiarazione. */
	private static function summary( array $data ): array {
		return array(
			__( 'Nome e cognome', 'facile-atelier-woocommerce' ) => $data['name'],
			__( 'Ordine', 'facile-atelier-woocommerce' )         => $data['order'],
			__( 'Email', 'facile-atelier-woocommerce' )          => $data['email'],
			__( 'Articoli', 'facile-atelier-woocommerce' )       => '' !== $data['items'] ? $data['items'] : __( 'Tutto l\'ordine', 'facile-atelier-woocommerce' ),
		);
	}

	private static function review( array $data ): string {
		ob_start();
		?>
		<div class="ms-withdrawal woocommerce" id="ms-recesso">
			<p><?php esc_html_e( 'Stai per comunicare che recedi dal contratto di acquisto con questi dati. Controllali e conferma.', 'facile-atelier-woocommerce' ); ?></p>
			<dl class="ms-withdrawal__summary">
				<?php foreach ( self::summary( $data ) as $label => $value ) : ?>
					<div><dt><?php echo esc_html( $label ); ?></dt><dd><?php echo nl2br( esc_html( $value ) ); ?></dd></div>
				<?php endforeach; ?>
			</dl>
			<form method="post" action="<?php echo esc_url( get_permalink() . '#ms-recesso' ); ?>">
				<?php foreach ( $data as $key => $value ) : ?>
					<textarea name="<?php echo esc_attr( 'ms_withdrawal_' . $key ); ?>" hidden><?php echo esc_textarea( $value ); ?></textarea>
				<?php endforeach; ?>
				<?php wp_nonce_field( self::NONCE, '_ms_withdrawal_nonce', false ); ?>
				<p class="ms-withdrawal__actions">
					<button type="submit" class="button" name="ms_withdrawal_step" value="confirm"><?php esc_html_e( 'Conferma recesso', 'facile-atelier-woocommerce' ); ?></button>
					<button type="submit" class="button button--ghost" name="ms_withdrawal_step" value="edit"><?php esc_html_e( 'Correggi i dati', 'facile-atelier-woocommerce' ); ?></button>
				</p>
			</form>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	private static function submit( array $data ): string {
		// Ricaricare la pagina dell'esito non rispedisce le email.
		$done = 'ms_recesso_' . md5( implode( '|', $data ) );
		if ( ! get_transient( $done ) ) {
			$key   = 'ms_recesso_ip_' . md5( (string) ( $_SERVER['REMOTE_ADDR'] ?? '' ) . wp_salt() ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			$count = (int) get_transient( $key );
			if ( $count >= self::LIMIT ) {
				return self::form( $data, array( __( 'Hai inviato troppe richieste in poco tempo. Riprova più tardi oppure scrivici per email.', 'facile-atelier-woocommerce' ) ) );
			}
			set_transient( $key, $count + 1, HOUR_IN_SECONDS );
			set_transient( $done, time(), HOUR_IN_SECONDS );
			self::record( $data );
		}

		$when = wp_date( 'j F Y, H:i', (int) ( get_transient( $done ) ?: time() ) );

		return '<div class="ms-withdrawal woocommerce" id="ms-recesso"><p class="woocommerce-message" role="status">'
			. esc_html(
				sprintf(
					/* translators: 1: data e ora, 2: email */
					__( 'Recesso inviato il %1$s. La ricevuta è in arrivo a %2$s.', 'facile-atelier-woocommerce' ),
					$when,
					$data['email']
				)
			)
			. '</p><p>' . esc_html__( 'Rispedisci o riconsegna gli articoli entro 14 giorni da oggi, come descritto nella pagina Resi e rimborsi.', 'facile-atelier-woocommerce' ) . '</p></div>';
	}

	/** Ordine con quel numero e quella email di fatturazione. */
	private static function find_order( string $number, string $email ): ?\WC_Order {
		$order = ctype_digit( $number ) ? wc_get_order( (int) $number ) : null;
		if ( ! $order instanceof \WC_Order || $order instanceof \WC_Order_Refund ) {
			return null;
		}
		return 0 === strcasecmp( $order->get_billing_email(), $email ) ? $order : null;
	}

	private static function record( array $data ): void {
		$when  = wp_date( 'j F Y, H:i:s T' );
		$order = self::find_order( $data['order'], $data['email'] );
		$lines = array( __( 'Dichiarazione di recesso dal contratto di acquisto', 'facile-atelier-woocommerce' ) );
		foreach ( self::summary( $data ) as $label => $value ) {
			$lines[] = $label . ': ' . $value;
		}
		$lines[] = __( 'Inviata il', 'facile-atelier-woocommerce' ) . ': ' . $when;
		$text    = implode( "\n", $lines );

		// Traccia che non dipende dalla consegna delle email.
		wc_get_logger()->info( $text, array( 'source' => 'ms-recesso' ) );

		if ( $order ) {
			$order->add_order_note( $text );
			if ( ! Returns::get( $order ) ) {
				$items = array();
				foreach ( array_keys( Returns::returnable_items( $order ) ) as $item_id ) {
					$items[ $item_id ] = 1;
				}
				$order->update_meta_data(
					Returns::META,
					array(
						'status'  => 'requested',
						'source'  => 'withdrawal',
						'items'   => $items,
						'reason'  => '',
						'note'    => '' !== $data['items'] ? $data['items'] : __( 'Recesso inviato dal modulo online.', 'facile-atelier-woocommerce' ),
						'method'  => Returns::METHOD_SHIP,
						'created' => time(),
						'history' => array(
							array(
								'status'  => 'requested',
								'time'    => time(),
								'message' => '',
							),
						),
					)
				);
				$order->save();
			}
		}

		$html    = '<p>' . nl2br( esc_html( $text ) ) . '</p>';
		$page    = self::url();
		$subject = sprintf(
			/* translators: %s: numero d'ordine */
			__( 'Ricevuta del recesso, ordine %s', 'facile-atelier-woocommerce' ),
			$data['order']
		);
		$mailer = WC()->mailer();

		$customer = '<p>' . esc_html__( 'Abbiamo ricevuto la tua dichiarazione di recesso. Eccone il contenuto.', 'facile-atelier-woocommerce' ) . '</p>' . $html
			. '<p>' . esc_html__( 'Rispedisci o riconsegna gli articoli entro 14 giorni dalla data di invio. Conserva la ricevuta della spedizione.', 'facile-atelier-woocommerce' ) . '</p>'
			. ( $page ? '<p><a href="' . esc_url( $page ) . '">' . esc_html__( 'Pagina del recesso', 'facile-atelier-woocommerce' ) . '</a></p>' : '' );
		$mailer->send( $data['email'], $subject, $mailer->wrap_message( __( 'Recesso ricevuto', 'facile-atelier-woocommerce' ), $customer ) );

		$to    = (string) apply_filters( 'ms_shop_withdrawal_recipient', get_option( 'woocommerce_stock_email_recipient' ) ?: get_option( 'admin_email' ) );
		$check = $order
			? '<p><a href="' . esc_url( $order->get_edit_order_url() ) . '">' . esc_html__( 'Apri l\'ordine', 'facile-atelier-woocommerce' ) . '</a></p>'
			: '<p><strong>' . esc_html__( 'Numero ed email non corrispondono a nessun ordine: controlla a mano. La dichiarazione resta valida.', 'facile-atelier-woocommerce' ) . '</strong></p>';
		$mailer->send( $to, $subject, $mailer->wrap_message( __( 'Nuovo recesso', 'facile-atelier-woocommerce' ), $html . $check ) );
	}

	/**
	 * Link nelle email d'ordine alla cliente.
	 *
	 * @param \WC_Order $order         Ordine.
	 * @param bool      $sent_to_admin Email per l'atelier.
	 * @param bool      $plain_text    Testo semplice.
	 * @param mixed     $email         Email.
	 */
	public static function email_link( $order, $sent_to_admin = false, $plain_text = false, $email = null ): void {
		$url = self::url();
		if ( $sent_to_admin || ! $url || ! $order instanceof \WC_Order || ! $order->has_status( array( 'processing', 'completed', 'on-hold' ) ) ) {
			return;
		}
		$url = add_query_arg( 'ordine', $order->get_order_number(), $url );
		if ( $plain_text ) {
			echo "\n" . esc_html__( 'Recedere dal contratto qui', 'facile-atelier-woocommerce' ) . ': ' . esc_url( $url ) . "\n";
			return;
		}
		printf( '<p><a href="%s">%s</a></p>', esc_url( $url ), esc_html__( 'Recedere dal contratto qui', 'facile-atelier-woocommerce' ) );
	}

	/** Link nel dettaglio dell'ordine e nella conferma, anche senza account. */
	public static function order_link( $order ): void {
		$url = self::url();
		if ( ! $url || ! $order instanceof \WC_Order || $order->has_status( array( 'cancelled', 'failed', 'refunded' ) ) ) {
			return;
		}
		printf(
			'<p class="ms-withdrawal-link"><a href="%s">%s</a></p>',
			esc_url( add_query_arg( 'ordine', $order->get_order_number(), $url ) ),
			esc_html__( 'Recedere dal contratto qui', 'facile-atelier-woocommerce' )
		);
	}
}
