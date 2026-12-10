<?php
/**
 * Comandi WP-CLI del connettore: `wp facile-atelier`.
 *
 * @package FacileAtelier\WooCommerce
 */

namespace FacileAtelier\WooCommerce;

defined( 'ABSPATH' ) || exit;

/**
 * Indice dei filtri e stato dei prodotti pubblicati da Facile Atelier.
 */
final class CLI {

	/**
	 * Ricostruisce l'indice dei filtri (taglia, colore e gli altri attributi del registro, misure per variante in _ms_fit) e svuota la cache dei conteggi.
	 *
	 * ## OPTIONS
	 *
	 * [--id=<product_id>]
	 * : Solo questo prodotto.
	 *
	 * ## EXAMPLES
	 *
	 *     wp facile-atelier reindex
	 *     wp facile-atelier reindex --id=19403
	 *
	 * @param array $args       Argomenti posizionali.
	 * @param array $assoc_args Opzioni.
	 */
	public function reindex( $args, $assoc_args ): void {
		$id     = isset( $assoc_args['id'] ) ? absint( $assoc_args['id'] ) : null;
		$result = Filters::reindex_all( $id ?: null );
		\WP_CLI::success( sprintf( 'Prodotti esaminati: %d. Con taglia o colore indicizzati: %d. Con misure indicizzate: %d.', $result['products'], $result['indexed'], $result['fitted'] ) );
	}

	/**
	 * Riepilogo: quanti prodotti in vendita, in vetrina, senza modalità, e lo stato dell'indice.
	 */
	public function status(): void {
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT COALESCE(m.meta_value, '(nessuna)') AS mode, COUNT(*) AS n
				 FROM {$wpdb->posts} p
				 LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = %s
				 WHERE p.post_type = 'product' AND p.post_status = 'publish'
				 GROUP BY mode",
				Purchasable::META
			),
			ARRAY_A
		);
		\WP_CLI\Utils\format_items( 'table', $rows, array( 'mode', 'n' ) );

		foreach ( array_keys( Filters::index_fields() ) as $taxonomy ) {
			\WP_CLI::log( sprintf( '%s: %d termini', $taxonomy, (int) wp_count_terms( array( 'taxonomy' => $taxonomy, 'hide_empty' => true ) ) ) );
		}
		$fitted = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = %s", Filters::META_FIT ) );
		\WP_CLI::log( sprintf( '%s: %d prodotti con misure', Filters::META_FIT, $fitted ) );
	}
}
