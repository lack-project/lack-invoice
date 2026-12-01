<?php

namespace Lack\Invoice\Sheet;

use DOMElement;
use Dompdf\Dompdf;
use Dompdf\Options;
use Lack\Invoice\EInvoice\EInvoiceGenerator;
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
    private string $logo = '';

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
        $this->logo = $this->loadLogo($layout->logoUrl);
    }

    /**
     * Rendert das gesamte Dokument inklusive Überträgen und Anlagenseiten.
     *
     * @param string|null $xml Vom EInvoiceGenerator erzeugte EN-16931-XML;
     *        null für ein normales PDF. Mit XML wird PDF/A-3b aktiviert.
     * @return string Binärer PDF-Inhalt.
     * @throws RuntimeException Wenn eine unteilbare Position nicht auf eine
     *         Seite passt oder die finalen Umbrüche vom ermittelten Layout abweichen.
     * @see InvoicePagination::paginate()
     * Beispiel: $pdf = $sheet->render();
     */
    public function render(?string $xml = null): string
    {
        if ($this->offer && $xml !== null) {
            throw new \InvalidArgumentException('E-invoices cannot be attached to offers.');
        }
        $pdfA = $xml !== null;

        // Jede Kandidatenseite enthält bereits den benötigten Übertrag oder Endbetrag.
        $pages = InvoicePagination::paginate($this->totals->lines, function (array $page) use ($pdfA): bool {
            $markers = [];
            $pdf = $this->renderPdf($this->document([$page], false), $pdfA, $markers);

            return $pdf->getCanvas()->get_page_count() === 1 && $this->pageFits($page, $markers, 1);
        });

        // Das endgültige Layout inklusive Anlagen wird erneut auf die tatsächlichen
        // Seitenzuordnungen geprüft; bei Abweichungen kein falsches PDF ausgeben.
        $markers = [];
        $pdf = $this->renderPdf($this->document($pages, true), $pdfA, $markers);
        foreach ($pages as $page) {
            if (!$this->pageFits($page, $markers, $page['number'])) {
                throw new RuntimeException("Invoice layout changed on page {$page['number']} during final rendering.");
            }
        }

        $canvas = $pdf->getCanvas();
        $canvas->add_info('Title', $this->documentTitle() . ' ' . $this->invoice->invoiceId);
        $canvas->add_info('Author', $this->layout->sellerName);
        $canvas->page_script(static function ($number, $count, $canvas, $fonts): void {
            $font = $fonts->getFont('DejaVu Sans', 'normal');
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

    private function renderPdf(string $html, bool $pdfA, array &$markers): Dompdf
    {
        $options = new Options([
            'defaultFont' => 'DejaVu Sans',
            'pdfBackend' => 'CPDF',
            'isRemoteEnabled' => false,
            'isPhpEnabled' => false,
            'isJavascriptEnabled' => false,
            'isFontSubsettingEnabled' => true,
            'isPdfAEnabled' => $pdfA,
        ]);
        $pdf = new Dompdf($options);
        $pdf->setPaper('A4');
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

    private function document(array $pages, bool $withAttachments): string
    {
        $html = '<!doctype html><html lang="de"><head><meta charset="UTF-8"><style>'
            . self::styles() . '</style></head><body>' . $this->header() . $this->footer();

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
        $html = $page['number'] === 1 ? $this->addressAndDetails() : '';
        $html .= '<table class="positions"><colgroup><col style="width:6%"><col style="width:44%">'
            . '<col style="width:8%"><col style="width:14%"><col style="width:12%">'
            . '<col style="width:16%"></colgroup><thead><tr><th>Pos.</th><th>Bezeichnung</th>'
            . '<th class="right">USt</th><th class="right">Einzelpreis</th><th class="right">Menge</th>'
            . '<th class="right">Gesamt</th></tr></thead><tbody>';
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
        $html = '<div class="summary"><table class="totals"><tr><td>Summe Netto</td><td class="right">'
            . self::money($this->totals->net) . ' EUR</td></tr>';
        foreach ($this->totals->taxGroups as $rate => $group) {
            $html .= '<tr><td>zzgl. ' . $rate . '% USt.</td><td class="right">' . self::money($group['tax']) . ' EUR</td></tr>';
        }
        $html .= '<tr class="grand-total"><td>' . ($this->offer ? 'Summe' : 'Rechnungsbetrag')
            . '</td><td class="right">' . self::money($this->totals->gross) . ' EUR</td></tr></table>';

        if ($this->invoice->notice !== null) {
            $html .= '<p>' . self::multiline($this->invoice->notice) . '</p>';
        }
        if (!$this->offer && $this->invoice->paymentTerms !== null) {
            $html .= '<p>' . self::multiline($this->invoice->paymentTerms) . '</p>';
        }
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
            ($this->offer ? 'AngebotsNr:' : 'RechnungsNr:') => $this->invoice->invoiceId,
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
            . '</td><td class="details"><h1>' . self::escape($this->documentTitle()) . '</h1><table>';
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

    private function header(): string
    {
        $logo = $this->logo === '' ? '<strong>' . self::escape($this->layout->sellerName) . '</strong>'
            : '<img src="' . $this->logo . '" alt="" style="max-width:45mm;max-height:14mm">';
        return '<header><table><tr><td>' . $logo . '</td><td class="right">'
            . self::escape($this->documentTitle() . ' ' . $this->invoice->invoiceId) . '</td></tr></table></header>';
    }

    private function footer(): string
    {
        $columns = [
            [$this->layout->sellerName, $this->layout->sellerStreet,
                $this->layout->sellerZip . ' ' . $this->layout->sellerCity, $this->layout->footer1],
            [$this->layout->sellerVatNumber ? 'USt-IdNr.: ' . $this->layout->sellerVatNumber : null,
                $this->layout->sellerTaxNumber ? 'Steuernr.: ' . $this->layout->sellerTaxNumber : null,
                $this->layout->sellerEmail, $this->layout->sellerPhone, $this->layout->footer2],
            [$this->layout->bankAccountHolder, $this->layout->iban ? 'IBAN: ' . $this->layout->iban : null,
                $this->layout->bic ? 'BIC: ' . $this->layout->bic : null, $this->layout->footer3],
        ];
        $html = '<footer><table><tr>';
        foreach ($columns as $column) {
            $html .= '<td>' . self::multiline(implode("\n", array_filter($column))) . '</td>';
        }

        return $html . '</tr></table></footer>';
    }

    private function loadLogo(string $path): string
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

        return 'data:' . $image['mime'] . ';base64,' . base64_encode($bytes);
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
@page { size: A4; margin: 28mm 18mm 42mm; }
html, body { margin: 0; padding: 0; font-family: "DejaVu Sans", sans-serif; font-size: 10pt; color: #222; }
header { position: fixed; top: -23mm; height: 17mm; left: 0; right: 0; font-size: 9pt; }
footer { position: fixed; bottom: -34mm; height: 29mm; left: 0; right: 0; border-top: 0.25mm solid #777; font-size: 7.5pt; padding-top: 2mm; }
table { width: 100%; border-collapse: collapse; table-layout: fixed; }
header td, footer td { vertical-align: top; }
footer td { width: 33.33%; word-wrap: break-word; padding-right: 1.5mm; }
.right { text-align: right; }
.new-page { page-break-before: always; }
.document-details { margin: 10mm 0 7mm; }
.address { vertical-align: top; width: 50%; padding-top: 8mm; font-size: 11pt; }
.sender { font-size: 7pt; font-style: italic; margin-bottom: 3mm; }
.details { vertical-align: top; padding-left: 4mm; font-size: 9pt; }
.details td { padding: 1mm 0; width: 50%; word-wrap: break-word; }
h1 { margin: 0 0 4mm; font-size: 20pt; line-height: 1.1; word-wrap: break-word; }
h2 { font-size: 14pt; margin-top: 0; }
.positions thead { display: table-header-group; }
.positions th { font-size: 8.5pt; text-align: left; border-bottom: 0.25mm solid #555; padding: 1.5mm 0.6mm; }
.positions th.right { text-align: right; }
.positions td { vertical-align: top; font-size: 9pt; word-wrap: break-word; padding: 2mm 0.6mm; }
.positions .item { page-break-inside: avoid; border-bottom: 0.15mm solid #ddd; }
.positions strong { font-size: 11pt; }
.positions td.right strong { font-size: 9pt; }
.description { font-size: 10pt; font-weight: normal; margin-top: 0.6mm; }
.period { font-size: 8pt; color: #666; margin-top: 0.6mm; }
.carry td { border-top: 0.25mm solid #555; border-bottom: 0.25mm solid #555; font-style: italic; }
.summary { margin-top: 3mm; }
.totals { width: 58%; margin-left: 42%; page-break-inside: avoid; }
.totals td { padding: 1.5mm; font-size: 10pt; }
.grand-total td { background: #e6e6e6; font-weight: bold; border-top: 0.25mm solid #555; }
.summary p { margin: 3mm 0 0; word-wrap: break-word; }
.exclamation { border: 0.25mm solid #888; background: #eee; padding: 2mm; margin-top: 4mm; font-weight: bold; text-align: center; }
.attachment p { word-wrap: break-word; }
.page-end { font-size: 1pt; height: 1pt; line-height: 1pt; margin: 0; padding: 0; }
CSS;
    }
}
