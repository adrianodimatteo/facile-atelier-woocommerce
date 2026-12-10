<?php
/**
 * Il pezzo unico: badge, condizione e misure reali.
 *
 * Contratto con Facile Atelier (meta del prodotto, scritti dal suo adapter WooCommerce):
 *   - facile_sales_mode  `sellable` | `showcase` (già inviato);
 *   - facile_condition   etichetta libera della condizione, es. "Nuovo con cartellino",
 *                        mostrata così com'è (il vocabolario lo decide l'atelier);
 *   - facile_measures    JSON, nell'ordine in cui vanno mostrate:
 *                        [{"code":"bust","label":"Circonferenza seno","value":88,"max":92,"unit":"cm"}, ...].
 *                        `code` (voce del gestionale: bust, waist, hips...) e `max` ("fino a": capo
 *                        che si adatta con lacci o elastico) ci sono solo quando servono; le voci
 *                        personalizzate non hanno code. Il formato di prima, senza code né max
 *                        ([{"label":"Busto","value":88,"unit":"cm"}]), si legge uguale: le righe
 *                        senza code si riconoscono dall'etichetta (Piece::measure_aliases()).
 *                        Sul prodotto è sempre scritto ('' se vuoto). Sulle variazioni con misure
 *                        proprie (le misure effettive di quella taglia) c'è lo stesso meta; ''
 *                        se valgono quelle del prodotto (Piece::variation_measures()).
 * Il prezzo originale barrato non ha un meta: Facile Atelier invia regular_price
 * (prezzo originale) e sale_price (prezzo outlet), e WooCommerce lo mostra da sé.
 *
 * Finché questi meta non arrivano, la scheda funziona lo stesso: le sezioni vuote
 * semplicemente non compaiono.
 *
 * Il tema decide dove stampare; il plugin fornisce i dati (`Piece::data()`) e un
 * markup di base (`Piece::render_*()`) che il tema può usare o sostituire.
 *
 * @package FacileAtelier\WooCommerce
 */

namespace FacileAtelier\WooCommerce;

defined( 'ABSPATH' ) || exit;

final class Piece {

	public const META_CONDITION = 'facile_condition';
	public const META_MEASURES  = 'facile_measures';

	/**
	 * Voci del gestionale => [chiave del sito, etichetta breve].
	 *
	 * La chiave è quella con cui la scheda salva le misure della cliente in localStorage
	 * (`ms_misure`): prima del code era sanitize_title( label ), e le chiavi già salvate
	 * (busto, vita, fianchi, lunghezza...) restano valide.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function measure_codes(): array {
		static $codes = null;
		if ( null === $codes ) {
			/**
			 * Voci di misura riconosciute: code del gestionale => [chiave del sito, etichetta].
			 *
			 * @param array<string, array{0: string, 1: string}> $codes Voci.
			 */
			$codes = (array) apply_filters(
				'ms_shop_measure_codes',
				array(
					'bust'           => array( 'busto', __( 'Busto', 'facile-atelier-woocommerce' ) ),
					'chest'          => array( 'torace', __( 'Torace', 'facile-atelier-woocommerce' ) ),
					'waist'          => array( 'vita', __( 'Vita', 'facile-atelier-woocommerce' ) ),
					'hips'           => array( 'fianchi', __( 'Fianchi', 'facile-atelier-woocommerce' ) ),
					'pelvis'         => array( 'bacino', __( 'Bacino', 'facile-atelier-woocommerce' ) ),
					'shoulder_width' => array( 'spalle', __( 'Spalle', 'facile-atelier-woocommerce' ) ),
					'sleeve'         => array( 'lunghezza-manica', __( 'Lunghezza manica', 'facile-atelier-woocommerce' ) ),
					'dress_length'   => array( 'lunghezza', __( 'Lunghezza', 'facile-atelier-woocommerce' ) ),
					'train_length'   => array( 'strascico', __( 'Strascico', 'facile-atelier-woocommerce' ) ),
					'upper_arm'      => array( 'braccio', __( 'Braccio', 'facile-atelier-woocommerce' ) ),
					'neck'           => array( 'collo', __( 'Collo', 'facile-atelier-woocommerce' ) ),
				)
			);
		}
		return $codes;
	}

	/**
	 * Etichette delle righe senza code (formato di prima, voci scritte a mano) => code.
	 * Si confrontano come sanitize_title( label ): "Circonferenza seno" => circonferenza-seno.
	 *
	 * @return array<string, string>
	 */
	public static function measure_aliases(): array {
		static $aliases = null;
		if ( null === $aliases ) {
			/**
			 * @param array<string, string> $aliases Etichetta (sanitize_title) => code.
			 */
			$aliases = (array) apply_filters(
				'ms_shop_measure_aliases',
				array(
					'busto'                 => 'bust',
					'seno'                  => 'bust',
					'circonferenza-seno'    => 'bust',
					'circonferenza-busto'   => 'bust',
					'torace'                => 'chest',
					'circonferenza-torace'  => 'chest',
					'vita'                  => 'waist',
					'circonferenza-vita'    => 'waist',
					'fianchi'               => 'hips',
					'circonferenza-fianchi' => 'hips',
					'bacino'                => 'pelvis',
					'spalle'                => 'shoulder_width',
					'larghezza-spalle'      => 'shoulder_width',
					'manica'                => 'sleeve',
					'lunghezza-manica'      => 'sleeve',
					'lunghezza'             => 'dress_length',
					'lunghezza-abito'       => 'dress_length',
					'lunghezza-capo'        => 'dress_length',
					'strascico'             => 'train_length',
					'lunghezza-strascico'   => 'train_length',
					'braccio'               => 'upper_arm',
					'circonferenza-braccio' => 'upper_arm',
					'collo'                 => 'neck',
					'circonferenza-collo'   => 'neck',
				)
			);
		}
		return $aliases;
	}

	public static function init(): void {
		// Un pezzo unico si compra uno alla volta: niente selettore di quantità nel carrello.
		add_filter(
			'woocommerce_is_sold_individually',
			function ( $individually, $product ) {
				if ( $individually || ! $product instanceof \WC_Product ) {
					return (bool) $individually;
				}
				$parent = $product->is_type( 'variation' ) ? wc_get_product( $product->get_parent_id() ) : $product;
				return $parent && Purchasable::is_sellable( $parent ) && self::is_unique( $parent );
			},
			10,
			2
		);
	}

	/**
	 * Dati del capo pronti per i template.
	 *
	 * @param \WC_Product $product Prodotto (non variante).
	 * @return array{
	 *   sellable: bool, unique: bool, sold: bool, discount: int,
	 *   condition: string, measures: array<int, array>, measure_sets: array<int, array{label:string, measures:array}>,
	 *   sizes: string[]
	 * }
	 * `measures` sono quelle del prodotto (righe di Piece::measures()); `measure_sets` le tabelle
	 * da mostrare: una sola senza etichetta, oppure una per taglia quando le variazioni hanno misure proprie.
	 */
	public static function data( \WC_Product $product ): array {
		// Card e scheda lo chiedono più volte per lo stesso capo (dati, badge): si calcola una volta.
		static $memo = array();
		$id = $product->get_id();
		if ( isset( $memo[ $id ] ) ) {
			return $memo[ $id ];
		}

		$sellable = Purchasable::is_sellable( $product );

		return $memo[ $id ] = array(
			'sellable'     => $sellable,
			'unique'       => $sellable && self::is_unique( $product ),
			'sold'         => $sellable && ! $product->is_in_stock(),
			'discount'     => self::discount_percent( $product ),
			'condition'    => trim( (string) $product->get_meta( self::META_CONDITION ) ),
			'measures'     => self::measures( $product ),
			'measure_sets' => self::measure_sets( $product ),
			'sizes'        => self::available_sizes( $product ),
		);
	}

	/**
	 * Pezzo unico: scorte gestite e al massimo un capo in totale (anche su più varianti).
	 */
	public static function is_unique( \WC_Product $product ): bool {
		$quantities = array();

		if ( $product->is_type( 'variable' ) ) {
			foreach ( $product->get_children() as $child_id ) {
				$child = wc_get_product( $child_id );
				if ( $child && $child->managing_stock() ) {
					$quantities[] = max( 0, (int) $child->get_stock_quantity() );
				} elseif ( $child ) {
					return false; // Una variante senza scorte gestite: non sappiamo quanti capi ci sono.
				}
			}
		} elseif ( $product->managing_stock() ) {
			$quantities[] = max( 0, (int) $product->get_stock_quantity() );
		}

		return $quantities && array_sum( $quantities ) <= 1;
	}

	/**
	 * Sconto in percentuale, arrotondato per difetto (mai promettere più del vero).
	 *
	 * Solo per sconti attivi adesso (non quelli programmati). Per un prodotto variabile
	 * lo sconto si calcola variante per variante e vale il più basso fra quelle scontate:
	 * confrontare prezzi di varianti diverse gonfierebbe la percentuale.
	 */
	public static function discount_percent( \WC_Product $product ): int {
		if ( ! $product->is_on_sale() ) {
			return 0;
		}

		$pairs = array();
		if ( $product->is_type( 'variable' ) ) {
			$prices = $product->get_variation_prices( true );
			foreach ( $prices['regular_price'] ?? array() as $variation_id => $regular ) {
				$pairs[] = array( (float) $regular, (float) ( $prices['sale_price'][ $variation_id ] ?? $regular ) );
			}
		} else {
			$pairs[] = array( (float) $product->get_regular_price(), (float) $product->get_sale_price() );
		}

		$percents = array();
		foreach ( $pairs as list( $regular, $sale ) ) {
			if ( $regular > 0 && $sale > 0 && $sale < $regular ) {
				$percents[] = (int) floor( ( 1 - $sale / $regular ) * 100 );
			}
		}

		return $percents ? min( $percents ) : 0;
	}

	/**
	 * Misure di un prodotto (o di una variazione: legge il suo meta, senza ripiego sul padre).
	 *
	 * Ogni riga:
	 *  - code     voce del gestionale (bust, waist...), '' per le voci personalizzate non riconosciute;
	 *  - key      chiave del sito (busto, vita...: quella di `ms_misure` nel browser);
	 *  - label    etichetta: breve per le voci note (Busto), altrimenti quella inviata;
	 *  - value    valore pronto da stampare (88, 70,5) e `max` il "fino a" ('' se non c'è);
	 *  - display  88 oppure 88–92;
	 *  - number   valore numerico (null se il valore non è un numero) e `max_number` (null se non c'è);
	 *  - unit     unità, cm se manca.
	 *
	 * @return array<int, array{code:string, key:string, label:string, value:string, max:string, display:string, number:?float, max_number:?float, unit:string}>
	 */
	public static function measures( \WC_Product $product ): array {
		return self::parse_measures( $product->get_meta( self::META_MEASURES ) );
	}

	/**
	 * Misure effettive di una variazione: le sue, o quelle del prodotto se il suo meta è vuoto.
	 *
	 * @param \WC_Product $variation Variazione (un prodotto non variazione restituisce le sue).
	 * @return array<int, array>
	 */
	public static function variation_measures( \WC_Product $variation ): array {
		$own = self::measures( $variation );
		if ( $own || ! $variation->is_type( 'variation' ) ) {
			return $own;
		}
		$parent = wc_get_product( $variation->get_parent_id() );
		return $parent ? self::measures( $parent ) : array();
	}

	/**
	 * Legge il JSON di facile_measures, nel formato con code/max o in quello di prima.
	 *
	 * @param mixed $raw Valore del meta (stringa JSON o array già decodificato).
	 * @return array<int, array>
	 */
	public static function parse_measures( $raw ): array {
		$list = is_array( $raw ) ? $raw : json_decode( (string) $raw, true );
		if ( ! is_array( $list ) ) {
			return array();
		}

		$codes   = self::measure_codes();
		$aliases = self::measure_aliases();
		$out     = array();
		foreach ( $list as $row ) {
			if ( ! is_array( $row ) || ! isset( $row['label'], $row['value'] ) || ! is_scalar( $row['value'] ) || '' === trim( (string) $row['value'] ) ) {
				continue;
			}
			$label = sanitize_text_field( (string) $row['label'] );
			$code  = isset( $row['code'] ) && is_scalar( $row['code'] ) ? sanitize_key( (string) $row['code'] ) : '';
			if ( '' === $code ) {
				$code = $aliases[ sanitize_title( $label ) ] ?? ''; // Formato di prima: "Busto" => bust.
			}

			if ( isset( $codes[ $code ] ) ) {
				list( $key, $label ) = $codes[ $code ];
			} else {
				$key = sanitize_title( $label );
			}
			if ( '' === $key ) {
				continue;
			}

			$number = self::to_number( $row['value'] );
			$max    = null !== $number && isset( $row['max'] ) ? self::to_number( $row['max'] ) : null;
			if ( null !== $max && $max <= $number ) {
				$max = null; // "Fino a" uguale o più piccolo del valore: non dice niente.
			}
			$value = null !== $number ? self::format_number( $number ) : sanitize_text_field( (string) $row['value'] );
			$upper = null !== $max ? self::format_number( $max ) : '';

			$out[] = array(
				'code'       => $code,
				'key'        => $key,
				'label'      => $label,
				'value'      => $value,
				'max'        => $upper,
				'display'    => '' !== $upper ? $value . '–' . $upper : $value,
				'number'     => $number,
				'max_number' => $max,
				'unit'       => sanitize_text_field( (string) ( $row['unit'] ?? '' ) ) ?: 'cm',
			);
		}
		return $out;
	}

	/**
	 * Vettore per il filtro "Le tue misure": code => [valore, fino a] in cm, solo le voci note.
	 *
	 * @param array<int, array> $measures Righe di Piece::measures().
	 * @return array<string, array{0: float, 1: float}>
	 */
	public static function fit_vector( array $measures ): array {
		$vector = array();
		foreach ( $measures as $row ) {
			if ( '' === $row['code'] || null === $row['number'] || 'cm' !== $row['unit'] || isset( $vector[ $row['code'] ] ) ) {
				continue;
			}
			$vector[ $row['code'] ] = array( (float) $row['number'], (float) ( $row['max_number'] ?? $row['number'] ) );
		}
		return $vector;
	}

	/**
	 * Le tabelle di misure da mostrare sulla scheda.
	 *
	 * Un capo semplice, o variabile senza misure per taglia: una tabella senza etichetta.
	 * Con misure per taglia: una per variazione disponibile (tutte, se il capo è venduto),
	 * con l'etichetta della variante ("Taglia 40"); variazioni con le stesse misure si uniscono.
	 * `variations` elenca gli attributi delle variazioni di ogni tabella con i nomi dei campi del
	 * selettore di WooCommerce (attribute_taglia => 40; '' = qualsiasi): la scheda mostra la
	 * tabella della taglia scelta.
	 *
	 * @return array<int, array{label: string, measures: array<int, array>, variations: array<int, array<string, string>>}>
	 */
	public static function measure_sets( \WC_Product $product ): array {
		$base = self::measures( $product );
		if ( ! $product->is_type( 'variable' ) ) {
			return $base ? array( array( 'label' => '', 'measures' => $base, 'variations' => array() ) ) : array();
		}

		$variations = array();
		$available  = array();
		foreach ( $product->get_children() as $child_id ) {
			$variation = wc_get_product( $child_id );
			if ( ! $variation || 'publish' !== $variation->get_status() ) {
				continue;
			}
			$variations[] = $variation;
			if ( $variation->is_in_stock() ) {
				$available[] = $variation;
			}
		}
		$variations = $available ?: $variations;

		$own = array();
		foreach ( $variations as $variation ) {
			$own[ $variation->get_id() ] = self::measures( $variation );
		}
		if ( ! array_filter( $own ) ) {
			return $base ? array( array( 'label' => '', 'measures' => $base, 'variations' => array() ) ) : array();
		}

		// Nell'etichetta solo gli attributi che cambiano fra le varianti (la taglia, non il colore unico).
		$attributes = array();
		foreach ( $variations as $variation ) {
			foreach ( $variation->get_variation_attributes( false ) as $name => $value ) {
				$attributes[ $name ][ (string) $value ] = true;
			}
		}
		$varying = array_keys( array_filter( $attributes, fn( $values ) => count( $values ) > 1 ) ) ?: array_keys( $attributes );

		$sets = array();
		foreach ( $variations as $variation ) {
			$rows = $own[ $variation->get_id() ] ?: $base;
			if ( ! $rows ) {
				continue;
			}
			$values = $variation->get_variation_attributes( false );
			$parts  = array();
			foreach ( $varying as $name ) {
				if ( '' !== (string) ( $values[ $name ] ?? '' ) ) {
					$parts[] = wc_attribute_label( $name, $product ) . ' ' . $values[ $name ];
				}
			}
			$label = implode( ', ', $parts );
			$hash  = md5( (string) wp_json_encode( $rows ) );
			$attrs = array_map( 'strval', $variation->get_variation_attributes( true ) );
			if ( isset( $sets[ $hash ] ) ) {
				$sets[ $hash ]['label']       .= '' !== $label ? ' · ' . $label : '';
				$sets[ $hash ]['variations'][] = $attrs;
			} else {
				$sets[ $hash ] = array(
					'label'      => $label,
					'measures'   => $rows,
					'variations' => array( $attrs ),
				);
			}
		}
		$sets = array_values( $sets );
		if ( 1 === count( $sets ) ) {
			$sets[0]['label'] = ''; // Una sola tabella: l'etichetta della taglia la dice già la scheda.
		}
		return $sets;
	}

	private static function to_number( $value ): ?float {
		if ( is_int( $value ) || is_float( $value ) ) {
			return (float) $value;
		}
		$value = str_replace( ',', '.', trim( (string) $value ) );
		return is_numeric( $value ) ? (float) $value : null;
	}

	/** 88 e 70,5: interi senza decimali, mezzi centimetri con la virgola. */
	public static function format_number( float $number ): string {
		return number_format_i18n( $number, floor( $number ) == $number ? 0 : 1 ); // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual
	}

	/**
	 * Taglie ancora disponibili, dall'indice dei filtri.
	 *
	 * @return string[]
	 */
	public static function available_sizes( \WC_Product $product ): array {
		$terms = get_the_terms( $product->get_id(), 'ms_taglia' ); // Cache dei termini: niente query per card.
		if ( ! $terms || is_wp_error( $terms ) ) {
			return array();
		}
		$names = wp_list_pluck( $terms, 'name' );
		usort( $names, array( Filters::class, 'compare_sizes' ) );
		return $names;
	}

	/**
	 * Badge del capo: [classe => etichetta].
	 *
	 * @return array<string, string>
	 */
	public static function badges( \WC_Product $product ): array {
		$data   = self::data( $product );
		$badges = array();

		if ( $data['sold'] ) {
			$badges['sold'] = __( 'Venduto', 'facile-atelier-woocommerce' );
		} else {
			if ( $data['unique'] ) {
				$badges['unique'] = __( 'Pezzo unico', 'facile-atelier-woocommerce' );
			}
			if ( $data['discount'] > 0 ) {
				/* translators: %d: percentuale di sconto */
				$badges['discount'] = sprintf( __( '−%d%%', 'facile-atelier-woocommerce' ), $data['discount'] );
			}
		}

		/**
		 * @param array<string, string> $badges  Badge da mostrare.
		 * @param \WC_Product           $product Prodotto.
		 */
		return (array) apply_filters( 'ms_shop_badges', $badges, $product );
	}

	public static function render_badges( \WC_Product $product ): string {
		$badges = self::badges( $product );
		if ( ! $badges ) {
			return '';
		}
		$html = '<ul class="ms-badges" aria-label="' . esc_attr__( 'Caratteristiche del capo', 'facile-atelier-woocommerce' ) . '">';
		foreach ( $badges as $class => $label ) {
			$html .= sprintf( '<li class="ms-badge ms-badge--%s">%s</li>', esc_attr( $class ), esc_html( $label ) );
		}
		return $html . '</ul>';
	}

	/**
	 * Condizione e tabella misure. Vuoto se Facile Atelier non li ha ancora inviati.
	 */
	public static function render_details( \WC_Product $product ): string {
		$data = self::data( $product );
		$html = '';

		if ( '' !== $data['condition'] ) {
			$html .= sprintf(
				'<p class="ms-condition"><span class="ms-condition__label">%s</span> %s</p>',
				esc_html__( 'Condizione', 'facile-atelier-woocommerce' ),
				esc_html( $data['condition'] )
			);
		}

		$defects = Defects::text( $product );
		if ( '' !== $defects ) {
			$html .= '<p class="ms-condition"><span class="ms-condition__label">' . esc_html__( 'Imperfezioni', 'facile-atelier-woocommerce' ) . '</span> ' . nl2br( esc_html( $defects ) ) . '</p>';
		}

		if ( $data['measure_sets'] ) {
			$html .= '<table class="ms-measures"><caption>' . esc_html__( 'Misure reali del capo', 'facile-atelier-woocommerce' ) . '</caption>';
			foreach ( $data['measure_sets'] as $set ) {
				$html .= '<tbody>';
				if ( '' !== $set['label'] ) {
					$html .= '<tr><th scope="rowgroup" colspan="2">' . esc_html( $set['label'] ) . '</th></tr>';
				}
				foreach ( $set['measures'] as $row ) {
					$html .= sprintf(
						'<tr><th scope="row">%s</th><td>%s <abbr title="%s">%s</abbr></td></tr>',
						esc_html( $row['label'] ),
						esc_html( $row['display'] ),
						esc_attr( 'cm' === $row['unit'] ? __( 'centimetri', 'facile-atelier-woocommerce' ) : $row['unit'] ),
						esc_html( $row['unit'] )
					);
				}
				$html .= '</tbody>';
			}
			$html .= '</table>';
		}

		return $html ? '<div class="ms-piece-details">' . $html . '</div>' : '';
	}
}
