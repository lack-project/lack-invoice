# lack-invoice

Rechnungen und Angebote für inländische Agenturleistungen (insbesondere
Einzelleistungen und Hosting), gerendert mit Dompdf. Benötigt PHP >= 8.5.

## 1. ZUGFeRD-Rechnung erzeugen

Im Checkout nach `composer install`:

```bash
cd demo
php ../bin/lackinvoice.php K001/X-10001.yml
```

Standardmäßig erzeugt die CLI ein ZUGFeRD-PDF im PDF/A-3b-Modus mit
integrierter `factur-x.xml`. Die Rechnung wird neben der YAML-Datei
als `X-10001.pdf` geschrieben. Es wird keine separate XML-Datei benötigt.
Das Demo enthält fiktive Stammdaten; diese sind für produktive Rechnungen
zu ersetzen. Das im Repository bereits vorhandene Beispiel-PDF stammt
noch aus der FPDF-Version.

In einer PHP-Anwendung (Ausschnitt nach dem Composer-Autoloading)
bleibt `generate()` ohne Formatargument aus Kompatibilitätsgründen ein
normales PDF. Für ZUGFeRD wird das Format explizit gewählt:

```php
$layout = phore_file('inv_layout.yml')->get_yaml(\Lack\Invoice\Type\T_Layout::class);
$customer = phore_file('K001/customer.yml')->get_yaml(\Lack\Invoice\Type\T_Customer::class);
$invoice = phore_file('K001/X-10001.yml')->get_yaml(\Lack\Invoice\Type\T_Invoice::class);
$facet = new \Lack\Invoice\InvoiceFacet($layout, $customer, $invoice);
$bytes = $facet->generate(format: 'zugferd');
```

Mit einem `PhoreFile` als erstem Parameter schreibt `generate()` direkt
in diese Datei. Ohne Datei werden die Dokumentbytes zurückgegeben.
`OfferFacet::generate()` erzeugt entsprechend ein Angebot als PDF.

## 2. Ausgabeformate und Validierung

Die CII-XML wird intern mit PHP DOM erzeugt. Eine zusätzliche
Composer-Bibliothek zur XML-Erzeugung ist nicht erforderlich.

Aus dem Demo-Verzeichnis:

```bash
php ../bin/lackinvoice.php K001/X-10001.yml --format=pdf
php ../bin/lackinvoice.php K001/X-10001.yml --format=xrechnung
```

`--format=pdf` erzeugt ausdrücklich nur ein PDF ohne XML.
`--format=zugferd` (CLI-Standard) erzeugt das Hybrid-PDF mit dem
Profil EN 16931. `--format=xrechnung` erzeugt eine eigenständige
CII-XML für XRechnung 3.0 (Endung `.xml`). Beide PDF-Formate verwenden
denselben Dateinamen; ein späterer Aufruf ersetzt die Datei.

In PHP (mit dem oben aufgebauten Facet):

```php
$plainPdf = $facet->generate(format: 'pdf');
$xrechnungXml = $facet->generate(format: 'xrechnung');
```

XRechnung benötigt zusätzlich die Verkäuferkontaktstelle mit Telefon
und E-Mail, die Käufer-E-Mail und die Käuferreferenz (BT-10).
Als Geschäftsprozesskennung (BT-23) wird der übliche Peppol-Billing-
Prozess `urn:fdc:peppol.eu:2017:poacc:billing:01:1.0` gesetzt.

Die erzeugte XML wird vor der Ausgabe immer lokal gegen die
mitgelieferten XSD-Dateien geprüft: Factur-X 1.09.2 EN 16931 für
ZUGFeRD bzw. UN/CEFACT CII D16B für XRechnung. Herkunft und Lizenzen:
[resources/xsd/README.md](resources/xsd/README.md).
Bei einem XSD-Fehler wird keine neue Rechnungsdatei geschrieben.

Die XML-Strukturprüfung ersetzt keine vollständige fachliche Prüfung.
Vor produktiver Nutzung sind zusätzlich die Schematron-Regeln des
passenden Profils (z. B. KoSIT-Validator für XRechnung) sowie das
ZUGFeRD-PDF mit einem geeigneten Validator einschließlich veraPDF zu
prüfen. Ein bestandenes XSD allein belegt keine vollständige Konformität.

Mit Poppler lässt sich die XML-Einbettung separat kontrollieren:

```bash
pdfdetach -list K001/X-10001.pdf
```

Erwartet wird ein Anhang namens `factur-x.xml`. Eine ältere Datei kann
nach fehlgeschlagener Generierung noch vorhanden sein.

## 3. Datenvertrag und Leistungszeitangaben

Die PHPDoc-Kommentare **aller** Properties in `src/Type/` sind der
Datenvertrag: Pflichtstatus, Eingabeformat, Standardwert, fachliche
Abhängigkeiten und EN-16931-Zuordnung. Pflichtstammdaten werden nicht
aus Freitext oder Adressblöcken geraten.

Beispiel für eine Rechnungsdefinition (Auszug):

```yaml
invoiceId: X-10001
invoiceDate: "01.12.2026"
dueDate: "+14 days"
items:
  - title: Einrichtung Google Ads
    unit_price_net: 450.00
    deliveryDate: "15.11.2026"
  - title: Website-Hosting Jahrespauschale
    desc: Managed Hosting inkl. SSL und Backup.
    unit_price_net: 240.00
    periodStart: "01.2027"
    periodEnd: "12.2027"
  - title: Website-Betreuung
    unit_price_net: 149.00
```

Ohne explizite Zeitangabe wird der vorherige Kalendermonat des
Rechnungsdatums verwendet (im Beispiel November 2026). Eine Zeitangabe
auf Rechnungsebene überschreibt den Standard; eine eigene Zeitangabe auf
Positionsebene überschreibt wiederum die Rechnungsangabe. Monatsangaben
`MM.YYYY` werden auf den ersten bzw. letzten Kalendertag aufgelöst.
Bei einem einzelnen Leistungsdatum `DD.MM.YYYY` sind Start und Ende im
Positionszeitraum des CII identisch.

Bei jeder Position erscheint unter dem fetten Titel zunächst die
optionale mehrzeilige Beschreibung, dann die kleinere Datumszeile.
Vereinbarte zukünftige Leistungen werden als Vorausberechnung
gekennzeichnet. Bei Vorauszahlungsrechnungen kann `invoiceTypeCode: "386"`
gesetzt werden; der fachliche Rechnungstyp ist nicht allein vom Datum
ableitbar. Die tatsächliche steuerliche Behandlung und der Leistungszeitraum
müssen dem zugrunde liegenden Vertrag entsprechen (UStG § 14 Abs. 4,
UStDV § 31 Abs. 4, UStAE 14.5 und 14.8).

Preisnachlässe innerhalb einer Rechnung sind als negative Menge bei
nichtnegativem Netto-Einzelpreis anzugeben (EN 16931 BT-129, BT-146,
BR-27). Beispiel: `quantity: -1`, `unit_price_net: 10.00` ergibt
-10,00 EUR Positionsnetto. Die Umsatzsteuer muss zur rabattierten
Leistung passen; bei mehreren Steuersätzen den Abzug entsprechend
aufteilen. Negative Einzelpreise und Mengen von null werden abgelehnt;
PDF und CII-XML übernehmen dieselben Vorzeichen ohne Umwandlung.
Siehe [XRechnung-FAQ](https://xeinkauf.de/xrechnung/faq/).

Standardwerte: EUR, 19 % USt., Kategorie S, Einheit LS (Pauschale),
Menge 1, keine Steuerbefreiung, Deutschland und SEPA-Überweisung.
Weitere unterstützte Einheiten und Zahlungsarten stehen in den
jeweiligen Feldkommentaren. Der Generator unterstützt 7 % und 19 %
für inländische steuerpflichtige Leistungen, nicht steuerfreie Umsätze,
Reverse Charge, Lastschrift, separate Gutschriftbelege oder
Schlussrechnungen.

## 4. Seitenumbrüche und Anlagen

Dompdf ermittelt die Zeilenhöhe aus dem tatsächlichen Inhalt. Der
Generator reserviert den Übertrag vor dem Umbruch und wiederholt den
Tabellenkopf auf jeder Folgeseite. Überträge sind die kumulierten
Nettobeträge ausschließlich der bereits gedruckten Positionen.
Die Endsumme erscheint einmal nach der letzten Position, ggf. auf
einer eigenen Seite. PDF und XML verwenden dieselbe Cent-Berechnung.

Titel, Beschreibung und Datumszeile bleiben zusammen. Eine Position,
die selbst auf einer leeren Seite zu hoch ist, löst eine Exception aus,
statt Inhalt abzuschneiden. Über `attachment` (bisheriger Text) und
`attachments` (Liste von Texten) können zusätzliche Seiten mit
automatischem Textfluss angefügt werden.

## 5. Migration von FPDF

Die Facet-Aufrufe bleiben bestehen. Die Verkäufer- und Kundenanschrift
ist nun strukturiert zu pflegen; alte YAML-Dateien müssen ergänzt werden.
Die steuerliche Identifikation und IBAN werden nicht aus den alten
Fußzeilen extrahiert. Fußzeilen bleiben als optionale Zusatzinformationen.
Die bisherige freie `address` des Kunden ist nicht mehr die
maßgebliche Rechnungsanschrift.

Die frühere direkte, imperative `InvoiceSheet`-FPDF-API
(`AddPage()`, `printItemLine()` usw.) wird durch `render()` ersetzt.
Die alten Format-Hilfsklassen bleiben für explizite Legacy-Verwendung im
Paket; dafür ist `fpdf/fpdf` gesondert zu installieren. Für das Logo
werden nur lokale PNG-, JPEG- und GIF-Dateien verwendet, keine
Netzwerkressourcen.

## 6. PHP-Beispiele und eigene Schriftarten

Nach `composer install` im Repository-Hauptverzeichnis ausführen:

```bash
php examples/01-generate-invoice.php
php examples/01-generate-invoice.php pdf
php examples/01-generate-invoice.php xrechnung
```

Die Beispiele schreiben mit fiktiven Stammdaten `example-invoice-zugferd.pdf`,
`example-invoice-pdf.pdf` bzw. `example-invoice-xrechnung.xml` in das aktuelle
Arbeitsverzeichnis. Die Rechnung enthält eine Einzelleistung (450 EUR) und
jährliches Hosting (240 EUR); Gesamtbetrag 821,10 EUR brutto. Bestehende
Dateien mit diesen Namen werden ersetzt.

Ohne weitere Konfiguration wird DejaVu Sans verwendet. Für eine eigene
Schriftfamilie werden lokale statische TrueType-Dateien (.ttf) benötigt.
Das zweite Beispiel lädt die mehrseitige Demo und konfiguriert die Fonts:

```bash
php examples/02-custom-fonts.php /path/to/Regular.ttf /path/to/Bold.ttf
```

Ergebnis: `example-invoice-custom-fonts.pdf` im aktuellen Arbeitsverzeichnis.
Optional können als drittes und viertes Argument die kursiven und fett-kursiven
TTF-Dateien angegeben werden. Die Pfade müssen tatsächlich existieren.

Dieselbe Konfiguration ist in `inv_layout.yml` möglich:

```yaml
fontRegular: ./fonts/Corporate-Regular.ttf
fontBold: ./fonts/Corporate-Bold.ttf
fontItalic: ./fonts/Corporate-Italic.ttf
fontBoldItalic: ./fonts/Corporate-BoldItalic.ttf
```

Normal- und Fettschnitt sind bei eigenen Fonts erforderlich; fehlen die
optionalen kursiven Varianten, wird der jeweilige gerade Schnitt verwendet.
Relative Pfade beziehen sich auf das aktuelle Arbeitsverzeichnis. Es sind
keine Änderungen in `vendor/` oder zusätzliche Composer-Pakete nötig.
Dompdf verwendet für eigene Fonts einen privaten temporären Cache, der nach
der Ausgabe entfernt wird. Verwende nur Schriftdateien aus vertrauenswürdigen
Quellen, deren Lizenz die PDF-Einbettung erlaubt und die alle benötigten
Zeichen enthalten. WOFF, OTF-CFF und variable Fonts werden nicht unterstützt.

Die tatsächliche Einbettung kann mit Poppler überprüft werden:

```bash
pdffonts example-invoice-custom-fonts.pdf
pdfdetach -list example-invoice-custom-fonts.pdf
```

Bei allen verwendeten Schriften muss `emb` auf `yes` stehen. Der erwartete
XML-Anhang heißt `factur-x.xml`. Eine vollständige PDF/A- und
ZUGFeRD-Validierung bleibt zusätzlich erforderlich.

Die kompakte API-Anleitung für AI-Agenten steht in
[.ai-usage-info.md](.ai-usage-info.md).
