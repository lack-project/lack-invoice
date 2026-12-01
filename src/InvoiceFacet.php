<?php

namespace Lack\Invoice;

use InvalidArgumentException;
use Lack\Invoice\EInvoice\EInvoiceGenerator;
use Lack\Invoice\Helper\InvoiceTotals;
use Lack\Invoice\Sheet\InvoiceSheet;
use Lack\Invoice\Type\T_Customer;
use Lack\Invoice\Type\T_Invoice;
use Lack\Invoice\Type\T_Layout;
use Phore\FileSystem\PhoreFile;

class InvoiceFacet
{
    /**
     * Verbindet die Layout-/Verkäuferkonfiguration mit Kunden und Rechnungsdaten.
     *
     * @param T_Layout $layout Stammdaten des Verkäufers und PDF-Gestaltung.
     * @param T_Customer $customer Strukturierte Empfängerdaten.
     * @param T_Invoice $invoice Rechnungsdaten inklusive Leistungspositionen.
     * @see T_Invoice
     * Beispiel: new InvoiceFacet($layout, $customer, $invoice).
     */
    public function __construct(
        public T_Layout $layout,
        public T_Customer $customer,
        public T_Invoice $invoice,
    ) {
    }

    /**
     * Erzeugt eine PDF-Rechnung, ein hybrides ZUGFeRD-PDF oder XRechnung-XML.
     *
     * @param PhoreFile|null $outFile Optionales Ausgabeziel. Bei null werden die
     *        erzeugten Daten zurückgegeben. Bei einem Ziel wird dieses ersetzt.
     * @param string $format 'pdf' (Standard), 'zugferd' (EN 16931 als PDF/A-3
     *        mit XML), 'xrechnung' (CII-XML). Die elektronischen Formate
     *        verwenden PHP DOM und die mitgelieferten lokalen XSD-Dateien;
     *        keine zusätzliche Composer-Bibliothek nötig.
     * @return string Dokumentbytes bzw. leerer String bei Dateiausgabe.
     * @throws InvalidArgumentException Bei ungültigem Format oder Pflichtdaten.
     * @throws \RuntimeException Bei Rendering- oder XML-Erzeugungsfehlern.
     * @see \Lack\Invoice\Type\T_Invoice_Item Leistungsdaten werden auf Positionsebene aufgelöst.
     * Beispiel: $pdf = $facet->generate(format: 'zugferd');
     */
    public function generate(?PhoreFile $outFile = null, string $format = 'pdf'): string
    {
        if (!in_array($format, ['pdf', 'zugferd', 'xrechnung'], true)) {
            throw new InvalidArgumentException("Unsupported invoice format: $format.");
        }
        $totals = new InvoiceTotals($this->layout, $this->customer, $this->invoice);
        $xml = $format === 'pdf' ? null : EInvoiceGenerator::generate(
            $this->layout,
            $this->customer,
            $this->invoice,
            $totals,
            $format === 'xrechnung',
        );

        // Das strukturierte XML wird nur bei ZUGFeRD an den PDF-Renderer übergeben.
        $content = $format === 'xrechnung' ? $xml : (new InvoiceSheet(
            $this->layout,
            $this->customer,
            $this->invoice,
            $totals,
        ))->render($xml);

        if ($outFile !== null) {
            $outFile->set_contents($content);
            return '';
        }

        return $content;
    }
}
