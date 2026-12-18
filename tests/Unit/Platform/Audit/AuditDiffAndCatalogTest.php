<?php

declare(strict_types=1);

namespace App\Tests\Unit\Platform\Audit;

use App\Platform\Audit\Domain\AuditCatalog;
use App\Platform\Audit\Domain\AuditDiff;
use PHPUnit\Framework\TestCase;

final class AuditDiffAndCatalogTest extends TestCase
{
    public function testComputesAddedChangedRemovedAndSkipsUnchanged(): void
    {
        $before = [
            'status' => 'draft',
            'unchanged' => 'same',
            'removed_key' => 'old',
            'meta' => ['floor' => 1, 'room' => '101', 'note' => 'keep'],
            'tags' => ['a', 'b'],
        ];
        $after = [
            'status' => 'approved',
            'unchanged' => 'same',
            'added_key' => 42,
            'meta' => ['floor' => 2, 'room' => '101', 'note' => 'keep'],
            'tags' => ['a', 'c'],
        ];

        $diff = AuditDiff::compute($before, $after);

        self::assertSame([
            ['field' => 'added_key', 'kind' => 'added', 'before' => '—', 'after' => '42'],
            ['field' => 'meta.floor', 'kind' => 'changed', 'before' => '1', 'after' => '2'],
            ['field' => 'removed_key', 'kind' => 'removed', 'before' => 'old', 'after' => '—'],
            ['field' => 'status', 'kind' => 'changed', 'before' => 'draft', 'after' => 'approved'],
            ['field' => 'tags', 'kind' => 'changed', 'before' => '["a","b"]', 'after' => '["a","c"]'],
        ], $diff);
    }

    public function testRedactsSecretsRecursivelyWhilePreservingDocumentSha256(): void
    {
        $checksum = str_repeat('a1b2', 16);
        $beforeJson = json_encode([
            'password' => 'hunter2',
            'nested' => [
                'api_key' => 'sk-old',
                'session_id' => 'sess-123',
                'csrf_token' => 'csrf-old',
                'otp' => '111222',
            ],
            'sha256' => $checksum,
            'title' => 'Invoice 1',
        ], JSON_THROW_ON_ERROR);
        $afterJson = json_encode([
            'password' => 'newpass999',
            'nested' => [
                'api_key' => 'sk-new',
                'authorization' => 'Bearer xyz',
                'password_hash' => '$2y$10$abcdef',
                'private_key' => 'PEM-BODY',
            ],
            'sha256' => $checksum,
            'title' => 'Invoice 2',
        ], JSON_THROW_ON_ERROR);

        $formatted = AuditDiff::formatPayload($afterJson);
        self::assertNotNull($formatted);
        self::assertStringContainsString(AuditDiff::REDACTED, $formatted);
        self::assertStringContainsString($checksum, $formatted);
        self::assertStringNotContainsString('newpass999', $formatted);
        self::assertStringNotContainsString('sk-new', $formatted);
        self::assertStringNotContainsString('Bearer xyz', $formatted);
        self::assertStringNotContainsString('PEM-BODY', $formatted);

        $csv = AuditDiff::summarizeForCsv($beforeJson, $afterJson);
        self::assertStringContainsString('title: Invoice 1 -> Invoice 2', $csv);
        self::assertStringNotContainsString('hunter2', $csv);
        self::assertStringNotContainsString('newpass999', $csv);
        self::assertStringNotContainsString('sk-old', $csv);
        self::assertStringNotContainsString('111222', $csv);
        self::assertStringNotContainsString('sess-123', $csv);

        // Direct compute() with unredacted arrays also masks secrets.
        $direct = AuditDiff::compute(null, ['access_key' => 'AKIA-SECRET', 'label' => 'ok']);
        self::assertSame([
            ['field' => 'access_key', 'kind' => 'added', 'before' => '—', 'after' => AuditDiff::REDACTED],
            ['field' => 'label', 'kind' => 'added', 'before' => '—', 'after' => 'ok'],
        ], $direct);
    }

    public function testHandlesMalformedJsonEmptyPayloadsAndCsvTruncation(): void
    {
        self::assertNull(AuditDiff::decodeJson(null));
        self::assertNull(AuditDiff::decodeJson(''));
        self::assertNull(AuditDiff::decodeJson('   '));
        self::assertNull(AuditDiff::decodeJson('{not-json'));
        self::assertNull(AuditDiff::decodeJson('"scalar"'));
        self::assertNull(AuditDiff::formatPayload('null'));
        self::assertSame([], AuditDiff::computeFromJson('{bad', null));
        self::assertSame('', AuditDiff::summarizeForCsv(null, null));

        self::assertFalse(AuditDiff::hasPayload(null, null));
        self::assertFalse(AuditDiff::hasPayload(' ', 'null'));
        self::assertTrue(AuditDiff::hasPayload('{"a":1}', null));

        $long = AuditDiff::summarizeForCsv(null, json_encode(['note' => str_repeat('x', 500)], JSON_THROW_ON_ERROR), 40);
        self::assertSame(40, mb_strlen($long, 'UTF-8'));
        self::assertStringEndsWith('…', $long);
    }

    public function testAllowedModulesAndEntityUrlEnforceRbac(): void
    {
        $none = static fn (string $r, string $a): bool => false;
        self::assertSame([], AuditCatalog::allowedModules($none));
        self::assertFalse(AuditCatalog::canViewActivity($none));
        self::assertNull(AuditCatalog::entityUrl('asset', 10, $none));

        $invOnly = static fn (string $r, string $a): bool => $r === 'inventory:items' && $a === 'view';
        self::assertSame(['inventory'], AuditCatalog::allowedModules($invOnly));
        self::assertFalse(AuditCatalog::canViewActivity($invOnly));
        self::assertSame('/asset/inventory/items/7', AuditCatalog::entityUrl('inventory_item', 7, $invOnly));
        self::assertNull(AuditCatalog::entityUrl('asset', 7, $invOnly));
        self::assertNull(AuditCatalog::entityUrl('inventory_item', 0, $invOnly));
        self::assertNull(AuditCatalog::entityUrl('inventory_item', null, $invOnly));

        $all = static fn (string $r, string $a): bool => true;
        self::assertSame(['assets', 'inventory', 'procurement', 'documents'], AuditCatalog::allowedModules($all));
        self::assertTrue(AuditCatalog::canViewActivity($all));
        self::assertSame('/asset/items/5', AuditCatalog::entityUrl('asset', 5, $all));
        self::assertSame('/asset/approvals?id=9', AuditCatalog::entityUrl('asset_request', 9, $all));
        self::assertSame('/asset/locations/3', AuditCatalog::entityUrl('location', 3, $all));
        self::assertSame('/asset/categories', AuditCatalog::entityUrl('category', 1, $all));
        self::assertSame('/asset/procurement/requests/2', AuditCatalog::entityUrl('procurement_request', 2, $all));
        self::assertSame('/asset/procurement/orders/4', AuditCatalog::entityUrl('procurement_order', 4, $all));
        self::assertSame('/asset/procurement/receipts/6', AuditCatalog::entityUrl('procurement_receipt', 6, $all));
        self::assertSame('/asset/procurement/suppliers', AuditCatalog::entityUrl('procurement_supplier', 8, $all));
        self::assertSame('/asset/documents', AuditCatalog::entityUrl('document', 12, $all));
        self::assertNull(AuditCatalog::entityUrl('audit_log', 1, $all));
        self::assertNull(AuditCatalog::entityUrl('unknown_entity', 1, $all));
        self::assertTrue(AuditCatalog::isValidEntityType('numbering_series'));
        self::assertSame(['assets'], AuditCatalog::allowedModules(static fn (string $r, string $a): bool => $r === 'assets:numbering' && $a === 'view'));
    }

    public function testParsesEthiopianDateRangesInAddisAbabaTimezoneAndValidates(): void
    {
        // Empty bounds are allowed.
        $empty = AuditCatalog::parseEcDateRange(null, '');
        self::assertSame([], $empty['errors']);
        self::assertNull($empty['from_utc']);
        self::assertNull($empty['to_utc']);

        // 08/04/2019 E.C. == 2026-12-17 Gregorian; EAT (UTC+3) midnight -> 21:00 UTC prior day.
        $single = AuditCatalog::parseEcDateRange('8/4/2019', '08/04/2019');
        self::assertSame([], $single['errors']);
        self::assertSame('08/04/2019', $single['from_ec']);
        self::assertSame('08/04/2019', $single['to_ec']);
        self::assertSame('2026-12-16 21:00:00.000000', $single['from_utc']);
        self::assertSame('2026-12-17 21:00:00.000000', $single['to_utc']);

        // Pagume 6 in Ethiopian leap year 2019 E.C. == 2027-09-11 Gregorian.
        $leap = AuditCatalog::parseEcDateRange('06/13/2019', '06/13/2019');
        self::assertSame([], $leap['errors']);
        self::assertSame('2027-09-10 21:00:00.000000', $leap['from_utc']);
        self::assertSame('2027-09-11 21:00:00.000000', $leap['to_utc']);

        // Pagume 6 in non-leap year 2018 E.C. is rejected.
        $nonLeap = AuditCatalog::parseEcDateRange('06/13/2018', null);
        self::assertArrayHasKey('from_ec', $nonLeap['errors']);
        self::assertNull($nonLeap['from_utc']);

        // Reversed range is rejected and bounds are nulled.
        $reversed = AuditCatalog::parseEcDateRange('10/04/2019', '08/04/2019');
        self::assertSame(['to_ec' => 'Start date must be on or before end date.'], $reversed['errors']);
        self::assertNull($reversed['from_utc']);
        self::assertNull($reversed['to_utc']);

        // Malformed end date.
        $badEnd = AuditCatalog::parseEcDateRange('01/01/2019', 'not-a-date');
        self::assertSame(['to_ec' => 'Enter a valid Ethiopian end date (DD/MM/YYYY).'], $badEnd['errors']);
    }
}
