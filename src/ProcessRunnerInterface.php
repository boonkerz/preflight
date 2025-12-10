<?php

namespace Boonkerz\PdfPreflight;

interface ProcessRunnerInterface
{
    public function run(array $command): ProcessResult;
}
