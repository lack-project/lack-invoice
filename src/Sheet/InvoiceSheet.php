<?php

namespace Lack\Invoice\Sheet;

use DOMElement;
use Dompdf\Dompdf;
use Dompdf\Options;
use Lack\Invoice\EInvoice\EInvoiceGenerator;
use Lack\Invoice\Helper\InvoiceFonts;
use Lack\Invoice\Helper\InvoicePagination;
use Lack\Invoice\Helper\InvoiceTotals;
use Lack\Invoice\Type\T_Customer;
use Lack\Invoice\Type\T_Invoice;
use Lack\Invoice\Type\T_Layout;
use RuntimeException;

class InvoiceSheet
{
    private const BOTTOM_MARGIN_MM = 42;
    private const SIDE_MARGIN_MM = 18;

    private InvoiceTotals $totals;
    private string $logoHtml = '';

    /**
     * Erstellt den HTML-basierten Renderer für eine Rechnung oder ein Angebot.
     *
     * @param T_Layout $layout Verkäuferstammdaten und Gestaltung.
     * @param T_Customer $customer Strukturierte Empfängerdaten.
     * @param T_Invoice $invoice Dokumentdaten und Positionen.
     * @param InvoiceTotals|null $totals Gemeinsame, bereits berechnete Beträge.
     * @param bool $offer true für ein Angebot ohne Rechnungspflichtangaben.
     * @throws \InvalidArgumentException Bei fehlenden Pflichtdaten.
     * @throws RuntimeException Bei einem nicht lesbaren Logo.
     * @see \Lack\Invoice\InvoiceFacet::generate()
     * Beispiel: new InvoiceSheet($layout, $customer, $invoice).
     */
    public function __construct(
        public T_Layout $layout,
        public T_Customer $customer,
        public T_Invoice $invoice,
        ?InvoiceTotals $totals = null,
        private bool $offer = false,
    ) {
        $this->totals = $totals ?? new InvoiceTotals($layout, $customer, $invoice, $offer);
        $this->logoHtml = $this->loadLogoHtml($layout->logoUrl);
    }

    /**
     * Rendert das gesamte Dokument inklusive Überträgen und Anlagenseiten.
     *
     * @param string|null $xml Vom EInvoiceGenerator erzeugte EN-16931-XML;
     *        null für ein normales PDF. Mit XML wird PDF/A-3b aktiviert.
     * @return string Binärer PDF-Inhalt.
     * @throws RuntimeException Wenn eine unteilbare Position nicht auf eine
     *         Seite passt, die finalen Umbrüche abweichen oder eine Schrift
     *         nicht registriert werden kann.
     * @throws \InvalidArgumentException Bei ungültiger Font-Konfiguration.
     * @see InvoicePagination::paginate()
     * Beispiel: $pdf = $sheet->render();
     */
    public function render(?string $xml = null): string
    {
        if ($this->offer && $xml !== null) {
            throw new \InvalidArgumentException('E-invoices cannot be attached to offers.');
        }
        $fontConfig = new InvoiceFonts($this->layout);
        try {
            return $this->renderWithFonts($xml, $fontConfig);
        } finally {
            $fontConfig->close();
        }
    }

    private function renderWithFonts(?string $xml, InvoiceFonts $fontConfig): string
    {
        $pdfA = $xml !== null;
        $fontFamily = $fontConfig->family;

        // Jede Kandidatenseite enthält bereits den benötigten Übertrag oder Endbetrag.
        $pages = InvoicePagination::paginate($this->totals->lines, function (array $page) use ($pdfA, $fontConfig, $fontFamily): bool {
            $markers = [];
            $pdf = $this->renderPdf(
                $this->document([$page], false, $pdfA, $fontFamily),
                $pdfA,
                $markers,
                $fontConfig,
            );

            return $pdf->getCanvas()->get_page_count() === 1 && $this->pageFits($page, $markers, 1);
        });

        // Das endgültige Layout inklusive Anlagen wird erneut auf die tatsächlichen
        // Seitenzuordnungen geprüft; bei Abweichungen kein falsches PDF ausgeben.
        $markers = [];
        $pdf = $this->renderPdf(
            $this->document($pages, true, $pdfA, $fontFamily),
            $pdfA,
            $markers,
            $fontConfig,
        );
        foreach ($pages as $page) {
            if (!$this->pageFits($page, $markers, $page['number'])) {
                throw new RuntimeException("Invoice layout changed on page {$page['number']} during final rendering.");
            }
        }

        $canvas = $pdf->getCanvas();
        $canvas->add_info('Title', $this->documentTitle() . ' ' . $this->invoice->invoiceId);
        $canvas->add_info('Author', $this->layout->sellerName);
        $canvas->page_script(static function ($number, $count, $canvas, $fonts) use ($fontFamily): void {
            $font = $fonts->getFont($fontFamily, 'normal');
            $label = "Seite $number von $count";
            $width = $fonts->getTextWidth($label, $font, 8);
            $canvas->text(
                $canvas->get_width() - self::SIDE_MARGIN_MM * 72 / 25.4 - $width,
                $canvas->get_height() - 9 * 72 / 25.4,
                $label,
                $font,
                8,
                [0.35, 0.35, 0.35],
            );
        });

        return $xml === null ? $pdf->output() : EInvoiceGenerator::embed($pdf, $xml);
    }

    private function renderPdf(
        string $html,
        bool $pdfA,
        array &$markers,
        InvoiceFonts $fontConfig,
    ): Dompdf {

        $options = new Options([
            'defaultFont' => 'DejaVu Sans',
            'pdfBackend' => 'CPDF',
            'isRemoteEnabled' => false,
            'isPhpEnabled' => false,
            'isJavascriptEnabled' => false,
            'isFontSubsettingEnabled' => true,
            'isPdfAEnabled' => $pdfA,
        ]);
        $fontConfig->configure($options);
        $pdf = new Dompdf($options);
        $pdf->setPaper('A4');
        $fontConfig->register($pdf);
        $pdf->setCallbacks([
            [
                'event' => 'end_frame',
                'f' => static function ($frame, $canvas) use (&$markers): void {
                    $node = $frame->get_node();
                    if (!$node instanceof DOMElement || !$node->hasAttribute('data-lack-marker')) {
                        return;
                    }
                    $box = $frame->get_border_box();
                    $markers[$node->getAttribute('data-lack-marker')][] = [
                        'page' => $canvas->get_page_number(),
                        'fits' => $box['y'] + $box['h'] <= $canvas->get_height() - self::BOTTOM_MARGIN_MM * 72 / 25.4 + 0.1,
                    ];
                },
            ],
        ]);
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->render();

        return $pdf;
    }

    private function pageFits(array $page, array $markers, int $physicalPage): bool
    {
        $expected = ['end-' . $page['number']];
        for ($i = $page['start']; $i < $page['start'] + $page['count']; ++$i) {
            $expected[] = 'line-' . $this->totals->lines[$i]['number'];
        }
        foreach ($expected as $id) {
            $found = $markers[$id] ?? [];
            if (count($found) !== 1 || $found[0]['page'] !== $physicalPage || !$found[0]['fits']) {
                return false;
            }
        }

        return true;
    }

    private function document(array $pages, bool $withAttachments, bool $zugferd, string $fontFamily): string
    {
        // Derselbe registrierte Font muss in Messung und Endrendering gelten.
        $fontStyle = $fontFamily === 'DejaVu Sans' ? ''
            : 'body { font-family: "' . $fontFamily . '", "DejaVu Sans", sans-serif; }';
        $html = '<!doctype html><html lang="de"><head><meta charset="UTF-8"><style>'
            . self::styles() . $fontStyle . '</style></head><body>' . $this->header($zugferd) . $this->footer();

        foreach ($pages as $index => $page) {
            $html .= '<div class="' . ($index === 0 ? 'page' : 'page new-page') . '">'
                . $this->page($page) . '</div>';
        }

        // Jede Anlage beginnt auf einer neuen Seite und darf normal umbrechen.
        if ($withAttachments) {
            $attachments = $this->invoice->attachments;
            if ($this->invoice->attachment !== '') {
                array_unshift($attachments, $this->invoice->attachment);
            }
            foreach ($attachments as $text) {
                $html .= '<div class="new-page attachment"><h2>Anlage zu '
                    . self::escape($this->documentTitle() . ' ' . $this->invoice->invoiceId)
                    . ' vom ' . self::escape($this->invoice->invoiceDate) . '</h2><p>'
                    . self::multiline($text) . '</p></div>';
            }
        }

        return $html . '</body></html>';
    }

    private function page(array $page): string
    {
        $html = $page['number'] === 1 ? $this->addressAndDetails()
            : '<div class="continuation right">' . self::escape($this->documentTitle() . ' ' . $this->invoice->invoiceId)
                . '</div>';
        // Dompdf bestimmt die Spaltenbreiten anhand der Zellen, nicht anhand von colgroup.
        $html .= '<table class="positions"><thead><tr><th class="col-pos">Pos.</th>'
            . '<th class="col-description">Bezeichnung</th><th class="col-vat right">USt</th>'
            . '<th class="col-price right">Einzelpreis</th><th class="col-quantity right">Menge</th>'
            . '<th class="col-total right">Gesamt</th></tr></thead><tbody>';
        if ($page['number'] > 1) {
            $html .= $this->carryRow('Übertrag', $page['carry']);
        }
        $lines = array_slice($this->totals->lines, $page['start'], $page['count']);
        foreach ($lines as $line) {
            $html .= $this->itemRow($line);
        }
        if (!$page['final']) {
            $html .= $this->carryRow('Zwischensumme / Übertrag', $page['subtotal']);
        }
        $html .= '</tbody></table>';
        if ($page['final']) {
            $html .= $this->summary();
        }

        return $html . '<div class="page-end" data-lack-marker="end-' . $page['number'] . '">&#160;</div>';
    }

    private function itemRow(array $line): string
    {
        $item = $line['item'];
        $units = [
            'LS' => 'pausch.', 'C62' => 'Stk.', 'H87' => 'Stk.', 'HUR' => 'Std.',
            'DAY' => 'Tage', 'MON' => 'Mon.', 'ANN' => 'Jahre',
        ];
        $quantity = rtrim(rtrim(number_format($item->quantity, 2, ',', '.'), '0'), ',');
        $description = $item->desc === '' ? '' : '<div class="description">' . self::multiline($item->desc) . '</div>';

        return '<tr class="item" data-lack-marker="line-' . $line['number'] . '"><td>' . $line['number']
            . '</td><td><strong>' . self::escape($item->title) . '</strong>' . $description
            . '<div class="period">' . self::escape($line['label']) . '</div></td><td class="right">'
            . $item->vat . '%</td><td class="right">' . self::money((int) round($item->unit_price_net * 100))
            . '</td><td class="right">' . self::escape($quantity . ' ' . $units[$item->unitCode])
            . '</td><td class="right"><strong>' . self::money($line['net']) . '</strong></td></tr>';
    }

    private function carryRow(string $label, int $amount): string
    {
        return '<tr class="carry"><td colspan="5" class="right">' . self::escape($label)
            . '</td><td class="right">' . self::money($amount) . '</td></tr>';
    }

    private function summary(): string
    {
        // Zahlungshinweise links, Beträge rechts: wie bei der ursprünglichen Rechnung.
        $html = '<div class="summary"><table class="summary-layout"><tr><td class="summary-notes">';
        if (!$this->offer) {
            $cashPayment = $this->invoice->paymentMeansCode === '10';
            $paymentNotice = $cashPayment
                ? 'Bitte zahlen Sie den Rechnungsbetrag bar bis zum '
                : 'Bitte überweisen Sie den Rechnungsbetrag bis zum ';
            $notice = self::escape($paymentNotice . $this->invoice->getDueDateRaw() . '.');
            $html .= '<p>' . ($cashPayment ? $notice : '<strong>' . $notice . '</strong>') . '</p>';
        }
        if ($this->invoice->notice !== null) {
            $html .= '<p>' . self::multiline($this->invoice->notice) . '</p>';
        }
        if (!$this->offer && $this->invoice->paymentTerms !== null) {
            $html .= '<p>' . self::multiline($this->invoice->paymentTerms) . '</p>';
        }

        // Die Summen verwenden weiterhin ausschließlich die zentrale Cent-Berechnung.
        $html .= '</td><td class="summary-amounts"><table class="totals"><tr>'
            . '<td class="total-label">Summe Netto</td><td class="total-value right">'
            . self::money($this->totals->net) . ' EUR</td></tr>';
        foreach ($this->totals->taxGroups as $rate => $group) {
            $html .= '<tr><td>zzgl. ' . $rate . '% USt.</td><td class="right">' . self::money($group['tax']) . ' EUR</td></tr>';
        }
        $html .= '<tr class="grand-total"><td>' . ($this->offer ? 'Summe' : 'Rechnungsbetrag')
            . '</td><td class="right">' . self::money($this->totals->gross)
            . ' EUR</td></tr></table></td></tr></table>';

        // Die bisherige optionale Hinweisbox bleibt unterhalb des Summenblocks erhalten.
        if (!$this->offer && $this->layout->exclamationText !== null) {
            $html .= '<div class="exclamation">' . self::multiline($this->layout->exclamationText) . '</div>';
        }

        return $html . '</div>';
    }

    private function addressAndDetails(): string
    {
        $sender = $this->layout->windowAddress !== '' ? $this->layout->windowAddress
            : $this->layout->sellerName . ' · ' . $this->layout->sellerStreet
                . ' · ' . $this->layout->sellerZip . ' ' . $this->layout->sellerCity;
        $address = [$this->customer->name, $this->customer->addressExtra, $this->customer->street,
            $this->customer->zip . ' ' . $this->customer->city, 'Deutschland'];
        $details = [
            'Kunden-Id:' => $this->customer->customerId,
            'Kdn. Referenz:' => $this->invoice->refNo ?? $this->customer->buyerReference,
            'Datum:' => $this->invoice->invoiceDate,
        ];
        if (!$this->offer) {
            $details['Kdn. USt-IdNr.:'] = $this->customer->vatNumber;
            $details['Zahlart:'] = InvoiceTotals::paymentLabel($this->invoice);
            $details['Zahlungsziel:'] = $this->invoice->getDueDate();
        }

        $html = '<table class="document-details"><tr><td class="address"><div class="sender">'
            . self::escape($sender) . '</div>' . self::multiline(implode("\n", array_filter($address)))
            . '</td><td class="details"><table class="details-table">';

        // Die Dokumentnummer bleibt auf der ersten Seite der zentrale Bezugspunkt.
        $html .= '<tr class="document-number"><td class="detail-label">'
            . ($this->offer ? 'AngebotsNr:' : 'RechnungsNr:') . '</td><td class="detail-value"><strong>'
            . self::escape($this->invoice->invoiceId) . '</strong></td></tr>';
        if (!$this->offer) {
            $html .= '<tr class="payment-reference"><td colspan="2">Bitte bei Zahlungen oder Rückfragen immer angeben.</td></tr>';
        }
        foreach ($details as $label => $value) {
            if ($value !== null && $value !== '') {
                $html .= '<tr><td>' . self::escape($label) . '</td><td><strong>' . self::escape($value) . '</strong></td></tr>';
            }
        }

        return $html . '</table></td></tr></table>';
    }

    private function documentTitle(): string
    {
        if ($this->offer) {
            return 'Angebot';
        }
        return $this->invoice->invoiceTypeCode === '386' ? 'Vorauszahlungsrechnung' : 'Rechnung';
    }

    private function header(bool $zugferd): string
    {
        $logo = $this->logoHtml === '' ? '<strong>' . self::escape($this->layout->sellerName) . '</strong>'
            : $this->logoHtml;

        return '<div class="page-header"><table><tr><td class="header-logo">' . $logo
            . '</td><td class="header-title">' . self::escape($this->documentTitle())
            . ($zugferd ? '<div class="einvoice-label">E-Rechnung · ZUGFeRD / EN 16931</div>' : '')
            . '</td></tr></table></div>';
    }

    private function footer(): string
    {
        $columns = [
            [$this->layout->sellerName, $this->layout->sellerStreet,
                $this->layout->sellerZip . ' ' . $this->layout->sellerCity, $this->layout->sellerPhone,
                $this->layout->footer1],
            [$this->layout->sellerVatNumber ? 'USt-IdNr.: ' . $this->layout->sellerVatNumber : null,
                $this->layout->sellerTaxNumber ? 'Steuernr.: ' . $this->layout->sellerTaxNumber : null,
                $this->layout->sellerEmail, $this->layout->footer2],
            [$this->layout->footer3, $this->layout->bankAccountHolder,
                $this->layout->iban ? 'IBAN: ' . $this->layout->iban : null,
                $this->layout->bic ? 'BIC: ' . $this->layout->bic : null],
        ];
        $classes = ['footer-left', 'footer-center', 'footer-right'];
        $html = '<div class="page-footer"><table><tr>';
        foreach ($columns as $index => $column) {
            $html .= '<td class="' . $classes[$index] . '">'
                . self::multiline(implode("\n", array_filter($column))) . '</td>';
        }

        return $html . '</tr></table></div>';
    }

    private function loadLogoHtml(string $path): string
    {
        if ($path === '') {
            return '';
        }
        $resolved = str_contains($path, '://') ? false : realpath($path);
        if ($resolved === false || !is_file($resolved) || !is_readable($resolved)) {
            throw new RuntimeException("Cannot read local invoice logo: $path.");
        }
        $image = @getimagesize($resolved);
        if (!$image || !in_array($image['mime'], ['image/png', 'image/jpeg', 'image/gif'], true)) {
            throw new RuntimeException("Unsupported invoice logo format: $path.");
        }
        $bytes = file_get_contents($resolved);
        if ($bytes === false) {
            throw new RuntimeException("Cannot read invoice logo contents: $path.");
        }

        // Explizite physische Maße statt ausschließlich max-width/max-height;
        // das Seitenverhältnis des Original-Logos bleibt dabei erhalten.
        $width = min(30.0, 12.0 * $image[0] / $image[1]);
        $height = $width * $image[1] / $image[0];
        $size = sprintf('width:%.3Fmm;height:%.3Fmm', $width, $height);

        return '<img src="data:' . $image['mime'] . ';base64,' . base64_encode($bytes)
            . '" alt="" style="' . $size . '">';
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private static function multiline(string $value): string
    {
        return nl2br(self::escape($value), false);
    }

    private static function money(int $cents): string
    {
        return number_format($cents / 100, 2, ',', '.');
    }

    private static function styles(): string
    {
        return <<<'CSS'
@page { size: A4; margin: 30mm 18mm 42mm 18mm; }
/* Nicht html zurücksetzen: Dompdf übernimmt @page in den Style des Root-Frames. */
body { margin: 0; padding: 0; font-family: "DejaVu Sans", sans-serif; font-size: 10pt; color: #222; }
table { width: 100%; border-collapse: collapse; table-layout: fixed; }
.page-header { position: fixed; top: -20mm; left: 0; right: 0; height: 15mm; font-size: 9pt; }
.page-header td { vertical-align: top; }
.header-logo { width: 55%; }
.header-logo img { position: relative; left: -5mm; }
.header-title { width: 45%; padding-left: 4mm; font-size: 32pt; line-height: 1.1; font-weight: normal; word-wrap: break-word; }
.einvoice-label { font-size: 7pt; font-weight: normal; color: #777; line-height: 1.2; margin-top: 0.5mm; }
.page-footer { position: fixed; bottom: -29mm; left: 0; right: 0; height: 24mm; border-top: 0.25mm solid #777; padding-top: 2mm; font-size: 7.5pt; }
.page-footer td { width: 33.33%; vertical-align: top; word-wrap: break-word; padding: 0 1mm; }
.page-footer .footer-left { text-align: left; padding-left: 0; }
.page-footer .footer-center { text-align: center; }
.page-footer .footer-right { text-align: right; padding-right: 0; }
.right { text-align: right; }
.new-page { page-break-before: always; }
.continuation { font-size: 9pt; margin-bottom: 3mm; }
.document-details { margin: 8mm 0 10mm; }
.address { vertical-align: top; width: 55%; padding-top: 12mm; font-size: 11pt; font-weight: bold; }
.sender { font-size: 7pt; font-style: italic; font-weight: normal; margin-bottom: 3mm; }
.details { vertical-align: top; width: 45%; height: 50mm; padding-left: 4mm; font-size: 9pt; }
.details-table td { vertical-align: top; padding: 1mm 0.8mm; word-wrap: break-word; }
.details-table .detail-label { width: 44%; }
.details-table .detail-value { width: 56%; }
.document-number td { background: #e6e6e6; font-weight: bold; vertical-align: middle; padding-top: 2mm; }
.document-number strong { font-size: 12pt; }
.payment-reference td { background: #e6e6e6; font-size: 8pt; padding-bottom: 2mm; }
h2 { font-size: 14pt; margin-top: 0; }
.positions thead { display: table-header-group; }
.positions th { font-size: 8.5pt; text-align: left; border-bottom: 0.25mm solid #555; padding: 1.5mm 0.6mm; }
.positions th.right { text-align: right; }
.positions .col-pos { width: 5%; }
.positions .col-description { width: 49%; }
.positions .col-vat { width: 7%; }
.positions .col-price { width: 14%; }
.positions .col-quantity { width: 11%; }
.positions .col-total { width: 14%; }
.positions td { vertical-align: top; font-size: 9pt; word-wrap: break-word; padding: 2.5mm 0.6mm; }
.positions .item { page-break-inside: avoid; border-bottom: 0.15mm solid #ddd; }
.positions strong { font-size: 11pt; }
.positions td.right strong { font-size: 9pt; }
.description { font-size: 10pt; font-weight: normal; margin-top: 0.6mm; }
.period { font-size: 8pt; color: #666; margin-top: 0.6mm; }
.carry td { border-top: 0.25mm solid #555; border-bottom: 0.25mm solid #555; font-style: italic; }
.summary { margin-top: 4mm; }
.summary-notes { width: 52%; vertical-align: bottom; padding-right: 4mm; font-size: 9pt; }
.summary-amounts { width: 48%; vertical-align: bottom; }
.totals { page-break-inside: avoid; border-top: 0.25mm solid #777; }
.totals td { padding: 1.2mm 0.8mm; font-size: 10pt; }
.totals .total-label { width: 53%; }
.totals .total-value { width: 47%; }
.grand-total td { background: #e6e6e6; font-weight: bold; font-size: 10.5pt; border-top: 0.25mm solid #555; padding-top: 2mm; padding-bottom: 2mm; }
.summary p { margin: 2mm 0 0; word-wrap: break-word; }
.exclamation { border: 0.25mm solid #888; background: #eee; padding: 2mm; margin: 5mm 8mm 0; font-weight: bold; text-align: center; }
.attachment { padding-top: 5mm; }
.attachment p { word-wrap: break-word; }
.page-end { font-size: 1pt; height: 1pt; line-height: 1pt; margin: 0; padding: 0; }
CSS;
    }
}
