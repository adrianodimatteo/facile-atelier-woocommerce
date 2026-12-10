/**
 * Checkout a blocchi: «Condizioni dell'articolo» con l'accettazione separata delle imperfezioni.
 * Testi in window.msDefects, elenco dei capi in cart.extensions['facile-atelier'].
 */
( function () {
	const { registerCheckoutBlock } = window.wc.blocksCheckout;
	const { CheckboxControl } = window.wc.blocksComponents;
	const { createElement: el, useEffect, useState } = window.wp.element;
	const { useSelect, useDispatch } = window.wp.data;
	const NS = 'facile-atelier';
	const ERROR_ID = 'ms-imperfezioni';
	const text = window.msDefects || {};

	function Block( { checkoutExtensionData } ) {
		const data = useSelect( ( select ) => select( 'wc/store/cart' ).getCartData().extensions?.[ NS ], [] );
		const error = useSelect( ( select ) => select( 'wc/store/validation' ).getValidationError( ERROR_ID ), [] );
		const { setValidationErrors, clearValidationError } = useDispatch( 'wc/store/validation' );
		const [ acceptedHash, setAcceptedHash ] = useState( '' );

		const items = data?.defects || [];
		const hash = data?.hash || '';
		const checked = hash !== '' && acceptedHash === hash; // Se l'elenco cambia, si accetta di nuovo.

		useEffect( () => {
			checkoutExtensionData.setExtensionData( NS, 'accept_defects', checked ? hash : '' );
			if ( items.length && ! checked ) {
				setValidationErrors( { [ ERROR_ID ]: { message: text.required, hidden: true } } );
			} else {
				clearValidationError( ERROR_ID );
			}
			return () => clearValidationError( ERROR_ID );
		}, [ checked, hash, items.length ] );

		if ( ! items.length ) {
			return null;
		}

		const showError = error && ! error.hidden;

		return el(
			'div',
			{ className: 'ms-defects', role: 'group', 'aria-labelledby': 'ms-defects-title' },
			el( 'h2', { className: 'ms-defects__title', id: 'ms-defects-title' }, text.title ),
			items.map( ( item, i ) =>
				el(
					'div',
					{ className: 'ms-defects__item', key: i },
					el( 'p', { className: 'ms-defects__name' }, item.condition ? item.name + ' · ' + item.condition : item.name ),
					el( 'p', { className: 'ms-defects__text' }, el( 'strong', null, text.found ), ' ', item.text )
				)
			),
			el( CheckboxControl, {
				id: 'ms-defects-accept',
				className: showError ? 'has-error' : '',
				checked,
				onChange: ( value ) => setAcceptedHash( value ? hash : '' ),
				'aria-invalid': showError ? true : undefined,
			}, el( 'span', null, text.statement ) ),
			el( 'p', { className: 'ms-defects__note' + ( showError ? ' ms-defects__note--error' : '' ), role: showError ? 'alert' : undefined }, text.required )
		);
	}

	registerCheckoutBlock( {
		metadata: {
			name: 'facile-atelier/imperfezioni',
			parent: [ 'woocommerce/checkout-fields-block' ],
		},
		component: Block,
	} );
} )();
