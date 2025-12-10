<?php

namespace EuerVendor\PdfPreflight;

class ProcessResult
{
    public function __construct(
        public array $command,
        public string $output,
        public string $errorOutput,
        public int $exitCode
    ) {
    }

    public function isSuccessful(): bool
    {
        return $this->exitCode === 0;
    }
}
