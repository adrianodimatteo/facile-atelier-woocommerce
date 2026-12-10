/**
 * Facile Atelier — filtri del catalogo dello Shop (templates/filters/panel.php).
 *
 * Senza questo file i filtri sono un form GET che funziona da solo. Con questo file:
 * - ogni scelta aggiorna capi, conteggi, chip e paginazione senza ricaricare la pagina: si scarica
 *   l'HTML del nuovo indirizzo e si sostituiscono le regioni `data-fa-region` del pannello e le
 *   regioni `data-fa-results` della pagina, nello stesso ordine (se la pagina non le ha, si naviga);
 * - l'indirizzo resta leggibile e condivisibile (?taglia=40,42&marca=pronovias), Indietro funziona;
 * - «Ordina» di WooCommerce (.woocommerce-ordering) si applica allo stesso modo, filtri compresi;
 * - «Filtri» apre il pannello (dialogo con focus trap, Esc, ritorno del focus);
 * - nella riga i gruppi rapidi sono tendine: una alla volta, si chiudono con Esc o clic fuori;
 * - «Le tue misure» si applica al cambio o con Invio (non a ogni tasto) e salva le misure in
 *   localStorage `ms_misure` («Usa le misure salvate»).
 * Se il sito definisce window.msCleanUrl( url ), le misure si tolgono dalla barra degli indirizzi
 * (l'indirizzo completo resta in history.state.faFull).
 * Vanilla, caricato con defer solo dove c'è il pannello.
 */
( () => {
	const form = document.querySelector( '[data-fa-filters]' );
	if ( ! form ) {
		return;
	}
	const canFetch = !! ( window.fetch && window.DOMParser && window.URL );

	const drawer = form.querySelector( '[data-fa-filters-drawer]' );
	const openButton = form.querySelector( '[data-fa-filters-open]' );
	const announcer = form.querySelector( '[data-fa-filters-announce]' );
	const groups = [ ...form.querySelectorAll( '[data-fa-filter]' ) ];
	const measures = [ ...form.querySelectorAll( '[data-fa-measure]' ) ];
	const savedButton = form.querySelector( '[data-fa-measures-saved]' );
	const measuresAll = form.querySelector( '[data-fa-measures-all]' );
	const escape = ( value ) => ( window.CSS && CSS.escape ? CSS.escape( value ) : value.replace( /["\\]/g, '\\$&' ) );
	const regions = () => [ ...document.querySelectorAll( '[data-fa-results]' ) ].filter( ( region ) => ! form.contains( region ) );

	form.classList.add( 'is-enhanced' );
	form.querySelectorAll( '[data-fa-filters-open], [data-fa-pinned], [data-fa-filter-search]' ).forEach( ( el ) => {
		el.hidden = false;
	} );

	/* ---------- Le tue misure ---------- */

	const STORE = 'ms_misure';

	// Come Filters::measure_value(): virgola o punto, da 20 a 250 cm, al mezzo centimetro.
	// null = campo vuoto, undefined = valore non valido.
	const measureValue = ( raw ) => {
		const text = String( raw ).trim().replace( ',', '.' );
		if ( '' === text || ! /^\d+(\.\d+)?$/.test( text ) ) {
			return '' === text ? null : undefined;
		}
		const number = Math.round( parseFloat( text ) * 2 ) / 2;
		return number >= 20 && number <= 250 ? String( number ) : undefined;
	};

	const readStore = () => {
		try {
			const mine = JSON.parse( localStorage.getItem( STORE ) || '{}' );
			return mine && 'object' === typeof mine ? mine : {};
		} catch ( e ) {
			return {};
		}
	};

	// La prima chiave salvata per questa misura: busto, poi torace (data-fa-store).
	const storedFor = ( input, mine ) => {
		const key = ( input.dataset.faStore || '' ).split( ' ' ).find( ( k ) => k && measureValue( mine[ k ] ) );
		return key ? measureValue( mine[ key ] ) : null;
	};

	const saveMeasures = () => {
		const mine = readStore();
		measures.forEach( ( input ) => {
			const value = measureValue( input.value );
			const key = ( input.dataset.faStore || '' ).split( ' ' )[ 0 ];
			if ( value && key ) {
				mine[ key ] = parseFloat( value );
			}
		} );
		try {
			localStorage.setItem( STORE, JSON.stringify( mine ) );
		} catch ( e ) {
			// Navigazione privata o storage bloccato: il filtro funziona lo stesso, senza ricordarle.
		}
	};

	// «Usa le misure salvate»: solo se ci sono misure salvate diverse da quelle scritte.
	const syncSaved = () => {
		if ( ! savedButton ) {
			return;
		}
		const mine = readStore();
		savedButton.hidden = ! measures.some( ( input ) => {
			const stored = storedFor( input, mine );
			return stored && stored !== measureValue( input.value );
		} );
	};

	// Un campo non valido non si applica: lo dice il campo stesso, il resto del catalogo non cambia.
	const checkMeasure = ( input ) => {
		const ok = undefined !== measureValue( input.value );
		input.setAttribute( 'aria-invalid', String( ! ok ) );
		input.closest( '.facile-filter__measure' )?.classList.toggle( 'is-invalid', ! ok );
		return ok;
	};

	let appliedMeasures = null;
	const applyMeasures = () => {
		if ( ! measures.every( checkMeasure ) ) {
			return;
		}
		const signature = measures.map( ( input ) => measureValue( input.value ) ).join( '|' );
		if ( signature === appliedMeasures ) {
			return; // Invio e poi uscita dal campo: una sola richiesta.
		}
		appliedMeasures = signature;
		saveMeasures();
		syncSaved();
		load( urlFromForm() );
	};

	/* ---------- Indirizzo dai controlli del form ---------- */

	// L'ordinamento della pagina caricata (hidden del form o «Ordina» di WooCommerce lo cambiano).
	let order = canFetch ? new URL( location.href ).searchParams.get( 'orderby' ) || '' : '';

	const urlFromForm = () => {
		const base = new URL( form.action, location.href );
		const chosen = new Map();
		form.querySelectorAll( 'input[type="checkbox"][name$="[]"]:checked' ).forEach( ( input ) => {
			const key = input.name.slice( 0, -2 );
			chosen.set( key, [ ...( chosen.get( key ) || [] ), input.value ] );
		} );
		const parts = [ ...chosen ].map( ( [ key, values ] ) => key + '=' + values.map( encodeURIComponent ).join( ',' ) );
		let anyMeasure = false;
		measures.forEach( ( input ) => {
			const value = measureValue( input.value );
			if ( value ) {
				parts.push( input.name + '=' + encodeURIComponent( value ) );
				anyMeasure = true;
			}
		} );
		// «Mostra anche i capi senza misure» vale solo con una misura scritta (come Filters::url()).
		if ( anyMeasure && measuresAll && measuresAll.checked ) {
			parts.push( measuresAll.name + '=1' );
		}
		if ( order ) {
			parts.push( 'orderby=' + encodeURIComponent( order ) );
		}
		// Con i permalink semplici il catalogo ha già una query (?product_cat=...): resta.
		if ( base.search.length > 1 ) {
			parts.unshift( base.search.slice( 1 ) );
		}
		return base.origin + base.pathname + ( parts.length ? '?' + parts.join( '&' ) : '' );
	};

	/* ---------- Scaricare la nuova pagina e sostituire le parti ---------- */

	const swap = ( next ) => {
		next.querySelectorAll( '[data-fa-region]' ).forEach( ( region ) => {
			const current = form.querySelector( '[data-fa-region="' + escape( region.dataset.faRegion ) + '"]' );
			if ( current ) {
				current.innerHTML = region.innerHTML;
			}
		} );
		// Le opzioni si aggiornano sul posto: il focus resta sulla casella appena scelta.
		// La stessa opzione compare nel pannello e nella riga rapida: si cerca nello stesso contenitore.
		form.querySelectorAll( '[data-fa-option]' ).forEach( ( option ) => {
			const scope = option.closest( '[data-fa-pinned]' ) ? '[data-fa-pinned] ' : '[data-fa-filters-drawer] ';
			const fresh = next.querySelector( scope + '[data-fa-option="' + escape( option.dataset.faOption ) + '"]' );
			const input = option.querySelector( 'input' );
			if ( ! fresh || ! input ) {
				return;
			}
			const freshInput = fresh.querySelector( 'input' );
			option.className = fresh.className;
			input.checked = freshInput.checked;
			input.disabled = freshInput.disabled;
			const count = option.querySelector( '[data-fa-count]' );
			const freshCount = fresh.querySelector( '[data-fa-count]' );
			if ( count && freshCount ) {
				count.innerHTML = freshCount.innerHTML;
			}
		} );
		const freshAll = next.querySelector( '[data-fa-measures-all]' );
		if ( measuresAll && freshAll ) {
			measuresAll.checked = freshAll.checked;
		}
		// Misure: il valore che il server ha accettato (un chip tolto svuota il suo campo).
		// Il campo in cui si sta scrivendo resta com'è.
		measures.forEach( ( input ) => {
			const fresh = next.querySelector( '[data-fa-measure="' + escape( input.dataset.faMeasure ) + '"]' );
			if ( input !== document.activeElement ) {
				input.value = fresh ? fresh.value : '';
				checkMeasure( input );
			}
		} );
		appliedMeasures = measures.map( ( input ) => measureValue( input.value ) ).join( '|' );
		syncSaved();
	};

	let controller = null;

	const load = async ( url, { push = true, focusResults = false, afterSwap = null } = {} ) => {
		const current = regions();
		// Il tema non ha marcato i risultati, o i capi sono blocchi dell'Interactivity API (temi a
		// blocchi: carrello, paginazione), che HTML sostituito non riattiverebbe: si naviga come senza JS.
		if ( ! canFetch || ! current.length || current.some( ( region ) => region.querySelector( '[data-wp-interactive], [data-wp-router-region]' ) ) ) {
			location.assign( url );
			return;
		}
		if ( controller ) {
			controller.abort();
		}
		const mine = new AbortController();
		controller = mine;
		current.forEach( ( region ) => {
			region.classList.add( 'is-loading' );
			region.setAttribute( 'aria-busy', 'true' );
		} );

		try {
			const response = await fetch( url, { signal: mine.signal, credentials: 'same-origin', headers: { Accept: 'text/html' } } );
			if ( ! response.ok && 404 !== response.status ) {
				throw new Error( String( response.status ) );
			}
			const doc = new DOMParser().parseFromString( await response.text(), 'text/html' );
			const nextForm = doc.querySelector( '[data-fa-filters]' );
			const nextRegions = [ ...doc.querySelectorAll( '[data-fa-results]' ) ].filter( ( region ) => ! region.closest( '[data-fa-filters]' ) );
			if ( ! nextForm || nextRegions.length !== current.length ) {
				throw new Error( 'markup' );
			}

			swap( nextForm );
			current.forEach( ( region, i ) => {
				region.innerHTML = nextRegions[ i ].innerHTML;
			} );
			document.title = doc.title;
			const loaded = new URL( response.url || url, location.href );
			order = loaded.searchParams.get( 'orderby' ) || '';
			// Le card nuove: chi le decora (preferiti, carrello rapido) le riprende da qui.
			document.dispatchEvent( new CustomEvent( 'facile-atelier:catalog-updated', { detail: { regions: current } } ) );
			if ( push ) {
				const full = loaded.href;
				const shown = window.msCleanUrl ? window.msCleanUrl( full ) : full;
				history.pushState( { faFilters: true, faFull: shown === full ? null : full }, '', shown );
			}
			if ( afterSwap ) {
				afterSwap();
			}
			if ( focusResults ) {
				const target = current.find( ( region ) => region.querySelector( '.products, .wc-block-product-template, .wp-block-woocommerce-product-template' ) ) || current[ 0 ];
				target.setAttribute( 'tabindex', '-1' );
				target.focus( { preventScroll: true } );
				target.scrollIntoView( { block: 'start' } );
			}
			if ( announcer ) {
				const total = form.querySelector( '[data-fa-region="total"]' );
				announcer.textContent = total ? total.textContent.replace( /\s+/g, ' ' ).trim() : '';
			}
		} catch ( error ) {
			if ( 'AbortError' !== error.name ) {
				location.assign( url ); // Rete o markup inattesi: si naviga come senza JS.
			}
		} finally {
			if ( controller === mine ) {
				controller = null;
				regions().forEach( ( region ) => {
					region.classList.remove( 'is-loading' );
					region.removeAttribute( 'aria-busy' );
				} );
			}
		}
	};

	if ( canFetch ) {
		history.replaceState( { ...history.state, faFilters: true }, '' );
		window.addEventListener( 'popstate', ( event ) => {
			if ( event.state && event.state.faFilters ) {
				load( event.state.faFull || event.state.msFull || location.href, { push: false } );
			}
		} );
		// Ricarica o «indietro» da un'altra pagina: il server ha ricevuto l'indirizzo senza misure.
		// msFull: l'indirizzo completo salvato dal sito quando l'ha ripulito al caricamento; se l'ha
		// ripulito adesso (window.msFullUrl) il server l'aveva completo e non serve ricaricare.
		const saved = history.state && ( history.state.faFull || history.state.msFull );
		if ( saved && ! window.msFullUrl && location.href !== saved ) {
			load( saved, { push: false } );
		}
	}

	/* ---------- Scelte ---------- */

	measures.forEach( ( input ) => {
		input.addEventListener( 'keydown', ( event ) => {
			if ( 'Enter' === event.key ) {
				event.preventDefault(); // Nel pannello Invio chiuderebbe il pannello senza applicare.
				applyMeasures();
			}
		} );
		input.addEventListener( 'input', () => {
			if ( 'true' === input.getAttribute( 'aria-invalid' ) ) {
				checkMeasure( input ); // L'errore sparisce appena il valore torna buono, non compare mentre si scrive.
			}
		} );
	} );

	savedButton?.addEventListener( 'click', () => {
		const mine = readStore();
		measures.forEach( ( input ) => {
			const stored = storedFor( input, mine );
			if ( stored ) {
				input.value = stored.replace( '.', ',' );
			}
		} );
		applyMeasures();
		( measures.find( ( input ) => ! input.value ) || measures[ 0 ] )?.focus();
	} );

	appliedMeasures = measures.map( ( input ) => measureValue( input.value ) ).join( '|' );
	syncSaved();

	form.addEventListener( 'change', ( event ) => {
		const input = event.target;
		if ( input.matches( '[data-fa-measure]' ) ) {
			applyMeasures();
			return;
		}
		if ( input === measuresAll ) {
			// Senza misure scritte non cambia niente: resta la scelta per quando se ne scrive una.
			if ( measures.some( ( field ) => measureValue( field.value ) ) && measures.every( checkMeasure ) ) {
				load( urlFromForm() );
			}
			return;
		}
		if ( input.matches( '[data-fa-mirror]' ) ) {
			// Riga rapida delle taglie: comanda la casella vera del pannello.
			const real = form.querySelector( 'input[name="' + escape( input.dataset.faMirror ) + '"][value="' + escape( input.value ) + '"]' );
			if ( real ) {
				real.checked = input.checked;
			}
		} else if ( input.name && input.name.endsWith( '[]' ) ) {
			form.querySelectorAll( '[data-fa-mirror="' + escape( input.name ) + '"][value="' + escape( input.value ) + '"]' ).forEach( ( mirror ) => {
				mirror.checked = input.checked;
			} );
		} else {
			return; // Ricerca dentro un gruppo: non è un filtro.
		}
		load( urlFromForm() );
	} );

	form.addEventListener( 'submit', ( event ) => {
		event.preventDefault();
		if ( form.classList.contains( 'is-drawer' ) ) {
			closeDrawer();
			return;
		}
		load( urlFromForm() );
	} );

	/*
	 * «Ordina» di WooCommerce: lo script del negozio invierebbe il suo form, ricaricando la pagina
	 * (e dopo una sostituzione dei risultati il suo ascoltatore non c'è più). Qui si applica come un filtro.
	 */
	document.addEventListener(
		'change',
		( event ) => {
			const select = event.target.closest?.( '.woocommerce-ordering select[name="orderby"]' );
			if ( ! select || ! canFetch || ! regions().some( ( region ) => region.contains( select ) ) ) {
				return;
			}
			event.stopPropagation();
			order = select.value;
			load( urlFromForm() );
		},
		true
	);

	// Chip dei filtri attivi, «Cancella tutto», «Cancella»: sono link, funzionano anche senza JS.
	form.addEventListener( 'click', ( event ) => {
		const link = event.target.closest( '[data-fa-filters-link]' );
		if ( ! link || event.metaKey || event.ctrlKey || event.shiftKey || 0 !== event.button ) {
			return;
		}
		event.preventDefault();
		const chips = [ ...form.querySelectorAll( '[data-fa-region="active"] [data-fa-filters-link]' ) ];
		const index = chips.indexOf( link );
		load( link.href, {
			afterSwap: () => {
				if ( index < 0 ) {
					return; // «Cancella» nel pannello: il focus resta lì.
				}
				// Il chip tolto non c'è più: focus sul successivo, o su «Filtri» se non ne restano.
				const left = [ ...form.querySelectorAll( '[data-fa-region="active"] [data-fa-filters-link]' ) ];
				const target = left.length > 1 ? left[ Math.min( index, left.length - 2 ) ] : openButton;
				target?.focus();
			},
		} );
	} );

	// Paginazione (e «Togli i filtri» nei risultati vuoti): stessa sostituzione, poi in cima ai risultati.
	document.addEventListener( 'click', ( event ) => {
		const link = event.target.closest?.( '.woocommerce-pagination a, a.page-numbers, .wp-block-query-pagination a, [data-fa-filters-link]' );
		if ( ! link || event.defaultPrevented || form.contains( link ) || ! regions().some( ( region ) => region.contains( link ) ) ) {
			return;
		}
		if ( event.metaKey || event.ctrlKey || event.shiftKey || 0 !== event.button ) {
			return;
		}
		event.preventDefault();
		load( link.href, { focusResults: true } );
	} );

	// Ricerca dentro un gruppo lungo (marche): filtra le righe, Invio non invia il form.
	form.querySelectorAll( '[data-fa-filter-search-input]' ).forEach( ( search ) => {
		const list = search.closest( '.facile-filter__panel' ).querySelector( '.facile-filter__options' );
		const fold = ( text ) => text.toLocaleLowerCase().normalize( 'NFD' ).replace( /[\u0300-\u036f]/g, '' );
		search.addEventListener( 'input', () => {
			const query = fold( search.value.trim() );
			list.querySelectorAll( 'li' ).forEach( ( item ) => {
				item.hidden = '' !== query && ! fold( item.textContent ).includes( query );
			} );
		} );
		search.addEventListener( 'keydown', ( event ) => {
			if ( 'Enter' === event.key ) {
				event.preventDefault();
			}
		} );
	} );

	/* ---------- Tendine nella riga ---------- */

	const inDrawer = () => form.classList.contains( 'is-drawer' );

	groups.forEach( ( group ) => {
		group.addEventListener( 'toggle', () => {
			if ( group.open && ! inDrawer() ) {
				groups.forEach( ( other ) => {
					if ( other !== group ) {
						other.open = false;
					}
				} );
			}
		} );
		group.addEventListener( 'focusout', ( event ) => {
			if ( ! inDrawer() && group.open && event.relatedTarget && ! group.contains( event.relatedTarget ) ) {
				group.open = false;
			}
		} );
	} );

	document.addEventListener( 'click', ( event ) => {
		if ( ! inDrawer() ) {
			groups.forEach( ( group ) => {
				if ( group.open && ! group.contains( event.target ) ) {
					group.open = false;
				}
			} );
		}
	} );

	/* ---------- Pannello «Filtri» ---------- */

	let lastFocus = null;
	const backdrop = document.createElement( 'div' );
	backdrop.className = 'facile-filters__backdrop';
	backdrop.hidden = true;
	form.append( backdrop );

	const focusables = () =>
		[ ...drawer.querySelectorAll( 'a[href], button:not([disabled]), input:not([disabled]), select, summary, [tabindex]:not([tabindex="-1"])' ) ].filter(
			( el ) => null !== el.offsetParent || 'SUMMARY' === el.tagName
		);

	const openDrawer = () => {
		if ( ! drawer ) {
			return;
		}
		lastFocus = document.activeElement;
		form.classList.add( 'is-drawer' );
		document.documentElement.classList.add( 'facile-filters-open' );
		drawer.setAttribute( 'role', 'dialog' );
		drawer.setAttribute( 'aria-modal', 'true' );
		openButton.setAttribute( 'aria-expanded', 'true' );
		backdrop.hidden = false;
		// Fisarmonica: aperti i gruppi con una scelta (o una misura scritta), altrimenti il primo.
		groups.forEach( ( group ) => {
			group.open = !! group.querySelector( 'input[name]:checked' ) || [ ...group.querySelectorAll( '[data-fa-measure]' ) ].some( ( input ) => '' !== input.value.trim() );
		} );
		if ( groups.length && ! groups.some( ( group ) => group.open ) ) {
			groups[ 0 ].open = true;
		}
		( drawer.querySelector( '.facile-filter__summary' ) || drawer.querySelector( '[data-fa-filters-close]' ) ).focus();
	};

	const closeDrawer = () => {
		if ( ! inDrawer() ) {
			return;
		}
		form.classList.remove( 'is-drawer' );
		document.documentElement.classList.remove( 'facile-filters-open' );
		drawer.removeAttribute( 'role' );
		drawer.removeAttribute( 'aria-modal' );
		openButton.setAttribute( 'aria-expanded', 'false' );
		backdrop.hidden = true;
		groups.forEach( ( group ) => {
			group.open = false;
		} );
		( lastFocus && document.contains( lastFocus ) ? lastFocus : openButton ).focus();
	};

	openButton?.addEventListener( 'click', openDrawer );
	form.querySelector( '[data-fa-filters-close]' )?.addEventListener( 'click', closeDrawer );
	backdrop.addEventListener( 'click', closeDrawer );

	document.addEventListener( 'keydown', ( event ) => {
		if ( 'Escape' === event.key ) {
			if ( inDrawer() ) {
				event.preventDefault();
				closeDrawer();
				return;
			}
			const open = groups.find( ( group ) => group.open );
			if ( open ) {
				open.open = false;
				open.querySelector( 'summary' ).focus();
			}
			return;
		}
		if ( 'Tab' === event.key && inDrawer() ) {
			const items = focusables();
			if ( ! items.length ) {
				return;
			}
			const first = items[ 0 ];
			const last = items[ items.length - 1 ];
			if ( event.shiftKey && ( document.activeElement === first || ! drawer.contains( document.activeElement ) ) ) {
				event.preventDefault();
				last.focus();
			} else if ( ! event.shiftKey && ( document.activeElement === last || ! drawer.contains( document.activeElement ) ) ) {
				event.preventDefault();
				first.focus();
			}
		}
	} );
} )();
