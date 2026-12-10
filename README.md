# Facile Atelier per WooCommerce

Plugin WordPress che collega un negozio WooCommerce al gestionale **Facile Atelier**. Il gestionale pubblica i capi tramite la REST API di WooCommerce; il plugin aggiunge al negozio quello che WooCommerce non sa fare da solo con dei pezzi unici di atelier, e restituisce al gestionale i dati degli ordini in un formato stabile.

Requisiti: WordPress 6.6+, PHP 8.2+, WooCommerce 9+ con carrello e checkout a blocchi.

## Cosa fa

| Modulo | File |
|---|---|
| **Vetrina protetta**: si compra solo ciò che il gestionale pubblica in vendita (`facile_sales_mode = sellable`); il resto è vetrina | `includes/class-purchasable.php` |
| **Catalogo**: la categoria radice dello Shop e le sue discendenti | `includes/class-catalog.php` |
| **Pezzo unico**: badge (pezzo unico, venduto, sconto), condizione, misure per taglia | `includes/class-piece.php` |
| **Capi venduti**: fuori dagli elenchi, scheda ancora raggiungibile; in bozza → 302 alla categoria | `includes/class-sold-pieces.php` |
| **Imperfezioni** (art. 130 c. 4 Codice del consumo): riquadro sulla scheda, casella da accettare nel checkout, testo salvato sull'ordine | `includes/class-defects.php`, `assets/defects-checkout.js` |
| **Filtri del catalogo**: taglia, colore, marca, prezzo, «Le tue misure» (busto, vita, fianchi con tolleranza di sartoria); indice degli attributi locali, conteggi in cache | `includes/class-filters.php`, `includes/class-facets.php` |
| **Campi fattura**: codice fiscale, partita IVA, PEC, codice SDI nel checkout a blocchi | `includes/class-invoice-fields.php` |
| **Resi** dall'area cliente, con stati, note ed email | `includes/class-returns.php`, `includes/emails/`, `templates/emails/` |
| **Recesso online** (art. 54-bis): `[ms_recesso]`, anche senza account | `includes/class-withdrawal.php` |
| **Contratto ordini**: campo `ms_shop` nella REST e nei webhook degli ordini | `includes/class-channel-api.php` |

## Installazione

1. Carica lo zip da **Plugin → Aggiungi nuovo → Carica plugin** e attivalo (oppure copia la cartella in `wp-content/plugins/`).
2. All'attivazione l'indice dei filtri dei prodotti già presenti si ricostruisce in background (Action Scheduler, 200 prodotti per volta). A mano: `wp facile-atelier reindex`.
3. In WooCommerce: crea la categoria prodotto radice dello Shop (slug `shop`, o un altro con il filtro qui sotto) e attiva la gestione delle scorte (`woocommerce_manage_stock = yes`).
4. In Facile Atelier: collega il canale WooCommerce con una chiave REST in lettura e scrittura e indica le categorie dello Shop.
5. Crea una pagina «Recesso» con lo shortcode `[ms_recesso]` e collegala in WooCommerce e nel footer.

## Il tema

Il plugin lavora con qualsiasi tema per le regole (cosa si compra, checkout, resi, ordini). Per ora **la resa sulla scheda e negli elenchi la decide il tema**, che legge i dati dal plugin:

- `Piece::data( $product )`, `Piece::render_badges()`, `Piece::render_details()`: badge, condizione, misure;
- `Filters::definitions()`, `Facets::state( $term )`, `Filters::base_url()`, `Filters::url()`: pannello dei filtri;
- `Catalog::root_term()`, `Catalog::tree()`, `Catalog::is_shop_product()`, `Catalog::deepest_category()`.

Le classi sono nel namespace `FacileAtelier\WooCommerce`.

## Configurazione (filtri)

| Filtro | A cosa serve |
|---|---|
| `facile_atelier_shop_root_slug` | slug della categoria radice dello Shop (default `shop`) |
| `facile_atelier_invoice_field_namespace` | prima parte dell'id dei campi fattura (default `facile-atelier`). **Non cambiarlo su un negozio con ordini**: i valori sono salvati come `_wc_other/<namespace>/<campo>` |
| `ms_shop_filters` | voci del catalogo: aggiungere, togliere, riordinare filtri; fasce di prezzo per categoria (`bands_by_category`). Dopo un cambio: `wp facile-atelier reindex` |
| `ms_shop_color_swatches` | colore del pallino per nome del colore |
| `ms_shop_measure_codes`, `ms_shop_measure_aliases` | voci di misura del gestionale e loro chiavi |
| `ms_shop_is_sellable` | decide se un prodotto è in vendita (default: `facile_sales_mode = sellable`) |
| `ms_shop_badges` | badge di un capo |
| `ms_shop_return_days`, `ms_shop_return_transit_days` | giorni per il reso (14) e giorni in più per le spedizioni (5) |
| `ms_shop_return_methods`, `ms_shop_return_store_address` | testi delle modalità di riconsegna; di default nome del sito e indirizzo del negozio dalle impostazioni di WooCommerce |
| `ms_shop_withdrawal_recipient` | chi riceve le dichiarazioni di recesso (default: destinatario delle notifiche di magazzino, poi email dell'amministratore) |

Azione `facile_atelier_loaded`: il connettore è pronto (i plugin del negozio si agganciano qui).

Esempio, un filtro in più dal gestionale:

```php
add_filter( 'ms_shop_filters', function ( array $filters ): array {
	$filters['silhouette'] = array( 'label' => 'Silhouette', 'type' => 'checkbox', 'source' => 'attribute', 'attributes' => array( 'silhouette', 'linea' ) );
	return $filters;
} );
```

## Contratto con Facile Atelier

**Prodotti** (scritti dall'adapter WooCommerce del gestionale):

- tipo, categorie per ID, marca nella tassonomia `product_brand`, attributi **locali** (taglia, colore: non convertirli in globali, la sincronizzazione li riscriverebbe), varianti con SKU, prezzo e scorta, foto;
- `regular_price` = prezzo originale, `sale_price` = prezzo outlet;
- meta `facile_sales_mode`: `sellable` | `showcase`;
- meta `facile_condition`: etichetta della condizione, mostrata così com'è;
- meta `facile_measures`: JSON `[{"code":"bust","label":"Circonferenza seno","value":88,"max":92,"unit":"cm"}]`, sul prodotto e sulle variazioni con misure proprie (`''` = quelle del prodotto);
- meta `facile_defects`: testo delle imperfezioni.

**Ordini**: campo `ms_shop` in `wc/v3/orders` e nei webhook ordine (`version`, `fulfillment`, `invoice`, `return`, `defects_accepted`). Il gestionale scrive solo lo stato del reso:

```
PUT wc/v3/orders/<id>
{"ms_shop": {"return": {"status": "accepted|received|rejected", "message": "..."}}}
```

Il reso va solo avanti (requested → accepted/received/rejected, accepted → received/rejected, received → rejected); uno stato precedente non cambia niente e risponde 200. `refunded` lo mette solo un rimborso vero in WooCommerce. Un campo nuovo si aggiunge senza cambiare quelli esistenti; un cambio incompatibile alza `version`.

Il rimborso non rimette il capo in vendita (`woocommerce_restock_refunded_items` spento): quando il capo rientra va rimesso disponibile in Facile Atelier.

## Nomi stabili

Il prefisso `ms_` è quello del connettore ed è uguale su ogni negozio: è salvato nei dati o letto dal gestionale, quindi **non va rinominato**. Riguarda il campo REST `ms_shop`, i meta `_ms_return`, `_ms_defects`, `_ms_defects_accepted`, `_ms_fit`, le tassonomie `ms_<filtro>`, le opzioni `ms_shop_*`, le email `ms_return_*`, gli hook `ms_shop_*`, lo shortcode `[ms_recesso]` e le chiavi delle modalità di reso (`special-store`, `spedizione`).

## WP-CLI

```
wp facile-atelier reindex [--id=<product_id>]   # ricostruisce l'indice dei filtri
wp facile-atelier status                        # prodotti in vendita / in vetrina, stato dell'indice
```

## Rilascio di una versione

1. Aggiorna `Version` nell'intestazione di `facile-atelier-woocommerce.php` e la costante `FA_WC_VERSION`.
2. Scrivi le novità in `CHANGELOG.md`.
3. Commit e tag: `git tag v0.2.0 && git push --tags`.
4. `bin/build-zip.sh` crea `dist/facile-atelier-woocommerce-<versione>.zip` dal commit corrente (solo i file del plugin: niente `bin/`, README, file di sviluppo).
