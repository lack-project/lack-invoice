<?php

use Lack\Invoice\InvoiceFacet;
use Lack\Invoice\Type\T_Customer;
use Lack\Invoice\Type\T_Invoice;
use Lack\Invoice\Type\T_Invoice_Item;
use Lack\Invoice\Type\T_Layout;

require __DIR__ . '/../vendor/autoload.php';

// Fiktive Stammdaten aus dem Demo laden. In der Anwendung durch echte ersetzen.
$demo = __DIR__ . '/../demo';
$layout = phore_file($demo . '/inv_layout.yml')->get_yaml(T_Layout::class);
$layout->logoUrl = $demo . '/leu-logo.png';
$customer = phore_file($demo . '/K001/customer.yml')->get_yaml(T_Customer::class);

// Die Rechnung kann direkt über die typisierten Datenobjekte aufgebaut werden.
$invoice = new T_Invoice();
$invoice->invoiceId = 'EXAMPLE-001';
$invoice->invoiceDate = '01.12.2026';
$invoice->dueDate = '+14 days';
$invoice->notice = 'Vielen Dank für die Zusammenarbeit.';

$setup = new T_Invoice_Item();
$setup->title = 'Einrichtung Google Ads';
$setup->desc = 'Einmalige Einrichtung der Kampagne';
$setup->unit_price_net = 450.00;
$setup->deliveryDate = '15.11.2026';

$hosting = new T_Invoice_Item();
$hosting->title = 'Website-Hosting Jahrespauschale';
$hosting->desc = 'Managed Hosting inklusive Backup und SSL.';
$hosting->unit_price_net = 240.00;
$hosting->periodStart = '01.2027';
$hosting->periodEnd = '12.2027';

$invoice->items = [$setup, $hosting];

// PDF oder XML direkt schreiben; die drei Varianten nutzen dieselben Rechnungsdaten.
$format = $argv[1] ?? 'zugferd';
if (!in_array($format, ['zugferd', 'pdf', 'xrechnung'], true)) {
    throw new InvalidArgumentException('Usage: php examples/01-generate-invoice.php [zugferd|pdf|xrechnung]');
}
$extension = $format === 'xrechnung' ? '.xml' : '.pdf';
$output = 'example-invoice-' . $format . $extension;
$facet = new InvoiceFacet($layout, $customer, $invoice);
$facet->generate(phore_file($output), format: $format);

// Erwartet: 690,00 EUR netto + 131,10 EUR USt. = 821,10 EUR.
echo "Erzeugt: $output\n";
