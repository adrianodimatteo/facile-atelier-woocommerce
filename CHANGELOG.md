# Changelog

## 0.2.0

- Repository e pacchetto propri; autore Facile Atelier.
- Resi: le modalità di riconsegna usano nome e indirizzo del negozio dalle impostazioni di WooCommerce; testi personalizzabili con `ms_shop_return_methods` e `ms_shop_return_store_address`.
- Fasce di prezzo per categoria vuote di default (le aggiunge il negozio con `ms_shop_filters`).
- Store API `facile-atelier` e blocco `facile-atelier/imperfezioni`; campi fattura con namespace configurabile (`facile_atelier_invoice_field_namespace`).
- `wp facile-atelier reindex` / `status`; all'attivazione l'indice dei filtri si ricostruisce in background.

## 0.1.0

- Prima versione, estratta dal plugin dello shop di Marisa Spose: vetrina protetta, catalogo, pezzo unico, capi venduti, imperfezioni, filtri e facet, campi fattura, resi, recesso, contratto ordini `ms_shop`.
