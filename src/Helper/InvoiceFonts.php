<?php

namespace Lack\Invoice\Helper;

use Dompdf\Dompdf;
use Dompdf\Options;
use InvalidArgumentException;
use Lack\Invoice\Type\T_Layout;
use RuntimeException;

/** @internal Registriert optional eigene Fonts für alle Renderdurchläufe eines Dokuments. */
final class InvoiceFonts
{
    /** Interner CSS-Familienname; beim Standard die mitgelieferte Schrift. */
    public readonly string $family;

    /** @var array<string, string> Schriftschnitt => kanonischer lokaler TTF-Pfad. */
    private array $faces = [];

    private ?string $cacheDirectory = null;

    public function __construct(T_Layout $layout)
    {
        if ($layout->fontRegular === null && $layout->fontBold === null
            && $layout->fontItalic === null && $layout->fontBoldItalic === null) {
            $this->family = 'DejaVu Sans';
            return;
        }
        if ($layout->fontRegular === null || $layout->fontBold === null) {
            throw new InvalidArgumentException('Custom fonts require both fontRegular and fontBold in T_Layout.');
        }

        // Nur lokale, ausdrücklich konfigurierte TTF-Dateien zulassen.
        $regular = self::resolve($layout->fontRegular, 'fontRegular');
        $bold = self::resolve($layout->fontBold, 'fontBold');
        $this->faces = [
            'normal normal' => $regular,
            'bold normal' => $bold,
            'normal italic' => $layout->fontItalic === null
                ? $regular : self::resolve($layout->fontItalic, 'fontItalic'),
            'bold italic' => $layout->fontBoldItalic === null
                ? $bold : self::resolve($layout->fontBoldItalic, 'fontBoldItalic'),
        ];

        // Pro Ausgabe ein privater Cache: kein Schreibzugriff auf vendor/
        // und keine Namenskollisionen zwischen verschiedenen Schriften.
        $id = bin2hex(random_bytes(12));
        $directory = sys_get_temp_dir() . '/lack-invoice-fonts-' . $id;
        if (!mkdir($directory, 0700)) {
            throw new RuntimeException("Cannot create invoice font cache: $directory.");
        }
        $this->cacheDirectory = $directory;
        $this->family = 'lackinvoice-' . $id;
    }

    public function configure(Options $options): void
    {
        if ($this->cacheDirectory === null) {
            return;
        }

        $options->setFontDir($this->cacheDirectory);
        $options->setFontCache($this->cacheDirectory);
        // Dompdf muss nur die Verzeichnisse der konfigurierten Dateien lesen.
        $options->setChroot(array_merge(
            $options->getChroot(),
            array_values(array_unique(array_map('dirname', $this->faces))),
        ));
    }

    public function register(Dompdf $pdf): void
    {
        $metrics = $pdf->getFontMetrics();
        foreach ($this->faces as $face => $path) {
            [$weight, $style] = explode(' ', $face);
            if (!$metrics->registerFont([
                'family' => $this->family,
                'weight' => $weight,
                'style' => $style,
            ], 'file://' . $path)) {
                throw new RuntimeException("Dompdf could not register invoice font ($face): $path.");
            }
        }
    }

    public function close(): void
    {
        if ($this->cacheDirectory === null) {
            return;
        }

        // Nur den von dieser Instanz erzeugten privaten Cache entfernen.
        foreach (new \FilesystemIterator($this->cacheDirectory) as $file) {
            if ($file->isFile() || $file->isLink()) {
                unlink($file->getPathname());
            }
        }
        rmdir($this->cacheDirectory);
        $this->cacheDirectory = null;
    }

    private static function resolve(string $path, string $field): string
    {
        $resolved = $path === '' || str_contains($path, '://') ? false : realpath($path);
        if ($resolved === false || !is_file($resolved) || !is_readable($resolved)
            || strtolower(pathinfo($resolved, PATHINFO_EXTENSION)) !== 'ttf') {
            throw new InvalidArgumentException("$field: expected a readable local .ttf file: $path.");
        }

        return $resolved;
    }
}
