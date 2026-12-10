<?php
/**
 * Gruppo "Le tue misure": un campo per ogni voce `measure` del registro (busto, vita, fianchi).
 *
 * Come gli altri gruppi: tendina nella riga, voce a fisarmonica nel pannello. Senza JS i campi
 * vanno con il form GET (?busto=88); con JS (assets/filters.js) si applicano al cambio o con Invio,
 * non a ogni tasto, e si salvano nel browser (localStorage `ms_misure`, chiave per voce da
 * Piece::measure_codes()). "Usa le misure salvate" compare solo con JS e misure salvate.
 * "Mostra anche i capi senza misure" (?misure_tutti=1) fa passare i capi a cui manca una voce,
 * dopo tutti gli altri.
 *
 * Campi di testo con inputmode="decimal": la virgola dei decimali (70,5) va accettata ovunque,
 * e un type="number" la scarta in silenzio in alcuni browser.
 *
 * Sostituibile dal tema in facile-atelier-woocommerce/filters/measures.php.
 *
 * @package FacileAtelier\WooCommerce
 *
 * @var array $args {
 *     filters: array<string, array> Voci measure visibili di Facets::state()['filters'];
 *     all:     bool Interruttore "anche i capi senza misure" acceso.
 * }
 */

defined( 'ABSPATH' ) || exit;

use FacileAtelier\WooCommerce\Filters;

$fa_measures = $args['filters'] ?? array();
if ( ! $fa_measures ) {
	return;
}

$fa_quick  = ! empty( reset( $fa_measures )['quick'] );
$fa_chosen = array_filter( $fa_measures, fn( $measure ) => '' !== $measure['value'] );
?>
<details class="facile-filter facile-filter--measure<?php echo $fa_quick ? '' : ' facile-filter--more'; ?>" data-fa-filter="misure">
	<summary class="facile-filter__summary">
		<span class="facile-filter__name"><?php esc_html_e( 'Le tue misure', 'facile-atelier-woocommerce' ); ?></span>
		<span class="facile-filter__chosen" data-fa-region="chosen-misure"><?php echo esc_html( implode( ' · ', array_map( fn( $measure ) => $measure['value'], $fa_chosen ) ) ); ?></span>
		<svg class="facile-filter__chevron" width="12" height="12" viewBox="0 0 12 12" fill="none" stroke="currentColor" stroke-width="1.2" aria-hidden="true" focusable="false"><path d="M2 4.5l4 4 4-4"/></svg>
	</summary>

	<div class="facile-filter__panel" id="facile-filter-misure">
		<fieldset class="facile-filter__fieldset" aria-describedby="facile-filter-misure-hint">
			<legend class="facile-screen-reader-text"><?php esc_html_e( 'Le tue misure', 'facile-atelier-woocommerce' ); ?></legend>
			<p class="facile-filter__hint" id="facile-filter-misure-hint"><?php esc_html_e( 'In centimetri, da 20 a 250. Vedi i capi che ti vanno, con qualche centimetro di tolleranza.', 'facile-atelier-woocommerce' ); ?></p>

			<div class="facile-filter__measures">
				<?php foreach ( $fa_measures as $fa_measure ) : ?>
					<?php $fa_id = 'facile-filter-measure-' . $fa_measure['key']; ?>
					<div class="facile-filter__measure">
						<label class="facile-filter__measure-label" for="<?php echo esc_attr( $fa_id ); ?>"><?php echo esc_html( $fa_measure['label'] ); ?></label>
						<span class="facile-filter__measure-input">
							<input type="text" inputmode="decimal" id="<?php echo esc_attr( $fa_id ); ?>" name="<?php echo esc_attr( $fa_measure['key'] ); ?>" value="<?php echo esc_attr( $fa_measure['value'] ); ?>" pattern="\s*[0-9]{2,3}([.,][0-9])?\s*" maxlength="5" autocomplete="off" data-fa-measure="<?php echo esc_attr( $fa_measure['key'] ); ?>" data-fa-store="<?php echo esc_attr( implode( ' ', $fa_measure['store'] ) ); ?>">
							<span class="facile-filter__measure-unit" aria-hidden="true">cm</span>
						</span>
					</div>
				<?php endforeach; ?>
			</div>

			<label class="facile-filter__option facile-filter__measures-all">
				<input type="checkbox" name="<?php echo esc_attr( Filters::MEASURES_ALL ); ?>" value="1"<?php checked( ! empty( $args['all'] ) ); ?> data-fa-measures-all>
				<span class="facile-filter__text"><?php esc_html_e( 'Mostra anche i capi senza misure', 'facile-atelier-woocommerce' ); ?></span>
			</label>

			<button type="button" class="facile-filter__saved" hidden data-fa-measures-saved><?php esc_html_e( 'Usa le misure salvate', 'facile-atelier-woocommerce' ); ?></button>
			<p class="facile-filter__privacy"><?php esc_html_e( 'Le misure restano su questo dispositivo e compaiono nell\'indirizzo della pagina, come gli altri filtri.', 'facile-atelier-woocommerce' ); ?></p>
		</fieldset>
		<button type="submit" class="facile-filter__apply button"><?php esc_html_e( 'Mostra', 'facile-atelier-woocommerce' ); ?></button>
	</div>
</details>
