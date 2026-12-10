<?php

namespace Lack\Invoice\Type;

class T_Invoice_Item
{
    /**
     * Pflichtfeld: eindeutige, verständliche Bezeichnung der abgerechneten
     * Leistung, einzeiliger UTF-8-Klartext, z. B. Website-Hosting Jahrespauschale.
     * Keine allgemeinen Begriffe ohne Leistungsbezug. § 14 Abs. 4 Nr. 5 UStG.
     * EN 16931: BT-153.
     *
     * @var string
     */
    public string $title;

    /**
     * Optionale ergänzende Leistungsbeschreibung als UTF-8-Klartext, auch
     * mehrzeilig mit LF. Standard leer. Keine HTML-Tags, keine Preise oder
     * abweichenden Leistungsdaten. Beispiel: Managed Hosting inkl. Backup.
     * § 14 Abs. 4 Nr. 5 UStG; EN 16931: BT-154.
     *
     * @var string
     */
    public string $desc = "";

    /**
     * Umsatzsteuersatz in Prozent ohne Prozentzeichen, Standard 19.
     * Für normale in Deutschland steuerpflichtige Agenturleistungen 19.
     * Nur 7 oder 19 mit Kategorie S unterstützt; 7 nur bei nachweislich
     * zutreffender gesetzlicher Ermäßigung. § 12 UStG; EN 16931: BT-152.
     *
     * @var int
     */
    public int $vat = 19;

    /**
     * Pflichtfeld: Netto-Einzelpreis in EUR, nicht negativ, maximal zwei
     * Nachkommastellen, Dezimalpunkt, ohne Währungssymbol. Beispiel: 149.90.
     * Nicht den Bruttobetrag eintragen. Negative Einzelpreise sind unzulässig
     * (EN 16931: BT-146, BR-27); für Abzüge negative quantity verwenden.
     * Positionsnetto = Preis × Menge, auf Cent gerundet.
     * Höchstwert 999999999.99. § 14 Abs. 4 Nr. 7 UStG.
     *
     * @var float
     */
    public float $unit_price_net;

    /**
     * Abgerechnete Menge ungleich null, maximal zwei Nachkommastellen.
     * Negative Mengen sind für Abzugspositionen zulässig, z. B. -1 Stück
     * (C62) bei unit_price_net 10.00 für -10 EUR Positionsnetto (BT-131).
     * Standard 1, maximaler Absolutwert 999999999.99. Beispiel: 7.5 Stunden
     * mit unitCode HUR. Bei Pauschale LS in der Regel 1.
     * § 14 Abs. 4 Nr. 5 UStG; EN 16931: BT-129.
     *
     * @var float
     */
    public float $quantity = 1;

    /**
     * Mengeneinheit nach UN/ECE Recommendation 20/21; Standard LS (Pauschale).
     * Unterstützte Einheiten: LS, C62 (Stück), H87 (Stück), HUR (Stunde),
     * DAY (Tag), MON (Monat), ANN (Jahr). Keine freien Texte.
     * Beispiel: HUR. EN 16931: BT-130.
     *
     * @var string
     */
    public string $unitCode = "LS";

    /**
     * Umsatzsteuerkategorie nach UNTDID 5305. Standard S (steuerpflichtig).
     * Dieser Generator unterstützt nur S mit regulärer deutscher Umsatzsteuer.
     * Steuerbefreiung, Reverse Charge und andere Kategorien nicht als S
     * umdeuten; gesonderte fachliche Erweiterung nötig. EN 16931: BT-151.
     *
     * @var string
     */
    public string $vatCategory = "S";

    /**
     * Grund einer Umsatzsteuerbefreiung als Text oder false (Standard).
     * Bei Kategorie S muss false stehen; XML enthält dann kein Befreiungsfeld.
     * Für andere Kategorien kann ein Befreiungsgrund erforderlich sein; diese
     * werden hier nicht unterstützt. § 14 Abs. 4 Nr. 8 UStG; BT-120.
     */
    public string|false $vatExemptionReason = false;

    /**
     * Datum der einmaligen Leistung (z. B. Webdesign, Einrichtung, Beratung).
     * Optional: DD.MM.YYYY (15.11.2026) oder MM.YYYY (11.2026, voller Monat).
     * Nie gleichzeitig mit periodStart/periodEnd angeben. Kein frei erfundenes Datum.
     * Bei einem vereinbarten zukünftigen Termin als Vorausberechnung kennzeichnen.
     * Ohne Positionsangabe gilt die Rechnungsangabe, sonst der vorherige Kalendermonat.
     * § 14 Abs. 4 Nr. 6 UStG, § 31 Abs. 4 UStDV, UStAE 14.5/14.8.
     * EN 16931: BT-134/135 für Positionen, ggf. BT-72/73/74 auf Rechnungsebene.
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
     * EN 16931: BT-134 auf Positionsebene bzw. BT-73 auf Rechnungsebene.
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
     * EN 16931: BT-135 auf Positionsebene bzw. BT-74 auf Rechnungsebene.
     *
     * @var string|null
     */
    public ?string $periodEnd = null;
}
