<?php

namespace Lack\Invoice\Helper;

use RuntimeException;

/** @internal Ermittelt die Seitenaufteilung anhand tatsächlicher Dompdf-Layouts. */
final class InvoicePagination
{
    /**
     * @param list<array> $lines Validierte Positionen mit Nettobetrag in Cent.
     * @param callable(array): bool $fits Prüft die vollständige Seite inklusive Summenzeile.
     * @return list<array> Seiten mit Positionsbereich und kumulierten Überträgen.
     */
    public static function paginate(array $lines, callable $fits): array
    {
        $prefix = [0];
        foreach ($lines as $line) {
            $prefix[] = $prefix[count($prefix) - 1] + $line['net'];
        }
        $pages = [];
        $offset = 0;
        $total = count($lines);
        while (true) {
            $number = count($pages) + 1;
            $remaining = $total - $offset;
            $candidate = static function (int $count, bool $final) use ($number, $offset, $prefix): array {
                return [
                    'number' => $number,
                    'start' => $offset,
                    'count' => $count,
                    'carry' => $prefix[$offset],
                    'subtotal' => $prefix[$offset + $count],
                    'final' => $final,
                ];
            };

            // Auf der letzten Seite werden die vollständigen Endbeträge reserviert.
            if ($fits($last = $candidate($remaining, true))) {
                $pages[] = $last;
                return $pages;
            }
            if ($remaining === 0) {
                throw new RuntimeException("Invoice totals do not fit on page $number.");
            }

            // Binärsuche mit gerendertem Übertrag statt einer geschätzten Zeilenzahl.
            $low = 1;
            $high = $remaining;
            $best = 0;
            while ($low <= $high) {
                $middle = intdiv($low + $high, 2);
                if ($fits($candidate($middle, false))) {
                    $best = $middle;
                    $low = $middle + 1;
                } else {
                    $high = $middle - 1;
                }
            }
            if ($best === 0) {
                // Ein unteilbares Item kann auf Folgeseiten mehr Platz haben.
                if ($number === 1 && $fits($candidate(0, false))) {
                    $pages[] = $candidate(0, false);
                    continue;
                }
                throw new RuntimeException('Invoice position ' . ($offset + 1) . " does not fit on page $number.");
            }

            // Wenn möglich, mindestens eine Position mit der Endsumme ausgeben.
            if ($best === $remaining && $best > 1) {
                --$best;
            }
            $pages[] = $candidate($best, false);
            $offset += $best;
        }
    }
}
