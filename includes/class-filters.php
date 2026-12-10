<?php
/**
 * Filtri del catalogo dello Shop: registro, indice e query.
 *
 * Registro. Ogni filtro è una voce di Filters::definitions() (filtro WP `ms_shop_filters`):
 * chiave URL, etichetta, tipo di interfaccia, sorgente dei valori e ordinamento delle opzioni.
 * Il pannello (templates/filters/, o quello del tema) si disegna leggendo il registro, la query
 * e i conteggi (class-facets.php) si adattano da soli. Aggiungere un filtro = aggiungere una voce (vedi CLAUDE.md).
 *
 * Sorgenti:
 *  - attribute: un attributo locale di Facile Atelier (taglia, colore...), copiato in una
 *    tassonomia indice nascosta (ms_<chiave>) a ogni salvataggio del prodotto;
 *  - taxonomy:  una tassonomia del prodotto già esistente (product_brand);
 *  - price:     fasce di prezzo su _price;
 *  - meta:      un meta del prodotto con valori testuali (es. facile_condition);
 *  - measure:   "Le tue misure": la cliente scrive una misura (busto 88) e restano i capi
 *               che le vanno. Ogni voce dice quali code del gestionale legge (bust o chest) e
 *               la tolleranza di sartoria [sotto, sopra] in cm; un capo combacia se il suo
 *               intervallo [valore, fino a] tocca [misura − sotto, misura + sopra]. Le misure
 *               si valutano insieme e per variante: passa il capo con almeno una variante
 *               disponibile che soddisfa tutte le misure scritte (mai il seno da una taglia
 *               e la vita da un'altra). L'indice è il meta nascosto _ms_fit (Filters::META_FIT).
 *               Con ?misure_tutti=1 un capo senza una voce passa per quella voce. Con le misure
 *               scritte e senza un ordinamento scelto, i capi escono per vicinanza: prima quelli
 *               con tutte le misure, dal più vicino; poi quelli a cui ne manca qualcuna.
 *
 * Perché un indice per gli attributi: Facile Atelier invia taglia e colore come attributi
 * locali (per nome, non per ID), e WooCommerce non sa filtrarli. Convertirli in attributi
 * globali non regge: alla sincronizzazione successiva Facile Atelier li riscriverebbe locali.
 * I prodotti non vengono mai modificati. Regole dell'indice:
 *  - solo prodotti in vendita (facile_sales_mode = sellable) e pubblicati;
 *  - per i prodotti variabili, solo le varianti disponibili: una taglia venduta sparisce.
 *
 * URL del catalogo: ?taglia=40,42&colore=avorio&marca=pronovias&prezzo=500-1000&busto=88&vita=70,5
 * (valori separati da virgola; senza JS il form manda taglia[]=40&taglia[]=42, accettato uguale;
 * le misure hanno un valore solo, da 20 a 250 cm, con la virgola o il punto).
 *
 * @package FacileAtelier\WooCommerce
 */

namespace FacileAtelier\WooCommerce;

defined( 'ABSPATH' ) || exit;

final class Filters {

	/** Tipi di interfaccia: tutti a selezione multipla. */
	public const TYPES = array( 'chips', 'checkbox', 'color', 'bands', 'measure' );

	/** Sorgenti dei valori. */
	public const SOURCES = array( 'attribute', 'taxonomy', 'price', 'meta', 'measure' );

	/** Meta nascosto con le misure indicizzate: JSON, lista di vettori code => [valore, fino a], uno per variante. */
	public const META_FIT = '_ms_fit';

	/** Azione di Action Scheduler della reindicizzazione in background, e prodotti per gruppo. */
	public const REINDEX_HOOK  = 'facile_atelier_reindex';
	private const REINDEX_BATCH = 200;

	/** Misure accettate dal filtro, in cm. */
	public const MEASURE_MIN = 20;
	public const MEASURE_MAX = 250;

	/** Parametro URL dell'interruttore "Mostra anche i capi senza misure". */
	public const MEASURES_ALL = 'misure_tutti';

	/** La query principale va ordinata per vicinanza alle misure (vedi order_by_fit()). */
	private static bool $order_by_fit = false;

	/** @var array<string, array>|null */
	private static ?array $definitions = null;

	/** @var array<int, true> Prodotti da reindicizzare a fine richiesta. */
	private static array $queue = array();

	public static function init(): void {
		add_action( 'init', array( self::class, 'register_taxonomies' ) );

		// Facile Atelier fa più chiamate per prodotto (prodotto, immagini, una per variante):
		// si accoda e si indicizza una volta sola a fine richiesta.
		add_action( 'woocommerce_new_product', array( self::class, 'enqueue' ) );
		add_action( 'woocommerce_update_product', array( self::class, 'enqueue' ) );
		add_action( 'woocommerce_new_product_variation', array( self::class, 'enqueue_variation' ) );
		add_action( 'woocommerce_update_product_variation', array( self::class, 'enqueue_variation' ) );
		add_action( 'woocommerce_product_set_stock_status', array( self::class, 'enqueue' ) );
		add_action( 'woocommerce_variation_set_stock_status', array( self::class, 'enqueue_variation' ) );
		add_action( 'transition_post_status', array( self::class, 'on_status_change' ), 10, 3 );
		add_action( 'shutdown', array( self::class, 'flush_queue' ) );
		add_action( self::REINDEX_HOOK, array( self::class, 'reindex_batch' ) );

		add_action( 'pre_get_posts', array( self::class, 'apply_to_query' ) );
		// Dopo WooCommerce (priorità 10), che scrive l'ordinamento del catalogo.
		add_action( 'pre_get_posts', array( self::class, 'order_by_fit' ), 50 );
	}

	/* ------------------------------------------------------------------ Registro */

	/**
	 * I filtri del catalogo, nell'ordine in cui compaiono.
	 *
	 * Chiavi di ogni voce:
	 *  - label     etichetta (traducibile);
	 *  - type      chips (quadrati, per le taglie) | checkbox | color (con pallino) | bands (fasce) | measure (campo numerico);
	 *  - source    attribute | taxonomy | price | meta | measure;
	 *  - taxonomy  per attribute (default ms_<chiave>) e taxonomy;
	 *  - attributes per attribute: nomi dell'attributo locale che lo alimentano, minuscoli;
	 *  - meta_key  per meta;
	 *  - bands     per price: valore URL => [min escluso, max compreso o null, etichetta];
	 *  - bands_by_category per price: slug di product_cat => fasce proprie di quella categoria e delle
	 *              sue sottocategorie (vince la più vicina); altrove valgono `bands`;
	 *  - sort      size | name | count | none (ordine delle fasce) o callable( $a, $b ) sulle etichette;
	 *  - quick     tendina rapida nella barra su desktop (gli altri solo nel pannello "Filtri");
	 *  - pinned    riga rapida sempre visibile su telefono (le taglie, regola di DESIGN.md);
	 *  - search    con più di N opzioni compare la ricerca (0 = mai).
	 *  - empty     opzioni a zero nel contesto: hide (default) o disable (default per chips: la griglia delle taglie resta ferma).
	 *  - codes     per measure: voci del gestionale che la alimentano, in ordine di preferenza (bust, chest);
	 *  - tolerance per measure: [sotto, sopra] in cm (circonferenze 2/4, lunghezze 2/10, spalle 1/2).
	 *  Le voci measure il pannello le raccoglie in un solo gruppo, "Le tue misure", dove compare la prima.
	 *
	 * @return array<string, array>
	 */
	public static function definitions(): array {
		if ( null !== self::$definitions ) {
			return self::$definitions;
		}

		$defaults = array(
			'taglia' => array(
				'label'      => __( 'Taglia', 'facile-atelier-woocommerce' ),
				'type'       => 'chips',
				'source'     => 'attribute',
				'attributes' => array( 'taglia', 'tg', 'size' ),
				'sort'       => 'size',
				'quick'      => true,
				'pinned'     => true,
			),
			'colore' => array(
				'label'      => __( 'Colore', 'facile-atelier-woocommerce' ),
				'type'       => 'color',
				'source'     => 'attribute',
				'attributes' => array( 'colore', 'color' ),
				'sort'       => 'name',
				'quick'      => true,
			),
			'marca'  => array(
				'label'    => __( 'Marca', 'facile-atelier-woocommerce' ),
				'type'     => 'checkbox',
				'source'   => 'taxonomy',
				'taxonomy' => 'product_brand',
				'sort'     => 'name',
				'quick'    => true,
				'search'   => 8,
			),
			'prezzo' => array(
				'label'  => __( 'Prezzo', 'facile-atelier-woocommerce' ),
				'type'   => 'bands',
				'source' => 'price',
				// Fasce (min, max]: un capo a 1.000 € sta solo in "Da 500 a 1.000 €". La prima parte da 0 compreso.
				'bands'  => array(
					'0-500'     => array( 0, 500, __( 'Fino a 500 €', 'facile-atelier-woocommerce' ) ),
					'500-1000'  => array( 500, 1000, __( 'Da 500 a 1.000 €', 'facile-atelier-woocommerce' ) ),
					'1000-2000' => array( 1000, 2000, __( 'Da 1.000 a 2.000 €', 'facile-atelier-woocommerce' ) ),
					'2000-'     => array( 2000, null, __( 'Oltre 2.000 €', 'facile-atelier-woocommerce' ) ),
				),
				// Fasce proprie di una categoria (e delle sue sottocategorie): slug => fasce, con
				// chiavi diverse da quelle sopra. Le aggiunge il negozio con il filtro ms_shop_filters.
				'bands_by_category' => array(),
				'sort'   => 'none',
				'quick'  => true,
			),
			// Le tue misure: tolleranza delle circonferenze, la stessa della ricerca del gestionale.
			'busto'   => array(
				'label'     => __( 'Busto', 'facile-atelier-woocommerce' ),
				'type'      => 'measure',
				'source'    => 'measure',
				'codes'     => array( 'bust', 'chest' ),
				'tolerance' => array( 2, 4 ),
				'quick'     => true,
			),
			'vita'    => array(
				'label'     => __( 'Vita', 'facile-atelier-woocommerce' ),
				'type'      => 'measure',
				'source'    => 'measure',
				'codes'     => array( 'waist' ),
				'tolerance' => array( 2, 4 ),
				'quick'     => true,
			),
			'fianchi' => array(
				'label'     => __( 'Fianchi', 'facile-atelier-woocommerce' ),
				'type'      => 'measure',
				'source'    => 'measure',
				'codes'     => array( 'hips' ),
				'tolerance' => array( 2, 4 ),
				'quick'     => true,
			),
		);

		/**
		 * Filtri del catalogo dello Shop. Aggiungere, togliere o riordinare le voci.
		 *
		 * @param array<string, array> $defaults Voci del registro, chiave URL => definizione.
		 */
		$defs = (array) apply_filters( 'ms_shop_filters', $defaults );

		$out = array();
		foreach ( $defs as $key => $def ) {
			$key = sanitize_key( (string) $key );
			if ( '' === $key || ! is_array( $def ) || ! in_array( $def['source'] ?? '', self::SOURCES, true ) ) {
				continue;
			}
			$def = wp_parse_args(
				$def,
				array(
					'label'      => $key,
					'type'       => 'checkbox',
					'sort'       => 'name',
					'quick'      => false,
					'pinned'     => false,
					'search'     => 0,
					'attributes' => array(),
					'bands'      => array(),
					'bands_by_category' => array(),
					'meta_key'   => '',
					'empty'      => '',
					'codes'      => array(),
					'tolerance'  => array( 2, 4 ),
				)
			);
			if ( 'measure' === $def['source'] ) {
				// Una misura si scrive, non si sceglie da un elenco: tipo fisso.
				$def['type']  = 'measure';
				$def['codes'] = array_values( array_unique( array_filter( array_map( 'sanitize_key', (array) $def['codes'] ) ) ) );
				if ( ! $def['codes'] ) {
					continue;
				}
				$tolerance        = array_values( (array) $def['tolerance'] );
				$def['tolerance'] = array( max( 0.0, (float) ( $tolerance[0] ?? 2 ) ), max( 0.0, (float) ( $tolerance[1] ?? 4 ) ) );
				// Dove la scheda del capo salva la stessa misura nel browser (ms_misure): busto, poi torace.
				$codes        = Piece::measure_codes();
				$def['store'] = array_values( array_unique( array_map( fn( $code ) => $codes[ $code ][0] ?? str_replace( '_', '-', $code ), $def['codes'] ) ) );
			} elseif ( 'measure' === $def['type'] ) {
				$def['type'] = 'checkbox';
			}
			if ( ! in_array( $def['type'], self::TYPES, true ) ) {
				$def['type'] = 'checkbox';
			}
			if ( ! in_array( $def['empty'], array( 'hide', 'disable' ), true ) ) {
				$def['empty'] = 'chips' === $def['type'] ? 'disable' : 'hide';
			}
			if ( 'attribute' === $def['source'] ) {
				$def['taxonomy']   = $def['taxonomy'] ?? 'ms_' . $key;
				$def['attributes'] = array_map( 'strtolower', (array) $def['attributes'] );
			}
			// Voci incomplete: senza tassonomia, meta o fasce il filtro non saprebbe cosa cercare.
			if ( 'taxonomy' === $def['source'] && ( empty( $def['taxonomy'] ) || ! is_string( $def['taxonomy'] ) ) ) {
				continue;
			}
			if ( 'meta' === $def['source'] && '' === (string) $def['meta_key'] ) {
				continue;
			}
			if ( 'price' === $def['source'] && ! $def['bands'] ) {
				continue;
			}
			$by_category = array();
			foreach ( (array) $def['bands_by_category'] as $slug => $bands ) {
				if ( is_array( $bands ) && $bands ) {
					$by_category[ sanitize_title( (string) $slug ) ] = $bands;
				}
			}
			$def['bands_by_category'] = $by_category;
			$def['key']  = $key;
			$out[ $key ] = $def;
		}

		self::$definitions = $out;
		return $out;
	}

	public static function definition( string $key ): ?array {
		return self::definitions()[ $key ] ?? null;
	}

	/**
	 * Fasce di prezzo di una categoria: le sue in `bands_by_category`, altrimenti quelle della
	 * categoria madre più vicina che ne ha, altrimenti `bands`.
	 *
	 * @param array         $def      Voce del registro.
	 * @param \WP_Term|null $category Categoria del catalogo; null = tutto lo Shop.
	 * @return array<string, array>
	 */
	public static function bands( array $def, ?\WP_Term $category ): array {
		if ( $def['bands_by_category'] && $category instanceof \WP_Term && 'product_cat' === $category->taxonomy ) {
			$ids = array_merge( array( (int) $category->term_id ), get_ancestors( (int) $category->term_id, 'product_cat', 'taxonomy' ) );
			foreach ( $ids as $id ) {
				$term = get_term( $id, 'product_cat' );
				if ( $term instanceof \WP_Term && isset( $def['bands_by_category'][ $term->slug ] ) ) {
					return $def['bands_by_category'][ $term->slug ];
				}
			}
		}
		return $def['bands'];
	}

	/**
	 * Tutte le fasce note, di ogni categoria: per leggere l'URL e la query un link con le fasce
	 * di un'altra categoria resta valido (e il suo filtro resta togliibile).
	 *
	 * @return array<string, array>
	 */
	public static function all_bands( array $def ): array {
		$all = $def['bands'];
		foreach ( $def['bands_by_category'] as $bands ) {
			$all += $bands;
		}
		return $all;
	}

	/**
	 * Tassonomie indice => nomi di attributo che le alimentano.
	 *
	 * @return array<string, string[]>
	 */
	public static function index_fields(): array {
		$fields = array();
		foreach ( self::definitions() as $def ) {
			if ( 'attribute' === $def['source'] ) {
				$fields[ $def['taxonomy'] ] = $def['attributes'];
			}
		}
		return $fields;
	}

	/* ------------------------------------------------------------------ Indice */

	public static function register_taxonomies(): void {
		foreach ( self::definitions() as $def ) {
			if ( 'attribute' !== $def['source'] || taxonomy_exists( $def['taxonomy'] ) ) {
				continue;
			}
			register_taxonomy(
				$def['taxonomy'],
				'product',
				array(
					'label'             => $def['label'],
					'public'            => false,
					'show_ui'           => false,
					'show_in_rest'      => false,
					'show_admin_column' => false,
					'query_var'         => false,
					'rewrite'           => false,
					'hierarchical'      => false,
				)
			);
		}
	}

	public static function enqueue( $product_id ): void {
		self::$queue[ (int) $product_id ] = true;
	}

	public static function enqueue_variation( $variation_id ): void {
		$parent_id = wp_get_post_parent_id( (int) $variation_id );
		if ( $parent_id ) {
			self::enqueue( $parent_id );
		}
	}

	public static function on_status_change( $new_status, $old_status, $post ): void {
		if ( $new_status !== $old_status && $post instanceof \WP_Post && 'product' === $post->post_type ) {
			self::enqueue( $post->ID );
		}
	}

	public static function flush_queue(): void {
		if ( ! self::$queue ) {
			return;
		}
		foreach ( array_keys( self::$queue ) as $product_id ) {
			self::index_product( $product_id );
		}
		self::$queue = array();
		Facets::flush();
	}

	/**
	 * Ricalcola i termini indice (taglia, colore, ...) e le misure indicizzate di un prodotto.
	 *
	 * Misure (meta _ms_fit): un vettore per ogni variazione disponibile, con le sue misure o,
	 * se non ne ha, quelle del prodotto; uno solo per il prodotto semplice. Vettori uguali
	 * si contano una volta. Niente meta se il capo non è indicizzabile o non ha misure.
	 *
	 * @return array<string, array> Valori indicizzati per tassonomia, più META_FIT => vettori.
	 */
	public static function index_product( int $product_id ): array {
		$fields  = self::index_fields();
		$values  = array_fill_keys( array_keys( $fields ), array() );
		$fit     = array();
		$product = wc_get_product( $product_id );

		$indexable = $product
			&& 'publish' === $product->get_status()
			&& ! $product->is_type( 'variation' )
			&& Purchasable::is_sellable( $product );

		if ( $indexable ) {
			if ( $product->is_type( 'variable' ) ) {
				// Attributi non usati per le varianti (es. colore unico) valgono per tutto il capo.
				foreach ( $product->get_attributes() as $attribute ) {
					if ( $attribute instanceof \WC_Product_Attribute && ! $attribute->is_taxonomy() && ! $attribute->get_variation() ) {
						self::collect( $values, $fields, $attribute->get_name(), $attribute->get_options() );
					}
				}
				$base = Piece::fit_vector( Piece::measures( $product ) );
				foreach ( $product->get_children() as $variation_id ) {
					$variation = wc_get_product( $variation_id );
					if ( ! $variation || ! $variation->is_in_stock() || 'publish' !== $variation->get_status() ) {
						continue;
					}
					foreach ( $variation->get_attributes() as $name => $value ) {
						self::collect( $values, $fields, (string) $name, array( (string) $value ) );
					}
					$own   = Piece::measures( $variation );
					$fit[] = $own ? Piece::fit_vector( $own ) : $base;
				}
			} elseif ( $product->is_in_stock() ) {
				foreach ( $product->get_attributes() as $attribute ) {
					if ( $attribute instanceof \WC_Product_Attribute && ! $attribute->is_taxonomy() ) {
						self::collect( $values, $fields, $attribute->get_name(), $attribute->get_options() );
					}
				}
				$fit[] = Piece::fit_vector( Piece::measures( $product ) );
			}
		}

		foreach ( $values as $taxonomy => $names ) {
			wp_set_object_terms( $product_id, array_values( array_unique( $names ) ), $taxonomy, false );
		}

		$fit = array_values( array_unique( array_filter( $fit ), SORT_REGULAR ) );
		if ( $fit ) {
			update_post_meta( $product_id, self::META_FIT, wp_slash( (string) wp_json_encode( $fit ) ) );
		} else {
			delete_post_meta( $product_id, self::META_FIT );
		}
		$values[ self::META_FIT ] = $fit;

		return $values;
	}

	/**
	 * Vettori di misura indicizzati di un prodotto (meta _ms_fit).
	 *
	 * @return array<int, array<string, array{0: float, 1: float}>>
	 */
	public static function fit_of( int $product_id ): array {
		return self::decode_fit( get_post_meta( $product_id, self::META_FIT, true ) );
	}

	/**
	 * @param mixed $raw JSON del meta _ms_fit.
	 * @return array<int, array<string, array{0: float, 1: float}>>
	 */
	public static function decode_fit( $raw ): array {
		$list = json_decode( (string) $raw, true );
		if ( ! is_array( $list ) ) {
			return array();
		}
		$out = array();
		foreach ( $list as $vector ) {
			if ( ! is_array( $vector ) ) {
				continue;
			}
			$clean = array();
			foreach ( $vector as $code => $range ) {
				if ( is_array( $range ) && isset( $range[0], $range[1] ) && is_numeric( $range[0] ) && is_numeric( $range[1] ) ) {
					$clean[ (string) $code ] = array( (float) $range[0], (float) $range[1] );
				}
			}
			if ( $clean ) {
				$out[] = $clean;
			}
		}
		return $out;
	}

	/**
	 * Aggiunge i valori di un attributo al campo giusto, se è uno di quelli indicizzati.
	 *
	 * @param array<string, string[]> $values  Accumulatore.
	 * @param array<string, string[]> $fields  Tassonomia => nomi di attributo.
	 * @param string                  $name    Nome dell'attributo (per le varianti è lo slug, es. "attribute_taglia").
	 * @param string[]                $options Valori.
	 */
	private static function collect( array &$values, array $fields, string $name, array $options ): void {
		$key = strtolower( trim( (string) preg_replace( '/^attribute_/', '', $name ) ) );
		foreach ( $fields as $taxonomy => $aliases ) {
			if ( ! in_array( $key, $aliases, true ) ) {
				continue;
			}
			foreach ( $options as $option ) {
				$option = trim( wp_strip_all_tags( (string) $option ) );
				if ( '' !== $option ) {
					$values[ $taxonomy ][] = $option;
				}
			}
		}
	}

	/**
	 * Reindicizza tutti i prodotti (o uno solo). Usato dal comando WP-CLI.
	 *
	 * @return array{products:int, indexed:int, fitted:int}
	 */
	public static function reindex_all( ?int $only_id = null ): array {
		$ids = $only_id ? array( $only_id ) : get_posts(
			array(
				'post_type'      => 'product',
				'post_status'    => 'any',
				'fields'         => 'ids',
				'posts_per_page' => -1,
				'no_found_rows'  => true,
			)
		);

		$indexed = 0;
		$fitted  = 0;
		foreach ( $ids as $id ) {
			$values = self::index_product( (int) $id );
			$fit    = $values[ self::META_FIT ];
			unset( $values[ self::META_FIT ] );
			if ( array_filter( $values ) ) {
				++$indexed;
			}
			if ( $fit ) {
				++$fitted;
			}
		}
		Facets::flush();

		return array(
			'products' => count( $ids ),
			'indexed'  => $indexed,
			'fitted'   => $fitted,
		);
	}

	/**
	 * Reindicizzazione in background a gruppi (Action Scheduler): la accoda l'attivazione del
	 * plugin, perché i prodotti già presenti si indicizzano altrimenti solo al salvataggio.
	 *
	 * @param int $offset Primo prodotto del gruppo.
	 */
	public static function reindex_batch( $offset = 0 ): void {
		$offset = max( 0, (int) $offset );
		$ids    = get_posts(
			array(
				'post_type'      => 'product',
				'post_status'    => 'any',
				'fields'         => 'ids',
				'posts_per_page' => self::REINDEX_BATCH,
				'offset'         => $offset,
				'orderby'        => 'ID',
				'order'          => 'ASC',
				'no_found_rows'  => true,
			)
		);
		foreach ( $ids as $id ) {
			self::index_product( (int) $id );
		}
		if ( count( $ids ) === self::REINDEX_BATCH && function_exists( 'as_enqueue_async_action' ) ) {
			as_enqueue_async_action( self::REINDEX_HOOK, array( $offset + self::REINDEX_BATCH ), 'facile-atelier' );
			return;
		}
		Facets::flush();
	}

	/* ------------------------------------------------------------------ Richiesta */

	/**
	 * Valori scelti nell'URL per un filtro (slug, o chiavi di fascia per il prezzo).
	 *
	 * @return string[]
	 */
	public static function requested( string $key ): array {
		$def = self::definition( $key );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- filtro di sola lettura.
		$raw = isset( $_GET[ $key ] ) ? wp_unslash( $_GET[ $key ] ) : '';
		if ( $def && 'measure' === $def['source'] ) {
			// Una misura sola, con la virgola ammessa: "vita=70,5" non sono due valori.
			$first = is_array( $raw ) ? reset( $raw ) : $raw;
			$value = is_scalar( $first ) ? self::measure_value( (string) $first ) : null;
			return null === $value ? array() : array( $value );
		}
		// "taglia=40,42" (dal JS e dai link) oppure "taglia[]=40&taglia[]=42" (form senza JS).
		$values = is_array( $raw ) ? $raw : explode( ',', (string) $raw );
		$values = array_map( fn( $v ) => is_scalar( $v ) ? sanitize_text_field( (string) $v ) : '', $values );

		if ( $def && 'price' === $def['source'] ) {
			$bands  = self::all_bands( $def );
			$values = array_filter( $values, fn( $v ) => array_key_exists( $v, $bands ) );
		} else {
			$values = array_map( 'sanitize_title', $values );
		}
		return array_values( array_unique( array_filter( $values, 'strlen' ) ) );
	}

	/**
	 * Una misura scritta dalla cliente, normalizzata: "70,5" => "70.5", "88" => "88".
	 * Null se non è un numero o è fuori da 20–250 cm. Si arrotonda al mezzo centimetro.
	 */
	public static function measure_value( string $raw ): ?string {
		$raw = str_replace( ',', '.', trim( sanitize_text_field( $raw ) ) );
		if ( '' === $raw || ! is_numeric( $raw ) ) {
			return null;
		}
		$number = round( (float) $raw * 2 ) / 2;
		if ( $number < self::MEASURE_MIN || $number > self::MEASURE_MAX ) {
			return null;
		}
		return floor( $number ) == $number ? (string) (int) $number : number_format( $number, 1, '.', '' ); // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual
	}

	/**
	 * Le misure scritte nell'URL, chiave del filtro => cm.
	 *
	 * @return array<string, float>
	 */
	public static function measure_selection(): array {
		$out = array();
		foreach ( self::definitions() as $key => $def ) {
			if ( 'measure' === $def['source'] ) {
				$values = self::requested( $key );
				if ( $values ) {
					$out[ $key ] = (float) $values[0];
				}
			}
		}
		return $out;
	}

	/**
	 * L'interruttore "Mostra anche i capi senza misure" è acceso?
	 */
	public static function include_missing(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- filtro di sola lettura.
		$raw = isset( $_GET[ self::MEASURES_ALL ] ) ? wp_unslash( $_GET[ self::MEASURES_ALL ] ) : '';
		return '1' === ( is_array( $raw ) ? (string) reset( $raw ) : (string) $raw );
	}

	/**
	 * Quanto un capo va bene per le misure scritte: [voci mancanti, distanza in cm], null se non passa.
	 *
	 * Una variante passa se per ogni misura la sua voce (la prima del registro che ha: busto =
	 * bust, se manca chest) combacia: [valore, fino a] tocca [misura − sotto, misura + sopra].
	 * Una voce che la variante non ha la fa cadere, a meno che $all (interruttore acceso): allora
	 * passa e si conta fra le mancanti. La distanza è la somma, sulle misure con la voce, della
	 * distanza della misura dall'intervallo del capo (0 se ci cade dentro). Vale la variante migliore:
	 * meno voci mancanti, poi la distanza più piccola. Mai una voce da una variante e una da un'altra.
	 *
	 * @param array<int, array<string, array{0: float, 1: float}>> $vectors Vettori del capo (Filters::fit_of()).
	 * @param array<string, float>                                 $wanted  Chiave del filtro => cm.
	 * @param bool                                                 $all     Passano anche le voci mancanti.
	 * @return array{0: int, 1: float}|null
	 */
	public static function measure_rank( array $vectors, array $wanted, bool $all = false ): ?array {
		if ( ! $wanted ) {
			return array( 0, 0.0 );
		}
		if ( ! $vectors ) {
			$vectors = array( array() ); // Capo senza misure: una variante a cui mancano tutte.
		}
		$defs = self::definitions();
		$best = null;
		foreach ( $vectors as $vector ) {
			$missing  = 0;
			$distance = 0.0;
			foreach ( $wanted as $key => $size ) {
				$def   = $defs[ $key ] ?? null;
				$range = null;
				foreach ( $def ? $def['codes'] : array() as $code ) {
					if ( isset( $vector[ $code ] ) ) {
						$range = $vector[ $code ];
						break;
					}
				}
				if ( null === $range ) {
					if ( ! $all ) {
						continue 2;
					}
					++$missing;
					continue;
				}
				list( $below, $above ) = $def['tolerance'];
				if ( $range[0] > $size + $above || $range[1] < $size - $below ) {
					continue 2;
				}
				$distance += max( 0.0, $range[0] - $size, $size - $range[1] );
			}
			$rank = array( $missing, round( $distance, 2 ) );
			if ( null === $best || $rank < $best ) {
				$best = $rank;
			}
		}
		return $best;
	}

	/**
	 * Un capo va bene se almeno una delle sue varianti soddisfa tutte le misure scritte.
	 *
	 * @param array<int, array<string, array{0: float, 1: float}>> $vectors Vettori del capo (Filters::fit_of()).
	 * @param array<string, float>                                 $wanted  Chiave del filtro => cm.
	 * @param bool                                                 $all     Passano anche le voci mancanti.
	 */
	public static function fits( array $vectors, array $wanted, bool $all = false ): bool {
		return null !== self::measure_rank( $vectors, $wanted, $all );
	}

	/**
	 * Capi che vanno bene per queste misure, fra quelli dati, dal più vicino.
	 *
	 * Prima i capi con tutte le misure scritte, per distanza crescente; poi quelli a cui ne manca
	 * qualcuna (solo con l'interruttore acceso), per numero di mancanti e distanza. A parità resta
	 * l'ordine di $ids (l'indice delle facet: i più recenti prima).
	 *
	 * @param int[]                $ids    Capi della categoria (indice delle facet).
	 * @param array<int, array>    $fit    ID del prodotto => vettori (indice delle facet).
	 * @param array<string, float> $wanted Chiave del filtro => cm.
	 * @param bool                 $all    Passano anche i capi senza quelle voci.
	 * @return int[]
	 */
	public static function fitting( array $ids, array $fit, array $wanted, bool $all = false ): array {
		$ranked = array();
		foreach ( $ids as $product_id ) {
			$rank = self::measure_rank( $fit[ $product_id ] ?? array(), $wanted, $all );
			if ( null !== $rank ) {
				$ranked[] = array( (int) $product_id, $rank );
			}
		}
		usort( $ranked, fn( $a, $b ) => $a[1] <=> $b[1] ); // Stabile: a parità resta l'ordine di $ids.
		return array_column( $ranked, 0 );
	}

	/** Compatibilità: prima del registro si chiamava così. */
	public static function requested_slugs( string $param ): array {
		return self::requested( $param );
	}

	/**
	 * Tutti i filtri scelti, chiave => valori (solo quelli con almeno un valore).
	 *
	 * @return array<string, string[]>
	 */
	public static function selection(): array {
		$out = array();
		foreach ( array_keys( self::definitions() ) as $key ) {
			$values = self::requested( $key );
			if ( $values ) {
				$out[ $key ] = $values;
			}
		}
		return $out;
	}

	/**
	 * La richiesta ha almeno un filtro attivo? Gli altri parametri (utm_*, fbclid, ordine...) non contano.
	 */
	public static function has_active(): bool {
		return (bool) self::selection();
	}

	/** Fasce di prezzo (compatibilità): valore URL => [min escluso, max compreso, etichetta]. */
	public static function price_ranges(): array {
		return self::definition( 'prezzo' )['bands'] ?? array();
	}

	/**
	 * URL del catalogo con questi filtri: virgole leggibili, prima pagina dei risultati,
	 * ordinamento conservato. Gli altri parametri (utm_*, ...) si perdono di proposito.
	 *
	 * L'interruttore delle misure (misure_tutti=1) resta solo finché c'è una misura.
	 *
	 * @param array<string, string[]> $selection Filtri.
	 * @param bool|null               $all       Interruttore "anche senza misure"; null = quello della richiesta.
	 */
	public static function url( array $selection, ?bool $all = null ): string {
		$query    = array();
		$measures = false;
		foreach ( self::definitions() as $key => $def ) {
			if ( ! empty( $selection[ $key ] ) ) {
				$query[]  = $key . '=' . implode( ',', array_map( 'rawurlencode', $selection[ $key ] ) );
				$measures = $measures || 'measure' === $def['source'];
			}
		}
		if ( $measures && ( $all ?? self::include_missing() ) ) {
			$query[] = self::MEASURES_ALL . '=1';
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- sola lettura.
		$orderby = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : '';
		if ( '' !== $orderby ) {
			$query[] = 'orderby=' . rawurlencode( $orderby );
		}
		$base = self::base_url(); // Con i permalink semplici ha già una query (?product_cat=...).
		return $base . ( $query ? ( str_contains( $base, '?' ) ? '&' : '?' ) . implode( '&', $query ) : '' );
	}

	/**
	 * Indirizzo del catalogo corrente senza filtri né pagina (/shop/outlet/outlet-sposa/).
	 */
	public static function base_url(): string {
		$object = get_queried_object();
		if ( $object instanceof \WP_Term ) {
			$link = get_term_link( $object );
			if ( is_string( $link ) ) {
				return $link;
			}
		}
		if ( function_exists( 'is_shop' ) && is_shop() ) {
			return (string) wc_get_page_permalink( 'shop' );
		}
		$path = (string) strtok( (string) wp_unslash( $_SERVER['REQUEST_URI'] ?? '/' ), '?' );
		return home_url( (string) preg_replace( '#/page/\d+/?$#', '/', $path ) );
	}

	/* ------------------------------------------------------------------ Query */

	/**
	 * Applica i filtri scelti alla query principale del catalogo.
	 */
	public static function apply_to_query( \WP_Query $query ): void {
		if ( is_admin() || ! $query->is_main_query() ) {
			return;
		}
		if ( ! ( $query->is_post_type_archive( 'product' ) || $query->is_tax( get_object_taxonomies( 'product' ) ) ) ) {
			return;
		}

		$selection = self::selection();
		if ( ! $selection ) {
			return;
		}

		$tax_query  = (array) $query->get( 'tax_query' );
		$meta_query = (array) $query->get( 'meta_query' );
		$tax_count  = count( $tax_query );
		$meta_count = count( $meta_query );
		$wanted     = array();

		foreach ( $selection as $key => $values ) {
			$def = self::definition( $key );
			switch ( $def['source'] ) {
				case 'measure':
					$wanted[ $key ] = (float) $values[0];
					break;

				case 'attribute':
				case 'taxonomy':
					$tax_query[] = array(
						'taxonomy' => $def['taxonomy'],
						'field'    => 'slug',
						'terms'    => $values,
						'operator' => 'IN',
					);
					break;

				case 'price':
					$ranges = array( 'relation' => 'OR' );
					$bands  = self::all_bands( $def );
					foreach ( $values as $band ) {
						list( $min, $max ) = $bands[ $band ];
						$from              = $min > 0 ? $min + 0.01 : 0;
						$ranges[]          = null === $max
							? array( 'key' => '_price', 'value' => $from, 'compare' => '>=', 'type' => 'DECIMAL(10,2)' )
							: array( 'key' => '_price', 'value' => array( $from, $max ), 'compare' => 'BETWEEN', 'type' => 'DECIMAL(10,2)' );
					}
					$meta_query[] = $ranges;
					break;

				case 'meta':
					$raw = Facets::meta_values( $def['meta_key'], $values );
					$meta_query[] = array(
						'key'     => $def['meta_key'],
						'value'   => $raw ? $raw : array( '__ms_none__' ),
						'compare' => 'IN',
					);
					break;
			}
		}

		if ( count( $tax_query ) > $tax_count ) {
			$tax_query['relation'] = 'AND';
			$query->set( 'tax_query', $tax_query );
		}
		if ( count( $meta_query ) > $meta_count ) {
			$meta_query['relation'] = 'AND';
			$query->set( 'meta_query', $meta_query );
		}

		// Le misure si valutano per variante, in PHP: gli stessi capi che contano le facet
		// (Facets::fitting_ids(), stesso indice della categoria), passati come post__in
		// già in ordine di vicinanza. Paginazione e conteggi lavorano sulla stessa lista.
		if ( $wanted ) {
			$term = $query->is_tax( 'product_cat' ) ? $query->get_queried_object() : null;
			$ids  = Facets::fitting_ids( $term instanceof \WP_Term ? $term : null, $wanted, self::include_missing() );
			$in   = array_filter( array_map( 'intval', (array) $query->get( 'post__in' ) ) );
			if ( $in ) {
				$ids = array_values( array_intersect( $ids, $in ) ); // array_intersect conserva l'ordine di $ids.
			}
			$query->set( 'post__in', $ids ? $ids : array( 0 ) );
			self::$order_by_fit = ! self::chosen_order();
		}
	}

	/**
	 * La cliente ha scelto un ordinamento ("Ordina")? Il valore vuoto ("In evidenza") e quello
	 * predefinito del negozio (la prima voce di "Ordina" di WooCommerce) non contano.
	 */
	public static function chosen_order(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- sola lettura.
		$orderby = isset( $_GET['orderby'] ) ? sanitize_key( (string) wp_unslash( is_array( $_GET['orderby'] ) ? reset( $_GET['orderby'] ) : $_GET['orderby'] ) ) : '';
		return '' !== $orderby && self::default_order() !== $orderby;
	}

	/**
	 * Ordinamento predefinito del catalogo di WooCommerce (menu_order, se non cambiato).
	 */
	public static function default_order(): string {
		return sanitize_key( (string) apply_filters( 'woocommerce_default_catalog_orderby', get_option( 'woocommerce_default_catalog_orderby', 'menu_order' ) ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- hook di WooCommerce.
	}

	/**
	 * Con le misure scritte e nessun ordinamento scelto, l'ordine è quello di post__in (vicinanza).
	 * Gira dopo WooCommerce, che altrimenti scriverebbe il suo ordinamento predefinito; i capi
	 * venduti restano in fondo (SoldPieces aggiunge il suo criterio davanti, e qui non ce ne sono).
	 */
	public static function order_by_fit( \WP_Query $query ): void {
		if ( self::$order_by_fit && ! is_admin() && $query->is_main_query() ) {
			$query->set( 'orderby', 'post__in' );
			$query->set( 'order', 'ASC' );
			self::$order_by_fit = false;
		}
	}

	/* ------------------------------------------------------------------ Ordinamento */

	/**
	 * Ordine delle taglie: prima i numeri (38, 40, 42...), poi le lettere (XS, S, M, L, XL...).
	 */
	public static function compare_sizes( string $a, string $b ): int {
		$letters = array( 'XXS', 'XS', 'S', 'M', 'L', 'XL', 'XXL', '3XL' );
		$rank    = function ( string $size ) use ( $letters ): array {
			if ( is_numeric( $size ) ) {
				return array( 0, (float) $size );
			}
			$i = array_search( strtoupper( $size ), $letters, true );
			return false === $i ? array( 2, $size ) : array( 1, $i );
		};
		return $rank( $a ) <=> $rank( $b );
	}

	/* ------------------------------------------------------------------ Colori */

	/**
	 * Colore del pallino per un nome di colore, se si riconosce ("Avorio", "Rosa cipria"...).
	 * La prima parola nota vince; i nomi composti ("blu notte") si provano interi prima.
	 */
	public static function swatch( string $name ): ?string {
		$map = (array) apply_filters(
			'ms_shop_color_swatches',
			array(
				'bianco ottico' => '#ffffff',
				'off white'     => '#f7f4ec',
				'blu notte'     => '#1d2540',
				'verde salvia'  => '#a3b09a',
				'rosa cipria'   => '#e8cfc4',
				'bianco'        => '#ffffff',
				'white'         => '#ffffff',
				'avorio'        => '#f6f0e1',
				'ivory'         => '#f6f0e1',
				'panna'         => '#f3ecd9',
				'latte'         => '#f8f5ee',
				'champagne'     => '#e9d8b9',
				'nude'          => '#e3c4ab',
				'cipria'        => '#ead1c6',
				'blush'         => '#ede0d8',
				'rosa'          => '#e7b9c2',
				'pesca'         => '#f2c3a7',
				'corallo'       => '#ec7b67',
				'rosso'         => '#b3202a',
				'bordeaux'      => '#6d1a2a',
				'fucsia'        => '#c2185b',
				'lilla'         => '#c8a8d4',
				'glicine'       => '#b5a3d6',
				'viola'         => '#5f3a7c',
				'azzurro'       => '#a8c8e6',
				'celeste'       => '#bcd8ee',
				'polvere'       => '#9fb3c8',
				'blu'           => '#23356b',
				'navy'          => '#1f2a44',
				'ottanio'       => '#1f5f66',
				'salvia'        => '#a3b09a',
				'verde'         => '#3f6b4a',
				'smeraldo'      => '#18704f',
				'oro'           => '#c8a44d',
				'gold'          => '#c8a44d',
				'argento'       => '#c0c0c0',
				'silver'        => '#c0c0c0',
				'grigio'        => '#8d8d8d',
				'perla'         => '#e6e3dc',
				'tortora'       => '#a39382',
				'beige'         => '#d9c7a7',
				'sabbia'        => '#d6c3a0',
				'senape'        => '#c99a2e',
				'marrone'       => '#6b4a32',
				'cammello'      => '#b48a5a',
				'nero'          => '#000000',
				'black'         => '#000000',
			)
		);
		$name = strtolower( remove_accents( trim( $name ) ) );
		foreach ( $map as $label => $hex ) {
			if ( preg_match( '/(^|[^a-z])' . preg_quote( (string) $label, '/' ) . '([^a-z]|$)/', $name ) ) {
				return sanitize_hex_color( (string) $hex ) ?: null;
			}
		}
		return null;
	}
}
