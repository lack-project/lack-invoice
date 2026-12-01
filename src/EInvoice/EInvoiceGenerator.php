<?php

namespace Lack\Invoice\EInvoice;

use Dompdf\Adapter\CPDF;
use Dompdf\Dompdf;
use horstoeko\invoicesuite\InvoiceSuiteDocumentBuilder;
use horstoeko\invoicesuite\InvoiceSuiteSettings;
use horstoeko\invoicesuite\validators\InvoiceSuiteXsdDocumentValidator;
use Lack\Invoice\Helper\InvoiceTotals;
use Lack\Invoice\Type\T_Customer;
use Lack\Invoice\Type\T_Invoice;
use Lack\Invoice\Type\T_Layout;
use RuntimeException;

/** @internal Erzeugt und verpackt die XML aus denselben Daten wie die PDF-Rechnung. */
final class EInvoiceGenerator
{
    /**
     * Erzeugt CII im EN-16931- oder XRechnung-Profil und prüft das XML per XSD.
     *
     * @param T_Layout $layout Verkäuferdaten.
     * @param T_Customer $customer Käuferdaten.
     * @param T_Invoice $invoice Rechnungsdaten.
     * @param InvoiceTotals $totals Aufgelöste Beträge und Leistungszeiträume.
     * @param bool $xrechnung true für XRechnung 3.0, sonst ZUGFeRD EN 16931.
     * @return string UTF-8-XML.
     * @throws RuntimeException Bei fehlendem Zusatzpaket oder XML-Fehler.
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
        if (!class_exists(InvoiceSuiteDocumentBuilder::class)) {
            throw new RuntimeException('Electronic invoices require composer require horstoeko/invoicesuite:0.0.49.');
        }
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

        // Externe Änderungen der globalen Betragsgenauigkeit dürfen die
        // Rundung zwischen XML und PDF nicht verändern.
        $amountDecimals = InvoiceSuiteSettings::getAmountDecimals();
        $quantityDecimals = InvoiceSuiteSettings::getQuantityDecimals();
        $percentDecimals = InvoiceSuiteSettings::getPercentDecimals();
        InvoiceSuiteSettings::setAmountDecimals(2);
        InvoiceSuiteSettings::setQuantityDecimals(2);
        InvoiceSuiteSettings::setPercentDecimals(2);
        try {
            $builder = self::build($layout, $customer, $invoice, $totals, $xrechnung);
            $xml = $builder->getContent();
            if ($xml === '' || $builder->hasErrorMessagesInMessageBag()) {
                throw new RuntimeException('InvoiceSuite could not generate a complete electronic invoice.');
            }

            // Das lokale XSD prüft Struktur und Datentypen; Schematron und
            // PDF/A müssen zusätzlich in der Abnahme geprüft werden.
            $validator = InvoiceSuiteXsdDocumentValidator::createFromContent($xml);
            $validator->validate();
            if ($validator->hasErrorMessagesInMessageBag() || $validator->hasInternalErrorMessagesInMessageBag()) {
                throw new RuntimeException(
                    'InvoiceSuite XSD validation failed for ' . ($xrechnung ? 'XRechnung' : 'ZUGFeRD')
                    . ' (' . $validator->countErrorMessagesInMessageBag() . ' schema errors, '
                    . $validator->countInternalErrorMessagesInMessageBag() . ' internal errors).',
                );
            }
            return $xml;
        } finally {
            InvoiceSuiteSettings::setAmountDecimals($amountDecimals);
            InvoiceSuiteSettings::setQuantityDecimals($quantityDecimals);
            InvoiceSuiteSettings::setPercentDecimals($percentDecimals);
        }
    }

    private static function build(
        T_Layout $layout,
        T_Customer $customer,
        T_Invoice $invoice,
        InvoiceTotals $totals,
        bool $xrechnung,
    ): InvoiceSuiteDocumentBuilder {
        $builder = InvoiceSuiteDocumentBuilder::createByProviderUniqueId($xrechnung ? 'xrechnungcii' : 'zffxcomfort');
        $builder->setDocumentNo($invoice->invoiceId);
        $builder->setDocumentType($invoice->invoiceTypeCode);
        $builder->setDocumentDate($totals->issueDate);
        $builder->setDocumentCurrency($invoice->currency);
        $reference = $invoice->refNo ?? $customer->buyerReference;
        if ($reference !== null && $reference !== '') {
            $builder->setDocumentBuyerReference($reference);
        }
        $notes = array_filter([$invoice->notice, $layout->exclamationText]);
        if ($notes) {
            $builder->addDocumentNote(implode("\n", $notes));
        }

        // Leistungsdaten und Nettosummen stammen aus dem gleichen Snapshot
        // wie die sichtbaren Tabellenzeilen.
        foreach ($totals->lines as $line) {
            $item = $line['item'];
            $builder->addDocumentPosition((string) $line['number']);
            $description = trim($item->desc . "\n" . $line['label']);
            $builder->setDocumentPositionProductDetails(
                newProductName: $item->title,
                newProductDescription: $description,
            );
            $builder->setDocumentPositionNetPrice($item->unit_price_net);
            $builder->setDocumentPositionQuantities($item->quantity, $item->unitCode);
            $builder->setDocumentPositionTax(
                newTaxCategory: $item->vatCategory,
                newTaxType: 'VAT',
                newTaxPercent: $item->vat,
            );
            $builder->setDocumentPositionBillingPeriod($line['period']['start'], $line['period']['end']);
            $builder->setDocumentPositionSummation($line['net'] / 100);
        }

        self::parties($builder, $layout, $customer);
        self::settlement($builder, $layout, $invoice, $totals);

        return $builder;
    }

    private static function parties(
        InvoiceSuiteDocumentBuilder $builder,
        T_Layout $layout,
        T_Customer $customer,
    ): void {
        $builder->setDocumentSellerName($layout->sellerName);
        $builder->setDocumentSellerAddress(
            newAddressLine1: $layout->sellerStreet,
            newPostcode: $layout->sellerZip,
            newCity: $layout->sellerCity,
            newCountryId: $layout->sellerCountry,
        );
        if ($layout->sellerVatNumber !== null) {
            $builder->addDocumentSellerTaxRegistration('VA', $layout->sellerVatNumber);
        }
        if ($layout->sellerTaxNumber !== null) {
            $builder->addDocumentSellerTaxRegistration('FC', $layout->sellerTaxNumber);
        }
        if ($layout->sellerEmail !== null) {
            $builder->setDocumentSellerCommunication('EM', $layout->sellerEmail);
        }
        if ($layout->sellerContact !== null || $layout->sellerPhone !== null || $layout->sellerEmail !== null) {
            $builder->setDocumentSellerContact(
                newPersonName: $layout->sellerContact,
                newPhoneNumber: $layout->sellerPhone,
                newEmailAddress: $layout->sellerEmail,
            );
        }

        $builder->setDocumentBuyerName($customer->name);
        if ($customer->customerId !== null) {
            $builder->setDocumentBuyerId($customer->customerId);
        }
        $builder->setDocumentBuyerAddress(
            newAddressLine1: $customer->street,
            newAddressLine2: $customer->addressExtra,
            newPostcode: $customer->zip,
            newCity: $customer->city,
            newCountryId: $customer->country,
        );
        if ($customer->email !== null) {
            $builder->setDocumentBuyerCommunication('EM', $customer->email);
        }
        if ($customer->vatNumber !== null) {
            $builder->addDocumentBuyerTaxRegistration('VA', $customer->vatNumber);
        }
    }

    private static function settlement(
        InvoiceSuiteDocumentBuilder $builder,
        T_Layout $layout,
        T_Invoice $invoice,
        InvoiceTotals $totals,
    ): void {
        // Steueraufschlüsselung und Zahlbetrag werden nicht im XML neu berechnet.
        foreach ($totals->taxGroups as $rate => $group) {
            $builder->addDocumentTax(
                newTaxCategory: 'S',
                newTaxType: 'VAT',
                newBasisAmount: $group['net'] / 100,
                newTaxAmount: $group['tax'] / 100,
                newTaxPercent: $rate,
            );
        }
        $bankTransfer = $invoice->paymentMeansCode !== '10';
        $builder->setDocumentPaymentMean(
            newTypeCode: $invoice->paymentMeansCode,
            newName: InvoiceTotals::paymentLabel($invoice),
            newPayeeIban: $bankTransfer ? $layout->iban : null,
            newPayeeAccountName: $bankTransfer ? ($layout->bankAccountHolder ?? $layout->sellerName) : null,
            newPayeeBic: $bankTransfer ? $layout->bic : null,
        );
        $builder->setDocumentPaymentCreditorReferenceID($invoice->invoiceId);
        $builder->addDocumentPaymentTerm($invoice->paymentTerms, $totals->dueDate);
        $builder->setDocumentSummation(
            newNetAmount: $totals->net / 100,
            newChargeTotalAmount: 0.0,
            newDiscountTotalAmount: 0.0,
            newTaxBasisAmount: $totals->net / 100,
            newTaxTotalAmount: $totals->tax / 100,
            newGrossAmount: $totals->gross / 100,
            newDueAmount: $totals->gross / 100,
            newPrepaidAmount: 0.0,
        );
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
