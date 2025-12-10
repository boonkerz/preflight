<?php

namespace EuerVendor\PdfPreflight;

class PageInfo
{
    public int $pageNumber;
    public string $orientation; // "portrait" | "landscape" | "unknown"
    public float $widthMm;
    public float $heightMm;

    public ?string $dinFormat = null;
    public bool $matchesAllowedDin = true;
    public bool $matchesCustomFormat = true;

    public ?PageBox $mediaBox = null;
    public ?PageBox $cropBox  = null;
    public ?PageBox $trimBox  = null;
    public ?PageBox $bleedBox = null;
    public ?PageBox $artBox   = null;

    public function __construct(
        int $pageNumber,
        string $orientation,
        float $widthMm,
        float $heightMm
    ) {
        $this->pageNumber  = $pageNumber;
        $this->orientation = $orientation;
        $this->widthMm     = $widthMm;
        $this->heightMm    = $heightMm;
    }
}
