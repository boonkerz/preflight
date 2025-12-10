<?php

namespace Boonkerz\PdfPreflight;

class FontInfo
{
    public function __construct(
        public string $name,
        public string $type,
        public null|string $encoding,
        public bool $embedded,
        public bool $subset,
        public bool $unicode,
        public null|int $obj = null,
        public null|int $gen = null,
    ) {}
}
