<?php

namespace EuerVendor\PdfPreflight;

class PageBox
{
    public function __construct(
        public float $llx,
        public float $lly,
        public float $urx,
        public float $ury
    ) {
    }
}
