<?php
/**
 * Vetrina protetta: si può comprare solo ciò che Facile Atelier pubblica "in vendita".
 *
 * Facile Atelier scrive su ogni prodotto il meta `facile_sales_mode`:
 *   - `sellable`: in vendita, WooCommerce decide come sempre (prezzo, scorte...);
 *   - `showcase`: vetrina, mai acquistabile.
 * I prodotti senza meta sono importati con la vecchia sincronizzazione: sono tutte
 * Collezioni, quindi non acquistabili.
 *
 * Il blocco vale ovunque: pulsante, add-to-cart via URL, AJAX, REST e blocchi del carrello,
 * perché WooCommerce chiede sempre is_purchasable() prima di aggiungere al carrello.
 *
 * Per un prodotto creato a mano in WordPress e da vendere, basta aggiungere il campo
 * personalizzato facile_sales_mode = sellable.
 *
 * @package FacileAtelier\WooCommerce
 */

namespace FacileAtelier\WooCommerce;

defined( 'ABSPATH' ) || exit;

final class Purchasable {

	public const META     = 'facile_sales_mode';
	public const SELLABLE = 'sellable';

	public static function init(): void {
		add_filter( 'woocommerce_is_purchasable', array( self::class, 'filter_purchasable' ), 20, 2 );
		add_filter( 'woocommerce_variation_is_purchasable', array( self::class, 'filter_purchasable' ), 20, 2 );
	}

	/**
	 * @param bool        $purchasable Valore calcolato da WooCommerce.
	 * @param \WC_Product $product     Prodotto o variante.
	 */
	public static function filter_purchasable( $purchasable, $product ): bool {
		return $purchasable && self::is_sellable( $product );
	}

	/**
	 * Il prodotto (o il padre, se è una variante) è pubblicato in vendita?
	 *
	 * @param \WC_Product|int $product Prodotto, variante o ID.
	 */
	public static function is_sellable( $product ): bool {
		$product = $product instanceof \WC_Product ? $product : wc_get_product( $product );
		if ( ! $product ) {
			return false;
		}

		$parent_id = $product->is_type( 'variation' ) ? $product->get_parent_id() : $product->get_id();
		$mode      = (string) get_post_meta( $parent_id, self::META, true );

		/**
		 * Permette eccezioni puntuali (es. un buono regalo creato a mano).
		 *
		 * @param bool        $sellable  Esito basato sul meta.
		 * @param \WC_Product $product   Prodotto o variante.
		 * @param string      $mode      Valore del meta facile_sales_mode.
		 */
		return (bool) apply_filters( 'ms_shop_is_sellable', self::SELLABLE === $mode, $product, $mode );
	}
}
