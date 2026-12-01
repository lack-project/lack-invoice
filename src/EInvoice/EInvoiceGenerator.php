<?php

namespace Lack\Invoice\EInvoice;

use DateTimeImmutable;
use DOMDocument;
use DOMElement;
use Dompdf\Adapter\CPDF;
use Dompdf\Dompdf;
use Lack\Invoice\Helper\InvoiceTotals;
use Lack\Invoice\Type\T_Customer;
use Lack\Invoice\Type\T_Invoice;
use Lack\Invoice\Type\T_Layout;
use RuntimeException;

/** @internal Erzeugt und verpackt die XML aus denselben Daten wie die PDF-Rechnung. */
final class EInvoiceGenerator
{
    private const NS_RSM = 'urn:un:unece:uncefact:data:standard:CrossIndustryInvoice:100';
    private const NS_RAM = 'urn:un:unece:uncefact:data:standard:ReusableAggregateBusinessInformationEntity:100';
    private const NS_UDT = 'urn:un:unece:uncefact:data:standard:UnqualifiedDataType:100';
    private const EN16931 = 'urn:cen.eu:en16931:2017';
    private const XRECHNUNG = 'urn:cen.eu:en16931:2017#compliant#urn:xeinkauf.de:kosit:xrechnung_3.0';
    private const BUSINESS_PROCESS = 'urn:fdc:peppol.eu:2017:poacc:billing:01:1.0';

    /**
     * Erzeugt CII für ZUGFeRD EN 16931 oder XRechnung 3.0.
     *
     * @param T_Layout $layout Verkäuferdaten.
     * @param T_Customer $customer Käuferdaten.
     * @param T_Invoice $invoice Rechnungsdaten.
     * @param InvoiceTotals $totals Aufgelöste Beträge und Leistungszeiträume.
     * @param bool $xrechnung true für XRechnung, sonst ZUGFeRD EN 16931.
     * @return string UTF-8-XML, gegen das lokale profilspezifische XSD geprüft.
     * @throws RuntimeException Bei XML- oder XSD-Fehlern.
     * @throws \InvalidArgumentException Bei fehlenden XRechnung-Pflichtdaten.
     * @see \Lack\Invoice\InvoiceFacet::generate()
     * Beispiel: $xml = $facet->generate(format: 'xrechnung').
     */
    public static function generate(
        T_Layout $layout,
        T_Customer $customer,
        T_Invoice $invoice,
        InvoiceTotals $totals,
        bool $xrechnung,
    ): string {
        if ($xrechnung) {
            foreach ([
                'sellerContact' => $layout->sellerContact,
                'sellerPhone' => $layout->sellerPhone,
                'sellerEmail' => $layout->sellerEmail,
                'customer.email' => $customer->email,
                'buyerReference (or refNo)' => $invoice->refNo ?? $customer->buyerReference,
            ] as $field => $value) {
                InvoiceTotals::required($value, $field);
            }
        }

        // Der XML-Baum wird ausschließlich mit nativen PHP-DOM-Methoden erzeugt.
        $document = new DOMDocument('1.0', 'UTF-8');
        $document->formatOutput = true;
        $root = $document->createElementNS(self::NS_RSM, 'rsm:CrossIndustryInvoice');
        $root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:ram', self::NS_RAM);
        $root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:udt', self::NS_UDT);
        $document->appendChild($root);
        self::header($root, $layout, $invoice, $totals, $xrechnung);

        // CII verlangt zuerst alle Positionen, dann Agreement, Delivery und Settlement.
        $transaction = self::element($root, 'rsm:SupplyChainTradeTransaction');
        foreach ($totals->lines as $line) {
            self::line($transaction, $line);
        }
        self::parties($transaction, $layout, $customer, $invoice);
        self::element($transaction, 'ApplicableHeaderTradeDelivery');
        self::settlement($transaction, $layout, $invoice, $totals);

        $xml = $document->saveXML();
        if ($xml === false || $xml === '') {
            throw new RuntimeException("Cannot serialize CII XML for invoice {$invoice->invoiceId}.");
        }
        self::validate($xml, $invoice->invoiceId, $xrechnung);

        return $xml;
    }

    private static function header(
        DOMElement $root,
        T_Layout $layout,
        T_Invoice $invoice,
        InvoiceTotals $totals,
        bool $xrechnung,
    ): void {
        $context = self::element($root, 'rsm:ExchangedDocumentContext');
        if ($xrechnung) {
            $process = self::element($context, 'BusinessProcessSpecifiedDocumentContextParameter');
            self::element($process, 'ID', self::BUSINESS_PROCESS);
        }
        $guideline = self::element($context, 'GuidelineSpecifiedDocumentContextParameter');
        self::element($guideline, 'ID', $xrechnung ? self::XRECHNUNG : self::EN16931);

        $header = self::element($root, 'rsm:ExchangedDocument');
        self::element($header, 'ID', $invoice->invoiceId);
        self::element($header, 'TypeCode', $invoice->invoiceTypeCode);
        self::date($header, 'IssueDateTime', $totals->issueDate);

        // Ein gemeinsamer Rechnungshinweis verhindert zusätzliche BT-22-Kardinalitäten.
        $notes = array_filter(
            [$invoice->notice, $layout->exclamationText],
            static fn (?string $value): bool => $value !== null && trim($value) !== '',
        );
        if ($notes) {
            $note = self::element($header, 'IncludedNote');
            self::element($note, 'Content', implode("\n", $notes));
        }
    }

    private static function line(DOMElement $transaction, array $line): void
    {
        $item = $line['item'];
        $position = self::element($transaction, 'IncludedSupplyChainTradeLineItem');
        $document = self::element($position, 'AssociatedDocumentLineDocument');
        self::element($document, 'LineID', (string) $line['number']);

        // Bezeichnung, Beschreibung und Leistungszeitangabe entsprechen der PDF-Zeile.
        $product = self::element($position, 'SpecifiedTradeProduct');
        self::element($product, 'Name', $item->title);
        self::element($product, 'Description', trim($item->desc . "\n" . $line['label']));

        $agreement = self::element($position, 'SpecifiedLineTradeAgreement');
        $price = self::element($agreement, 'NetPriceProductTradePrice');
        self::element($price, 'ChargeAmount', number_format(abs($item->unit_price_net), 2, '.', ''));
        $delivery = self::element($position, 'SpecifiedLineTradeDelivery');
        self::element($delivery, 'BilledQuantity', number_format($item->unit_price_net < 0 ? -$item->quantity : $item->quantity, 2, '.', ''), [
            'unitCode' => $item->unitCode,
        ]);

        // Steuerkategorie und Beträge kommen aus der bereits validierten Positionsberechnung.
        $settlement = self::element($position, 'SpecifiedLineTradeSettlement');
        $tax = self::element($settlement, 'ApplicableTradeTax');
        self::element($tax, 'TypeCode', 'VAT');
        self::element($tax, 'CategoryCode', $item->vatCategory);
        self::element($tax, 'RateApplicablePercent', (string) $item->vat);
        $period = self::element($settlement, 'BillingSpecifiedPeriod');
        self::date($period, 'StartDateTime', $line['period']['start']);
        self::date($period, 'EndDateTime', $line['period']['end']);
        $sum = self::element($settlement, 'SpecifiedTradeSettlementLineMonetarySummation');
        self::element($sum, 'LineTotalAmount', self::amount($line['net']));
    }

    private static function parties(
        DOMElement $transaction,
        T_Layout $layout,
        T_Customer $customer,
        T_Invoice $invoice,
    ): void {
        $agreement = self::element($transaction, 'ApplicableHeaderTradeAgreement');
        self::optional($agreement, 'BuyerReference', $invoice->refNo ?? $customer->buyerReference);

        // Die Verkäufer- und Käuferanschriften werden direkt aus den Stammdaten übernommen.
        $seller = self::element($agreement, 'SellerTradeParty');
        self::element($seller, 'Name', $layout->sellerName);
        if ($layout->sellerContact || $layout->sellerPhone || $layout->sellerEmail) {
            $contact = self::element($seller, 'DefinedTradeContact');
            self::optional($contact, 'PersonName', $layout->sellerContact);
            if ($layout->sellerPhone) {
                $phone = self::element($contact, 'TelephoneUniversalCommunication');
                self::element($phone, 'CompleteNumber', $layout->sellerPhone);
            }
            if ($layout->sellerEmail) {
                $email = self::element($contact, 'EmailURIUniversalCommunication');
                self::element($email, 'URIID', $layout->sellerEmail);
            }
        }
        self::address($seller, $layout->sellerStreet, null, $layout->sellerZip, $layout->sellerCity, $layout->sellerCountry);
        self::electronicAddress($seller, $layout->sellerEmail);
        self::taxRegistration($seller, 'VA', $layout->sellerVatNumber);
        self::taxRegistration($seller, 'FC', $layout->sellerTaxNumber);

        $buyer = self::element($agreement, 'BuyerTradeParty');
        self::optional($buyer, 'ID', $customer->customerId);
        self::element($buyer, 'Name', $customer->name);
        self::address($buyer, $customer->street, $customer->addressExtra, $customer->zip, $customer->city, $customer->country);
        self::electronicAddress($buyer, $customer->email);
        self::taxRegistration($buyer, 'VA', $customer->vatNumber);
    }

    private static function address(
        DOMElement $party,
        string $street,
        ?string $extra,
        string $zip,
        string $city,
        string $country,
    ): void {
        $address = self::element($party, 'PostalTradeAddress');
        self::element($address, 'PostcodeCode', $zip);
        self::element($address, 'LineOne', $street);
        self::optional($address, 'LineTwo', $extra);
        self::element($address, 'CityName', $city);
        self::element($address, 'CountryID', $country);
    }

    private static function electronicAddress(DOMElement $party, ?string $email): void
    {
        if ($email !== null && trim($email) !== '') {
            $communication = self::element($party, 'URIUniversalCommunication');
            self::element($communication, 'URIID', $email, ['schemeID' => 'EM']);
        }
    }

    private static function taxRegistration(DOMElement $party, string $scheme, ?string $number): void
    {
        if ($number !== null && trim($number) !== '') {
            $tax = self::element($party, 'SpecifiedTaxRegistration');
            self::element($tax, 'ID', $number, ['schemeID' => $scheme]);
        }
    }

    private static function settlement(
        DOMElement $transaction,
        T_Layout $layout,
        T_Invoice $invoice,
        InvoiceTotals $totals,
    ): void {
        $settlement = self::element($transaction, 'ApplicableHeaderTradeSettlement');
        // BT-83 ist der Verwendungszweck, nicht die Gläubiger-ID einer SEPA-Lastschrift.
        self::element($settlement, 'PaymentReference', $invoice->invoiceId);
        self::element($settlement, 'InvoiceCurrencyCode', $invoice->currency);
        $payment = self::element($settlement, 'SpecifiedTradeSettlementPaymentMeans');
        self::element($payment, 'TypeCode', $invoice->paymentMeansCode);
        self::element($payment, 'Information', InvoiceTotals::paymentLabel($invoice));

        if ($invoice->paymentMeansCode !== '10') {
            $account = self::element($payment, 'PayeePartyCreditorFinancialAccount');
            self::element($account, 'IBANID', $layout->iban);
            self::element($account, 'AccountName', $layout->bankAccountHolder ?? $layout->sellerName);
            if ($layout->bic !== null) {
                $bank = self::element($payment, 'PayeeSpecifiedCreditorFinancialInstitution');
                self::element($bank, 'BICID', $layout->bic);
            }
        }

        // Steuerbeträge und Gesamtsumme werden nicht erneut aus Gleitkommazahlen berechnet.
        foreach ($totals->taxGroups as $rate => $group) {
            $tax = self::element($settlement, 'ApplicableTradeTax');
            self::element($tax, 'CalculatedAmount', self::amount($group['tax']));
            self::element($tax, 'TypeCode', 'VAT');
            self::element($tax, 'BasisAmount', self::amount($group['net']));
            self::element($tax, 'CategoryCode', 'S');
            self::element($tax, 'RateApplicablePercent', (string) $rate);
        }
        $terms = self::element($settlement, 'SpecifiedTradePaymentTerms');
        self::optional($terms, 'Description', $invoice->paymentTerms);
        self::date($terms, 'DueDateDateTime', $totals->dueDate);

        $sum = self::element($settlement, 'SpecifiedTradeSettlementHeaderMonetarySummation');
        self::element($sum, 'LineTotalAmount', self::amount($totals->net));
        self::element($sum, 'TaxBasisTotalAmount', self::amount($totals->net));
        self::element($sum, 'TaxTotalAmount', self::amount($totals->tax), ['currencyID' => $invoice->currency]);
        self::element($sum, 'GrandTotalAmount', self::amount($totals->gross));
        self::element($sum, 'DuePayableAmount', self::amount($totals->gross));
    }

    private static function date(DOMElement $parent, string $name, DateTimeImmutable $date): void
    {
        $container = self::element($parent, $name);
        self::element($container, 'udt:DateTimeString', $date->format('Ymd'), ['format' => '102']);
    }

    private static function amount(int $cents): string
    {
        return ($cents < 0 ? '-' : '') . abs(intdiv($cents, 100)) . '.' . str_pad((string) abs($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    private static function optional(DOMElement $parent, string $name, ?string $value): void
    {
        if ($value !== null && trim($value) !== '') {
            self::element($parent, $name, $value);
        }
    }

    private static function element(
        DOMElement $parent,
        string $name,
        ?string $value = null,
        array $attributes = [],
    ): DOMElement {
        $name = str_contains($name, ':') ? $name : 'ram:' . $name;
        $namespace = match (strstr($name, ':', true)) {
            'rsm' => self::NS_RSM,
            'ram' => self::NS_RAM,
            'udt' => self::NS_UDT,
        };
        $document = $parent->ownerDocument;
        $element = $document->createElementNS($namespace, $name);
        if ($value !== null) {
            // Textknoten maskieren auch kaufmännische Zeichen wie & und < korrekt.
            $element->appendChild($document->createTextNode($value));
        }
        foreach ($attributes as $key => $attributeValue) {
            $element->setAttribute($key, $attributeValue);
        }
        $parent->appendChild($element);

        return $element;
    }

    private static function validate(string $xml, string $invoiceId, bool $xrechnung): void
    {
        $profile = $xrechnung ? 'XRechnung CII' : 'ZUGFeRD EN 16931';
        $schema = dirname(__DIR__, 2) . '/resources/xsd/' . ($xrechnung
            ? 'xrechnung/CrossIndustryInvoice_100pD16B.xsd'
            : 'factur-x/Factur-X_1.09.2_EN16931.xsd');
        if (!is_file($schema) || !is_readable($schema)) {
            throw new RuntimeException("Cannot read $profile XSD: $schema.");
        }

        // Erneut parsen, um auch die tatsächliche Serialisierung zu prüfen.
        // Die unveränderten lokalen XSD-Dateien importieren nur lokale Schemata.
        $document = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        libxml_clear_errors();
        try {
            if (!$document->loadXML($xml, LIBXML_NONET) || !$document->schemaValidate($schema)) {
                $errors = array_map(
                    static fn (\LibXMLError $error): string => "code {$error->code}, line {$error->line}",
                    libxml_get_errors(),
                );
                throw new RuntimeException(
                    "$profile XSD validation failed for invoice $invoiceId ($schema): "
                    . ($errors ? implode('; ', $errors) : 'unknown XML error'),
                );
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    /**
     * Bettet die EN-16931-XML als factur-x.xml mit zugehöriger XMP-Erweiterung ein.
     *
     * @param Dompdf $pdf Fertig gerendertes Dokument im PDF/A-3-Modus.
     * @param string $xml Vom EN-16931-Generator erzeugtes UTF-8-XML.
     * @return string Binärer Inhalt der Hybridrechnung.
     * @throws RuntimeException Bei ungeeignetem Backend oder Dateifehler.
     * @see Dompdf::getCanvas()
     * Beispiel: Ausgabe über InvoiceFacet::generate(format: 'zugferd').
     */
    public static function embed(Dompdf $pdf, string $xml): string
    {
        $canvas = $pdf->getCanvas();
        if (!$canvas instanceof CPDF || !$pdf->getOptions()->isPdfAEnabled()) {
            throw new RuntimeException('ZUGFeRD requires the Dompdf CPDF backend in PDF/A-3 mode.');
        }
        $path = tempnam(sys_get_temp_dir(), 'lack-invoice-');
        if ($path === false) {
            throw new RuntimeException('Cannot create a temporary ZUGFeRD XML file.');
        }

        // CPDF liest die Dateidaten erst bei output(); erst danach aufräumen.
        try {
            if (file_put_contents($path, $xml) !== strlen($xml)) {
                throw new RuntimeException("Cannot write temporary ZUGFeRD XML: $path.");
            }
            $cpdf = $canvas->get_cpdf();
            $cpdf->addEmbeddedFile($path, 'factur-x.xml', 'EN 16931 invoice data', 'text/xml', [
                $cpdf->catalogId => 'Alternative',
            ]);
            $cpdf->setAdditionalXmpRdf(self::facturXMetadata());

            return $pdf->output();
        } finally {
            unlink($path);
        }
    }

    private static function facturXMetadata(): string
    {
        // PDF/A verlangt neben den Eigenschaften die Beschreibung des
        // Erweiterungsschemas. Dompdf erzeugt den PDF/A-Identifikator selbst.
        $namespace = 'urn:factur-x:pdfa:CrossIndustryDocument:invoice:1p0#';
        $properties = [
            'DocumentFileName' => 'Filename of the embedded invoice XML',
            'DocumentType' => 'Type of the business document',
            'Version' => 'Factur-X schema version',
            'ConformanceLevel' => 'Conformance level of the invoice XML',
        ];
        $description = '';
        foreach ($properties as $name => $meaning) {
            $description .= '<rdf:li rdf:parseType="Resource"><pdfaProperty:name>' . $name
                . '</pdfaProperty:name><pdfaProperty:valueType>Text</pdfaProperty:valueType>'
                . '<pdfaProperty:category>external</pdfaProperty:category><pdfaProperty:description>'
                . $meaning . '</pdfaProperty:description></rdf:li>';
        }

        return '<rdf:Description rdf:about="" xmlns:fx="' . $namespace . '">'
            . '<fx:DocumentType>INVOICE</fx:DocumentType><fx:DocumentFileName>factur-x.xml</fx:DocumentFileName>'
            . '<fx:Version>1.0</fx:Version><fx:ConformanceLevel>EN 16931</fx:ConformanceLevel></rdf:Description>'
            . '<rdf:Description rdf:about="" xmlns:pdfaExtension="http://www.aiim.org/pdfa/ns/extension/" '
            . 'xmlns:pdfaSchema="http://www.aiim.org/pdfa/ns/schema#" '
            . 'xmlns:pdfaProperty="http://www.aiim.org/pdfa/ns/property#">'
            . '<pdfaExtension:schemas><rdf:Bag><rdf:li rdf:parseType="Resource">'
            . '<pdfaSchema:schema>Factur-X PDF/A Extension Schema</pdfaSchema:schema>'
            . '<pdfaSchema:namespaceURI>' . $namespace . '</pdfaSchema:namespaceURI>'
            . '<pdfaSchema:prefix>fx</pdfaSchema:prefix><pdfaSchema:property><rdf:Seq>'
            . $description . '</rdf:Seq></pdfaSchema:property></rdf:li></rdf:Bag></pdfaExtension:schemas></rdf:Description>';
    }
}
