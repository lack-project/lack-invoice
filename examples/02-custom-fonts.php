<?php

use Lack\Invoice\InvoiceFacet;
use Lack\Invoice\Type\T_Customer;
use Lack\Invoice\Type\T_Invoice;
use Lack\Invoice\Type\T_Layout;

require __DIR__ . '/../vendor/autoload.php';

if ($argc < 3 || $argc > 5) {
    throw new InvalidArgumentException(
        'Usage: php examples/02-custom-fonts.php regular.ttf bold.ttf [italic.ttf [bold-italic.ttf]]',
    );
}

// Unabhängiges Beispiel mit den vorhandenen mehrseitigen Demo-Daten.
$demo = __DIR__ . '/../demo';
$layout = phore_file($demo . '/inv_layout.yml')->get_yaml(T_Layout::class);
$layout->logoUrl = $demo . '/leu-logo.png';
$customer = phore_file($demo . '/K001/customer.yml')->get_yaml(T_Customer::class);
$invoice = phore_file($demo . '/K001/X-10001.yml')->get_yaml(T_Invoice::class);

// Eigene lokale statische TTF-Dateien übergeben. Keine Installation im
// Dompdf- oder vendor-Verzeichnis erforderlich; Einbettungsrechte beachten.
$layout->fontRegular = $argv[1];
$layout->fontBold = $argv[2];
$layout->fontItalic = $argv[3] ?? null;
$layout->fontBoldItalic = $argv[4] ?? null;

// Auch Seitenzahlen, Tabellenköpfe, Summen und Anlagen nutzen die Schrift.
$output = 'example-invoice-custom-fonts.pdf';
$facet = new InvoiceFacet($layout, $customer, $invoice);
$facet->generate(phore_file($output), format: 'zugferd');

echo "Erzeugt: $output\n";
