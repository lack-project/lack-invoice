<?php

namespace Demo;

use Lack\Invoice\InvoiceFacet;
use Lack\Invoice\Type\T_Customer;
use Lack\Invoice\Type\T_Invoice;
use Lack\Invoice\Type\T_Layout;

require __DIR__ . '/../vendor/autoload.php';

$layout = phore_file(__DIR__ . '/../demo/inv_layout.yml')->get_yaml(T_Layout::class);
$layout->logoUrl = __DIR__ . '/leu-logo.png';
$customer = phore_file(__DIR__ . '/../demo/K001/customer.yml')->get_yaml(T_Customer::class);
$invoice = phore_file(__DIR__ . '/../demo/K001/X-10001.yml')->get_yaml(T_Invoice::class);

$pdf = (new InvoiceFacet($layout, $customer, $invoice))->generate();
header('Content-Type: application/pdf');
echo $pdf;
