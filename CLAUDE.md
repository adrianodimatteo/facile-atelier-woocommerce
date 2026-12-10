# Facile Atelier per WooCommerce

Connettore WordPress fra WooCommerce e il gestionale Facile Atelier, usato da più negozi. README.md descrive moduli, filtri, contratto con il gestionale e rilascio.

## Regole

- **Niente di specifico di un cliente**: nomi, indirizzi, slug di categorie, fasce di prezzo, testi con il nome di un atelier vanno nel plugin del negozio (per Marisa Spose `marisaspose-shop`, nel repository marisa-spose) tramite i filtri. I default si prendono dalle impostazioni di WordPress e WooCommerce.
- **Nomi stabili** (README, «Nomi stabili»): prefisso `ms_`, campo REST `ms_shop`, meta, tassonomie, opzioni, email, hook, chiavi delle modalità di reso. Sono nei dati dei negozi o letti dall'adapter di Facile Atelier: non rinominarli. Un campo nuovo in `ms_shop` si aggiunge senza toccare gli altri; un cambio incompatibile alza `ChannelApi::VERSION`.
- Contratto prodotti: lo scrive l'adapter `WooCommerceChannelAdapter.php` di Facile Atelier. Attributi taglia e colore restano **locali**.
- PHP 8.2+, WordPress Coding Standards, namespace `FacileAtelier\WooCommerce`, text domain `facile-atelier-woocommerce`, testi in italiano. JS vanilla, niente jQuery.
- Versione: `Version` nell'intestazione e `FA_WC_VERSION` sempre uguali (`bin/build-zip.sh` lo controlla), novità in CHANGELOG.md.
- Resa (`class-frontend.php`, `templates/`): il connettore disegna badge, scheda e filtri con qualsiasi tema; i temi che disegnano da sé dichiarano `add_theme_support( 'facile-atelier' )` (il tema `marisaspose` lo fa). Classi CSS `facile-*`, mai `fa-*` (Font Awesome nei temi come Storefront le usa); gli attributi `data-fa-*` sono il contratto fra template e JS.

## Sviluppo e verifiche

La copia di lavoro sta in `C:\laragon\www\marisaspose\wp-content\plugins\facile-atelier-woocommerce` (sito locale http://marisaspose.test, WP-CLI `wp` dalla radice del sito). Prima di consegnare:

- `php -l` sui file toccati;
- `wp facile-atelier status` e, dalla radice del sito, `wp eval-file tools/test-shop.php` (test del repository marisa-spose, solo in locale);
- scheda, carrello e checkout nel browser, console compresa;
- per la resa senza tema dedicato, un tema standard (Storefront o Twenty Twenty-Five) attivato solo per la prova. Il cambio tema fa partire la rigenerazione delle miniature di WooCommerce, che con il mu-plugin media del sito converte i file in WebP: prima della prova `add_filter( 'woocommerce_background_image_regeneration', '__return_false' )` (per esempio in un mu-plugin temporaneo), poi rimettere `marisaspose` e controllare widget e `theme_mods_marisaspose`.
