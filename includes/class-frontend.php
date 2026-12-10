<?php
/**
 * La resa sul sito: badge, condizione, misure, imperfezioni e filtri del catalogo con qualsiasi tema.
 *
 * Il connettore disegna da sé, sugli hook standard di WooCommerce, quello che un tema non sa
 * del pezzo unico:
 *  - loop:    badge (pezzo unico, venduto, sconto) nelle card degli elenchi;
 *  - single:  badge sotto il prezzo, poi avviso «venduto», condizione, imperfezioni dichiarate e
 *             misure reali (una tabella per taglia, quella della taglia scelta con piece.js);
 *  - filters: pannello dei filtri sopra i capi nel catalogo dello Shop, con i risultati in una
 *             regione `data-fa-results` che filters.js aggiorna senza ricaricare la pagina.
 * Con un tema a blocchi le stesse parti si agganciano ai blocchi di WooCommerce (immagine e prezzo
 * del prodotto, modulo «Aggiungi al carrello», Product Collection del catalogo).
 *
 * Un tema che disegna da sé lo dichiara: add_theme_support( 'facile-atelier' ) per tutto, oppure
 * add_theme_support( 'facile-atelier', array( 'filters' ) ) solo per le parti elencate. Il filtro
 * `facile_atelier_default_rendering` ( $renders, $part ) decide per ultimo.
 *
 * Il pannello si mette anche a mano: shortcode [facile_atelier_filtri] o blocco
 * `facile-atelier/filtri`, solo nel catalogo dello Shop (altrove non stampano niente).
 *
 * I template stanno in templates/ e il tema li sostituisce in facile-atelier-woocommerce/<nome>.
 *
 * @package FacileAtelier\WooCommerce
 */

namespace FacileAtelier\WooCommerce;

defined( 'ABSPATH' ) || exit;

final class Frontend {

	/** Supporto del tema: il tema disegna da sé (tutto o le parti elencate). */
	public const SUPPORT = 'facile-atelier';

	/** Parti che il connettore sa disegnare. */
	public const PARTS = array( 'loop', 'single', 'filters' );

	public const SHORTCODE = 'facile_atelier_filtri';
	public const BLOCK     = 'facile-atelier/filtri';

	/** Il pannello dei filtri è già stato stampato in questa pagina (ce n'è uno solo). */
	private static bool $panel_printed = false;

	/** La regione dei risultati è aperta (tema classico): va chiusa. */
	private static bool $results_open = false;

	public static function init(): void {
		add_shortcode( self::SHORTCODE, array( self::class, 'shortcode' ) );
		add_action( 'init', array( self::class, 'register_block' ) );
		add_action( 'wp_enqueue_scripts', array( self::class, 'register_assets' ), 5 );
		add_action( 'wp_enqueue_scripts', array( self::class, 'enqueue' ), 20 );
		add_action( 'wp', array( self::class, 'setup' ) );
	}

	/* ------------------------------------------------------------------ Interruttore */

	/**
	 * Il connettore disegna questa parte? No se il tema dichiara di farlo da sé.
	 *
	 * @param string $part loop | single | filters.
	 */
	public static function renders( string $part ): bool {
		$support     = get_theme_support( self::SUPPORT );
		$parts       = is_array( $support ) && isset( $support[0] ) && is_array( $support[0] ) ? $support[0] : null;
		$theme_draws = false !== $support && ( null === $parts || in_array( $part, $parts, true ) );

		/**
		 * Il connettore disegna questa parte del negozio?
		 *
		 * @param bool   $renders Di default sì, se il tema non dichiara add_theme_support( 'facile-atelier' ).
		 * @param string $part    loop (card degli elenchi) | single (scheda del capo) | filters (pannello dei filtri).
		 */
		return (bool) apply_filters( 'facile_atelier_default_rendering', ! $theme_draws, $part );
	}

	/**
	 * È un capo del gestionale da mostrare con badge e dettagli (di default: in vendita).
	 */
	public static function is_piece( $product ): bool {
		if ( ! $product instanceof \WC_Product ) {
			return false;
		}
		/**
		 * Il prodotto riceve badge, condizione, misure e imperfezioni del connettore?
		 *
		 * @param bool        $piece   Di default: pubblicato in vendita da Facile Atelier.
		 * @param \WC_Product $product Prodotto.
		 */
		return (bool) apply_filters( 'facile_atelier_is_piece', Purchasable::is_sellable( $product ), $product );
	}

	/**
	 * Il catalogo dello Shop della pagina: una categoria dentro la radice, o la pagina negozio se
	 * mostra solo i capi della radice (i conteggi del pannello sono quelli della radice).
	 * Non i risultati di una ricerca: filtri e conteggi non tengono conto della parola cercata.
	 *
	 * @return array{term: ?\WP_Term}|null Null fuori dal catalogo.
	 */
	public static function catalog_context(): ?array {
		if ( is_search() ) {
			return null;
		}
		if ( function_exists( 'is_shop' ) && is_shop() ) {
			return self::shop_page_in_root() ? array( 'term' => null ) : null;
		}
		if ( function_exists( 'is_product_category' ) && is_product_category() ) {
			$term = get_queried_object();
			if ( $term instanceof \WP_Term && in_array( (int) $term->term_id, Catalog::tree(), true ) ) {
				return array( 'term' => $term );
			}
		}
		return null;
	}

	/**
	 * La query della pagina negozio è limitata alla categoria radice dello Shop (lo fa il plugin del
	 * negozio, se vuole il pannello anche lì). Altrimenti la pagina elenca anche la vetrina.
	 */
	private static function shop_page_in_root(): bool {
		global $wp_query;
		$root = Catalog::root_term();
		if ( ! $root || ! $wp_query instanceof \WP_Query ) {
			return false;
		}
		foreach ( (array) $wp_query->get( 'tax_query' ) as $clause ) {
			if ( ! is_array( $clause ) || 'product_cat' !== ( $clause['taxonomy'] ?? '' ) || 'NOT IN' === strtoupper( (string) ( $clause['operator'] ?? 'IN' ) ) ) {
				continue;
			}
			$terms = array_map( 'strval', (array) ( $clause['terms'] ?? array() ) );
			$field = (string) ( $clause['field'] ?? 'term_id' );
			if ( in_array( 'slug' === $field ? $root->slug : (string) $root->term_id, $terms, true ) ) {
				return true;
			}
		}
		return false;
	}

	/* ------------------------------------------------------------------ Hook */

	public static function setup(): void {
		if ( is_admin() ) {
			return;
		}

		if ( self::renders( 'loop' ) ) {
			add_action( 'woocommerce_before_shop_loop_item_title', array( self::class, 'loop_badges' ), 15 );
			add_filter( 'render_block_woocommerce/product-image', array( self::class, 'block_loop_badges' ), 10, 3 );
		}
		if ( self::renders( 'single' ) ) {
			add_action( 'woocommerce_single_product_summary', array( self::class, 'single_badges' ), 11 );
			add_action( 'woocommerce_single_product_summary', array( self::class, 'single_details' ), 25 );
			add_filter( 'render_block_woocommerce/product-price', array( self::class, 'block_single_badges' ), 10, 3 );
			add_filter( 'render_block_woocommerce/add-to-cart-form', array( self::class, 'block_single_details' ), 10, 3 );
		}
		if ( self::renders( 'loop' ) || self::renders( 'single' ) ) {
			// Lo sconto lo dice già il badge: niente «In offerta!» di WooCommerce sui capi
			// (template classici e blocco Product Sale Badge, anche quello dentro Product Image).
			add_filter( 'woocommerce_sale_flash', array( self::class, 'sale_flash' ), 10, 3 );
			add_filter( 'render_block_woocommerce/product-sale-badge', array( self::class, 'block_sale_badge' ), 10, 3 );
		}

		if ( self::renders( 'filters' ) && self::catalog_context() ) {
			// Tema classico: pannello dopo titolo e descrizione, poi la regione dei risultati
			// (avvisi, conteggio, ordinamento, capi, paginazione, «nessun capo»).
			add_action( 'woocommerce_shop_loop_header', array( self::class, 'catalog_panel' ), 20 );
			add_action( 'woocommerce_shop_loop_header', array( self::class, 'open_results' ), 99 );
			add_action( 'woocommerce_after_main_content', array( self::class, 'close_results' ), 1 );
			// Template del tema senza woocommerce_shop_loop_header: il pannello prima dei capi, senza regione.
			add_action( 'woocommerce_before_shop_loop', array( self::class, 'catalog_panel' ), 1 );
			add_action( 'woocommerce_no_products_found', array( self::class, 'catalog_panel' ), 1 );
			add_action( 'woocommerce_no_products_found', array( self::class, 'clear_filters_link' ), 20 );
			// Tema a blocchi.
			add_filter( 'render_block_woocommerce/product-collection', array( self::class, 'block_catalog' ), 10, 2 );
			add_filter( 'render_block_woocommerce/product-results-count', array( self::class, 'block_region' ), 10, 2 );
			add_filter( 'render_block_woocommerce/catalog-sorting', array( self::class, 'block_region' ), 10, 2 );
			// Con le misure scritte l'ordinamento predefinito è per vicinanza: lo dice anche «Ordina».
			add_filter( 'woocommerce_catalog_orderby', array( self::class, 'orderby_label' ) );
		}
	}

	/* ------------------------------------------------------------------ Card */

	public static function loop_badges(): void {
		global $product;
		if ( self::is_piece( $product ) ) {
			self::enqueue_piece();
			echo Piece::render_badges( $product, 'loop' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markup dal template, già escapato.
		}
	}

	/**
	 * Tema a blocchi: badge sotto l'immagine nelle card (Product Collection, correlati).
	 *
	 * @param string         $content Markup del blocco.
	 * @param array          $parsed  Blocco.
	 * @param \WP_Block|null $block   Istanza, con il contesto postId.
	 */
	public static function block_loop_badges( $content, $parsed = array(), $block = null ): string {
		$product = self::block_product( $block );
		if ( ! $product || ( is_product() && $product->get_id() === get_queried_object_id() ) || ! self::is_piece( $product ) ) {
			return (string) $content;
		}
		self::enqueue_piece();
		return $content . Piece::render_badges( $product, 'loop' );
	}

	/* ------------------------------------------------------------------ Scheda */

	public static function single_badges(): void {
		global $product;
		if ( self::is_piece( $product ) ) {
			self::enqueue_piece();
			echo Piece::render_badges( $product, 'single' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markup dal template.
		}
	}

	public static function single_details(): void {
		global $product;
		if ( self::is_piece( $product ) ) {
			self::enqueue_piece();
			self::enqueue_measures( $product );
			echo Piece::render_details( $product ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markup dai template.
		}
	}

	/**
	 * Tema a blocchi: badge dopo il prezzo del capo della scheda (non dei correlati).
	 */
	public static function block_single_badges( $content, $parsed = array(), $block = null ): string {
		$product = self::block_product( $block );
		if ( ! self::is_single_piece( $product ) ) {
			return (string) $content;
		}
		self::enqueue_piece();
		return $content . Piece::render_badges( $product, 'single' );
	}

	/**
	 * Tema a blocchi: dettagli prima del modulo «Aggiungi al carrello».
	 */
	public static function block_single_details( $content, $parsed = array(), $block = null ): string {
		$product = self::block_product( $block );
		if ( ! $product && is_product() ) {
			$product = wc_get_product( get_queried_object_id() );
		}
		if ( ! self::is_single_piece( $product ) ) {
			return (string) $content;
		}
		self::enqueue_piece();
		self::enqueue_measures( $product );
		return Piece::render_details( $product ) . $content;
	}

	/**
	 * @param string           $html    «In offerta!».
	 * @param \WP_Post|mixed   $post    Post.
	 * @param \WC_Product|null $product Prodotto.
	 */
	public static function sale_flash( $html, $post = null, $product = null ): string {
		$single = doing_action( 'woocommerce_before_single_product_summary' );
		if ( self::is_piece( $product ) && self::renders( $single ? 'single' : 'loop' ) ) {
			return '';
		}
		return (string) $html;
	}

	/**
	 * Tema a blocchi: il badge «In offerta» del blocco, come sale_flash().
	 *
	 * @param string         $content Markup del blocco.
	 * @param array          $parsed  Blocco.
	 * @param \WP_Block|null $block   Istanza, con il contesto postId.
	 */
	public static function block_sale_badge( $content, $parsed = array(), $block = null ): string {
		$product = self::block_product( $block );
		if ( self::is_piece( $product ) && self::renders( self::is_single_piece( $product ) ? 'single' : 'loop' ) ) {
			return '';
		}
		return (string) $content;
	}

	/** Il capo della scheda (non uno dei correlati). */
	private static function is_single_piece( $product ): bool {
		return $product instanceof \WC_Product && is_product() && $product->get_id() === get_queried_object_id() && self::is_piece( $product );
	}

	/** Prodotto del contesto di un blocco (postId), se c'è. */
	private static function block_product( $block ): ?\WC_Product {
		$id = $block instanceof \WP_Block ? (int) ( $block->context['postId'] ?? 0 ) : 0;
		if ( ! $id ) {
			global $product;
			return $product instanceof \WC_Product ? $product : null;
		}
		$found = wc_get_product( $id );
		return $found instanceof \WC_Product ? $found : null;
	}

	/* ------------------------------------------------------------------ Catalogo */

	/**
	 * Il pannello dei filtri del catalogo della pagina ('' fuori dal catalogo o se è già stampato).
	 *
	 * @param array{class?: string} $options Classe in più sul form.
	 */
	public static function panel( array $options = array() ): string {
		$context = self::catalog_context();
		if ( self::$panel_printed || ! $context ) {
			return '';
		}

		$state   = Facets::state( $context['term'] );
		$filters = array_filter( $state['filters'], fn( $filter ) => ! empty( $filter['visible'] ) );
		if ( ! $filters && ! $state['active'] ) {
			return '';
		}

		self::$panel_printed = true;
		self::enqueue_filters();

		return self::template(
			'filters/panel.php',
			array(
				'state'   => $state,
				'filters' => $filters,
				'term'    => $context['term'],
				'action'  => Filters::base_url(),
				'class'   => implode( ' ', array_filter( array_map( 'sanitize_html_class', preg_split( '/\s+/', (string) ( $options['class'] ?? '' ) ) ) ) ),
			)
		);
	}

	public static function catalog_panel(): void {
		echo self::panel(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markup dai template.
	}

	public static function open_results(): void {
		if ( ! self::$results_open ) {
			self::$results_open = true;
			echo '<div class="facile-results" data-fa-results>';
		}
	}

	public static function close_results(): void {
		if ( self::$results_open ) {
			self::$results_open = false;
			echo '</div>';
		}
	}

	/** «Nessun prodotto»: con dei filtri scelti, il link per toglierli. */
	public static function clear_filters_link(): void {
		if ( Filters::has_active() ) {
			printf(
				'<p class="facile-results__clear"><a href="%s" data-fa-filters-link>%s</a></p>',
				esc_url( Filters::url( array() ) ),
				esc_html__( 'Togli i filtri', 'facile-atelier-woocommerce' )
			);
		}
	}

	/**
	 * Tema a blocchi: pannello prima della Product Collection del catalogo, capi in una regione.
	 *
	 * @param string $content Markup del blocco.
	 * @param array  $parsed  Blocco.
	 */
	public static function block_catalog( $content, $parsed = array() ): string {
		if ( empty( $parsed['attrs']['query']['inherit'] ) ) {
			return (string) $content; // Una collezione scelta a mano (correlati, in evidenza): non è il catalogo.
		}
		$panel = self::template_has_block() ? '' : self::panel( array( 'class' => 'facile-filters--block' ) );
		return $panel . '<div class="facile-results" data-fa-results>' . $content . '</div>';
	}

	/**
	 * Tema a blocchi: conteggio e ordinamento sono regioni dei risultati (si aggiornano con i capi).
	 */
	public static function block_region( $content, $parsed = array() ): string {
		return '' === trim( (string) $content ) ? (string) $content : '<div class="facile-results-part" data-fa-results>' . $content . '</div>';
	}

	/**
	 * Il template a blocchi della pagina ha già il blocco dei filtri, messo a mano: nel template,
	 * in una sua parte (header, sidebar) o in un pattern che usa.
	 */
	private static function template_has_block(): bool {
		global $_wp_current_template_content;
		if ( ! is_string( $_wp_current_template_content ) ) {
			return false;
		}
		$content = $_wp_current_template_content;
		if ( preg_match_all( '#<!-- wp:(template-part|pattern) (\{.*?\}) /?-->#', $content, $found, PREG_SET_ORDER ) ) {
			foreach ( $found as $match ) {
				$attrs = json_decode( $match[2], true );
				$slug  = is_array( $attrs ) && is_string( $attrs['slug'] ?? null ) ? $attrs['slug'] : '';
				if ( '' === $slug ) {
					continue;
				}
				if ( 'pattern' === $match[1] ) {
					$pattern  = \WP_Block_Patterns_Registry::get_instance()->get_registered( $slug );
					$content .= is_array( $pattern ) ? (string) ( $pattern['content'] ?? '' ) : '';
				} else {
					$part     = get_block_template( ( is_string( $attrs['theme'] ?? null ) ? $attrs['theme'] : get_stylesheet() ) . '//' . $slug, 'wp_template_part' );
					$content .= $part ? (string) $part->content : '';
				}
			}
		}
		return false !== strpos( $content, '<!-- wp:' . self::BLOCK );
	}

	/**
	 * Con le misure scritte e senza un ordinamento scelto i capi escono per vicinanza: la voce
	 * predefinita di «Ordina» lo dice.
	 *
	 * @param array<string, string> $options Voci di «Ordina».
	 * @return array<string, string>
	 */
	public static function orderby_label( $options ): array {
		$options = (array) $options;
		$default = Filters::default_order();
		if ( Filters::measure_selection() && isset( $options[ $default ] ) ) {
			$options[ $default ] = __( 'Più vicini alle tue misure', 'facile-atelier-woocommerce' );
		}
		return $options;
	}

	/* ------------------------------------------------------------------ Shortcode e blocco */

	/**
	 * [facile_atelier_filtri]: il pannello dei filtri, nel catalogo dello Shop.
	 *
	 * @param array|string $atts Attributi (class).
	 */
	public static function shortcode( $atts = array() ): string {
		$atts = shortcode_atts( array( 'class' => '' ), (array) $atts, self::SHORTCODE );
		return self::panel( array( 'class' => (string) $atts['class'] ) );
	}

	public static function register_block(): void {
		wp_register_script(
			'facile-atelier-block-filters',
			FA_WC_URL . 'assets/block-filters.js',
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n' ),
			self::version( 'assets/block-filters.js' ),
			true
		);
		wp_set_script_translations( 'facile-atelier-block-filters', 'facile-atelier-woocommerce' );
		register_block_type(
			self::BLOCK,
			array(
				'api_version'     => 3,
				'title'           => __( 'Filtri del catalogo', 'facile-atelier-woocommerce' ),
				'description'     => __( 'Taglia, colore, marca, prezzo e misure dei capi di Facile Atelier, con i conteggi. Compare solo nel catalogo dello Shop.', 'facile-atelier-woocommerce' ),
				'category'        => 'woocommerce',
				'icon'            => 'filter',
				'keywords'        => array( 'filtri', 'taglia', 'facile atelier' ),
				'supports'        => array(
					'html'     => false,
					'multiple' => false,
					'align'    => array( 'wide', 'full' ),
				),
				'editor_script_handles' => array( 'facile-atelier-block-filters' ),
				'render_callback' => function ( $attributes ) {
					$align = isset( $attributes['align'] ) ? 'align' . sanitize_html_class( (string) $attributes['align'] ) : '';
					return self::panel( array( 'class' => $align ) );
				},
			)
		);
	}

	/* ------------------------------------------------------------------ Template */

	/**
	 * Percorso di un template: quello del tema (facile-atelier-woocommerce/<nome>), altrimenti il nostro.
	 *
	 * @param string $name Es. filters/panel.php.
	 */
	public static function locate( string $name ): string {
		$theme = locate_template( array( 'facile-atelier-woocommerce/' . $name ) );
		/**
		 * Percorso del template da usare.
		 *
		 * @param string $path Percorso trovato.
		 * @param string $name Nome relativo (badges.php, single/measures.php...).
		 */
		return (string) apply_filters( 'facile_atelier_locate_template', $theme ? $theme : FA_WC_DIR . '/templates/' . $name, $name );
	}

	/**
	 * Markup di un template. Il template riceve $args.
	 *
	 * @param string $name Nome relativo.
	 * @param array  $args Dati.
	 */
	public static function template( string $name, array $args = array() ): string {
		$path = self::locate( $name );
		if ( ! is_readable( $path ) ) {
			return '';
		}
		ob_start();
		( static function ( string $fa_template, array $args ): void {
			include $fa_template;
		} )( $path, $args );
		return (string) ob_get_clean();
	}

	/* ------------------------------------------------------------------ Asset */

	private static function version( string $relative ): string {
		$file = FA_WC_DIR . '/' . $relative;
		return file_exists( $file ) ? FA_WC_VERSION . '.' . filemtime( $file ) : FA_WC_VERSION;
	}

	public static function register_assets(): void {
		wp_register_style( 'facile-atelier-piece', FA_WC_URL . 'assets/piece.css', array(), self::version( 'assets/piece.css' ) );
		wp_register_style( 'facile-atelier-filters', FA_WC_URL . 'assets/filters.css', array(), self::version( 'assets/filters.css' ) );
		$script = array(
			'in_footer' => true,
			'strategy'  => 'defer',
		);
		wp_register_script( 'facile-atelier-piece', FA_WC_URL . 'assets/piece.js', array(), self::version( 'assets/piece.js' ), $script );
		wp_register_script( 'facile-atelier-filters', FA_WC_URL . 'assets/filters.js', array(), self::version( 'assets/filters.js' ), $script );
	}

	/**
	 * Solo dove serve: elenchi e scheda dei capi, pannello nel catalogo dello Shop. Altrove
	 * (shortcode [products], blocchi in una pagina) lo stile si aggiunge quando un badge si stampa.
	 */
	public static function enqueue(): void {
		if ( ! function_exists( 'is_woocommerce' ) ) {
			return;
		}
		$loop   = self::renders( 'loop' ) && ( is_shop() || is_product_taxonomy() || is_product() );
		$single = self::renders( 'single' ) && is_product();
		if ( $loop || $single ) {
			wp_enqueue_style( 'facile-atelier-piece' );
		}
		if ( $single ) {
			$product = wc_get_product( get_queried_object_id() );
			if ( $product && self::is_piece( $product ) ) {
				self::enqueue_measures( $product );
			}
		}
		if ( self::renders( 'filters' ) && self::catalog_context() ) {
			self::enqueue_filters();
		}
	}

	/**
	 * Lo stile dei badge e dei dettagli, anche se la pagina non era prevista. Basta che `init` sia
	 * passato: i temi a blocchi disegnano il template prima di wp_head e wp_enqueue_scripts, e un
	 * handle accodato prima della registrazione si stampa quando viene registrato.
	 */
	public static function enqueue_piece(): void {
		if ( did_action( 'init' ) ) {
			wp_enqueue_style( 'facile-atelier-piece' );
		}
	}

	/** piece.js, solo per i capi con misure diverse per taglia. */
	private static function enqueue_measures( \WC_Product $product ): void {
		if ( did_action( 'init' ) && self::sized_measures( $product ) ) {
			wp_enqueue_script( 'facile-atelier-piece' );
		}
	}

	private static function enqueue_filters(): void {
		if ( did_action( 'init' ) ) {
			wp_enqueue_style( 'facile-atelier-filters' );
			wp_enqueue_script( 'facile-atelier-filters' );
		}
	}

	/** Il capo ha misure diverse per taglia (serve piece.js). */
	public static function sized_measures( \WC_Product $product ): bool {
		$sets = Piece::data( $product )['measure_sets'];
		return count( $sets ) > 1 && (bool) array_filter( array_column( $sets, 'variations' ) );
	}
}
