<?php

namespace EuerVendor\PdfPreflight;

class PreflightResult
{
    public string $file;
    public bool $isPdf = false;
    public bool $allFontsEmbedded = false;
    public bool $allPagesAllowedSize = true;

    /** @var PageInfo[] */
    public array $pages = [];

    /** @var FontInfo[] */
    public array $fonts = [];

    /** @var string[] */
    public array $errors = [];

    public function __construct(string $file)
    {
        $this->file = $file;
    }

    public function isOk(): bool
    {
        return $this->isPdf && $this->allFontsEmbedded && $this->allPagesAllowedSize && count($this->errors) === 0;
    }
}
