<?php

namespace Lack\Invoice;

use Lack\Invoice\Sheet\InvoiceSheet;
use Lack\Invoice\Type\T_Customer;
use Lack\Invoice\Type\T_Invoice;
use Lack\Invoice\Type\T_Layout;
use Phore\FileSystem\PhoreFile;

class OfferFacet
{
    /**
     * Erstellt ein Angebot mit denselben Layout- und Positionsdaten wie Rechnungen.
     *
     * @param T_Layout $layout Stammdaten des Anbieters.
     * @param T_Customer $customer Angebotsempfänger.
     * @param T_Invoice $invoice Angebotsnummer, Datum und Leistungen.
     * @see InvoiceFacet
     * Beispiel: new OfferFacet($layout, $customer, $invoice).
     */
    public function __construct(
        public T_Layout $layout,
        public T_Customer $customer,
        public T_Invoice $invoice,
    ) {
    }

    /**
     * Rendert ein Angebot als PDF inklusive Überträgen und Anlagenseiten.
     *
     * @param PhoreFile|null $outFile Optionales Ziel (wird ersetzt).
     * @return string Binäre PDF-Daten oder leerer String bei Dateiausgabe.
     * @throws \InvalidArgumentException Bei ungültigen Stammdaten.
     * @throws \RuntimeException Wenn Inhalte nicht auf eine Seite passen.
     * @see InvoiceSheet::render()
     * Beispiel: $pdf = $offer->generate();
     */
    public function generate(?PhoreFile $outFile = null): string
    {
        $content = (new InvoiceSheet(
            $this->layout,
            $this->customer,
            $this->invoice,
            offer: true,
        ))->render();

        if ($outFile !== null) {
            $outFile->set_contents($content);
            return '';
        }

        return $content;
    }
}
