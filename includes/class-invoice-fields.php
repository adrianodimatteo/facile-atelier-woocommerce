<?php
/**
 * Dati per la fattura nel checkout a blocchi: codice fiscale, partita IVA, PEC, codice SDI.
 *
 * Usa l'API dei campi aggiuntivi di WooCommerce Blocks: i valori finiscono nell'ordine,
 * compaiono in admin, nelle email e nella REST API (quindi anche a Facile Atelier).
 * Tutti facoltativi: in Italia la fattura a un privato non è obbligatoria. Se la cliente
 * li compila, si controlla il formato; con la partita IVA serve anche PEC o codice SDI
 * (oppure "0000000" se non ne ha uno).
 *
 * @package FacileAtelier\WooCommerce
 */

namespace FacileAtelier\WooCommerce;

defined( 'ABSPATH' ) || exit;

final class InvoiceFields {

	// Seconda parte dell'id dei campi: l'id completo è "<namespace>/<campo>" (vedi id()).
	public const CF   = 'codice-fiscale';
	public const PIVA = 'partita-iva';
	public const PEC  = 'pec';
	public const SDI  = 'codice-sdi';

	public const DEFAULT_NAMESPACE = 'facile-atelier';

	/**
	 * Id completo di un campo, quello con cui WooCommerce salva il valore nell'ordine
	 * (meta `_wc_other/<id>`). Il namespace non va cambiato su un negozio che ha già ordini:
	 * i valori salvati con il vecchio non si leggerebbero più.
	 *
	 * @param string $field Una delle costanti CF, PIVA, PEC, SDI.
	 */
	public static function id( string $field ): string {
		/**
		 * Namespace degli id dei campi fattura.
		 *
		 * @param string $namespace Default "facile-atelier".
		 */
		$namespace = sanitize_title( (string) apply_filters( 'facile_atelier_invoice_field_namespace', self::DEFAULT_NAMESPACE ) );
		return ( '' !== $namespace ? $namespace : self::DEFAULT_NAMESPACE ) . '/' . $field;
	}

	public static function init(): void {
		add_action( 'woocommerce_init', array( self::class, 'register' ) );
		add_action( 'woocommerce_blocks_validate_location_order_fields', array( self::class, 'validate_group' ), 10, 2 );
	}

	public static function register(): void {
		if ( ! function_exists( 'woocommerce_register_additional_checkout_field' ) ) {
			return;
		}

		$fields = array(
			array(
				'id'                => self::id( self::CF ),
				'label'             => __( 'Codice fiscale (se ti serve la fattura)', 'facile-atelier-woocommerce' ),
				'optionalLabel'     => __( 'Codice fiscale (se ti serve la fattura)', 'facile-atelier-woocommerce' ),
				'attributes'        => array(
					'autocomplete'   => 'off',
					'maxLength'      => 16,
					'autocapitalize' => 'characters',
				),
				'sanitize_callback' => fn( $value ) => strtoupper( preg_replace( '/\s+/', '', (string) $value ) ),
				'validate_callback' => array( self::class, 'validate_cf' ),
			),
			array(
				'id'                => self::id( self::PIVA ),
				'label'             => __( 'Partita IVA (per le aziende)', 'facile-atelier-woocommerce' ),
				'optionalLabel'     => __( 'Partita IVA (per le aziende)', 'facile-atelier-woocommerce' ),
				'attributes'        => array(
					'autocomplete' => 'off',
					'maxLength'    => 13,
				),
				'sanitize_callback' => fn( $value ) => preg_replace( '/^IT|\D/i', '', (string) $value ),
				'validate_callback' => array( self::class, 'validate_piva' ),
			),
			array(
				'id'                => self::id( self::PEC ),
				'label'             => __( 'PEC per la fattura elettronica', 'facile-atelier-woocommerce' ),
				'optionalLabel'     => __( 'PEC per la fattura elettronica', 'facile-atelier-woocommerce' ),
				'attributes'        => array( 'autocomplete' => 'off' ),
				'sanitize_callback' => fn( $value ) => sanitize_email( (string) $value ),
				'validate_callback' => array( self::class, 'validate_pec' ),
			),
			array(
				'id'                => self::id( self::SDI ),
				'label'             => __( 'Codice destinatario SDI', 'facile-atelier-woocommerce' ),
				'optionalLabel'     => __( 'Codice destinatario SDI', 'facile-atelier-woocommerce' ),
				'attributes'        => array(
					'autocomplete'   => 'off',
					'maxLength'      => 7,
					'autocapitalize' => 'characters',
				),
				'sanitize_callback' => fn( $value ) => strtoupper( preg_replace( '/\s+/', '', (string) $value ) ),
				'validate_callback' => array( self::class, 'validate_sdi' ),
			),
		);

		foreach ( $fields as $field ) {
			woocommerce_register_additional_checkout_field(
				$field + array(
					'location' => 'order',
					'type'     => 'text',
					'required' => false,
				)
			);
		}
	}

	/**
	 * Codice fiscale di persona (16 caratteri) o di società (11 cifre).
	 *
	 * @return true|\WP_Error
	 */
	public static function validate_cf( $value ) {
		if ( '' === (string) $value ) {
			return true;
		}
		if ( preg_match( '/^[A-Z]{6}[0-9LMNPQRSTUV]{2}[A-EHLMPRST][0-9LMNPQRSTUV]{2}[A-Z][0-9LMNPQRSTUV]{3}[A-Z]$/', $value ) || preg_match( '/^\d{11}$/', $value ) ) {
			return true;
		}
		return new \WP_Error( 'ms_invalid_cf', __( 'Il codice fiscale non sembra corretto: controlla i 16 caratteri (o le 11 cifre per un\'azienda).', 'facile-atelier-woocommerce' ) );
	}

	/**
	 * @return true|\WP_Error
	 */
	public static function validate_piva( $value ) {
		if ( '' === (string) $value || preg_match( '/^\d{11}$/', $value ) ) {
			return true;
		}
		return new \WP_Error( 'ms_invalid_piva', __( 'La partita IVA italiana ha 11 cifre.', 'facile-atelier-woocommerce' ) );
	}

	/**
	 * @return true|\WP_Error
	 */
	public static function validate_pec( $value ) {
		if ( '' === (string) $value || is_email( $value ) ) {
			return true;
		}
		return new \WP_Error( 'ms_invalid_pec', __( 'L\'indirizzo PEC non è valido.', 'facile-atelier-woocommerce' ) );
	}

	/**
	 * @return true|\WP_Error
	 */
	public static function validate_sdi( $value ) {
		if ( '' === (string) $value || preg_match( '/^[A-Z0-9]{7}$/', $value ) ) {
			return true;
		}
		return new \WP_Error( 'ms_invalid_sdi', __( 'Il codice SDI ha 7 caratteri, lettere e numeri. Se non ne hai uno scrivi 0000000.', 'facile-atelier-woocommerce' ) );
	}

	/**
	 * Con la partita IVA serve un canale di recapito: PEC o codice SDI.
	 *
	 * @param \WP_Error $errors Errori.
	 * @param array     $fields Valori dei campi della posizione "order".
	 */
	public static function validate_group( \WP_Error $errors, array $fields ): void {
		$piva = $fields[ self::id( self::PIVA ) ] ?? '';
		$pec  = $fields[ self::id( self::PEC ) ] ?? '';
		$sdi  = $fields[ self::id( self::SDI ) ] ?? '';

		if ( '' !== $piva && '' === $pec && '' === $sdi ) {
			$errors->add( 'ms_invoice_channel', __( 'Per la fattura all\'azienda indica la PEC oppure il codice SDI.', 'facile-atelier-woocommerce' ) );
		}
	}
}
