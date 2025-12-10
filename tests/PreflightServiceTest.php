<?php

namespace Boonkerz\PdfPreflight\Tests;

use Boonkerz\PdfPreflight\PreflightConfig;
use Boonkerz\PdfPreflight\PreflightService;
use Boonkerz\PdfPreflight\ProcessResult;
use Boonkerz\PdfPreflight\ProcessRunnerInterface;
use PHPUnit\Framework\TestCase;

class PreflightServiceTest extends TestCase
{
    public function testReturnsErrorWhenFileMissing(): void
    {
        $service = new PreflightService(null, new FakeProcessRunner());

        $result = $service->check('/does/not/exist.pdf');

        $this->assertFalse($result->isPdf);
        $this->assertFalse($result->isOk());
        $this->assertContains('File does not exist.', $result->errors);
    }

    public function testRejectsInvalidPdfWhenCommandsFail(): void
    {
        $tmp = tempnam(sys_get_temp_dir(), 'pdf');
        $this->assertNotFalse($tmp);
        file_put_contents($tmp, 'not a pdf');

        $runner = new FakeProcessRunner([
            'pdfinfo ' . $tmp => new ProcessResult(['pdfinfo', $tmp], '', 'not a pdf', 1),
            'pdfcpu validate ' . $tmp => new ProcessResult(['pdfcpu', 'validate', $tmp], '', 'invalid', 1),
        ]);

        $service = new PreflightService(null, $runner);

        $result = $service->check($tmp);

        $this->assertFalse($result->isPdf);
        $this->assertFalse($result->isOk());
        $this->assertContains('File is not a valid PDF (pdfinfo/pdfcpu failed).', $result->errors);

        unlink($tmp);
    }

    public function testFontParsingAndEmbeddedCheck(): void
    {
        $tmp = tempnam(sys_get_temp_dir(), 'pdf');
        $this->assertNotFalse($tmp);
        file_put_contents($tmp, '%PDF-FAKE');

        $pdffontsOutput = <<<TXT
        name                                 type              encoding         emb sub uni object ID
        ------------------------------------ ----------------- ---------------- --- --- --- ---------
        Helvetica                            Type 1            Standard         no  no  no       12  0
        OpenSans                             TrueType          WinAnsi          yes yes yes      13  0
        TXT;

        $runner = new FakeProcessRunner([
            'pdfinfo ' . $tmp => new ProcessResult(['pdfinfo', $tmp], 'ok', '', 0),
            'pdffonts ' . $tmp => new ProcessResult(['pdffonts', $tmp], $pdffontsOutput, '', 0),
            'pdfcpu info -u mm -pages 1- ' . $tmp => new ProcessResult(
                ['pdfcpu', 'info', '-u', 'mm', '-pages', '1-', $tmp],
                '',
                '',
                0,
            ),
        ]);

        $service = new PreflightService(null, $runner);

        $result = $service->check($tmp);

        $this->assertTrue($result->isPdf);
        $this->assertFalse($result->allFontsEmbedded);
        $this->assertCount(2, $result->fonts);
        $this->assertFalse($result->fonts[0]->embedded);
        $this->assertTrue($result->fonts[1]->embedded);

        unlink($tmp);
    }

    public function testPageParsingAndSizeChecks(): void
    {
        $tmp = tempnam(sys_get_temp_dir(), 'pdf');
        $this->assertNotFalse($tmp);
        file_put_contents($tmp, '%PDF-FAKE');

        $pdfcpuOutput = <<<TXT
        Page 1: rot=+0 orientation:portrait
        MediaBox (mm) (0.00, 0.00, 210.00, 297.00) w=210.00 h=297.00
        CropBox (mm) (0.00, 0.00, 210.00, 297.00)
        TrimBox (mm) (3.00, 3.00, 207.00, 294.00)
        BleedBox (mm) (0.00, 0.00, 210.00, 297.00)
        ArtBox (mm) (5.00, 5.00, 200.00, 290.00)
        Page 2: rot=+0 orientation:landscape
        MediaBox (mm) (0.00, 0.00, 297.00, 210.00) w=297.00 h=210.00
        TXT;

        $runner = new FakeProcessRunner([
            'pdfinfo ' . $tmp => new ProcessResult(['pdfinfo', $tmp], 'ok', '', 0),
            'pdffonts ' . $tmp => new ProcessResult(['pdffonts', $tmp], "name\n---", '', 0),
            'pdfcpu info -u mm -pages 1- ' . $tmp => new ProcessResult(
                ['pdfcpu', 'info', '-u', 'mm', '-pages', '1-', $tmp],
                $pdfcpuOutput,
                '',
                0,
            ),
        ]);

        $config = new PreflightConfig(
            allowedDinFormats: ['A4'],
            customWidthMm: 210,
            customHeightMm: 210,
            customToleranceMm: 2.0,
        );

        $service = new PreflightService($config, $runner);

        $result = $service->check($tmp);

        $this->assertTrue($result->isPdf);
        $this->assertCount(2, $result->pages);
        $this->assertSame('portrait', $result->pages[0]->orientation);
        $this->assertSame(210.0, $result->pages[0]->widthMm);
        $this->assertSame(297.0, $result->pages[0]->heightMm);
        $this->assertSame('A4', $result->pages[0]->dinFormat);
        $this->assertTrue($result->pages[0]->matchesAllowedDin);
        $this->assertFalse($result->pages[0]->matchesCustomFormat);
        $this->assertNotNull($result->pages[0]->cropBox);
        $this->assertNotNull($result->pages[0]->trimBox);
        $this->assertNotNull($result->pages[0]->bleedBox);
        $this->assertNotNull($result->pages[0]->artBox);

        $this->assertSame('landscape', $result->pages[1]->orientation);
        $this->assertSame(297.0, $result->pages[1]->widthMm);
        $this->assertSame(210.0, $result->pages[1]->heightMm);
        $this->assertSame('A4', $result->pages[1]->dinFormat);
        $this->assertFalse($result->pages[1]->matchesCustomFormat);

        $this->assertFalse($result->allPagesAllowedSize);

        unlink($tmp);
    }
}

class FakeProcessRunner implements ProcessRunnerInterface
{
    /**
     * @var array<string, ProcessResult>
     */
    private array $results;

    /**
     * @param array<string, ProcessResult> $results
     */
    public function __construct(array $results = [])
    {
        $this->results = $results;
    }

    public function run(array $command): ProcessResult
    {
        $key = implode(' ', $command);

        if (isset($this->results[$key])) {
            return $this->results[$key];
        }

        return new ProcessResult($command, '', 'not mocked', 1);
    }
}
