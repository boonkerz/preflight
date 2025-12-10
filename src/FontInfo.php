<?php

namespace EuerVendor\PdfPreflight;

class FontInfo
{
    public function __construct(
        public string $name,
        public string $type,
        public ?string $encoding,
        public bool $embedded,
        public bool $subset,
        public bool $unicode,
        public ?int $obj = null,
        public ?int $gen = null
    ) {
    }
}
