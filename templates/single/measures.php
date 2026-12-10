<?php
/**
 * Misure reali del capo (meta `facile_measures`), una tabella per taglia quando le variazioni
 * hanno misure proprie.
 *
 * Senza JS si vedono tutte le tabelle, una per taglia. Con JS (assets/piece.js) si vede quella
 * della taglia scelta nel selettore delle varianti e, prima della scelta, quella del prodotto
 * (tbody `data-fa-set-base`, nascosto senza JS); se il prodotto non ha misure sue, prima della
 * scelta restano tutte. Ogni tbody per taglia sa le sue varianti (`data-fa-variations`, attributi
 * con i nomi dei campi del selettore di WooCommerce: attribute_taglia => 40).
 *
 * Un capo che si adatta (lacci, elastico) ha un intervallo: "88–92 cm".
 *
 * Sostituibile dal tema in facile-atelier-woocommerce/single/measures.php.
 *
 * @package FacileAtelier\WooCommerce
 *
 * @var array $args {
 *     product: WC_Product;
 *     data:    array Piece::data();
 *     sets:    array<int, array{label: string, measures: array, variations: array}> Piece::data()['measure_sets'];
 *     base:    array Misure del prodotto (Piece::data()['measures']).
 * }
 */

defined( 'ABSPATH' ) || exit;

$fa_sets = $args['sets'] ?? array();
if ( ! $fa_sets ) {
	return;
}

// Con più taglie: prima la tabella del prodotto (solo con JS), poi una per taglia.
$fa_by_size = count( $fa_sets ) > 1 && array_filter( array_column( $fa_sets, 'variations' ) );
$fa_groups  = array();
if ( $fa_by_size && ! empty( $args['base'] ) ) {
	$fa_groups[] = array(
		'label'    => '',
		'measures' => $args['base'],
		'attrs'    => ' data-fa-set-base hidden',
	);
}
foreach ( $fa_sets as $fa_set ) {
	$fa_groups[] = $fa_set + array(
		'attrs' => $fa_by_size ? ' data-fa-variations="' . esc_attr( (string) wp_json_encode( $fa_set['variations'] ?? array() ) ) . '"' : '',
	);
}
?>
<section class="facile-measures" data-fa-measures aria-labelledby="facile-measures-title">
	<h2 class="facile-measures__title" id="facile-measures-title"><?php esc_html_e( 'Misure reali del capo', 'facile-atelier-woocommerce' ); ?></h2>
	<table class="facile-measures__table">
		<?php foreach ( $fa_groups as $fa_group ) : ?>
			<tbody<?php echo $fa_group['attrs']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- costruito sopra con esc_attr. ?>>
				<?php if ( '' !== $fa_group['label'] ) : ?>
					<tr class="facile-measures__set">
						<th scope="rowgroup" colspan="2"><?php echo esc_html( $fa_group['label'] ); ?></th>
					</tr>
				<?php endif; ?>
				<?php foreach ( $fa_group['measures'] as $fa_row ) : ?>
					<tr data-key="<?php echo esc_attr( $fa_row['key'] ); ?>">
						<th scope="row"><?php echo esc_html( $fa_row['label'] ); ?></th>
						<td>
							<?php echo esc_html( $fa_row['display'] ); ?>
							<abbr title="<?php echo esc_attr( 'cm' === $fa_row['unit'] ? __( 'centimetri', 'facile-atelier-woocommerce' ) : $fa_row['unit'] ); ?>"><?php echo esc_html( $fa_row['unit'] ); ?></abbr>
							<?php if ( '' !== $fa_row['max'] ) : ?>
								<span class="facile-screen-reader-text">
									<?php
									/* translators: 1: misura minima, 2: misura massima */
									printf( esc_html__( '(da %1$s a %2$s, si adatta)', 'facile-atelier-woocommerce' ), esc_html( $fa_row['value'] ), esc_html( $fa_row['max'] ) );
									?>
								</span>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		<?php endforeach; ?>
	</table>
</section>
