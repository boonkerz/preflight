<?php

namespace EuerVendor\PdfPreflight;

interface ProcessRunnerInterface
{
    public function run(array $command): ProcessResult;
}
