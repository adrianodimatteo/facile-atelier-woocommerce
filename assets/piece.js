/**
 * Facile Atelier — misure per taglia nella scheda del capo (templates/single/measures.php).
 *
 * Si vede la tabella della taglia scelta nel selettore delle varianti di WooCommerce, prima della
 * scelta quella del prodotto (se non c'è, tutte). Senza questo file si vedono tutte.
 * WooCommerce cambia i select con jQuery, senza eventi nativi: si ascoltano le scelte vere
 * (change) e «Svuota» (clic), e si rilegge il selettore.
 * Vanilla, caricato con defer solo sui capi con misure diverse per taglia.
 */
( () => {
	const box = document.querySelector( '[data-fa-measures]' );
	const sets = box ? [ ...box.querySelectorAll( 'tbody[data-fa-variations]' ) ] : [];
	const form = document.querySelector( 'form.variations_form' );
	if ( ! sets.length || ! form ) {
		return;
	}

	const base = box.querySelector( 'tbody[data-fa-set-base]' );
	const options = sets.map( ( set ) => {
		try {
			return JSON.parse( set.dataset.faVariations || '[]' );
		} catch ( e ) {
			return [];
		}
	} );

	const show = () => {
		const selects = [ ...form.querySelectorAll( 'select[name^="attribute_"]' ) ];
		const chosen = Object.fromEntries( selects.map( ( select ) => [ select.name, select.value ] ) );
		const complete = selects.length > 0 && selects.every( ( select ) => '' !== select.value );
		const index = complete
			? options.findIndex( ( variations ) =>
					variations.some( ( attrs ) => Object.entries( attrs ).every( ( [ name, value ] ) => '' === value || ! ( name in chosen ) || chosen[ name ] === value ) )
			  )
			: -1;
		sets.forEach( ( set, i ) => {
			set.hidden = index >= 0 ? i !== index : !! base;
		} );
		if ( base ) {
			base.hidden = index >= 0;
		}
	};

	form.addEventListener( 'change', show );
	form.addEventListener( 'click', ( event ) => {
		if ( event.target.closest( '.reset_variations' ) ) {
			setTimeout( show, 0 ); // Dopo che WooCommerce ha svuotato i select.
		}
	} );
	window.addEventListener( 'pageshow', show ); // Indietro: il browser rimette le scelte.
	show();
} )();
