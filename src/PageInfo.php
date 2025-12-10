<?php

namespace Boonkerz\PdfPreflight;

class PageInfo
{
    public int $pageNumber;
    public string $orientation; // "portrait" | "landscape" | "unknown"
    public float $widthMm;
    public float $heightMm;

    public null|string $dinFormat = null;
    public bool $matchesAllowedDin = true;
    public bool $matchesCustomFormat = true;

    public null|PageBox $mediaBox = null;
    public null|PageBox $cropBox = null;
    public null|PageBox $trimBox = null;
    public null|PageBox $bleedBox = null;
    public null|PageBox $artBox = null;

    public function __construct(int $pageNumber, string $orientation, float $widthMm, float $heightMm)
    {
        $this->pageNumber = $pageNumber;
        $this->orientation = $orientation;
        $this->widthMm = $widthMm;
        $this->heightMm = $heightMm;
    }
}
