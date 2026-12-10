<?php
/**
 * Pannello dei filtri del catalogo dello Shop.
 *
 * Disegna i filtri del registro (Filters::definitions(), filtro `ms_shop_filters`) con lo stato
 * già calcolato da Facets::state(): opzioni, conteggi nel contesto degli altri filtri, filtri attivi.
 * Le voci `measure` (busto, vita, fianchi) sono un solo gruppo, "Le tue misure"
 * (filters/measures.php), al posto della prima di loro nel registro.
 *
 * Un solo insieme di gruppi, due presentazioni (assets/filters.css):
 *  - riga: "Filtri" e le tendine dei gruppi con `quick` (gli altri solo nel pannello);
 *  - pannello "Filtri" (a schermo intero su telefono, di lato su desktop): gli stessi gruppi a
 *    fisarmonica, con "Cancella" e "Mostra N capi" in fondo.
 * Su telefono i filtri `pinned` (le taglie) restano in una riga rapida sotto "Filtri".
 *
 * Senza JavaScript è un form GET: le tendine sono <details>, "Mostra" applica.
 * Con JavaScript (assets/filters.js) i filtri si applicano al cambio senza ricaricare la pagina:
 * si sostituiscono le regioni `data-fa-region` del pannello e le regioni `data-fa-results` della
 * pagina (capi, conteggio, ordinamento, paginazione).
 *
 * Sostituibile dal tema in facile-atelier-woocommerce/filters/panel.php (con group.php e measures.php).
 *
 * @package FacileAtelier\WooCommerce
 *
 * @var array $args {
 *     state:   array Facets::state();
 *     filters: array<string, array> Filtri visibili di Facets::state()['filters'];
 *     term:    WP_Term|null Categoria del catalogo (null = tutto lo Shop);
 *     action:  string Indirizzo del catalogo senza filtri;
 *     class:   string Classe in più sul form.
 * }
 */

defined( 'ABSPATH' ) || exit;

use FacileAtelier\WooCommerce\Frontend;

$fa_state    = $args['state'];
$fa_filters  = $args['filters'];
$fa_measures = array_filter( $fa_filters, fn( $filter ) => 'measure' === $filter['type'] );
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- sola lettura: l'ordinamento scelto resta.
$fa_orderby = isset( $_GET['orderby'] ) && is_string( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : '';
?>
<form class="facile-filters<?php echo $args['class'] ? ' ' . esc_attr( $args['class'] ) : ''; ?>" method="get" action="<?php echo esc_url( $args['action'] ); ?>" data-fa-filters aria-label="<?php esc_attr_e( 'Filtri del catalogo', 'facile-atelier-woocommerce' ); ?>">
	<div class="facile-filters__bar">
		<button type="button" class="facile-filters__open" aria-expanded="false" aria-controls="facile-filters-drawer" data-fa-filters-open hidden>
			<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true" focusable="false"><path d="M4 7h10M18 7h2M4 17h4M12 17h8"/><circle cx="16" cy="7" r="2"/><circle cx="10" cy="17" r="2"/></svg>
			<span><?php esc_html_e( 'Filtri', 'facile-atelier-woocommerce' ); ?></span>
			<span data-fa-region="badge"><?php if ( $fa_state['count'] ) : ?><span class="facile-filters__badge"><span class="facile-screen-reader-text"><?php esc_html_e( 'attivi:', 'facile-atelier-woocommerce' ); ?> </span><?php echo (int) $fa_state['count']; ?></span><?php endif; ?></span>
		</button>

		<div class="facile-filters__drawer" id="facile-filters-drawer" data-fa-filters-drawer aria-labelledby="facile-filters-title">
			<div class="facile-filters__head">
				<p class="facile-filters__title" id="facile-filters-title"><?php esc_html_e( 'Filtri', 'facile-atelier-woocommerce' ); ?></p>
				<button type="button" class="facile-filters__close" data-fa-filters-close>
					<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true" focusable="false"><path d="M5 5l14 14M19 5L5 19"/></svg>
					<span class="facile-screen-reader-text"><?php esc_html_e( 'Chiudi i filtri', 'facile-atelier-woocommerce' ); ?></span>
				</button>
			</div>

			<div class="facile-filters__groups">
				<?php
				foreach ( $fa_filters as $fa_filter ) {
					if ( 'measure' !== $fa_filter['type'] ) {
						echo Frontend::template( 'filters/group.php', array( 'filter' => $fa_filter ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- template.
					} elseif ( array_key_first( $fa_measures ) === $fa_filter['key'] ) {
						echo Frontend::template( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- template.
							'filters/measures.php',
							array(
								'filters' => $fa_measures,
								'all'     => ! empty( $fa_state['measures_all'] ),
							)
						);
					}
				}
				?>
			</div>

			<div class="facile-filters__foot">
				<a class="facile-filters__clear button" href="<?php echo esc_url( $fa_state['clear_url'] ); ?>" data-fa-filters-link><?php esc_html_e( 'Cancella', 'facile-atelier-woocommerce' ); ?></a>
				<button type="submit" class="facile-filters__submit button" data-fa-filters-submit>
					<span data-fa-region="submit">
						<?php
						/* translators: %d: numero di capi disponibili con i filtri scelti */
						printf( esc_html( _n( 'Mostra %d capo', 'Mostra %d capi', $fa_state['total'], 'facile-atelier-woocommerce' ) ), (int) $fa_state['total'] );
						?>
					</span>
				</button>
			</div>
		</div>
	</div>

	<?php
	// Telefono: le taglie restano a portata di pollice anche a pannello chiuso. Sono copie senza
	// "name" delle caselle del pannello: le sincronizza filters.js, senza JS non compaiono.
	foreach ( $fa_filters as $fa_filter ) :
		if ( empty( $fa_filter['pinned'] ) || empty( $fa_filter['options'] ) ) {
			continue;
		}
		?>
		<div class="facile-filters__pinned" role="group" aria-label="<?php echo esc_attr( $fa_filter['label'] ); ?>" hidden data-fa-pinned>
			<?php foreach ( $fa_filter['options'] as $fa_option ) : ?>
				<?php $fa_empty = ! $fa_option['count'] && ! $fa_option['selected']; ?>
				<label class="facile-chip<?php echo $fa_empty ? ' is-empty' : ''; ?>" data-fa-option="<?php echo esc_attr( $fa_filter['key'] . ':' . $fa_option['value'] ); ?>">
					<input type="checkbox" value="<?php echo esc_attr( $fa_option['value'] ); ?>" data-fa-mirror="<?php echo esc_attr( $fa_filter['key'] ); ?>[]"<?php checked( $fa_option['selected'] ); ?><?php disabled( $fa_empty ); ?>>
					<span><?php echo esc_html( $fa_option['label'] ); ?></span>
				</label>
			<?php endforeach; ?>
		</div>
	<?php endforeach; ?>

	<div class="facile-filters__active" data-fa-region="active">
		<?php if ( $fa_state['active'] ) : ?>
			<p class="facile-screen-reader-text" id="facile-filters-active"><?php esc_html_e( 'Filtri attivi', 'facile-atelier-woocommerce' ); ?></p>
			<ul class="facile-filters__chips" aria-labelledby="facile-filters-active">
				<?php foreach ( $fa_state['active'] as $fa_active ) : ?>
					<?php $fa_def = $fa_state['filters'][ $fa_active['key'] ] ?? array( 'type' => '' ); // L'interruttore delle misure non è nel registro. ?>
					<li>
						<a class="facile-filters__chip" href="<?php echo esc_url( $fa_active['url'] ); ?>" data-fa-filters-link>
							<span class="facile-screen-reader-text"><?php esc_html_e( 'Togli', 'facile-atelier-woocommerce' ); ?> <?php echo esc_html( $fa_active['group'] ); ?>:</span>
							<?php if ( 'chips' === $fa_def['type'] ) : ?>
								<span aria-hidden="true"><?php echo esc_html( $fa_active['group'] ); ?></span>
							<?php endif; ?>
							<?php echo esc_html( $fa_active['label'] ); ?>
							<svg width="10" height="10" viewBox="0 0 10 10" fill="none" stroke="currentColor" stroke-width="1.2" aria-hidden="true" focusable="false"><path d="M1 1l8 8M9 1L1 9"/></svg>
						</a>
					</li>
				<?php endforeach; ?>
				<li><a class="facile-filters__clear-all" href="<?php echo esc_url( $fa_state['clear_url'] ); ?>" data-fa-filters-link><?php esc_html_e( 'Cancella tutto', 'facile-atelier-woocommerce' ); ?></a></li>
			</ul>
		<?php endif; ?>
	</div>

	<?php if ( '' !== $fa_orderby ) : // L'ordinamento scelto in «Ordina» resta anche senza JS. ?>
		<input type="hidden" name="orderby" value="<?php echo esc_attr( $fa_orderby ); ?>" data-fa-orderby>
	<?php endif; ?>

	<?php
	// Permalink semplici: l'indirizzo del catalogo ha una query (?product_cat=...), che il form GET sostituirebbe.
	wp_parse_str( (string) wp_parse_url( $args['action'], PHP_URL_QUERY ), $fa_base_query );
	foreach ( $fa_base_query as $fa_name => $fa_value ) :
		if ( is_scalar( $fa_value ) ) :
			?>
			<input type="hidden" name="<?php echo esc_attr( $fa_name ); ?>" value="<?php echo esc_attr( (string) $fa_value ); ?>">
			<?php
		endif;
	endforeach;
	?>

	<span hidden data-fa-region="total">
		<?php
		/* translators: %d: numero di capi disponibili con i filtri scelti */
		printf( esc_html( _n( '%d capo', '%d capi', $fa_state['total'], 'facile-atelier-woocommerce' ) ), (int) $fa_state['total'] );
		?>
	</span>
	<p class="facile-screen-reader-text" aria-live="polite" aria-atomic="true" data-fa-filters-announce></p>
</form>
