<?php

namespace Lack\Invoice\Helper;

use DateTimeImmutable;
use InvalidArgumentException;
use Lack\Invoice\Type\T_Customer;
use Lack\Invoice\Type\T_Invoice;
use Lack\Invoice\Type\T_Invoice_Item;
use Lack\Invoice\Type\T_Layout;

/** @internal Validierte, gemeinsam für PDF und XML verwendete Rechnungsdaten. */
final class InvoiceTotals
{
    /** @var list<array{item: T_Invoice_Item, number: int, net: int, period: array, label: string}> */
    public readonly array $lines;

    /** @var array<int, array{net: int, tax: int}> Centbeträge pro Steuersatz. */
    public readonly array $taxGroups;

    public readonly int $net;
    public readonly int $tax;
    public readonly int $gross;
    public readonly DateTimeImmutable $issueDate;
    public readonly ?DateTimeImmutable $dueDate;

    public function __construct(T_Layout $layout, T_Customer $customer, T_Invoice $invoice, bool $offer = false)
    {
        self::validateParties($layout, $customer, $invoice, $offer);
        self::required($invoice->invoiceId ?? null, 'invoiceId');
        self::required($invoice->invoiceDate ?? null, 'invoiceDate');
        if ($invoice->currency !== 'EUR' || !$invoice->net_invoice) {
            throw new InvalidArgumentException('Only EUR invoices with net unit prices are supported.');
        }
        if (!in_array($invoice->invoiceTypeCode, ['380', '386'], true)) {
            throw new InvalidArgumentException('invoiceTypeCode: supported codes are 380 and 386.');
        }
        if (!$offer) {
            self::required($invoice->dueDate ?? null, 'dueDate');
            self::paymentLabel($invoice);
        }
        $this->issueDate = InvoiceDates::date($invoice->invoiceDate, 'invoiceDate');
        $this->dueDate = $offer ? null : InvoiceDates::dueDate($invoice);
        $defaultPeriod = InvoiceDates::invoicePeriod($invoice);
        if (!$invoice->items || !array_is_list($invoice->items)) {
            throw new InvalidArgumentException('items: expected a non-empty list of invoice positions.');
        }
        if (!array_is_list($invoice->attachments)) {
            throw new InvalidArgumentException('attachments: expected a list of text attachments.');
        }
        foreach ($invoice->attachments as $attachment) {
            if (!is_string($attachment) || trim($attachment) === '') {
                throw new InvalidArgumentException('attachments: each additional page must contain text.');
            }
        }

        // Positionsnetto einmal auf Cent runden, danach pro Steuersatz aufsummieren.
        $lines = [];
        $groups = [];
        $net = 0;
        $absoluteNet = 0;
        foreach ($invoice->items as $index => $item) {
            if (!$item instanceof T_Invoice_Item) {
                throw new InvalidArgumentException("items[$index]: expected T_Invoice_Item.");
            }
            $number = $index + 1;
            $lineNet = self::lineNet($item, $number);
            $period = InvoiceDates::itemPeriod($item, $defaultPeriod, $number);
            $lines[] = [
                'item' => $item,
                'number' => $number,
                'net' => $lineNet,
                'period' => $period,
                'label' => InvoiceDates::label($period, $this->issueDate),
            ];
            $net += $lineNet;
            $absoluteNet += abs($lineNet);
            if ($absoluteNet > intdiv(PHP_INT_MAX, 1000)) {
                throw new InvalidArgumentException('Invoice net amount exceeds the supported range.');
            }
            $groups[$item->vat]['net'] = ($groups[$item->vat]['net'] ?? 0) + $lineNet;
        }

        // Die Steuer wird auf der Summe je Steuersatz berechnet (EN 16931 BG-23).
        ksort($groups);
        $tax = 0;
        foreach ($groups as $rate => &$group) {
            $group['tax'] = self::roundHundredths($group['net'] * $rate);
            $tax += $group['tax'];
        }
        unset($group);

        $this->lines = $lines;
        $this->taxGroups = $groups;
        $this->net = $net;
        $this->tax = $tax;
        $this->gross = $net + $tax;
    }

    private static function lineNet(T_Invoice_Item $item, int $number): int
    {
        self::required($item->title ?? null, "Position $number: title");
        if (!isset($item->unit_price_net)) {
            throw new InvalidArgumentException("Position $number: unit_price_net is required.");
        }
        if ($item->vatCategory !== 'S' || $item->vatExemptionReason !== false || !in_array($item->vat, [7, 19], true)) {
            throw new InvalidArgumentException(sprintf(
                'Position %d: Invalid VAT data: vat=%s, vatCategory=%s, vatExemptionReason=%s. Expected vat=7 or 19, vatCategory="S", vatExemptionReason=false (boolean).',
                $number,
                var_export($item->vat, true),
                json_encode($item->vatCategory, JSON_INVALID_UTF8_SUBSTITUTE),
                json_encode($item->vatExemptionReason, JSON_INVALID_UTF8_SUBSTITUTE),
            ));
        }
        if (!in_array($item->unitCode, ['LS', 'C62', 'H87', 'HUR', 'DAY', 'MON', 'ANN'], true)) {
            throw new InvalidArgumentException("Position $number: unsupported unitCode.");
        }

        $values = sprintf('Position %d (quantity=%s, unit_price_net=%s)', $number, var_export($item->quantity, true), var_export($item->unit_price_net, true));
        $price = self::hundredths($item->unit_price_net, "$values: unit_price_net (EN 16931 BR-27; use negative quantity for deductions)");
        $quantity = self::hundredths($item->quantity, "$values: quantity", allowNegative: true);
        if ($quantity === 0) {
            throw new InvalidArgumentException("$values: quantity must not be zero.");
        }
        if ($price > intdiv(PHP_INT_MAX - 50, abs($quantity))) {
            throw new InvalidArgumentException("$values: quantity multiplied by unit_price_net exceeds the supported calculation range.");
        }
        return self::roundHundredths($price * $quantity);
    }

    private static function roundHundredths(int $value): int
    {
        return $value < 0 ? -intdiv(-$value + 50, 100) : intdiv($value + 50, 100);
    }

    private static function hundredths(float $value, string $field, bool $allowNegative = false): int
    {
        if (!is_finite($value) || (!$allowNegative && $value < 0) || abs($value) > 999999999.99 || abs($value - round($value, 2)) > 0.0000001) {
            $amount = $allowNegative ? 'an amount' : 'a nonnegative amount';
            throw new InvalidArgumentException("$field: expected $amount within the supported range with at most two decimal places.");
        }
        return (int) round($value * 100);
    }

    public static function required(?string $value, string $field): void
    {
        if ($value === null || trim($value) === '' || preg_match('/[\r\n\x00-\x1F]/', $value)) {
            throw new InvalidArgumentException("$field: required non-empty, single-line text.");
        }
    }

    private static function validateParties(T_Layout $layout, T_Customer $customer, T_Invoice $invoice, bool $offer): void
    {
        foreach ([
            'sellerName' => $layout->sellerName ?? null,
            'sellerStreet' => $layout->sellerStreet ?? null,
            'sellerZip' => $layout->sellerZip ?? null,
            'sellerCity' => $layout->sellerCity ?? null,
            'customer.name' => $customer->name ?? null,
            'customer.street' => $customer->street ?? null,
            'customer.zip' => $customer->zip ?? null,
            'customer.city' => $customer->city ?? null,
        ] as $field => $value) {
            self::required($value, $field);
        }
        if ($layout->sellerCountry !== 'DE' || $customer->country !== 'DE') {
            throw new InvalidArgumentException('Only domestic German transactions are supported.');
        }
        foreach (['sellerZip' => $layout->sellerZip, 'customer.zip' => $customer->zip] as $field => $zip) {
            if (!preg_match('/^\d{5}$/D', $zip)) {
                throw new InvalidArgumentException("$field: expected a five-digit German postcode.");
            }
        }

        // Steueridentifikation und Zahlungsdaten werden nicht aus Fußzeilen geraten.
        if (!$offer && !$layout->sellerVatNumber && !$layout->sellerTaxNumber) {
            throw new InvalidArgumentException('sellerVatNumber or sellerTaxNumber is required.');
        }
        foreach (['sellerVatNumber' => $layout->sellerVatNumber, 'customer.vatNumber' => $customer->vatNumber] as $field => $id) {
            if ($id !== null && !preg_match('/^DE\d{9}$/D', $id)) {
                throw new InvalidArgumentException("$field: expected DE followed by nine digits.");
            }
        }
        if ($layout->sellerTaxNumber !== null && !preg_match('/^\d+(?:\/\d+)*$/D', $layout->sellerTaxNumber)) {
            throw new InvalidArgumentException('sellerTaxNumber: expected digits, optionally separated by slashes.');
        }
        foreach (['sellerEmail' => $layout->sellerEmail, 'customer.email' => $customer->email] as $field => $email) {
            if ($email !== null && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new InvalidArgumentException("$field: invalid email address.");
            }
        }
        if (!$offer) {
            if (!in_array($invoice->paymentMeansCode, ['10', '30', '58'], true)) {
                throw new InvalidArgumentException('paymentMeansCode: supported codes are 10, 30 and 58.');
            }
            if ($invoice->paymentMeansCode !== '10' && $layout->iban === null) {
                throw new InvalidArgumentException('iban: required for bank transfers.');
            }
            if ($layout->iban !== null && !self::validIban($layout->iban)) {
                throw new InvalidArgumentException('iban: invalid IBAN format or checksum.');
            }
            if ($layout->bic !== null && !preg_match('/^[A-Z]{6}[A-Z0-9]{2}([A-Z0-9]{3})?$/D', $layout->bic)) {
                throw new InvalidArgumentException('bic: expected an 8- or 11-character BIC.');
            }
        }
    }

    private static function validIban(string $iban): bool
    {
        if (!preg_match('/^[A-Z]{2}\d{2}[A-Z0-9]{11,30}$/D', $iban) || (str_starts_with($iban, 'DE') && strlen($iban) !== 22)) {
            return false;
        }
        $reordered = substr($iban, 4) . substr($iban, 0, 4);
        $remainder = 0;
        foreach (str_split($reordered) as $char) {
            $value = ctype_digit($char) ? (int) $char : ord($char) - 55;
            $remainder = ($remainder * (ctype_digit($char) ? 10 : 100) + $value) % 97;
        }
        return $remainder === 1;
    }

    public static function paymentLabel(T_Invoice $invoice): string
    {
        $standard = match ($invoice->paymentMeansCode) {
            '10' => 'Barzahlung',
            '30' => 'Überweisung',
            '58' => 'SEPA-Überweisung',
            default => throw new InvalidArgumentException('Unsupported paymentMeansCode.'),
        };
        if ($invoice->payMethod === 'Rechnung' || $invoice->payMethod === $standard) {
            return $standard;
        }
        if ($invoice->paymentMeansCode !== '10' && in_array($invoice->payMethod, ['Überweisung', 'Banküberweisung'], true)) {
            return $standard;
        }
        throw new InvalidArgumentException('payMethod must match paymentMeansCode.');
    }
}
