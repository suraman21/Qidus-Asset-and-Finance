<?php

declare(strict_types=1);

namespace App\Tests\Unit\Platform\Search;

use App\Platform\Search\Domain\AmharicNormalizer;
use App\Platform\Search\Domain\SearchCatalog;
use App\Platform\Search\Domain\SearchHighlighter;
use PHPUnit\Framework\TestCase;

final class AmharicNormalizerAndHighlighterTest extends TestCase
{
    public function testFoldsAllStandardAmharicHomophoneFamiliesIdempotently(): void
    {
        $n = new AmharicNormalizer();
        $pairs = [
            // ሀ / ሐ / ኀ / ኸ (incl. 4th order ሃ/ሓ/ኃ/ኻ -> ሀ)
            ['ሀገር', 'ሃገር'],
            ['ሐገር', 'ኃገር'],
            ['ኻያ', 'ሀያ'],
            ['ጸሐፊ', 'ፀሀፊ'],
            ['ጸሃፊ', 'ፀሓፊ'],
            ['ኋላ', 'ሗላ'],
            ['ኋላ', 'ዃላ'],
            // ሰ / ሠ
            ['ሠራተኛ', 'ሰራተኛ'],
            ['ሥራ', 'ስራ'],
            ['ንጉሥ', 'ንጉስ'],
            ['መሣሪያ', 'መሳሪያ'],
            ['ሧ', 'ሷ'],
            // አ / ዐ (incl. 4th order ኣ/ዓ and ኧ -> አ)
            ['ዓመት', 'አመት'],
            ['ኣመት', 'ዐመት'],
            ['ዕቃ', 'እቃ'],
            ['በዓል', 'በአል'],
            // ጸ / ፀ
            ['ጽሕፈት', 'ፅህፈት'],
            ['ሕንፃ', 'ህንጻ'],
            ['ፀሐይ', 'ጸሀይ'],
            ['ፇ', 'ጿ'],
        ];

        foreach ($pairs as [$a, $b]) {
            $na = $n->normalize($a);
            $nb = $n->normalize($b);
            self::assertSame($na, $nb, "Expected {$a} and {$b} to normalize identically");
            self::assertSame($na, $n->normalize($na), "Expected normalization of {$a} to be idempotent");
            self::assertTrue($n->containsEthiopic($a));
        }

        // Ethiopic punctuation, combining gemination marks (U+135F), and zero-width chars.
        self::assertSame('አዲስ አበባ ጽህፈት ቤት', $n->normalize("ዓዲስ፡አበባ። ፅ\u{135F}ሕፈት\u{200B}፣ቤት"));
        self::assertFalse($n->containsEthiopic('HP ProBook 450 G10'));
    }

    public function testNormalizesCodesTokensAndQrEnvelopes(): void
    {
        $n = new AmharicNormalizer();
        self::assertSame('ast-000042', $n->normalizeCode(' AST-000042 '));
        self::assertSame('ast000042', $n->compactCode('AST-000042'));
        self::assertSame(['hp', 'probook', '450'], $n->tokenize('HP ProBook 450 (HP)!'));
        self::assertSame(['a', 'b', 'c'], $n->tokenize('a b c d e f', 3));

        self::assertSame(['query' => 'AST-000001', 'type' => SearchCatalog::TYPE_ASSET], $n->stripQrEnvelope('QIDUS:ASSET:AST-000001'));
        self::assertSame(['query' => 'CST-000007', 'type' => SearchCatalog::TYPE_CUSTODY], $n->stripQrEnvelope('qidus:custody:CST-000007'));
        self::assertSame(['query' => 'ITM-000003', 'type' => SearchCatalog::TYPE_INVENTORY_ITEM], $n->stripQrEnvelope('QIDUS:ITEM:ITM-000003'));
        self::assertSame(['query' => 'LOC-MAIN', 'type' => SearchCatalog::TYPE_LOCATION], $n->stripQrEnvelope('QIDUS:LOCATION:LOC-MAIN'));
        self::assertSame(['query' => 'QIDUS:UNKNOWN:123', 'type' => null], $n->stripQrEnvelope('QIDUS:UNKNOWN:123'));
        self::assertSame(['query' => 'plain text', 'type' => null], $n->stripQrEnvelope('  plain text  '));
    }

    public function testHighlighterMatchesAcrossAmharicHomophonesAndEscapesHtml(): void
    {
        $n = new AmharicNormalizer();
        $tokens = $n->tokenize('ፅህፈት መሳሪያ');
        self::assertSame(
            'የ<mark>ጽሕፈት</mark> ቤት <mark>መሣሪያ</mark>',
            SearchHighlighter::highlight('የጽሕፈት ቤት መሣሪያ', $tokens, $n),
        );

        // Trailing Ethiopic gemination mark stays inside the highlight span safely.
        self::assertSame(
            '<mark>በላ' . "\u{135F}" . '</mark>',
            SearchHighlighter::highlight("በላ\u{135F}", $n->tokenize('በላ'), $n),
        );

        // Strict HTML escaping prevents XSS injection even when matching inside tags.
        $evil = '<script>alert("xss")</script> Laptop';
        $highlighted = SearchHighlighter::highlight($evil, $n->tokenize('script laptop'), $n);
        self::assertStringNotContainsString('<script', $highlighted);
        self::assertSame('&lt;<mark>script</mark>&gt;alert(&quot;xss&quot;)&lt;/<mark>script</mark>&gt; <mark>Laptop</mark>', $highlighted);
    }

    public function testCatalogSafeUrlPathRejectsUnsafeOrCrossWorkspaceLinks(): void
    {
        self::assertSame('/asset/items/12', SearchCatalog::safeUrlPath('/asset/items/12'));
        self::assertSame('/asset/search', SearchCatalog::safeUrlPath('https://evil.example/asset/items/1'));
        self::assertSame('/asset/search', SearchCatalog::safeUrlPath('//evil.example/asset/items/1'));
        self::assertSame('/asset/search', SearchCatalog::safeUrlPath('/admin/users'));
        self::assertSame('/asset/search', SearchCatalog::safeUrlPath('/finance/ledger'));
        self::assertSame('/asset/search', SearchCatalog::safeUrlPath("/asset/items/1\r\nSet-Cookie: a=1"));
        self::assertSame('/asset/search', SearchCatalog::safeUrlPath('javascript:alert(1)'));
    }
}
