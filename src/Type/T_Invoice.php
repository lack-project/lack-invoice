<?php

namespace Lack\Invoice\Type;

class T_Invoice
{
    /**
     * Pflichtfeld: eindeutige Rechnungsnummer, UTF-8-Klartext ohne Zeilenumbruch.
     * Beispiel: R-2026-1201. Nummer niemals ohne autorisierte Vergabe erfinden
     * oder für unterschiedliche Rechnungen wiederverwenden. § 14 Abs. 4 Nr. 4
     * UStG; EN 16931: BT-1.
     *
     * @var string
     */
    public string $invoiceId;

    /**
     * Pflichtfeld: tatsächliches Ausstellungsdatum im Format DD.MM.YYYY,
     * z. B. 01.12.2026. Nicht das Leistungsdatum. Grundlage für den
     * automatischen Vormonat und relative Zahlungsziele. § 14 Abs. 4 Nr. 3
     * UStG; EN 16931: BT-2.
     *
     * @var string
     */
    public string $invoiceDate;

    /**
     * Sichtbare Bezeichnung der Zahlungsart als einzeiliger UTF-8-Klartext.
     * Standard Rechnung (wird anhand des Zahlungscodes beschriftet).
     * Alternativ zur Zahlungsart passende Bezeichnung: SEPA-Überweisung,
     * Überweisung, Banküberweisung oder Barzahlung. Kein Lastschrifttext
     * für Überweisungen. EN 16931: BT-82.
     *
     * @var string
     */
    public string $payMethod = "Rechnung";

    /**
     * Pflichtfeld: vereinbartes Zahlungsziel DD.MM.YYYY oder +N days bzw.
     * +N weeks relativ zum Rechnungsdatum, z. B. +14 days. Kein Leistungsdatum.
     * Darf nicht vor dem Rechnungsdatum liegen. EN 16931: BT-9.
     *
     * @var string
     */
    public string $dueDate;

    /**
     * Optionale Kundenreferenz pro Rechnung, z. B. Bestellreferenz oder
     * Leitweg-ID bei Behörden. Einzeiliger Klartext; überschreibt buyerReference
     * für diese Rechnung. XRechnung verlangt BT-10; Referenz nicht erfinden.
     *
     * @var string|null
     */
    public ?string $refNo = null;

    /**
     * Optionale sichtbare Rechnungsanmerkung als UTF-8-Klartext, ggf. mehrzeilig.
     * Beispiel: Vielen Dank für die Zusammenarbeit. Keine widersprüchlichen
     * Summen, Steuersätze oder Zahlungsangaben. EN 16931: BT-22.
     *
     * @var string|null
     */
    public ?string $notice = null;

    /**
     * Pflicht: mindestens eine Position, in Ausgabereihenfolge, Liste ohne
     * assoziative Schlüssel. Alle Einträge müssen T_Invoice_Item entsprechen.
     * Positionsnummern werden automatisch vergeben. EN 16931: BG-25.
     *
     * @var T_Invoice_Item[]
     */
    public array $items = [];

    /**
     * Standard true: Einzelpreise sind netto. Nur true unterstützt, da
     * unit_price_net stets Nettopreis ist. Bruttoeingaben erst fachlich
     * umrechnen; kein zweites Aufschlagen der Umsatzsteuer.
     *
     * @var bool
     */
    public bool $net_invoice = true;

    /**
     * Optionale zusätzliche Anlagenseite als UTF-8-Klartext, auch mehrzeilig.
     * Standard leer. Beginnt auf einer neuen Seite und darf weiterfließen.
     * Keine Rechnungspositionen oder abweichenden Steuer-/Zahlungsbeträge.
     *
     * @var string
     */
    public string $attachment = "";

    /**
     * Optionale weitere Anlagen, Liste von nicht leeren UTF-8-Texten.
     * Jeder Text beginnt auf einer eigenen Seite; mehrseitiger Textfluss
     * zulässig. Wird nach attachment ausgegeben. Kein HTML oder Dateipfad.
     *
     * @var string[]
     */
    public array $attachments = [];

    /**
     * Rechnungswährung nach ISO 4217, Standard EUR. Dieser Generator
     * unterstützt nur EUR; Preise als Euro und Steuerbeträge in Euro.
     * EN 16931: BT-5.
     *
     * @var string
     */
    public string $currency = "EUR";

    /**
     * Rechnungstyp nach UNTDID 1001, Standard 380 (Handelsrechnung).
     * 386 für eine fachlich bestätigte Vorauszahlungsrechnung. Zukünftige
     * vereinbarte Hosting-Zeiträume allein entscheiden nicht über den Typ;
     * Vorauszahlungen müssen als solche erkennbar sein (UStAE 14.8).
     * Keine Gutschriften oder Schlussrechnungen in diesem Generator. BT-3.
     *
     * @var string
     */
    public string $invoiceTypeCode = "380";

    /**
     * Zahlungsart nach UNTDID 4461, Standard 58 (SEPA-Überweisung).
     * Alternativ 30 (Überweisung) oder 10 (Barzahlung). Bei 30/58 IBAN
     * verpflichtend; Lastschrift erfordert weitere nicht unterstützte Angaben.
     * EN 16931: BT-81.
     *
     * @var string
     */
    public string $paymentMeansCode = "58";

    /**
     * Optionale zusätzliche Zahlungsbedingungen als UTF-8-Klartext, z. B.
     * Zahlbar ohne Abzug. Nicht widersprüchlich zu dueDate oder Zahlungsart.
     * Kein bereits gezahlter Betrag ohne gesondertes Datenmodell. BT-20.
     *
     * @var string|null
     */
    public ?string $paymentTerms = null;

    /**
     * Datum der einmaligen Leistung (z. B. Webdesign, Einrichtung, Beratung).
     * Optional: DD.MM.YYYY (15.11.2026) oder MM.YYYY (11.2026, voller Monat).
     * Nie gleichzeitig mit periodStart/periodEnd angeben. Kein frei erfundenes Datum.
     * Bei einem vereinbarten zukünftigen Termin als Vorausberechnung kennzeichnen.
     * Standard für alle Positionen ohne eigene Leistungszeitangabe; ist auf Rechnungsebene
     * kein Zeitraum angegeben, gilt der vorherige Kalendermonat.
     * § 14 Abs. 4 Nr. 6 UStG, § 31 Abs. 4 UStDV, UStAE 14.5/14.8.
     * EN 16931: Vererbung in BT-134/135 je Position; kein tatsächliches Lieferdatum
     * bei vereinbarten zukünftigen Leistungen behaupten.
     *
     * @var string|null
     */
    public ?string $deliveryDate = null;

    /**
     * Erster Tag des vereinbarten Leistungszeitraums für Dauerleistungen (Hosting,
     * Wartung, Betreuung). Optional, nur zusammen mit periodEnd; DD.MM.YYYY oder
     * MM.YYYY (erster Kalendertag). Beispiel: 01.2027. Keine relativen Zeitangaben.
     * Zukünftige vereinbarte Zeiträume sind als Vorausberechnung zulässig und zu
     * kennzeichnen. Kein gleichzeitig gesetztes deliveryDate. UStAE 14.5/14.8.
     * Standard für Positionen ohne eigene Leistungszeitangabe (BT-134).
     *
     * @var string|null
     */
    public ?string $periodStart = null;

    /**
     * Letzter Tag des vereinbarten Leistungszeitraums (einschließlich).
     * Optional, nur mit periodStart; DD.MM.YYYY oder MM.YYYY (Monatsletzter,
     * inklusive Schaltjahre). Beispiel: 12.2027. Nicht vor periodStart.
     * Bei Hosting den gesamten vereinbarten Zeitraum angeben, nicht das
     * Rechnungs- oder Zahlungsdatum als Ersatz. UStAE 14.5/14.8.
     * Standard für Positionen ohne eigene Leistungszeitangabe (BT-135).
     *
     * @var string|null
     */
    public ?string $periodEnd = null;

    /**
     * Liefert das formatierte Zahlungsziel für die sichtbare Rechnung.
     *
     * @return string Datum DD.MM.YYYY, mit Vorsatz bei relativem Zahlungsziel.
     * @throws \InvalidArgumentException Bei ungültiger Datumseingabe.
     * @see T_Invoice::$dueDate
     * Beispiel: dueDate "+14 days" ergibt "bis zum 15.12.2026".
     */
    public function getDueDate(): string
    {
        $date = $this->getDueDateRaw();
        return str_starts_with($this->dueDate, '+') ? 'bis zum ' . $date : $date;
    }

    /**
     * Löst das Zahlungsziel relativ zum Ausstellungsdatum auf.
     *
     * @return string Absolutes Datum DD.MM.YYYY ohne Zusatz.
     * @throws \InvalidArgumentException Bei ungültiger Datumseingabe.
     * @see T_Invoice::$invoiceDate
     * Beispiel: 01.12.2026 und "+14 days" ergeben "15.12.2026".
     */
    public function getDueDateRaw(): string
    {
        return \Lack\Invoice\Helper\InvoiceDates::dueDate($this)->format('d.m.Y');
    }
}
