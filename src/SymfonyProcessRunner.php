<?php

namespace EuerVendor\PdfPreflight;

use Symfony\Component\Process\Process;

class SymfonyProcessRunner implements ProcessRunnerInterface
{
    public function run(array $command): ProcessResult
    {
        $process = new Process($command);
        $process->run();

        return new ProcessResult(
            command: $command,
            output: $process->getOutput(),
            errorOutput: $process->getErrorOutput(),
            exitCode: $process->getExitCode() ?? 1
        );
    }
}
