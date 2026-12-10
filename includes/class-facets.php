<?php
/**
 * Opzioni e conteggi dei filtri, nel contesto dei filtri già scelti.
 *
 * Per ogni categoria dello Shop si costruisce una volta un indice compatto: gli ID dei capi
 * disponibili (pubblicati, in vendita, non esauriti, visibili nel catalogo) e, per ogni
 * opzione di ogni filtro del registro, gli ID dei capi che la hanno. Bastano tre query
 * (capi, termini, meta), qualunque sia il numero di filtri e di opzioni.
 *
 * L'indice sta in un transient per categoria con un numero di versione: ogni reindicizzazione
 * (salvataggio di un prodotto da Facile Atelier, cambio di scorte, `wp ms-shop reindex`)
 * incrementa la versione e i transient vecchi vengono ricostruiti alla prima richiesta.
 *
 * I conteggi si calcolano in PHP per intersezione: per un filtro valgono tutti gli altri
 * filtri scelti ma non il suo (selezione multipla in OR dentro il filtro, AND fra filtri),
 * così "Taglia 40 (3)" dice quanti capi si vedrebbero aggiungendo la 40.
 *
 * Le misure ("Le tue misure") non hanno opzioni: l'indice tiene per ogni capo i suoi vettori
 * di misura (meta _ms_fit) e le misure scritte formano un solo insieme di capi, valutato per
 * variante (Filters::fits()), che vale come contesto per tutti gli altri filtri. La query
 * principale usa lo stesso insieme (Facets::fitting_ids()), così griglia e conteggi coincidono.
 * Con l'interruttore "anche senza misure" (?misure_tutti=1) l'insieme comprende i capi della
 * categoria senza quelle voci; l'interruttore compare fra i filtri attivi finché c'è una misura.
 *
 * @package FacileAtelier\WooCommerce
 */

namespace FacileAtelier\WooCommerce;

defined( 'ABSPATH' ) || exit;

final class Facets {

	private const VERSION_OPTION = 'ms_shop_facets_version';
	private const TRANSIENT      = 'ms_facets_';

	/** Formato dell'indice in transient: cambiarlo ricostruisce gli indici salvati (2 = con le misure). */
	private const FORMAT = 2;

	/** Chiave dell'insieme delle misure fra i filtri scelti. */
	private const MEASURES = '__measures';

	/** @var array<int, array> Indici già letti in questa richiesta. */
	private static array $memo = array();

	public static function init(): void {
		foreach ( array( 'created_term', 'edited_term', 'delete_term' ) as $hook ) {
			add_action( $hook, array( self::class, 'on_term_change' ), 10, 3 );
		}
	}

	/**
	 * Un termine rinominato o una categoria spostata cambiano etichette e alberi.
	 */
	public static function on_term_change( $term_id, $tt_id, $taxonomy ): void {
		$taxonomies = array( 'product_cat' );
		foreach ( Filters::definitions() as $def ) {
			if ( isset( $def['taxonomy'] ) ) {
				$taxonomies[] = $def['taxonomy'];
			}
		}
		if ( in_array( $taxonomy, $taxonomies, true ) ) {
			self::flush();
		}
	}

	/** Invalida gli indici di tutte le categorie. */
	public static function flush(): void {
		update_option( self::VERSION_OPTION, (int) get_option( self::VERSION_OPTION, 0 ) + 1, true );
		self::$memo = array();
	}

	private static function version(): string {
		// La firma del registro: aggiungere o cambiare un filtro ricostruisce gli indici.
		$signature = array();
		foreach ( Filters::definitions() as $key => $def ) {
			$signature[ $key ] = array( $def['source'], $def['taxonomy'] ?? '', $def['meta_key'], array_keys( $def['bands'] ), array_map( 'array_keys', $def['bands_by_category'] ), $def['codes'] );
		}
		return self::FORMAT . ':' . (int) get_option( self::VERSION_OPTION, 0 ) . ':' . md5( (string) wp_json_encode( $signature ) );
	}

	/**
	 * Indice della categoria (sottocategorie comprese).
	 *
	 * @param \WP_Term|null $category Categoria; null = tutto lo Shop.
	 * @return array{ids: int[], options: array<string, array<string, array{label: string, ids: int[]}>>, fit: array<int, array>}
	 */
	public static function index( ?\WP_Term $category ): array {
		$root = $category ?: Catalog::root_term();
		$id   = $root ? (int) $root->term_id : 0;
		if ( isset( self::$memo[ $id ] ) ) {
			return self::$memo[ $id ];
		}

		$version = self::version();
		$cached  = get_transient( self::TRANSIENT . $id );
		if ( is_array( $cached ) && ( $cached['v'] ?? '' ) === $version ) {
			self::$memo[ $id ] = $cached['data'];
			return $cached['data'];
		}

		$data = self::build( $root );
		set_transient(
			self::TRANSIENT . $id,
			array(
				'v'    => $version,
				'data' => $data,
			),
			DAY_IN_SECONDS
		);
		self::$memo[ $id ] = $data;
		return $data;
	}

	/**
	 * @return array{ids: int[], options: array<string, array<string, array{label: string, ids: int[]}>>, fit: array<int, array>}
	 */
	private static function build( ?\WP_Term $root ): array {
		global $wpdb;

		$data = array(
			'ids'     => array(),
			'options' => array_fill_keys( array_keys( Filters::definitions() ), array() ),
			'fit'     => array(), // ID => vettori di misura, solo i capi che ne hanno.
		);
		if ( ! $root ) {
			return $data;
		}

		$ids = array_map(
			'intval',
			get_posts(
				array(
					'post_type'        => 'product',
					'post_status'      => 'publish',
					'fields'           => 'ids',
					'posts_per_page'   => -1,
					'no_found_rows'    => true,
					'suppress_filters' => true,
					'tax_query'        => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
						'relation' => 'AND',
						array(
							'taxonomy'         => 'product_cat',
							'field'            => 'term_id',
							'terms'            => array( (int) $root->term_id ),
							'include_children' => true,
						),
						array(
							'taxonomy' => 'product_visibility',
							'field'    => 'name',
							'terms'    => array( 'exclude-from-catalog', 'outofstock' ),
							'operator' => 'NOT IN',
						),
					),
					'meta_query'       => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
						array(
							'key'   => Purchasable::META,
							'value' => Purchasable::SELLABLE,
						),
					),
				)
			)
		);
		$data['ids'] = $ids;
		if ( ! $ids ) {
			return $data;
		}

		// Le fasce di prezzo di questa categoria (gli Accessori hanno le loro).
		$defs = self::localize( $root );

		// Chi legge cosa: tassonomia => filtri, meta => filtri.
		$by_taxonomy = array();
		$by_meta     = array();
		$measures    = false;
		foreach ( $defs as $key => $def ) {
			if ( 'measure' === $def['source'] ) {
				$measures = true;
			} elseif ( 'price' === $def['source'] ) {
				$by_meta['_price'][] = $key;
			} elseif ( 'meta' === $def['source'] && '' !== $def['meta_key'] ) {
				$by_meta[ $def['meta_key'] ][] = $key;
			} elseif ( ! empty( $def['taxonomy'] ) ) {
				$by_taxonomy[ $def['taxonomy'] ][] = $key;
			}
		}

		foreach ( array_chunk( $ids, 500 ) as $chunk ) {
			$in = implode( ',', $chunk ); // Interi, già validati.

			if ( $by_taxonomy ) {
				$tax_in = implode( ',', array_fill( 0, count( $by_taxonomy ), '%s' ) );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$rows = $wpdb->get_results( $wpdb->prepare( "SELECT tr.object_id, tt.taxonomy, t.slug, t.name FROM {$wpdb->term_relationships} tr INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id INNER JOIN {$wpdb->terms} t ON t.term_id = tt.term_id WHERE tt.taxonomy IN ($tax_in) AND tr.object_id IN ($in)", array_keys( $by_taxonomy ) ) );
				foreach ( $rows as $row ) {
					foreach ( $by_taxonomy[ $row->taxonomy ] as $key ) {
						self::add( $data, $key, (string) $row->slug, (string) $row->name, (int) $row->object_id );
					}
				}
			}

			if ( $by_meta ) {
				$meta_in = implode( ',', array_fill( 0, count( $by_meta ), '%s' ) );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$rows = $wpdb->get_results( $wpdb->prepare( "SELECT post_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE meta_key IN ($meta_in) AND post_id IN ($in) AND meta_value <> ''", array_keys( $by_meta ) ) );
				foreach ( $rows as $row ) {
					foreach ( $by_meta[ $row->meta_key ] as $key ) {
						$def = $defs[ $key ];
						if ( 'price' === $def['source'] ) {
							$band = self::band( $def['bands'], (float) $row->meta_value );
							if ( null !== $band ) {
								self::add( $data, $key, $band, (string) $def['bands'][ $band ][2], (int) $row->post_id );
							}
						} else {
							$label = trim( wp_strip_all_tags( (string) $row->meta_value ) );
							self::add( $data, $key, sanitize_title( $label ), $label, (int) $row->post_id );
						}
					}
				}
			}

			if ( $measures ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$rows = $wpdb->get_results( $wpdb->prepare( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s AND post_id IN ($in)", Filters::META_FIT ) );
				foreach ( $rows as $row ) {
					$vectors = Filters::decode_fit( $row->meta_value );
					if ( $vectors ) {
						$data['fit'][ (int) $row->post_id ] = $vectors;
					}
				}
			}
		}

		foreach ( $data['options'] as $key => &$options ) {
			foreach ( $options as &$option ) {
				$option['ids'] = array_values( array_unique( $option['ids'] ) );
			}
			unset( $option );
			$options = self::sort( $defs[ $key ], $options );
		}
		unset( $options );

		return $data;
	}

	/**
	 * Il registro con le fasce di prezzo della categoria al posto di quelle generali.
	 *
	 * @return array<string, array>
	 */
	private static function localize( ?\WP_Term $category ): array {
		$defs = Filters::definitions();
		foreach ( $defs as $key => $def ) {
			if ( 'price' === $def['source'] ) {
				$defs[ $key ]['bands'] = Filters::bands( $def, $category );
			}
		}
		return $defs;
	}

	private static function add( array &$data, string $key, string $value, string $label, int $product_id ): void {
		if ( '' === $value ) {
			return;
		}
		if ( ! isset( $data['options'][ $key ][ $value ] ) ) {
			$data['options'][ $key ][ $value ] = array(
				'label' => $label,
				'ids'   => array(),
			);
		}
		$data['options'][ $key ][ $value ]['ids'][] = $product_id;
	}

	/**
	 * Fascia di un prezzo: (min, max], la prima comprende lo 0.
	 */
	private static function band( array $bands, float $price ): ?string {
		foreach ( $bands as $value => list( $min, $max ) ) {
			$above = $min > 0 ? $price > $min : $price >= 0;
			if ( $above && ( null === $max || $price <= $max ) ) {
				return (string) $value;
			}
		}
		return null;
	}

	private static function sort( array $def, array $options ): array {
		$sort = $def['sort'];
		// Prima le parole chiave: "count" è anche una funzione PHP, is_callable() la accetterebbe.
		if ( ! in_array( $sort, array( 'size', 'name', 'count', 'none' ), true ) && is_callable( $sort ) ) {
			uasort( $options, fn( $a, $b ) => (int) call_user_func( $sort, $a['label'], $b['label'] ) );
		} elseif ( 'size' === $sort ) {
			uasort( $options, fn( $a, $b ) => Filters::compare_sizes( $a['label'], $b['label'] ) );
		} elseif ( 'count' === $sort ) {
			uasort( $options, fn( $a, $b ) => count( $b['ids'] ) <=> count( $a['ids'] ) ?: strnatcasecmp( $a['label'], $b['label'] ) );
		} elseif ( 'none' === $sort && 'price' === $def['source'] ) {
			$order   = array_flip( array_map( 'strval', array_keys( $def['bands'] ) ) );
			uksort( $options, fn( $a, $b ) => ( $order[ $a ] ?? 99 ) <=> ( $order[ $b ] ?? 99 ) );
		} elseif ( 'none' !== $sort ) {
			uasort( $options, fn( $a, $b ) => strnatcasecmp( remove_accents( $a['label'] ), remove_accents( $b['label'] ) ) );
		}
		return $options;
	}

	/**
	 * Capi della categoria che vanno bene per queste misure, dal più vicino (per la query principale).
	 *
	 * @param \WP_Term|null         $category Categoria; null = tutto lo Shop.
	 * @param array<string, float> $wanted   Chiave del filtro => cm.
	 * @param bool                 $all      Anche i capi senza quelle voci (interruttore).
	 * @return int[]
	 */
	public static function fitting_ids( ?\WP_Term $category, array $wanted, bool $all = false ): array {
		$index = self::index( $category );
		return Filters::fitting( $index['ids'], $index['fit'] ?? array(), $wanted, $all );
	}

	/**
	 * Valori originali di un meta che corrispondono agli slug richiesti (per la meta_query).
	 *
	 * @param string[] $slugs Slug dall'URL.
	 * @return string[]
	 */
	public static function meta_values( string $meta_key, array $slugs ): array {
		global $wpdb;
		$cache_key = 'ms_meta_values_' . md5( $meta_key );
		$all       = wp_cache_get( $cache_key, 'facile-atelier' );
		if ( ! is_array( $all ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$all = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value <> '' LIMIT 500", $meta_key ) );
			wp_cache_set( $cache_key, $all, 'facile-atelier', HOUR_IN_SECONDS );
		}
		return array_values( array_filter( $all, fn( $v ) => in_array( sanitize_title( trim( wp_strip_all_tags( (string) $v ) ) ), $slugs, true ) ) );
	}

	/**
	 * Tutto quello che serve al tema per disegnare i filtri.
	 *
	 * @param \WP_Term|null $category Categoria; null = tutto lo Shop.
	 * @return array{
	 *     filters: array<string, array>,
	 *     active: array<int, array{key: string, value: string, label: string, group: string, url: string}>,
	 *     count: int,
	 *     total: int,
	 *     clear_url: string,
	 *     measures_all: bool
	 * }
	 */
	public static function state( ?\WP_Term $category ): array {
		$index     = self::index( $category );
		$selection = Filters::selection();
		$base      = array_flip( $index['ids'] );

		// Capi che soddisfano ciascun filtro scelto (OR fra i suoi valori). Le misure insieme, per variante.
		$match  = array();
		$wanted = Filters::measure_selection();
		$all    = Filters::include_missing();
		if ( $wanted ) {
			$match[ self::MEASURES ] = array_flip( Filters::fitting( $index['ids'], $index['fit'] ?? array(), $wanted, $all ) );
		}
		foreach ( $selection as $key => $values ) {
			if ( isset( $wanted[ $key ] ) ) {
				continue;
			}
			$set = array();
			foreach ( $values as $value ) {
				if ( isset( $index['options'][ $key ][ $value ] ) ) {
					$set += array_flip( $index['options'][ $key ][ $value ]['ids'] );
				}
			}
			$match[ $key ] = $set;
		}

		$total = $base;
		foreach ( $match as $set ) {
			$total = array_intersect_key( $total, $set );
		}

		// Le voci di misura che qualche capo della categoria ha davvero (gli Accessori non ne hanno).
		$codes = array();
		foreach ( $index['fit'] ?? array() as $product_id => $vectors ) {
			if ( isset( $base[ $product_id ] ) ) {
				foreach ( $vectors as $vector ) {
					$codes += $vector;
				}
			}
		}

		$filters = array();
		$active  = array();
		foreach ( self::localize( $category ?: Catalog::root_term() ) as $key => $def ) {
			// Contesto di questo filtro: tutti gli altri filtri scelti, non il suo.
			$context = $base;
			foreach ( $match as $other => $set ) {
				if ( $other !== $key ) {
					$context = array_intersect_key( $context, $set );
				}
			}

			$chosen = $selection[ $key ] ?? array();

			if ( 'measure' === $def['source'] ) {
				foreach ( $chosen as $value ) {
					$without         = $selection;
					$without[ $key ] = array();
					$active[]        = array(
						'key'   => $key,
						'value' => $value,
						/* translators: 1: nome della misura (Busto), 2: centimetri */
						'label' => sprintf( __( '%1$s %2$s cm', 'facile-atelier-woocommerce' ), $def['label'], Piece::format_number( (float) $value ) ),
						'group' => $def['label'],
						'url'   => Filters::url( $without ),
					);
				}
				$filters[ $key ] = $def + array(
					'options'  => array(),
					'selected' => $chosen,
					'value'    => $chosen ? Piece::format_number( (float) $chosen[0] ) : '',
					'min'      => Filters::MEASURE_MIN,
					'max'      => Filters::MEASURE_MAX,
					// Compare se qualche capo qui ha questa misura, o se è già scritta (resta togliibile).
					'visible'  => (bool) array_intersect_key( $codes, array_flip( $def['codes'] ) ) || $chosen,
				);
				continue;
			}

			$options = array();
			foreach ( $index['options'][ $key ] ?? array() as $value => $option ) {
				$value             = (string) $value; // Le chiavi "40", "42" diventano interi in PHP.
				$options[ $value ] = array(
					'value'    => $value,
					'label'    => $option['label'],
					'count'    => count( array_intersect_key( array_flip( $option['ids'] ), $context ) ),
					'selected' => in_array( $value, $chosen, true ),
					'swatch'   => 'color' === $def['type'] ? Filters::swatch( $option['label'] ) : null,
				);
			}
			// Un valore scelto che qui non esiste più (capo venduto, link vecchio) resta togliibile.
			foreach ( $chosen as $value ) {
				if ( ! isset( $options[ $value ] ) ) {
					$options[ $value ] = array(
						'value'    => $value,
						'label'    => self::label_for( $def, $value ),
						'count'    => 0,
						'selected' => true,
						'swatch'   => null,
					);
				}
			}

			foreach ( $chosen as $value ) {
				$without         = $selection;
				$without[ $key ] = array_values( array_diff( $chosen, array( $value ) ) );
				$active[]        = array(
					'key'   => $key,
					'value' => $value,
					'label' => $options[ $value ]['label'],
					'group' => $def['label'],
					'url'   => Filters::url( $without ),
				);
			}

			$filters[ $key ] = $def + array(
				'options'  => array_values( $options ),
				'selected' => $chosen,
				// Un filtro con una sola opzione non aiuta a scegliere.
				'visible'  => count( $options ) > 1 || $chosen,
			);
		}

		// L'interruttore delle misure è un filtro attivo come gli altri, togliibile dal suo chip.
		if ( $wanted && $all ) {
			$active[] = array(
				'key'   => Filters::MEASURES_ALL,
				'value' => '1',
				'label' => __( 'Anche i capi senza misure', 'facile-atelier-woocommerce' ),
				'group' => __( 'Le tue misure', 'facile-atelier-woocommerce' ),
				'url'   => Filters::url( $selection, false ),
			);
		}

		return array(
			'filters'      => $filters,
			'active'       => $active,
			'count'        => count( $active ),
			'total'        => count( $total ),
			'clear_url'    => Filters::url( array() ),
			'measures_all' => $all, // Interruttore "Mostra anche i capi senza misure" (parametro Filters::MEASURES_ALL).
		);
	}

	private static function label_for( array $def, string $value ): string {
		if ( 'price' === $def['source'] ) {
			return (string) ( Filters::all_bands( Filters::definition( $def['key'] ) )[ $value ][2] ?? $value ); // Il registro intero: $def qui ha le fasce della categoria.
		}
		if ( ! empty( $def['taxonomy'] ) ) {
			$term = get_term_by( 'slug', $value, $def['taxonomy'] );
			if ( $term instanceof \WP_Term ) {
				return $term->name;
			}
		}
		return $value;
	}
}
