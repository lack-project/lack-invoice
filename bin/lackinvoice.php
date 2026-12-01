#!/usr/bin/php
<?php

namespace App;

use Lack\Invoice\InvoiceFacet;
use Lack\Invoice\Type\T_Customer;
use Lack\Invoice\Type\T_Invoice;
use Lack\Invoice\Type\T_Layout;

if (file_exists(__DIR__ . '/../vendor/autoload.php')) {
    require __DIR__ . '/../vendor/autoload.php';
} else {
    require __DIR__ . '/../../../autoload.php';
}

if ($argc < 2 || $argc > 3 || ($argc === 3 && !preg_match('/^--format=(pdf|zugferd|xrechnung)$/D', $argv[2]))) {
    fwrite(STDERR, "Usage: lackinvoice.php <invoice.yml> [--format=zugferd|pdf|xrechnung] (default: zugferd)\n");
    exit(2);
}
$format = $argc === 3 ? substr($argv[2], strlen('--format=')) : 'zugferd';
$layout = phore_file('./inv_layout.yml')->get_yaml(T_Layout::class);

$invoiceFile = phore_file($argv[1]);
$outPath = $invoiceFile->getDirname()->asDirectory();
$customer = $invoiceFile->getDirname()->withSubPath('customer.yml')->asFile()->get_yaml(T_Customer::class);
$invoice = $invoiceFile->get_yaml(T_Invoice::class);

// Die Ausgabe bleibt neben der Rechnungsdefinition; die Endung folgt dem Format.
if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]*$/D', $invoice->invoiceId)) {
    throw new \InvalidArgumentException('invoiceId must be a safe filename for CLI output.');
}
$extension = $format === 'xrechnung' ? '.xml' : '.pdf';
$facet = new InvoiceFacet($layout, $customer, $invoice);
$facet->generate($outPath->withFileName($invoice->invoiceId . $extension), $format);
