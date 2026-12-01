<?php

namespace Lack\Invoice\Helper;

use DateTimeImmutable;
use InvalidArgumentException;
use Lack\Invoice\Type\T_Invoice;
use Lack\Invoice\Type\T_Invoice_Item;

/** @internal Gemeinsame Datumsauflösung für PDF und elektronische Rechnung. */
final class InvoiceDates
{
    public static function date(string $value, string $field): DateTimeImmutable
    {
        if (!preg_match('/^\d{2}\.\d{2}\.\d{4}$/D', $value)) {
            throw new InvalidArgumentException("$field: expected DD.MM.YYYY.");
        }
        $date = DateTimeImmutable::createFromFormat('!d.m.Y', $value);
        if (!$date || $date->format('d.m.Y') !== $value || $date->format('Y') === '0000') {
            throw new InvalidArgumentException("$field: invalid calendar date.");
        }

        return $date;
    }

    public static function dueDate(T_Invoice $invoice): DateTimeImmutable
    {
        $issue = self::date($invoice->invoiceDate, 'invoiceDate');
        $value = $invoice->dueDate;
        if (preg_match('/^\+(\d{1,4}) (days?|weeks?)$/D', $value)) {
            $due = $issue->modify($value);
        } else {
            $due = self::date($value, 'dueDate');
        }
        if ($due < $issue) {
            throw new InvalidArgumentException('dueDate: must not precede invoiceDate.');
        }

        return $due;
    }

    /**
     * @return array{start: DateTimeImmutable, end: DateTimeImmutable}
     */
    public static function invoicePeriod(T_Invoice $invoice): array
    {
        $issue = self::date($invoice->invoiceDate, 'invoiceDate');
        return self::explicitPeriod($invoice, 'invoice') ?? [
            'start' => $issue->modify('first day of previous month'),
            'end' => $issue->modify('last day of previous month'),
        ];
    }

    /**
     * @param array{start: DateTimeImmutable, end: DateTimeImmutable} $default
     * @return array{start: DateTimeImmutable, end: DateTimeImmutable}
     */
    public static function itemPeriod(T_Invoice_Item $item, array $default, int $position): array
    {
        return self::explicitPeriod($item, "items[$position]") ?? $default;
    }

    private static function monthOrDate(string $value, bool $end, string $field): DateTimeImmutable
    {
        if (preg_match('/^\d{2}\.\d{4}$/D', $value)) {
            $date = self::date('01.' . $value, $field);
            return $end ? $date->modify('last day of this month') : $date;
        }

        return self::date($value, $field);
    }

    private static function explicitPeriod(T_Invoice|T_Invoice_Item $source, string $field): ?array
    {
        // Ein einzelnes Datum und ein Zeitraum sind alternative Eingabeformen.
        if ($source->deliveryDate !== null) {
            if ($source->periodStart !== null || $source->periodEnd !== null) {
                throw new InvalidArgumentException("$field: deliveryDate and periodStart/periodEnd are mutually exclusive.");
            }
            return [
                'start' => self::monthOrDate($source->deliveryDate, false, "$field.deliveryDate"),
                'end' => self::monthOrDate($source->deliveryDate, true, "$field.deliveryDate"),
            ];
        }
        if ($source->periodStart === null && $source->periodEnd === null) {
            return null;
        }
        if ($source->periodStart === null || $source->periodEnd === null) {
            throw new InvalidArgumentException("$field: periodStart and periodEnd must be specified together.");
        }

        // Monatsangaben werden immer auf die tatsächlichen Kalendertage aufgelöst.
        $start = self::monthOrDate($source->periodStart, false, "$field.periodStart");
        $end = self::monthOrDate($source->periodEnd, true, "$field.periodEnd");
        if ($end < $start) {
            throw new InvalidArgumentException("$field: periodEnd must not precede periodStart.");
        }

        return ['start' => $start, 'end' => $end];
    }

    public static function label(array $period, DateTimeImmutable $issue): string
    {
        $start = $period['start'];
        $end = $period['end'];
        $advance = $end > $issue ? ' (Vorausberechnung)' : '';
        if ($start == $end) {
            return 'Leistungsdatum' . $advance . ': ' . $start->format('d.m.Y');
        }

        // Vollständige Kalendermonate werden kompakt, Teilmonate taggenau angezeigt.
        $fullMonths = $start->format('d') === '01' && $end->format('d') === $end->format('t');
        $format = $fullMonths ? 'm/Y' : 'd.m.Y';
        $first = $start->format($format);
        $last = $end->format($format);

        return 'Leistungszeitraum' . $advance . ': ' . $first . ($first === $last ? '' : ' – ' . $last);
    }
}
