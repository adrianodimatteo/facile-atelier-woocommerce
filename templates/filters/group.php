<?php
/**
 * Un gruppo di filtri: tendina nella riga, voce a fisarmonica nel pannello "Filtri".
 *
 * Tipi (registro dei filtri): chips (quadrati, per le taglie), checkbox, color (con pallino),
 * bands (fasce di prezzo). Le opzioni a zero nel contesto degli altri filtri sono disattivate
 * (chips) o nascoste (`empty` = hide); una scelta resta sempre togliibile.
 *
 * Sostituibile dal tema in facile-atelier-woocommerce/filters/group.php.
 *
 * @package FacileAtelier\WooCommerce
 *
 * @var array $args { filter: array } Voce di Facets::state()['filters'].
 */

defined( 'ABSPATH' ) || exit;

$fa_filter  = $args['filter'];
$fa_key     = $fa_filter['key'];
$fa_type    = $fa_filter['type'];
$fa_chosen  = array_values( array_filter( $fa_filter['options'], fn( $option ) => $option['selected'] ) );
$fa_search  = (int) $fa_filter['search'] && count( $fa_filter['options'] ) > (int) $fa_filter['search'];
$fa_classes = 'facile-filter facile-filter--' . $fa_type . ( $fa_filter['quick'] ? '' : ' facile-filter--more' ) . ( 'hide' === $fa_filter['empty'] ? ' facile-filter--hide-empty' : '' );
?>
<details class="<?php echo esc_attr( $fa_classes ); ?>" data-fa-filter="<?php echo esc_attr( $fa_key ); ?>">
	<summary class="facile-filter__summary">
		<span class="facile-filter__name"><?php echo esc_html( $fa_filter['label'] ); ?></span>
		<span class="facile-filter__chosen" data-fa-region="chosen-<?php echo esc_attr( $fa_key ); ?>"><?php
		if ( 1 === count( $fa_chosen ) ) {
			echo esc_html( $fa_chosen[0]['label'] );
		} elseif ( $fa_chosen ) {
			/* translators: %d: numero di valori scelti in un filtro */
			printf( esc_html__( '%d scelti', 'facile-atelier-woocommerce' ), count( $fa_chosen ) );
		}
		?></span>
		<svg class="facile-filter__chevron" width="12" height="12" viewBox="0 0 12 12" fill="none" stroke="currentColor" stroke-width="1.2" aria-hidden="true" focusable="false"><path d="M2 4.5l4 4 4-4"/></svg>
	</summary>

	<div class="facile-filter__panel" id="facile-filter-<?php echo esc_attr( $fa_key ); ?>">
		<fieldset class="facile-filter__fieldset">
			<legend class="facile-screen-reader-text"><?php echo esc_html( $fa_filter['label'] ); ?></legend>

			<?php if ( $fa_search ) : ?>
				<label class="facile-filter__search" hidden data-fa-filter-search>
					<span class="facile-screen-reader-text">
						<?php
						/* translators: %s: nome del filtro, es. "Marca" */
						printf( esc_html__( 'Cerca in %s', 'facile-atelier-woocommerce' ), esc_html( mb_strtolower( $fa_filter['label'] ) ) );
						?>
					</span>
					<input type="search" class="facile-filter__search-input" placeholder="<?php esc_attr_e( 'Cerca', 'facile-atelier-woocommerce' ); ?>" autocomplete="off" data-fa-filter-search-input>
				</label>
			<?php endif; ?>

			<ul class="facile-filter__options" role="list">
				<?php foreach ( $fa_filter['options'] as $fa_option ) : ?>
					<?php $fa_empty = ! $fa_option['count'] && ! $fa_option['selected']; ?>
					<li>
						<label class="facile-filter__option<?php echo $fa_empty ? ' is-empty' : ''; ?>" data-fa-option="<?php echo esc_attr( $fa_key . ':' . $fa_option['value'] ); ?>">
							<input type="checkbox" name="<?php echo esc_attr( $fa_key ); ?>[]" value="<?php echo esc_attr( $fa_option['value'] ); ?>"<?php checked( $fa_option['selected'] ); ?><?php disabled( $fa_empty ); ?>>
							<?php if ( 'color' === $fa_type ) : ?>
								<span class="facile-filter__swatch<?php echo $fa_option['swatch'] ? '' : ' facile-filter__swatch--none'; ?>"<?php echo $fa_option['swatch'] ? ' style="--facile-swatch:' . esc_attr( $fa_option['swatch'] ) . '"' : ''; ?> aria-hidden="true"></span>
							<?php endif; ?>
							<span class="facile-filter__text"><?php echo esc_html( $fa_option['label'] ); ?></span>
							<span class="facile-filter__count" data-fa-count>
								<span aria-hidden="true"><?php echo (int) $fa_option['count']; ?></span>
								<span class="facile-screen-reader-text">
									<?php
									/* translators: %d: numero di capi con questa opzione */
									printf( esc_html( _n( '%d capo', '%d capi', $fa_option['count'], 'facile-atelier-woocommerce' ) ), (int) $fa_option['count'] );
									?>
								</span>
							</span>
						</label>
					</li>
				<?php endforeach; ?>
			</ul>
		</fieldset>
		<button type="submit" class="facile-filter__apply button"><?php esc_html_e( 'Mostra', 'facile-atelier-woocommerce' ); ?></button>
	</div>
</details>
