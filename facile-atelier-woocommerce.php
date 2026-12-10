<?php
/**
 * Plugin Name:       Facile Atelier per WooCommerce
 * Description:       Collega il negozio WooCommerce al gestionale Facile Atelier: vetrina protetta (in vendita solo ciò che il gestionale pubblica in vendita), pezzi unici con condizione, misure e imperfezioni, capi venduti, filtri del catalogo, campi fattura, resi e recesso con il contratto ordini letto dal gestionale. Indipendente dal tema.
 * Version:           0.3.0
 * Author:            Facile Atelier
 * Author URI:        https://facileatelier.it
 * Requires at least: 6.6
 * Requires PHP:      8.2
 * Requires Plugins:  woocommerce
 * Text Domain:       facile-atelier-woocommerce
 * WC requires at least: 9.0
 *
 * @package FacileAtelier\WooCommerce
 */

defined( 'ABSPATH' ) || exit;

define( 'FA_WC_VERSION', '0.3.0' );
define( 'FA_WC_DIR', __DIR__ );
define( 'FA_WC_URL', plugin_dir_url( __FILE__ ) );

// Dichiara la compatibilità con HPOS (tabelle ordini dedicate) e con carrello e checkout a blocchi.
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);

/*
 * Nomi stabili. Il prefisso `ms_` è quello del connettore, uguale su ogni negozio: non va
 * cambiato, perché è salvato nei dati o letto da fuori:
 *  - campo REST `ms_shop` degli ordini, letto dall'adapter di Facile Atelier (uno solo per tutti);
 *  - meta `_ms_return`, `_ms_defects`, `_ms_defects_accepted`, `_ms_fit`, tassonomie `ms_<filtro>`,
 *    opzioni `ms_shop_*`, email `ms_return_*` (impostazioni salvate da WooCommerce);
 *  - hook `ms_shop_*`, shortcode `[ms_recesso]`.
 * Sono invece generici e propri del connettore: namespace della Store API `facile-atelier`,
 * blocco `facile-atelier/imperfezioni`, campi fattura `<namespace>/<campo>` (filtro
 * `facile_atelier_invoice_field_namespace`, default `facile-atelier`).
 */

/**
 * Moduli del connettore, nell'ordine di caricamento.
 */
const FA_WC_MODULES = array(
	'catalog'        => 'Catalog',
	'purchasable'    => 'Purchasable',
	'filters'        => 'Filters',
	'facets'         => 'Facets',
	'piece'          => 'Piece',
	'invoice-fields' => 'InvoiceFields',
	'sold-pieces'    => 'SoldPieces',
	'returns'        => 'Returns',
	'withdrawal'     => 'Withdrawal',
	'defects'        => 'Defects',
	'channel-api'    => 'ChannelApi',
	'frontend'       => 'Frontend',
);

add_action(
	'plugins_loaded',
	function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}
		foreach ( FA_WC_MODULES as $file => $class ) {
			require FA_WC_DIR . '/includes/class-' . $file . '.php';
		}
		foreach ( FA_WC_MODULES as $class ) {
			( '\\FacileAtelier\\WooCommerce\\' . $class )::init();
		}

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			require FA_WC_DIR . '/includes/class-cli.php';
			\WP_CLI::add_command( 'facile-atelier', \FacileAtelier\WooCommerce\CLI::class );
		}

		/**
		 * Il connettore è pronto: i plugin del negozio si agganciano qui.
		 */
		do_action( 'facile_atelier_loaded' );
	},
	5
);

/*
 * All'attivazione i prodotti già presenti non hanno ancora l'indice dei filtri (si scrive al
 * salvataggio): lo ricostruisce Action Scheduler in background, a gruppi.
 * Se non si può accodare, `wp facile-atelier reindex` fa lo stesso a mano.
 */
register_activation_hook(
	__FILE__,
	function () {
		if ( function_exists( 'as_enqueue_async_action' ) && did_action( 'action_scheduler_init' ) ) {
			as_enqueue_async_action( 'facile_atelier_reindex', array( 0 ), 'facile-atelier' );
		}
	}
);
