<?php

namespace Lack\Invoice\Type;

class T_Customer
{
    /**
     * Optionale interne Kundennummer, einzeiliger UTF-8-Klartext,
     * z. B. K001. Nicht automatisch als Leitweg-ID ausgeben. BT-46.
     *
     * @var string|null
     */
    public ?string $customerId = null;

    /**
     * E-Mail-Adresse des Kunden, ohne Anzeigenamen oder mailto-Präfix,
     * z. B. buchhaltung@example.com. Pflicht für XRechnung, sonst optional.
     * Elektronische Empfängeradresse mit Scheme EM; EN 16931: BT-49/49-1.
     *
     * @var string|null
     */
    public ?string $email = null;

    /**
     * Veralteter optionaler mehrzeiliger Adressblock aus älteren YAML-Dateien.
     * Nicht als Quelle der strukturierten Rechnungsadresse verwendet; name,
     * street, zip, city und country sind maßgeblich. Bei Migration getrennt
     * pflegen. § 14 Abs. 4 Nr. 1 UStG.
     *
     * @var string|null
     */
    public ?string $address = null;

    /**
     * USt-IdNr. des Kunden, z. B. DE123456789, ohne Leerzeichen.
     * Für normale inländische Agenturleistungen optional; nicht mit einer
     * Steuernummer verwechseln und nie erfinden. EN 16931: BT-48.
     *
     * @var string|null
     */
    public ?string $vatNumber = null;

    /**
     * Optionale interne Kundennotiz als UTF-8-Klartext. Wird nicht in die
     * Rechnung oder XML übernommen; keine steuerlich relevanten Angaben
     * nur hier speichern. Standard leer.
     *
     * @var string
     */
    public string $info = "";

    /**
     * Pflichtfeld: vollständiger rechtlicher Name bzw. Firma des Empfängers,
     * einzeiliger Klartext, z. B. Muster GmbH. § 14 Abs. 4 Nr. 1 UStG; BT-44.
     *
     * @var string
     */
    public string $name;

    /**
     * Pflichtfeld: Straße und Hausnummer des Rechnungsempfängers,
     * einzeiliger Klartext, z. B. Musterstraße 1. § 14 Abs. 4 Nr. 1 UStG; BT-50.
     *
     * @var string
     */
    public string $street;

    /**
     * Pflichtfeld: Postleitzahl als String, für DE genau fünf Ziffern,
     * inklusive führender Null. Beispiel: 01234. BT-53.
     *
     * @var string
     */
    public string $zip;

    /**
     * Pflichtfeld: Ort als UTF-8-Klartext, z. B. Dresden. BT-52.
     *
     * @var string
     */
    public string $city;

    /**
     * ISO 3166-1 Alpha-2 Ländercode in Großbuchstaben, Standard DE.
     * Dieser Generator unterstützt nur inländische Agenturleistungen DE;
     * andere Länder erfordern steuerliche Prüfung. EN 16931: BT-55.
     *
     * @var string
     */
    public string $country = "DE";

    /**
     * Optionaler einzeiliger Adresszusatz, z. B. Abteilung Einkauf.
     * Kein Ersatz für vollständige Pflichtanschrift. BT-51.
     *
     * @var string|null
     */
    public ?string $addressExtra = null;

    /**
     * Vom Empfänger vorgegebene Käuferreferenz (BT-10), z. B. Leitweg-ID
     * bei Behörden oder interne Zuordnungsnummer. Pflicht für XRechnung,
     * sonst optional. Pro Rechnung durch refNo überschreibbar. Nicht erfinden.
     *
     * @var string|null
     */
    public ?string $buyerReference = null;
}
