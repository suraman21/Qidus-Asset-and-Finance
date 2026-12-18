<?php

declare(strict_types=1);

namespace App\Tests\Unit\Modules\Procurement;

use App\Modules\Procurement\Domain\ProcurementRules;
use App\Modules\Procurement\Domain\ProcurementValidationException;
use App\Platform\Numbering\SequenceNumberGenerator;
use PHPUnit\Framework\TestCase;

final class ProcurementRulesTest extends TestCase
{
    public function testDefinesCanonicalWorkflowStatusesAndTones(): void
    {
        self::assertCount(10, ProcurementRules::REQUEST_STATUSES);
        self::assertCount(5, ProcurementRules::ORDER_STATUSES);
        self::assertCount(4, ProcurementRules::PRIORITIES);
        self::assertCount(3, ProcurementRules::ITEM_KINDS);
        self::assertCount(4, ProcurementRules::PAYMENT_STATUSES);
        self::assertCount(3, ProcurementRules::POSTING_STATUSES);
        self::assertSame(['draft', 'returned'], ProcurementRules::EDITABLE_REQUEST_STATUSES);
        self::assertSame(['approved', 'ordered'], ProcurementRules::ORDERABLE_REQUEST_STATUSES);
        self::assertSame(['issued', 'partially_received'], ProcurementRules::RECEIVABLE_ORDER_STATUSES);

        self::assertSame('ok', ProcurementRules::statusTone('approved'));
        self::assertSame('ok', ProcurementRules::statusTone('paid'));
        self::assertSame('warn', ProcurementRules::statusTone('partially_received'));
        self::assertSame('warn', ProcurementRules::statusTone('high'));
        self::assertSame('danger', ProcurementRules::statusTone('rejected'));
        self::assertSame('danger', ProcurementRules::statusTone('urgent'));
        self::assertSame('info', ProcurementRules::statusTone('ordered'));
        self::assertSame('muted', ProcurementRules::statusTone('closed'));
        self::assertSame('muted', ProcurementRules::statusTone('draft'));
    }

    public function testCleanOptionalTrimsClampsAndNullsEmpty(): void
    {
        self::assertNull(ProcurementRules::cleanOptional('   ', 100));
        self::assertSame('Addis Tech', ProcurementRules::cleanOptional('  Addis Tech  ', 100));
        self::assertSame('አበበ', ProcurementRules::cleanOptional('አበበ በሶ በላ', 3));
    }

    public function testValidationExceptionExposesErrorsAndFirstError(): void
    {
        $ex = new ProcurementValidationException(['title' => 'Title required', 'reason' => 'Reason required']);
        self::assertSame('Title required', $ex->firstError());
        self::assertSame(['title' => 'Title required', 'reason' => 'Reason required'], $ex->errors());
        self::assertSame('Please review the highlighted fields.', $ex->getMessage());
        $empty = new ProcurementValidationException([], 'Custom failure');
        self::assertSame('Custom failure', $empty->firstError());
    }

    public function testSequenceMetadataRegistersAllFourProcurementSeries(): void
    {
        self::assertCount(15, SequenceNumberGenerator::SERIES_METADATA);
        foreach (['SUP', 'PR', 'PO', 'GRN'] as $key) {
            self::assertArrayHasKey($key, SequenceNumberGenerator::SERIES_METADATA);
            self::assertSame('Procurement', SequenceNumberGenerator::SERIES_METADATA[$key]['module']);
        }
    }
}
