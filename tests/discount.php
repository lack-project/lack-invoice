<?php

use Lack\Invoice\EInvoice\EInvoiceGenerator;
use Lack\Invoice\Helper\InvoiceTotals;
use Lack\Invoice\Type\T_Customer;
use Lack\Invoice\Type\T_Invoice;
use Lack\Invoice\Type\T_Invoice_Item;
use Lack\Invoice\Type\T_Layout;

require __DIR__ . '/../vendor/autoload.php';

$demo = __DIR__ . '/../demo';
$layout = phore_file($demo . '/inv_layout.yml')->get_yaml(T_Layout::class);
$customer = phore_file($demo . '/K001/customer.yml')->get_yaml(T_Customer::class);

$invoice = new T_Invoice();
$invoice->invoiceId = 'TEST-DISCOUNT';
$invoice->invoiceDate = '01.12.2026';
$invoice->dueDate = '+14 days';

$service = new T_Invoice_Item();
$service->title = 'Website-Betreuung';
$service->unit_price_net = 100.00;
$discount = new T_Invoice_Item();
$discount->title = 'Preisnachlass';
$discount->unit_price_net = 10.00;
$discount->quantity = -1;
$invoice->items = [$service, $discount];

$totals = new InvoiceTotals($layout, $customer, $invoice);
if ($totals->lines[1]['net'] !== -1000 || $totals->net !== 9000
    || $totals->tax !== 1710 || $totals->gross !== 10710) {
    throw new RuntimeException('Unexpected totals for negative quantity.');
}

// Beide CII-Profile müssen die Originalvorzeichen und Positionssumme enthalten.
foreach ([false, true] as $xrechnung) {
    $xml = EInvoiceGenerator::generate($layout, $customer, $invoice, $totals, $xrechnung);
    $document = new DOMDocument();
    $document->loadXML($xml);
    $xpath = new DOMXPath($document);
    $xpath->registerNamespace('ram', 'urn:un:unece:uncefact:data:standard:ReusableAggregateBusinessInformationEntity:100');
    $line = '(//ram:IncludedSupplyChainTradeLineItem)[2]';
    foreach ([
        'SpecifiedLineTradeAgreement/ram:NetPriceProductTradePrice/ram:ChargeAmount' => '10.00',
        'SpecifiedLineTradeDelivery/ram:BilledQuantity' => '-1.00',
        'SpecifiedLineTradeSettlement/ram:SpecifiedTradeSettlementLineMonetarySummation/ram:LineTotalAmount' => '-10.00',
    ] as $path => $expected) {
        $actual = $xpath->evaluate("string($line/ram:$path)");
        if ($actual !== $expected) {
            throw new RuntimeException("$path: expected $expected, got $actual.");
        }
    }
}

// Ein negativer Einzelpreis darf auch bei negativer Menge nicht akzeptiert werden.
foreach ([[1, -10.00, 'unit_price_net'], [-1, -10.00, 'unit_price_net'], [0, 10.00, 'quantity must not be zero']] as [$quantity, $price, $expected]) {
    $discount->quantity = $quantity;
    $discount->unit_price_net = $price;
    try {
        new InvoiceTotals($layout, $customer, $invoice);
        throw new RuntimeException("Invalid input accepted: quantity=$quantity, price=$price.");
    } catch (InvalidArgumentException $exception) {
        if (!str_contains($exception->getMessage(), $expected)) {
            throw $exception;
        }
    }
}

echo "Discount regression checks passed.\n";
