<?php
/**
 * Capi venduti senza pagine di errore.
 *
 * Due casi:
 *  1. il capo è venduto ma ancora pubblicato: negli elenchi (Shop, categorie delle
 *     Collezioni, marchi) non compare, come nel vecchio sito; la sua scheda resta
 *     raggiungibile dai link già dati (preferiti, condivisioni) con il badge "Venduto" e
 *     senza pulsante di acquisto;
 *  2. Facile Atelier lo ha messo in bozza (o è stato cestinato): il vecchio link non
 *     finisce in un 404, ma reindirizza alla sua categoria dello Shop con un avviso.
 *
 * @package FacileAtelier\WooCommerce
 */

namespace FacileAtelier\WooCommerce;

defined( 'ABSPATH' ) || exit;

final class SoldPieces {

	public const NOTICE_PARAM = 'venduto';

	public static function init(): void {
		add_action( 'template_redirect', array( self::class, 'redirect_unpublished' ), 5 );
		add_action( 'pre_get_posts', array( self::class, 'hide_sold_in_shop' ) );
		add_filter( 'posts_clauses', array( self::class, 'sold_last' ), 20, 2 );
		add_action( 'woocommerce_before_shop_loop', array( self::class, 'notice' ), 5 );
		add_filter( 'woocommerce_related_products', array( self::class, 'related_available_only' ), 20 );
	}

	/**
	 * "Altri pezzi unici" propone solo capi che si possono ancora comprare.
	 *
	 * @param int[] $ids ID dei prodotti correlati.
	 * @return int[]
	 */
	public static function related_available_only( $ids ): array {
		return array_values(
			array_filter(
				(array) $ids,
				function ( $id ) {
					$product = wc_get_product( $id );
					return $product && $product->is_in_stock();
				}
			)
		);
	}

	/**
	 * Negli elenchi dei capi (pagina Shop, categorie prodotto, marchi) solo i capi
	 * disponibili: un capo esaurito non si mostra. Le pagine costruite dal tema con query
	 * proprie devono fare lo stesso da sé.
	 *
	 * @param \WP_Query $query Query.
	 */
	public static function hide_sold_in_shop( \WP_Query $query ): void {
		if ( is_admin() || ! $query->is_main_query() || ! self::is_catalog( $query ) ) {
			return;
		}
		$tax_query   = (array) $query->get( 'tax_query' );
		$tax_query[] = array(
			'taxonomy' => 'product_visibility',
			'field'    => 'name',
			'terms'    => array( 'outofstock' ),
			'operator' => 'NOT IN',
		);
		$query->set( 'tax_query', $tax_query );
	}

	/**
	 * La query è un elenco di capi: la pagina Shop, una categoria prodotto o un marchio.
	 *
	 * @param \WP_Query $query Query.
	 */
	private static function is_catalog( \WP_Query $query ): bool {
		return $query->is_post_type_archive( 'product' )
			|| ( function_exists( 'wc_get_page_id' ) && $query->is_page( wc_get_page_id( 'shop' ) ) )
			|| $query->is_tax( 'product_cat' )
			|| $query->is_tax( 'product_brand' );
	}

	/**
	 * Quanti dei risultati della query principale sono venduti (per un conteggio onesto).
	 */
	public static function sold_in_main_query(): int {
		global $wp_query;
		if ( ! $wp_query instanceof \WP_Query || ! $wp_query->found_posts ) {
			return 0;
		}
		$vars                   = $wp_query->query_vars;
		$vars['tax_query']      = array_merge(
			(array) ( $vars['tax_query'] ?? array() ),
			array(
				array(
					'taxonomy' => 'product_visibility',
					'field'    => 'name',
					'terms'    => array( 'outofstock' ),
				),
			)
		);
		$vars['posts_per_page'] = 1;
		$vars['paged']          = 1;
		$vars['fields']         = 'ids';
		$vars['no_found_rows']  = false;
		$query                  = new \WP_Query( $vars );
		return (int) $query->found_posts;
	}

	/**
	 * Link a un capo non più pubblicato: 302 verso la categoria Shop del capo.
	 * 302 e non 301: se il capo torna disponibile il link deve tornare valido.
	 */
	public static function redirect_unpublished(): void {
		if ( ! is_404() ) {
			return;
		}

		$slug = (string) get_query_var( 'product' );
		if ( '' === $slug ) {
			$slug = (string) get_query_var( 'name' );
		}
		if ( '' === $slug ) {
			return;
		}

		$posts = get_posts(
			array(
				'name'             => sanitize_title( $slug ),
				'post_type'        => 'product',
				'post_status'      => array( 'draft', 'pending', 'private', 'trash' ),
				'posts_per_page'   => 1,
				'suppress_filters' => true,
			)
		);
		$post  = $posts[0] ?? null;

		// Anche nel cestino lo slug prende il suffisso __trashed.
		if ( ! $post ) {
			$posts = get_posts(
				array(
					'name'             => sanitize_title( $slug ) . '__trashed',
					'post_type'        => 'product',
					'post_status'      => 'trash',
					'posts_per_page'   => 1,
					'suppress_filters' => true,
				)
			);
			$post  = $posts[0] ?? null;
		}

		if ( ! $post || Purchasable::SELLABLE !== get_post_meta( $post->ID, Purchasable::META, true ) ) {
			return; // Solo i capi dello Shop: le Collezioni seguono le regole di Redirection.
		}

		$target = self::category_url( $post->ID );
		wp_safe_redirect( add_query_arg( self::NOTICE_PARAM, '1', $target ), 302, 'Facile Atelier' );
		exit;
	}

	/**
	 * La categoria più specifica del capo dentro lo Shop, altrimenti la pagina negozio.
	 */
	private static function category_url( int $product_id ): string {
		$term = Catalog::deepest_category( $product_id );
		$link = $term ? get_term_link( $term ) : '';
		return $link && ! is_wp_error( $link ) ? $link : wc_get_page_permalink( 'shop' );
	}

	/**
	 * Nei cataloghi, i capi esauriti dopo quelli disponibili (a parità, l'ordine scelto resta).
	 *
	 * @param array     $clauses Clausole SQL.
	 * @param \WP_Query $query   Query.
	 */
	public static function sold_last( array $clauses, \WP_Query $query ): array {
		if ( is_admin() || ! $query->is_main_query() || ! ( $query->is_post_type_archive( 'product' ) || $query->is_tax( 'product_cat' ) || $query->is_tax( 'product_brand' ) ) ) {
			return $clauses;
		}

		global $wpdb;
		if ( false === strpos( $clauses['join'], 'ms_stock' ) ) {
			$clauses['join'] .= " LEFT JOIN {$wpdb->wc_product_meta_lookup} ms_stock ON ms_stock.product_id = {$wpdb->posts}.ID ";
		}
		$clauses['orderby'] = "( ms_stock.stock_status = 'outofstock' ) ASC" . ( $clauses['orderby'] ? ', ' . $clauses['orderby'] : '' );

		return $clauses;
	}

	public static function notice(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- solo un avviso.
		if ( isset( $_GET[ self::NOTICE_PARAM ] ) ) {
			printf(
				'<p class="ms-sold-notice" role="status">%s</p>',
				esc_html__( 'Il capo che cercavi è stato venduto. Qui trovi gli altri pezzi della stessa categoria.', 'facile-atelier-woocommerce' )
			);
		}
	}
}
