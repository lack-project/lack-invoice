<?php

namespace Lack\Invoice\Type;

class T_Layout
{
    /**
     * Optionaler lokaler Pfad zu PNG, JPEG oder GIF, relativ zum aktuellen
     * Arbeitsverzeichnis oder absolut. Beispiel: ./leu-logo.png. Standard leer
     * (kein Logo). Keine URLs, damit das Rendering keine Netzwerkzugriffe auslöst.
     *
     * @var string
     */
    public string $logoUrl = "";

    /**
     * Optionaler lokaler Pfad zu einer statischen TrueType-Datei (.ttf) für
     * den normalen Schriftschnitt der gesamten PDF-Rechnung/des Angebots.
     * Absolut oder relativ zum Arbeitsverzeichnis; keine URLs, WOFF-Dateien
     * oder variablen Fonts. Standard null = DejaVu Sans. Bei eigener Schrift
     * ist fontBold ebenfalls erforderlich. Nur Fonts mit Einbettungsrecht
     * und ausreichender Zeichenabdeckung (z. B. Umlaute, Euro) verwenden.
     * Für PDF/A müssen die verwendeten Fonts eingebettet sein.
     * Rein visuelle Einstellung, ohne Auswirkung auf die Rechnungs-XML.
     * Beispiel: ./fonts/Corporate-Regular.ttf.
     *
     * @var string|null
     */
    public ?string $fontRegular = null;

    /**
     * Lokaler Pfad zum statischen fetten TrueType-Schriftschnitt (.ttf).
     * Pflicht, wenn fontRegular gesetzt ist; sonst null. Gleiche
     * Schriftfamilie und Einbettungsrechte wie bei fontRegular.
     * Wird für hervorgehobene Rechnungsnummer, Positionstitel und Summen
     * verwendet. Beispiel: ./fonts/Corporate-Bold.ttf.
     *
     * @var string|null
     */
    public ?string $fontBold = null;

    /**
     * Optionaler lokaler Pfad zum statischen kursiven TrueType-Schriftschnitt
     * (.ttf) derselben Schriftfamilie, nur zusammen mit fontRegular/fontBold.
     * Standard null: Der normale Schriftschnitt wird auch für kursive
     * Texte verwendet (keine künstliche Schrägstellung).
     * Beispiel: ./fonts/Corporate-Italic.ttf.
     *
     * @var string|null
     */
    public ?string $fontItalic = null;

    /**
     * Optionaler lokaler Pfad zum statischen fett-kursiven TrueType-Schnitt
     * (.ttf) derselben Schriftfamilie, nur mit fontRegular/fontBold.
     * Standard null: Der fette Schnitt wird auch für fett-kursive
     * Texte verwendet. Beispiel: ./fonts/Corporate-BoldItalic.ttf.
     *
     * @var string|null
     */
    public ?string $fontBoldItalic = null;

    /**
     * Optionale erste Fußzeilenspalte als mehrzeiliger UTF-8-Klartext,
     * z. B. Telefon oder Handelsregister. Standard leer. Pflichtstammdaten
     * werden separat aus den strukturierten Verkäuferfeldern ausgegeben.
     *
     * @var string
     */
    public string $footer1 = "";

    /**
     * Optionale mittlere Fußzeilenspalte, mehrzeiliger UTF-8-Klartext.
     * Beispiel: Registergericht und Geschäftsführung. Keine abweichenden
     * steuerlichen Angaben. Standard leer.
     *
     * @var string
     */
    public string $footer2 = "";

    /**
     * Optionale rechte Fußzeilenspalte, mehrzeiliger UTF-8-Klartext.
     * Beispiel: Bankname. IBAN/BIC werden aus den strukturierten Feldern
     * übernommen; keine widersprüchlichen Bankverbindungen. Standard leer.
     *
     * @var string
     */
    public string $footer3 = "";

    /**
     * Optionale Absenderzeile oberhalb des Adressfensters, einzeiliger
     * UTF-8-Klartext. Standard leer: aus Verkäuferstammdaten ableiten.
     * Beispiel: Muster GmbH · Musterstraße 1 · 12345 Musterstadt.
     *
     * @var string
     */
    public string $windowAddress = "";

    /**
     * Optionale hervorgehobene Rechnungsnachricht als UTF-8-Klartext.
     * Standard null (keine Box). Keine abweichenden Beträge/Steuern.
     *
     * @var string|null
     */
    public ?string $exclamationText = null;

    /**
     * Pflichtfeld: vollständige rechtliche Firma des leistenden Unternehmers.
     * Einzeiliger Klartext, z. B. Muster Medien GmbH. § 14 Abs. 4 Nr. 1 UStG;
     * EN 16931: BT-27.
     *
     * @var string
     */
    public string $sellerName;

    /**
     * Pflichtfeld: Straße und Hausnummer der vollständigen Verkäuferanschrift,
     * einzeiliger Klartext, z. B. Medienstraße 1. § 14 Abs. 4 Nr. 1 UStG; BT-35.
     *
     * @var string
     */
    public string $sellerStreet;

    /**
     * Pflichtfeld: Postleitzahl als String, für DE genau fünf Ziffern.
     * Beispiel: 01234. EN 16931: BT-38.
     *
     * @var string
     */
    public string $sellerZip;

    /**
     * Pflichtfeld: Ort der Verkäuferanschrift als Klartext, z. B. Dresden.
     * EN 16931: BT-37.
     *
     * @var string
     */
    public string $sellerCity;

    /**
     * ISO 3166-1 Alpha-2 Ländercode, Standard DE. Dieser Generator unterstützt
     * nur deutsche Agenturleistungen mit deutscher Umsatzsteuer. BT-40.
     *
     * @var string
     */
    public string $sellerCountry = "DE";

    /**
     * USt-IdNr. des Verkäufers, DE gefolgt von neun Ziffern, ohne Leerzeichen.
     * Mindestens sellerVatNumber oder sellerTaxNumber ist Pflicht für Rechnungen.
     * Nur tatsächlich erteilte Nummer verwenden. § 14 Abs. 4 Nr. 2 UStG; BT-31.
     *
     * @var string|null
     */
    public ?string $sellerVatNumber = null;

    /**
     * Vom Finanzamt erteilte Steuernummer, z. B. 123/456/78901; String mit
     * Ziffern und ggf. Schrägstrichen. Alternativ zur USt-IdNr. Pflicht.
     * Keine persönliche Steuer-ID. § 14 Abs. 4 Nr. 2 UStG; BT-32.
     *
     * @var string|null
     */
    public ?string $sellerTaxNumber = null;

    /**
     * Ansprechpartner oder Kontaktstelle des Verkäufers als einzeiliger Text,
     * z. B. Buchhaltung. Pflicht bei XRechnung, sonst optional. BT-41.
     *
     * @var string|null
     */
    public ?string $sellerContact = null;

    /**
     * Telefonnummer der Kontaktstelle als String, z. B. +49 123 456789.
     * Pflicht bei XRechnung, sonst optional. EN 16931: BT-42.
     *
     * @var string|null
     */
    public ?string $sellerPhone = null;

    /**
     * E-Mail-Adresse ohne Anzeigenamen/Präfix, z. B. billing@example.com.
     * Bei XRechnung Pflicht für Kontakt und elektronische Adresse (Scheme EM).
     * Sonst optional. EN 16931: BT-43, BT-34/34-1.
     *
     * @var string|null
     */
    public ?string $sellerEmail = null;

    /**
     * IBAN des Zahlungsempfängers ohne Leerzeichen, Großbuchstaben,
     * mit gültiger Prüfziffer; Pflicht für Überweisungen (Code 30/58).
     * Beispiel: DE02120300000000202051. Keine erfundene Bankverbindung. BT-84.
     *
     * @var string|null
     */
    public ?string $iban = null;

    /**
     * Optionale BIC der Empfängerbank, 8 oder 11 Großbuchstaben/Ziffern.
     * Beispiel: BYLADEM1001. Nicht mit IBAN verwechseln. BT-86.
     *
     * @var string|null
     */
    public ?string $bic = null;

    /**
     * Optionaler Kontoinhaber als Klartext; Standard null = Verkäufername.
     * Nur für ein tatsächlich vereinbartes Konto, bei abweichendem
     * Zahlungsempfänger ggf. zusätzliches fachliches Datenmodell nötig. BT-85.
     *
     * @var string|null
     */
    public ?string $bankAccountHolder = null;
}
