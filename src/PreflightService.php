<?php

namespace EuerVendor\PdfPreflight;

class PreflightService
{
    private PreflightConfig $config;
    private ProcessRunnerInterface $processRunner;

    /**
     * DIN-Formate in mm (ungefähr, ISO 216).
     * @var array<string, array{w: float, h: float}>
     */
    private array $dinFormats = [
        'A0' => ['w' => 841, 'h' => 1189],
        'A1' => ['w' => 594, 'h' => 841],
        'A2' => ['w' => 420, 'h' => 594],
        'A3' => ['w' => 297, 'h' => 420],
        'A4' => ['w' => 210, 'h' => 297],
        'A5' => ['w' => 148, 'h' => 210],
        'A6' => ['w' => 105, 'h' => 148],
    ];

    public function __construct(?PreflightConfig $config = null, ?ProcessRunnerInterface $processRunner = null)
    {
        $this->config = $config ?? new PreflightConfig();
        $this->processRunner = $processRunner ?? new SymfonyProcessRunner();
    }

    public function check(string $file): PreflightResult
    {
        $result = new PreflightResult($file);

        if (!is_file($file)) {
            $result->errors[] = 'File does not exist.';
            return $result;
        }

        // 1) Ist es überhaupt ein gültiges PDF?
        if (!$this->isPdf($file, $result)) {
            // Wenn das schon scheitert, machen die weiteren Checks wenig Sinn.
            return $result;
        }

        $result->isPdf = true;

        // 2) Fonts
        try {
            $result->fonts = $this->getFonts($file);
            $result->allFontsEmbedded = $this->areAllFontsEmbedded($result->fonts);
        } catch (\Throwable $e) {
            $result->errors[] = 'Font check failed: ' . $e->getMessage();
        }

        // 3) Page-Geometrie + Boxen
        try {
            $result->pages = $this->getPagesFromPdfcpu($file);
            $this->applySizeChecks($result);
        } catch (\Throwable $e) {
            $result->errors[] = 'Page geometry check failed: ' . $e->getMessage();
        }

        return $result;
    }

    private function isPdf(string $file, PreflightResult $result): bool
    {
        // Versuch 1: pdfinfo
        $process = $this->processRunner->run(['pdfinfo', $file]);
        if ($process->isSuccessful()) {
            return true;
        }

        // Fallback: pdfcpu validate
        $process = $this->processRunner->run(['pdfcpu', 'validate', $file]);
        if ($process->isSuccessful()) {
            return true;
        }

        $result->errors[] = 'File is not a valid PDF (pdfinfo/pdfcpu failed).';

        return false;
    }

    /**
     * @return FontInfo[]
     */
    private function getFonts(string $file): array
    {
        $process = $this->processRunner->run(['pdffonts', $file]);
        if (!$process->isSuccessful()) {
            throw new \RuntimeException(
                'pdffonts failed: ' . ($process->errorOutput ?: $process->output)
            );
        }

        $lines = preg_split('/\R/', trim($process->output));
        if (count($lines) <= 2) {
            return [];
        }

        // erste zwei Zeilen sind Header
        $fonts = [];
        foreach (array_slice($lines, 2) as $line) {
            if (trim($line) === '') {
                continue;
            }

            // pdffonts Manpage: columns: name type encoding emb sub uni object ID
            $cols = preg_split('/\s+/', trim($line));
            if (count($cols) < 7) {
                continue;
            }

            $name     = $cols[0];
            $type     = $cols[1];
            $encoding = $cols[2] !== '-' ? $cols[2] : null;
            $embedded = ($cols[3] ?? '') === 'yes';
            $subset   = ($cols[4] ?? '') === 'yes';
            $unicode  = ($cols[5] ?? '') === 'yes';

            $obj = null;
            $gen = null;
            if (isset($cols[6])) {
                $obj = (int)$cols[6];
            }
            if (isset($cols[7])) {
                $gen = (int)$cols[7];
            }

            $fonts[] = new FontInfo(
                name: $name,
                type: $type,
                encoding: $encoding,
                embedded: $embedded,
                subset: $subset,
                unicode: $unicode,
                obj: $obj,
                gen: $gen
            );
        }

        return $fonts;
    }

    /**
     * @param FontInfo[] $fonts
     */
    private function areAllFontsEmbedded(array $fonts): bool
    {
        foreach ($fonts as $font) {
            if (!$font->embedded) {
                return false;
            }
        }
        return true;
    }

    /**
     * Liest pro Seite Orientation, w/h (mm) und Boxes aus pdfcpu info -u mm -pages 1-.
     *
     * @return PageInfo[]
     */
    private function getPagesFromPdfcpu(string $file): array
    {
        $process = $this->processRunner->run(['pdfcpu', 'info', '-u', 'mm', '-pages', '1-', $file]);
        if (!$process->isSuccessful()) {
            throw new \RuntimeException(
                'pdfcpu info failed: ' . ($process->errorOutput ?: $process->output)
            );
        }

        $pages = [];
        $current = null;

        foreach (preg_split('/\R/', $process->output) as $line) {
            // Page-Zeile: Page 1: rot=+0 orientation:portrait
            if (preg_match('/^Page\\s+(\\d+):.*orientation:(\\w+)/i', $line, $m)) {
                if ($current instanceof PageInfo) {
                    $pages[] = $current;
                }

                $pageNumber  = (int)$m[1];
                $orientation = strtolower($m[2]) ?: 'unknown';

                // Platzhalter, echte w/h kommt später aus MediaBox
                $current = new PageInfo(
                    pageNumber: $pageNumber,
                    orientation: $orientation,
                    widthMm: 0.0,
                    heightMm: 0.0
                );
                continue;
            }

            if (!$current instanceof PageInfo) {
                continue;
            }

            // MediaBox (mm) (0.00, 0.00, 210.00, 297.00) w=210.00 h=297.00 ...
            if (preg_match('/MediaBox .*w=([\\d.]+)\\s+h=([\\d.]+)/i', $line, $m)) {
                $current->widthMm  = (float)$m[1];
                $current->heightMm = (float)$m[2];
                $box = $this->parseBoxLine($line, 'MediaBox');
                if ($box) {
                    $current->mediaBox = $box;
                }
                continue;
            }

            // CropBox / TrimBox / BleedBox / ArtBox ähnlich
            foreach (['CropBox', 'TrimBox', 'BleedBox', 'ArtBox'] as $boxName) {
                if (stripos($line, $boxName) === false) {
                    continue;
                }
                $box = $this->parseBoxLine($line, $boxName);
                if (!$box) {
                    continue;
                }

                switch ($boxName) {
                    case 'CropBox':
                        $current->cropBox = $box;
                        break;
                    case 'TrimBox':
                        $current->trimBox = $box;
                        break;
                    case 'BleedBox':
                        $current->bleedBox = $box;
                        break;
                    case 'ArtBox':
                        $current->artBox = $box;
                        break;
                }
            }
        }

        if ($current instanceof PageInfo) {
            $pages[] = $current;
        }

        return $pages;
    }

    private function parseBoxLine(string $line, string $name): ?PageBox
    {
        // z.B. "MediaBox (mm) (0.00, 0.00, 210.00, 297.00)"
        $pattern = sprintf('/%s.*\\(([-\\d.]+),\\s*([-\\d.]+),\\s*([-\\d.]+),\\s*([-\\d.]+)\\)/', $name);
        if (!preg_match($pattern, $line, $m)) {
            return null;
        }

        return new PageBox(
            llx: (float)$m[1],
            lly: (float)$m[2],
            urx: (float)$m[3],
            ury: (float)$m[4]
        );
    }

    private function applySizeChecks(PreflightResult $result): void
    {
        $allOk = true;

        foreach ($result->pages as $page) {
            // DIN-Erkennung
            $din = $this->matchDin($page->widthMm, $page->heightMm, $this->config->dinToleranceMm);
            $page->dinFormat = $din;

            if (!empty($this->config->allowedDinFormats)) {
                if ($din === null || !in_array($din, $this->config->allowedDinFormats, true)) {
                    $page->matchesAllowedDin = false;
                    $allOk = false;
                }
            }

            // Custom-Format
            $page->matchesCustomFormat = $this->matchesCustomFormat(
                $page->widthMm,
                $page->heightMm,
                $this->config->customWidthMm,
                $this->config->customHeightMm,
                $this->config->customToleranceMm
            );

            if ($this->config->customWidthMm !== null && $this->config->customHeightMm !== null) {
                if (!$page->matchesCustomFormat) {
                    $allOk = false;
                }
            }
        }

        $result->allPagesAllowedSize = $allOk;
    }

    private function matchDin(float $widthMm, float $heightMm, float $toleranceMm): ?string
    {
        // Orientierung ignorieren: kurze Seite = w, lange Seite = h
        $w = min($widthMm, $heightMm);
        $h = max($widthMm, $heightMm);

        foreach ($this->dinFormats as $name => $size) {
            $sw = min($size['w'], $size['h']);
            $sh = max($size['w'], $size['h']);

            if (abs($w - $sw) <= $toleranceMm && abs($h - $sh) <= $toleranceMm) {
                return $name;
            }
        }

        return null;
    }

    private function matchesCustomFormat(
        float $widthMm,
        float $heightMm,
        ?float $targetW,
        ?float $targetH,
        float $toleranceMm
    ): bool {
        if ($targetW === null || $targetH === null) {
            return true; // kein Custom-Check gewünscht
        }

        $w  = min($widthMm, $heightMm);
        $h  = max($widthMm, $heightMm);
        $tw = min($targetW, $targetH);
        $th = max($targetW, $targetH);

        return abs($w - $tw) <= $toleranceMm && abs($h - $th) <= $toleranceMm;
    }
}
