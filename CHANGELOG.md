# Changelog

## 0.3.0

- Resa con qualsiasi tema (`includes/class-frontend.php`): badge pezzo unico / venduto / sconto nelle card; sulla scheda badge, condizione, nota «venduto», imperfezioni e misure per taglia, che seguono la taglia scelta (`assets/piece.js`). Hook classici di WooCommerce e blocchi dei temi a blocchi.
- Pannello dei filtri nel catalogo dello Shop, anche come shortcode `[facile_atelier_filtri]` e blocco `facile-atelier/filtri`: modulo GET senza JavaScript, aggiornamento senza ricarica con JavaScript (`assets/filters.js`), «Le tue misure» con «Più vicini alle tue misure» come prima voce di «Ordina».
- Template in `templates/` sovrascrivibili dal tema (`facile-atelier-woocommerce/<percorso>`), CSS neutro (`assets/piece.css`, `assets/filters.css`) caricato solo dove serve, colori dalle variabili `--facile-*`.
- Un tema che disegna da sé lo dichiara con `add_theme_support( 'facile-atelier' )` (tutto o solo alcune parti: `loop`, `single`, `filters`) o con il filtro `facile_atelier_default_rendering`. Nuovi filtri `facile_atelier_is_piece` e `facile_atelier_locate_template`.
- `Piece::render_badges()` accetta un contesto (`loop`, `single`) e passa dal template `badges.php`; senza contesto il markup non cambia.
- `Piece::render_details()` passa dai template `single/*.php` e cambia markup: classi `facile-*` al posto di `ms-piece-details`, `ms-condition`, `ms-measures`; nota «venduto» con link alla categoria, imperfezioni in un riquadro con titolo, misure in una tabella con una sezione per taglia. Un tema che la usava con un suo CSS va controllato.
- `Filters::url()` con i permalink semplici: aggiunge i filtri con `&` a un indirizzo che ha già una query (`?product_cat=...`) invece di un secondo `?`.
- `Filters::chosen_order()`: l'ordinamento predefinito di WooCommerce (`Filters::default_order()`) non conta come scelto, così «Ordina» di WooCommerce torna all'ordine per vicinanza alle misure.

## 0.2.0

- Repository e pacchetto propri; autore Facile Atelier.
- Resi: le modalità di riconsegna usano nome e indirizzo del negozio dalle impostazioni di WooCommerce; testi personalizzabili con `ms_shop_return_methods` e `ms_shop_return_store_address`.
- Fasce di prezzo per categoria vuote di default (le aggiunge il negozio con `ms_shop_filters`).
- Store API `facile-atelier` e blocco `facile-atelier/imperfezioni`; campi fattura con namespace configurabile (`facile_atelier_invoice_field_namespace`).
- `wp facile-atelier reindex` / `status`; all'attivazione l'indice dei filtri si ricostruisce in background.

## 0.1.0

- Prima versione, estratta dal plugin dello shop di Marisa Spose: vetrina protetta, catalogo, pezzo unico, capi venduti, imperfezioni, filtri e facet, campi fattura, resi, recesso, contratto ordini `ms_shop`.
