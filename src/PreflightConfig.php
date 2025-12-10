<?php

namespace Boonkerz\PdfPreflight;

class PreflightConfig
{
    /**
     * Erlaubte DIN-Formate (Schreibweise z.B. "A4", "A3", "A5").
     * Leer = keine Einschränkung.
     *
     * @var string[]
     */
    public array $allowedDinFormats = [];

    /**
     * Optional: Custom-Format in mm (Breite/Höhe) + Toleranz.
     * Wenn widthMm/heightMm null sind, wird kein Custom-Check durchgeführt.
     */
    public null|float $customWidthMm = null;
    public null|float $customHeightMm = null;
    public float $customToleranceMm = 2.0;

    /**
     * Toleranz für DIN-Vergleich in mm.
     */
    public float $dinToleranceMm = 2.0;

    public function __construct(
        array $allowedDinFormats = [],
        null|float $customWidthMm = null,
        null|float $customHeightMm = null,
        float $customToleranceMm = 2.0,
        float $dinToleranceMm = 2.0,
    ) {
        $this->allowedDinFormats = $allowedDinFormats;
        $this->customWidthMm = $customWidthMm;
        $this->customHeightMm = $customHeightMm;
        $this->customToleranceMm = $customToleranceMm;
        $this->dinToleranceMm = $dinToleranceMm;
    }
}
