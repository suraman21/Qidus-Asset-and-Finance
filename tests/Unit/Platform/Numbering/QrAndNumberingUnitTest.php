<?php

declare(strict_types=1);

namespace App\Tests\Unit\Platform\Numbering;

use App\Platform\Identification\QrCodeRenderer;
use App\Platform\Numbering\ManageNumberingSeriesUseCase;
use App\Platform\Numbering\SequenceNumberGenerator;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class QrAndNumberingUnitTest extends TestCase
{
    public function testCustodyQrPayloadIsOpaqueAndNormalized(): void
    {
        self::assertSame('QIDUS:CUSTODY:CST-000009', QrCodeRenderer::custodyPayload(' cst-000009 '));
        self::assertSame('QIDUS:ASSET:AST-000001', QrCodeRenderer::assetPayload('ast-000001'));

        $this->expectException(InvalidArgumentException::class);
        QrCodeRenderer::custodyPayload('CST 000001;DROP');
    }

    public function testPrefixNormalizationValidationAndLockState(): void
    {
        self::assertSame('QAST1', ManageNumberingSeriesUseCase::normalizePrefix(' qast1 '));
        self::assertTrue(ManageNumberingSeriesUseCase::isValidPrefix('PR'));
        self::assertTrue(ManageNumberingSeriesUseCase::isValidPrefix('QAST2019'));
        self::assertFalse(ManageNumberingSeriesUseCase::isValidPrefix('A'));
        self::assertFalse(ManageNumberingSeriesUseCase::isValidPrefix('1AST'));
        self::assertFalse(ManageNumberingSeriesUseCase::isValidPrefix('AST-1'));
        self::assertFalse(ManageNumberingSeriesUseCase::isValidPrefix('TOOLONG99'));

        self::assertFalse(ManageNumberingSeriesUseCase::isPrefixLocked(['next_number' => 1, 'last_issued_code' => null]));
        self::assertTrue(ManageNumberingSeriesUseCase::isPrefixLocked(['next_number' => 2, 'last_issued_code' => null]));
        self::assertTrue(ManageNumberingSeriesUseCase::isPrefixLocked(['next_number' => 1, 'last_issued_code' => 'AST-000001']));

        self::assertSame('QAST-00000042', SequenceNumberGenerator::formatCode('QAST', 8, 42));
    }
}
