=== Reti Riserve Copia Traduzioni ===
Contributors: area051
Tags: polylang, translation, copy
Requires at least: 6.0
Tested up to: 7.0
Requires PHP: 7.4
Stable tag: 1.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Con Polylang gratuito, la nuova traduzione parte con il testo dell'originale.

== Descrizione ==
Polylang gratuito apre la nuova traduzione vuota. Questo plugin la precompila con titolo, contenuto (blocchi compresi) ed estratto del contenuto di partenza, così si traduce sopra il testo originale. L'originale non viene modificato.

Funziona solo quando si crea una nuova traduzione con il pulsante "+" di Polylang, dall'elenco articoli/pagine o dal riquadro Lingue dell'editor. Copia solo se l'utente può modificare l'originale, il tipo di contenuto è lo stesso e la lingua nuova è diversa. Con Polylang Pro non fa nulla.

Nessuna impostazione e nessun dato salvato. Stato e istruzioni in Area051 WP > Copia Traduzioni.

== Requisiti ==
* Polylang (versione gratuita), consigliata la sincronizzazione di tassonomie, campi personalizzati, immagine in evidenza, pagina genitore e modello di pagina.

== Uso ==
1. Clicca "+" sulla lingua da creare.
2. Traduci il testo già presente, blocco per blocco.
3. Controlla categoria e immagine, poi pubblica.

Sviluppatori: il filtro `rdr_copia_traduzioni_post_types` cambia l'elenco dei tipi di contenuto gestiti.

== Changelog ==

= 1.1.0 =
* FIX: Con Divi le pagine tradotte non si aprono più vuote: la traduzione viene salvata subito come bozza con il testo copiato (e le impostazioni Divi, se l'originale è fatto con Divi), così Divi non la sostituisce con il suo segnaposto

= 1.0.0 =
* Prima versione
