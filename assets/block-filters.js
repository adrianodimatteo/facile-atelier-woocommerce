/**
 * Facile Atelier — blocco «Filtri del catalogo» nell'editor.
 *
 * Il pannello lo disegna il server (Frontend::panel()), e solo nel catalogo dello Shop: nell'editor
 * il blocco è un segnaposto. Nessun passaggio di build: wp.element.createElement.
 */
( ( blocks, element, blockEditor, components, i18n ) => {
	const el = element.createElement;
	const __ = i18n.__;

	blocks.registerBlockType( 'facile-atelier/filtri', {
		edit: () =>
			el(
				'div',
				blockEditor.useBlockProps(),
				el( components.Placeholder, {
					icon: 'filter',
					label: __( 'Filtri del catalogo', 'facile-atelier-woocommerce' ),
					instructions: __( 'Taglia, colore, marca, prezzo e «Le tue misure», con i conteggi. Il pannello compare nel catalogo dello Shop e nelle sue categorie.', 'facile-atelier-woocommerce' ),
				} )
			),
		save: () => null,
	} );
} )( window.wp.blocks, window.wp.element, window.wp.blockEditor, window.wp.components, window.wp.i18n );
