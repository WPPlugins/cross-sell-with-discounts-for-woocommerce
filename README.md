# Cross-Sell with Discounts for WooCommerce

Kategoriebasierte Cross-Sell-Vorschläge mit optionalem Rabatt und Badge im Mini-Cart, auf der Warenkorb- und der Checkout-Seite. Theme-neutral (funktioniert mit jedem Standard-Theme), mit optionalen Adaptern für Flatsome und WooFood. Von SmartPixels.

- **Version:** 1.11.0
- **Requires:** WordPress 6.0+, PHP 7.4+, WooCommerce 7.0+ (getestet bis WC 10.9)
- HPOS-kompatibel (High-Performance Order Storage), klassischer **und** Block-Checkout.

## Installation

1. Ordner `cross-sell-with-discounts-for-woocommerce/` in `wp-content/plugins/` hochladen.
2. Im WordPress-Admin unter **Plugins** aktivieren.
3. WooCommerce muss aktiv sein. Das Flatsome-Theme wird empfohlen, ist aber nicht zwingend (siehe „Verhalten").

## Konfiguration

Die Vorschläge werden auf **zwei Ebenen** eingerichtet (welches Produkt vorgeschlagen wird und welche Kategorie das auslöst). Die globale Darstellung steuert eine separate **Einstellungsseite**.

### Ebene 1 — pro Produkt (Tab „Cross-Selling" in der Produkt-Bearbeitung)

- **Als Cross-Sell nutzen**: aktiviert dieses Produkt als Vorschlag.
- **Rabatt in %**: optionaler Preisnachlass (0–100, auch Nachkommastellen). Gilt automatisch, sobald ein Trigger im Warenkorb ist.
- **Priorität**: höhere Zahl = weiter oben in der Vorschlagsliste (Standard: 0).
- **Kurzbeschreibung**: optionaler Text, der in der Vorschlagskarte unter dem Titel erscheint. Leer lassen = ausgeblendet.
- **Zeige in Kategorien**: eine oder mehrere Produktkategorien, die das Produkt als Vorschlag triggern.

### Ebene 2 — pro Produktkategorie (im Kategorie-Editor)

- **Cross-Selling aktivieren**: schaltet die Kategorie als Trigger scharf.
- **Max. Vorschläge**: 1 bis 3 (pro Kategorie, wie viele Produkte sie zur Vorschlagsliste beisteuert).

> Die Überschrift wird **nicht mehr pro Kategorie** gesetzt, sondern **global** in den Einstellungen (siehe unten).

### Globale Einstellungen (WooCommerce → Cross-Sell)

Tab **„Einstellungen"**:

- **Darstellung der Vorschläge**
  - *Überschrift* — eine **globale** Überschrift, die einmal über allen Cross-Sell-Vorschlägen steht (Mini-Cart und Checkout). Leer lassen = keine Überschrift. Ersetzt die früheren kategoriespezifischen Überschriften.
  - *Produktbild anzeigen* — Bild in der Vorschlagskarte ein-/ausblenden.
  - *Produkttitel verlinken* / *Produktbild verlinken* — Titel bzw. Bild als Link zur Produktseite (oder reiner Text).
- **„In den Warenkorb"-Button**
  - *Button-Beschriftung* — freier Text (leer = „In den Warenkorb").
  - *Button-Icon* — optionales Icon aus der Mediathek (links neben dem Text).
  - *Nur Icon anzeigen* — Text ausblenden, nur Icon zeigen (benötigt ein Icon).
- **Anzeige-Regeln**
  - *Wo Vorschläge zeigen* — je Ort einzeln an-/abschaltbar: **Mini-Cart**, **Warenkorb-Seite**, **Checkout-Seite**. (Standard: Mini-Cart + Checkout an, Warenkorb-Seite aus.)
  - *Vorschläge einschränken* — **je Seite getrennt** (Warenkorb-Seite / Checkout-Seite): nichts zeigen, wenn bereits ein Cross-Sell-Produkt im Warenkorb liegt. Betrifft nur die jeweilige Seite, nicht den Mini-Cart. Die Option ist nur wählbar, wenn die Anzeige für die Seite aktiviert ist.
  - *Manuelle Platzierung* — Info zu Shortcode `[wccs_cross_sell]` und Block „Cross-Sell-Vorschläge" (siehe „Theme-Kompatibilität").
- **Kompatibilität**
  - *WooFood-Kompatibilität* — Rabatt auf den bereits berechneten Preis (inkl. WooFood-Options-Aufpreise) statt auf den regulären Preis anwenden. Nur aktivieren, wenn Cross-Sell-Produkte WooFood-Optionen haben; danach die Warenkorbpreise prüfen.
- **Performance**
  - *Vorschläge zwischenspeichern* — cacht das Ergebnis der Vorschlags-Abfragen (empfohlen, standardmäßig an). Beschleunigt Mini-Cart und Checkout, besonders bei großen Katalogen. Der Cache **frischt sich automatisch auf**, sobald ein Produkt oder eine Cross-Sell-Kategorie gespeichert/gelöscht wird — nur zum Debuggen abschalten.
  - *Cache-Lebensdauer* (1 / 6 / 12 / 24 h, Default 12 h) — Sicherheits-Zeitlimit, nach dem der Cache spätestens neu berechnet wird, auch ohne Änderung. Im Normalbetrieb greift die automatische Auffrischung schon vorher.
  - *Prefetch ausschließen* (Warenkorb / Kasse / Mein-Konto) — nimmt die angehakten Seiten vom Link-Prefetching aus (markiert Links mit `rel="nofollow"`). Empfohlen bei aktivem „Preload pages" (Flatsome), damit keine vorab geladene, veraltete Warenkorb-/Kassen-Seite ausgeliefert wird.

### Status / Diagnose (WooCommerce → Cross-Sell → Tab „Status")

Zeigt, warum Vorschläge im Frontend (nicht) erscheinen: Umgebung (WC-/Theme-/Plugin-Version, Flatsome-Erkennung, registrierter Mini-Cart-Hook), Übersicht der Cross-Sell-Produkte und Trigger-Kategorien, eine **Vorschau-Simulation** (fasst den echten Warenkorb **nicht** an) sowie den **Cache-Status** (aktiv/aus, Lebensdauer, Generation) mit einem **„Cache jetzt leeren"-Button** als Not-Knopf, falls Vorschläge einmal veraltet erscheinen.

## Verhalten

- Vorschläge erscheinen — je nach Anzeige-Regeln — im **Mini-Cart**, auf der **Warenkorb-Seite** und im **Checkout** (jeweils klassisch **und** als Block).
- Bereits im Warenkorb befindliche Produkte werden nicht als Vorschlag gezeigt.
- Ein Produkt erscheint höchstens **einmal** — auch wenn mehrere Trigger-Kategorien es referenzieren. Kategorien-Reihenfolge (WooCommerce-Kategorien-Order) entscheidet.
- Rabatt gilt nur, solange ein anderes Produkt aus einer Ziel-Kategorie im Warenkorb ist. Trigger entfernt → voller Preis.
- Ein aktiver **Sale-Preis** bleibt Basis: Der Cross-Sell-Rabatt rechnet vom günstigeren aus regulärem und Sale-Preis, überschreitet den Sale-Preis also nie.
- Hinzufügen erfolgt **ohne Seiten-Reload** (AJAX). Im Block-Checkout wird der Warenkorb der Store-API danach automatisch aktualisiert.
- Native Flatsome-Cross-Sells im Mini-Cart werden nur bei aktivem **Flatsome** deaktiviert (Adapter); andere Themes bleiben unberührt.

## Theme-Kompatibilität

- **Standard (jedes Theme):** Der Mini-Cart wird über den WooCommerce-Standard-Hook `woocommerce_widget_shopping_cart_before_buttons` bedient — funktioniert mit Storefront, Astra, Kadence u.a., die den Standard-Mini-Cart nutzen.
- **Flatsome:** zusätzlicher Adapter über `flatsome_after_mini_cart_contents` (nur bei aktivem Flatsome) — identisches Verhalten wie bisher.
- **Theme ohne passenden Mini-Cart-Hook / Block-Themes:** theme-neutrale Einfügepunkte:
  - **Shortcode** `[wccs_cross_sell]` — auf Warenkorb-/Produktseite oder in einem eigenen Mini-Cart-Template platzieren.
  - **Block** „Cross-Sell-Vorschläge" (Kategorie WooCommerce) — im Block-Editor einfügen.
  - Beide zeigen die Vorschläge anhand des aktuellen Warenkorbs (leer, wenn nichts passt).

## Block-Checkout

Der Block-Checkout ist React-gerendert, daher feuern klassische PHP-Hooks dort nicht. Das Plugin hängt die Vorschläge deshalb per `render_block` **nach** dem `woocommerce/checkout`-Block an (außerhalb von Reacts Wurzel, hydration-sicher). Nach dem Hinzufügen invalidiert das Skript den `wc/store/cart`-Store, sodass Warenkorb und Summen inkl. Rabatt frisch geladen werden. Kein zusätzliches Build-/JS-Bundle nötig.

## Test-Checkliste

- [ ] Produkt „Burrito" in Warenkorb → Vorschläge unter der globalen Überschrift (z.B. „Passend dazu") erscheinen.
- [ ] Cross-Sell-Produkt hinzufügen → Rabatt aktiv, durchgestrichener Originalpreis sichtbar.
- [ ] Burrito entfernen → Cross-Sell-Preis geht zurück auf regulär.
- [ ] Getränk aus Ziel-Kategorie schon im Warenkorb → dieses Produkt wird nicht mehr vorgeschlagen; andere Kategorien-Vorschläge bleiben.
- [ ] Zwei Trigger im Warenkorb, gleicher Cross-Sell → nur ein Abschnitt zeigt ihn.
- [ ] Klassischer Checkout → Vorschläge sichtbar, Add-to-Cart funktioniert ohne Reload.
- [ ] Block-Checkout → Vorschläge unter dem Checkout-Block, Add-to-Cart aktualisiert Warenkorb + Rabatt ohne Reload.
- [ ] Kein Cross-Sell im Warenkorb (nur Getränk direkt gekauft) → kein Rabatt.
- [ ] Cross-Sell-Produkt mit aktivem Sale-Preis → Rabatt rechnet vom Sale-Preis, nicht vom regulären.

## Template-Override

Kopiere `templates/cross-sell-item.php` nach `dein-theme/cross-sell-with-discounts-for-woocommerce/cross-sell-item.php` für individuelle Anpassungen. Verfügbare Variablen: `$product`, `$context` (`mini-cart` / `checkout`), `$discount_pct`, `$regular`, `$discounted`.

## Bekannte Grenzen

- Variationsprodukte werden auf Produktebene behandelt (Rabatt an der Variante wirkt automatisch, wenn das Elternprodukt Cross-Sell ist).
- Der Rabatt ist ein Preisnachlass am Warenkorb-Item, kein WooCommerce-Coupon — kombiniert sich sauber mit Coupons.
- Nur eine Ebene Kategorie-Hierarchie wird via `get_ancestors` mitgeführt (Kind zählt automatisch für den Eltern-Trigger).
- Im Block-Checkout erscheinen die Vorschläge unterhalb des Checkout-Blocks (nicht innerhalb der Bestellübersicht-Sidebar) — bewusst, damit sie React-Re-Renders sicher überstehen.

## Deinstallation

Beim **Löschen** des Plugins (nicht beim bloßen Deaktivieren) räumt `uninstall.php` alle hinterlassenen DB-Daten weg: die Option `wccs_settings`, alle Produkt-Metas (`_wccs_*`) und alle Kategorie-Metas (`wccs_*`) — multisite-weit. Es gibt keine eigenen Tabellen, Transients oder Cron-Events; die Cart-Session-Metas sind flüchtig und verschwinden von selbst.
