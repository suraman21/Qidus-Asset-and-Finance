<?php

declare(strict_types=1);

namespace App\Tests\Unit\Platform\Documents;

use App\Platform\Documents\Domain\DocumentCatalog;
use App\Platform\Documents\Domain\DocumentFileValidator;
use App\Platform\Documents\Domain\DocumentValidationException;
use App\Platform\Storage\LocalPrivateFileStorage;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use ZipArchive;

final class DocumentFileValidatorTest extends TestCase
{
    private const string PNG_1X1_B64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADElEQVR4nGNQSFgAAAHEASFiX4r9AAAAAElFTkSuQmCC';
    private const string JPG_1X1_B64 = '/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAAgGBgcGBQgHBwcJCQgKDBQNDAsLDBkSEw8UHRofHh0aHBwgJC4nICIsIxwcKDcpLDAxNDQ0Hyc5PTgyPC4zNDL/2wBDAQkJCQwLDBgNDRgyIRwhMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjL/wAARCAABAAEDASIAAhEBAxEB/8QAHwAAAQUBAQEBAQEAAAAAAAAAAAECAwQFBgcICQoL/8QAtRAAAgEDAwIEAwUFBAQAAAF9AQIDAAQRBRIhMUEGE1FhByJxFDKBkaEII0KxwRVS0fAkM2JyggkKFhcYGRolJicoKSo0NTY3ODk6Q0RFRkdISUpTVFVWV1hZWmNkZWZnaGlqc3R1dnd4eXqDhIWGh4iJipKTlJWWl5iZmqKjpKWmp6ipqrKztLW2t7i5usLDxMXGx8jJytLT1NXW19jZ2uHi4+Tl5ufo6erx8vP09fb3+Pn6/8QAHwEAAwEBAQEBAQEBAQAAAAAAAAECAwQFBgcICQoL/8QAtREAAgECBAQDBAcFBAQAAQJ3AAECAxEEBSExBhJBUQdhcRMiMoEIFEKRobHBCSMzUvAVYnLRChYkNOEl8RcYGRomJygpKjU2Nzg5OkNERUZHSElKU1RVVldYWVpjZGVmZ2hpanN0dXZ3eHl6goOEhYaHiImKkpOUlZaXmJmaoqOkpaanqKmqsrO0tba3uLm6wsPExcbHyMnK0tPU1dbX2Nna4uPk5ebn6Onq8vP09fb3+Pn6/9oADAMBAAIRAxEAPwDk6KKK+mPnj//Z';
    private const string WEBP_1X1_B64 = 'UklGRjgAAABXRUJQVlA4ICwAAADQAQCdASoBAAEAAUAmJaACdLoB+AADsAD+8Por/zNExzH7V//lKvBY3N8AAA==';
    private const string MINIMAL_PDF = "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\n%%EOF\n";

    private string $tmpDir;

    protected function setUp(): void
    {
        $dir = sys_get_temp_dir() . '/qidus_doc_unit_' . bin2hex(random_bytes(6));
        mkdir($dir, 0750, true);
        $this->tmpDir = $dir;
    }

    protected function tearDown(): void
    {
        $this->removeDir($this->tmpDir);
    }

    public function testAcceptsValidPdfTxtCsvAndRasterImages(): void
    {
        $validator = new DocumentFileValidator();

        $cases = [
            ['invoice-2019.pdf', self::MINIMAL_PDF, 'pdf', 'application/pdf', false],
            ['notes.TXT', "Asset inspection passed.\nAll seals intact.\n", 'txt', 'text/plain; charset=utf-8', false],
            ['counts.csv', "code,qty\nITM-000001,12\nITM-000002,5\n", 'csv', 'text/csv; charset=utf-8', false],
            ['photo.PNG', (string) base64_decode(self::PNG_1X1_B64, true), 'png', 'image/png', true],
            ['camera.JPEG', (string) base64_decode(self::JPG_1X1_B64, true), 'jpg', 'image/jpeg', true],
            ['label.webp', (string) base64_decode(self::WEBP_1X1_B64, true), 'webp', 'image/webp', true],
        ];

        foreach ($cases as [$name, $bytes, $expectedExt, $expectedMime, $expectedImage]) {
            $path = $this->writeTmp($name, $bytes);
            $res = $validator->validateAndPrepare($path, $name);
            try {
                self::assertSame($expectedExt, $res['canonical_ext'], $name);
                self::assertSame($expectedMime, $res['mime_type'], $name);
                self::assertSame($expectedImage, $res['is_image'], $name);
                self::assertSame(64, strlen($res['sha256']), $name);
                self::assertGreaterThan(0, $res['size_bytes'], $name);
            } finally {
                if ($res['cleanup_temp']) {
                    @unlink($res['source_path']);
                }
            }
        }
    }

    public function testAcceptsValidDocxAndXlsxAndRejectsMacrosOrGenericZip(): void
    {
        if (!class_exists(ZipArchive::class)) {
            self::markTestSkipped('ext-zip is not installed in this environment.');
        }

        $validator = new DocumentFileValidator();

        $docx = $this->makeZip('manual.docx', [
            '[Content_Types].xml' => '<Types/>',
            'word/document.xml' => '<w:document/>',
        ]);
        $resDocx = $validator->validateAndPrepare($docx, 'manual.docx');
        self::assertSame('docx', $resDocx['canonical_ext']);

        $xlsx = $this->makeZip('sheet.xlsx', [
            '[Content_Types].xml' => '<Types/>',
            'xl/workbook.xml' => '<workbook/>',
        ]);
        $resXlsx = $validator->validateAndPrepare($xlsx, 'sheet.xlsx');
        self::assertSame('xlsx', $resXlsx['canonical_ext']);

        $macroDocx = $this->makeZip('macro.docx', [
            '[Content_Types].xml' => '<Types/>',
            'word/document.xml' => '<w:document/>',
            'word/vbaProject.bin' => 'macro-payload',
        ]);
        $this->assertRejected($validator, $macroDocx, 'macro.docx');

        $plainZip = $this->makeZip('archive.docx', [
            'readme.txt' => 'not a docx',
        ]);
        $this->assertRejected($validator, $plainZip, 'archive.docx');
    }

    public function testRejectsEmptyOversizedDisallowedDoubleExtensionAndSpoofedFiles(): void
    {
        $validator = new DocumentFileValidator();
        $smallValidator = new DocumentFileValidator(64);

        $this->assertRejected($validator, $this->writeTmp('empty.pdf', ''), 'empty.pdf');
        $this->assertRejected($smallValidator, $this->writeTmp('big.pdf', self::MINIMAL_PDF . str_repeat(' ', 200)), 'big.pdf');

        foreach (['shell.php', 'shell.phtml', 'page.html', 'vec.svg', 'run.js', 'bin.exe', 'go.sh', '.htaccess', 'macro.docm', 'macro.xlsm'] as $bad) {
            $this->assertRejected($validator, $this->writeTmp('f_' . md5($bad), 'hello'), $bad);
        }

        foreach (['invoice.php.jpg', 'shell.phtml.png', 'hack.htaccess.pdf', 'x.svg.webp', 'a.js.txt'] as $dbl) {
            $this->assertRejected($validator, $this->writeTmp('d_' . md5($dbl), (string) base64_decode(self::PNG_1X1_B64, true)), $dbl);
        }

        // Signature mismatch / spoofed extensions
        $this->assertRejected($validator, $this->writeTmp('fake1.pdf', '<?php echo 1; ?>'), 'fake1.pdf');
        $this->assertRejected($validator, $this->writeTmp('fake2.png', '<html><script>alert(1)</script></html>'), 'fake2.png');
        $this->assertRejected($validator, $this->writeTmp('fake3.jpg', self::MINIMAL_PDF), 'fake3.jpg');
        $this->assertRejected($validator, $this->writeTmp('fake4.webp', '<svg xmlns="http://www.w3.org/2000/svg"/>'), 'fake4.webp');

        // Active / binary content inside TXT & CSV
        $this->assertRejected($validator, $this->writeTmp('nul.txt', "hello\x00world"), 'nul.txt');
        $this->assertRejected($validator, $this->writeTmp('badutf8.txt', "\xFF\xFE\x00\x61"), 'badutf8.txt');
        $this->assertRejected($validator, $this->writeTmp('php.txt', "ok\n<?php system('id'); ?>"), 'php.txt');
        $this->assertRejected($validator, $this->writeTmp('xss.csv', "a,b\n1,<script>alert(1)</script>"), 'xss.csv');
    }

    public function testSanitizeFilenameContentDispositionAndSafeReturnPath(): void
    {
        self::assertSame('invoice_01.pdf', DocumentFileValidator::sanitizeFilename('../../invoice_01.pdf'));
        self::assertSame('report.pdf', DocumentFileValidator::sanitizeFilename('C:\\fakepath\\report.pdf'));
        self::assertSame('ab.pdf', DocumentFileValidator::sanitizeFilename("a\r\n\0b.pdf"));
        self::assertStringNotContainsString("\r", DocumentFileValidator::contentDisposition("a\r\nb.pdf", false));
        self::assertStringStartsWith('attachment; filename="', DocumentFileValidator::contentDisposition('ደረሰኝ 2019.pdf', false));
        self::assertStringContainsString("filename*=UTF-8''", DocumentFileValidator::contentDisposition('ደረሰኝ 2019.pdf', false));
        self::assertStringStartsWith('inline; filename="', DocumentFileValidator::contentDisposition('photo.png', true));

        self::assertSame('/asset/items/5?tab=documents', DocumentCatalog::safeReturnPath('/asset/items/5?tab=documents'));
        self::assertSame('/asset/documents', DocumentCatalog::safeReturnPath('https://evil.example/x'));
        self::assertSame('/asset/documents', DocumentCatalog::safeReturnPath('//evil.example/x'));
        self::assertSame('/asset/documents', DocumentCatalog::safeReturnPath('/login'));
        self::assertSame('/asset/documents', DocumentCatalog::safeReturnPath("/asset/documents\r\nSet-Cookie: a=1"));
        self::assertSame('/asset/documents', DocumentCatalog::safeReturnPath('/\\evil.example'));
    }

    public function testLocalPrivateFileStorageContainmentAndLifecycle(): void
    {
        $storageRoot = $this->tmpDir . '/private_docs';
        $storage = new LocalPrivateFileStorage($storageRoot);

        foreach (['../escape.pdf', '/etc/passwd', '2026/12/../../x.pdf', 'bad-key.pdf', '2026/12/UPPERCASE.pdf'] as $badKey) {
            try {
                $storage->assertValidKey($badKey);
                self::fail("Expected InvalidArgumentException for key: {$badKey}");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }

        $key = DocumentFileValidator::generateStorageKey('pdf');
        self::assertMatchesRegularExpression('/\A\d{4}\/\d{2}\/[a-f0-9]{32}\.pdf\z/', $key);

        $src = $this->writeTmp('src.pdf', self::MINIMAL_PDF);
        $written = $storage->putFromPath($src, $key);
        self::assertSame(strlen(self::MINIMAL_PDF), $written);
        self::assertTrue($storage->exists($key));

        $stream = $storage->readStream($key);
        self::assertIsResource($stream);
        self::assertSame(self::MINIMAL_PDF, stream_get_contents($stream));
        fclose($stream);

        self::assertTrue($storage->delete($key));
        self::assertFalse($storage->exists($key));
        self::assertNull($storage->readStream($key));
    }

    private function assertRejected(DocumentFileValidator $validator, string $path, string $clientName): void
    {
        try {
            $res = $validator->validateAndPrepare($path, $clientName);
            if ($res['cleanup_temp']) {
                @unlink($res['source_path']);
            }
            self::fail("Expected DocumentValidationException for {$clientName}");
        } catch (DocumentValidationException) {
            $this->addToAssertionCount(1);
        }
    }

    private function writeTmp(string $name, string $content): string
    {
        $path = $this->tmpDir . '/' . $name;
        file_put_contents($path, $content);
        return $path;
    }

    /** @param array<string, string> $entries */
    private function makeZip(string $name, array $entries): string
    {
        $path = $this->tmpDir . '/' . $name;
        $zip = new ZipArchive();
        self::assertTrue($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true);
        foreach ($entries as $entryName => $data) {
            $zip->addFromString($entryName, $data);
        }
        $zip->close();
        return $path;
    }

    private function removeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $items = scandir($dir);
        if (!is_array($items)) {
            return;
        }
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $p = $dir . '/' . $item;
            if (is_dir($p)) {
                $this->removeDir($p);
            } else {
                @unlink($p);
            }
        }
        @rmdir($dir);
    }
}
