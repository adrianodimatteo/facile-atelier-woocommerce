<?php
/**
 * Il catalogo in vendita: la categoria radice dello Shop e le sue discendenti.
 *
 * Facile Atelier pubblica i capi in vendita sotto una categoria radice (di default "shop"),
 * separata dalle categorie della vetrina. Lo slug si cambia con il filtro
 * `facile_atelier_shop_root_slug`.
 *
 * @package FacileAtelier\WooCommerce
 */

namespace FacileAtelier\WooCommerce;

defined( 'ABSPATH' ) || exit;

final class Catalog {

	public const DEFAULT_ROOT_SLUG = 'shop';

	/** @var int[]|null */
	private static ?array $tree = null;

	public static function init(): void {
		add_action( 'created_product_cat', array( self::class, 'reset_tree' ) );
		add_action( 'edited_product_cat', array( self::class, 'reset_tree' ) );
		add_action( 'delete_product_cat', array( self::class, 'reset_tree' ) );
	}

	/**
	 * Slug della categoria radice dello Shop.
	 */
	public static function root_slug(): string {
		/**
		 * Slug della categoria prodotto che contiene il catalogo in vendita.
		 *
		 * @param string $slug Slug, di default "shop".
		 */
		return (string) apply_filters( 'facile_atelier_shop_root_slug', self::DEFAULT_ROOT_SLUG );
	}

	/**
	 * La categoria radice dello Shop, se esiste.
	 */
	public static function root_term(): ?\WP_Term {
		$root = get_term_by( 'slug', self::root_slug(), 'product_cat' );
		return $root instanceof \WP_Term ? $root : null;
	}

	/**
	 * ID della categoria Shop e di tutte le sue discendenti.
	 *
	 * @return int[]
	 */
	public static function tree(): array {
		if ( null !== self::$tree ) {
			return self::$tree;
		}
		$root = self::root_term();
		if ( ! $root || $root->parent ) {
			return self::$tree = array();
		}
		$children   = get_term_children( $root->term_id, 'product_cat' );
		self::$tree = array_map( 'intval', array_merge( array( $root->term_id ), is_wp_error( $children ) ? array() : $children ) );
		return self::$tree;
	}

	public static function is_shop_product( int $product_id ): bool {
		$terms = get_the_terms( $product_id, 'product_cat' ); // Cache dei termini: è chiamata per ogni link a un prodotto.
		return $terms && ! is_wp_error( $terms ) && (bool) array_intersect( array_map( 'intval', wp_list_pluck( $terms, 'term_id' ) ), self::tree() );
	}

	/**
	 * La categoria più specifica del capo dentro lo Shop (breadcrumb, "altri pezzi", redirect dei venduti).
	 */
	public static function deepest_category( int $product_id ): ?\WP_Term {
		$terms = get_the_terms( $product_id, 'product_cat' );
		if ( ! $terms || is_wp_error( $terms ) ) {
			return null;
		}
		$best       = null;
		$best_depth = -1;
		foreach ( $terms as $term ) {
			if ( ! in_array( (int) $term->term_id, self::tree(), true ) ) {
				continue;
			}
			$depth = count( get_ancestors( $term->term_id, 'product_cat', 'taxonomy' ) );
			if ( $depth > $best_depth ) {
				$best       = $term;
				$best_depth = $depth;
			}
		}
		return $best;
	}

	public static function reset_tree(): void {
		self::$tree = null;
	}
}
