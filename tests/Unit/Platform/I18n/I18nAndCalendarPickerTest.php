<?php

declare(strict_types=1);

namespace App\Tests\Unit\Platform\I18n;

use App\Core\Errors\ErrorPage;
use App\Modules\Assets\Application\DTOs\AssetDashboardSnapshot;
use App\Modules\Assets\Presentation\Web\AssetDashboardController;
use App\Platform\Calendar\EthiopianCalendar;
use App\Platform\Calendar\EthiopianDate;
use App\Platform\I18n\Locale;
use App\Platform\I18n\Translator;
use App\Platform\Identity\Presentation\Web\UserManagementController;
use App\Platform\Monitoring\Application\SystemOverviewSnapshot;
use App\Platform\Monitoring\Presentation\Web\SystemOverviewController;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class I18nAndCalendarPickerTest extends TestCase
{
    /** @var array<string, mixed>|null */
    private ?array $savedSession = null;

    /** @var array<string, mixed> */
    private array $savedCookie = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedSession = isset($_SESSION) && is_array($_SESSION) ? $_SESSION : null;
        $this->savedCookie = $_COOKIE;
        Locale::set(Locale::ENGLISH);
        Translator::resetCache();
    }

    protected function tearDown(): void
    {
        Locale::set(Locale::ENGLISH);
        Translator::resetCache();
        unset($GLOBALS['__qdp_config_emitted']);
        $_COOKIE = $this->savedCookie;
        if ($this->savedSession === null) {
            unset($_SESSION);
        } else {
            $_SESSION = $this->savedSession;
        }
        parent::tearDown();
    }

    public function testLocaleAllowlistCookieAndSafeReturnPath(): void
    {
        self::assertTrue(Locale::isSupported('en'));
        self::assertTrue(Locale::isSupported('am'));
        self::assertFalse(Locale::isSupported('fr'));
        self::assertFalse(Locale::isSupported('EN'));
        self::assertFalse(Locale::isSupported(null));
        self::assertFalse(Locale::isSupported(['am']));

        self::assertSame('en', Locale::normalize('fr'));
        self::assertSame('am', Locale::normalize('am'));

        Locale::set('am');
        self::assertSame('am', Locale::current());
        self::assertTrue(Locale::isAmharic());
        self::assertFalse(Locale::isAmharic('en'));

        Locale::set('invalid');
        self::assertSame('en', Locale::current());

        $insecureCookie = Locale::buildSetCookieHeader('am', false);
        self::assertStringContainsString('qidus_locale=am', $insecureCookie);
        self::assertStringContainsString('HttpOnly', $insecureCookie);
        self::assertStringContainsString('SameSite=Lax', $insecureCookie);
        self::assertStringContainsString('Path=/', $insecureCookie);
        self::assertStringContainsString('Max-Age=31536000', $insecureCookie);
        self::assertStringNotContainsString('Secure', $insecureCookie);

        $secureCookie = Locale::buildSetCookieHeader('fr', true);
        self::assertStringContainsString('qidus_locale=en', $secureCookie);
        self::assertStringContainsString('Secure', $secureCookie);

        // Allowed same-origin relative paths.
        self::assertSame('/admin/overview', Locale::safeReturnPath('/admin/overview', '/login'));
        self::assertSame('/asset/register?q=hp&view=cards', Locale::safeReturnPath('/asset/register?q=hp&view=cards', '/login'));
        self::assertSame('/asset/items/12?panel=edit', Locale::safeReturnPath('/asset/items/12?panel=edit', '/login'));

        // Rejected open-redirect, traversal, control-byte, and POST-only targets.
        $unsafe = [
            null,
            '',
            '   ',
            'https://evil.example/phish',
            'http://127.0.0.1/',
            '//evil.example/path',
            '/\\evil.example',
            '/%2f%2fevil.example',
            '/%5cevil.example',
            '/admin/../login',
            '/login?a=1%0d%0aSet-Cookie:x=1',
            "javascript:alert(1)",
            'relative/no-slash',
            '/locale',
            '/locale?x=1',
            '/logout',
            '/' . str_repeat('a', 600),
        ];
        foreach ($unsafe as $candidate) {
            self::assertSame('/login', Locale::safeReturnPath($candidate, '/login'), 'Rejected candidate failed: ' . var_export($candidate, true));
        }
    }

    public function testDetectFromGlobalsPrefersSessionOverCookieAndDefaultsToEnglish(): void
    {
        unset($_SESSION);
        $_COOKIE = [];
        self::assertSame('en', Locale::detectFromGlobals());

        $_COOKIE = [Locale::COOKIE_NAME => 'am'];
        self::assertSame('am', Locale::detectFromGlobals());

        $_SESSION = [Locale::SESSION_KEY => 'en'];
        self::assertSame('en', Locale::detectFromGlobals());

        $_SESSION = [Locale::SESSION_KEY => 'bogus'];
        self::assertSame('am', Locale::detectFromGlobals());

        $_COOKIE = [Locale::COOKIE_NAME => 'bogus'];
        self::assertSame('en', Locale::detectFromGlobals());
    }

    public function testEnglishAndAmharicCatalogsHaveFullKeyAndPlaceholderParity(): void
    {
        $langRoot = dirname(__DIR__, 4) . '/resources/lang';
        $domains = ['common', 'auth', 'errors', 'calendar', 'admin', 'assets', 'inventory', 'procurement', 'documents', 'audit', 'reports', 'search'];

        foreach ($domains as $domain) {
            $en = require $langRoot . '/en/' . $domain . '.php';
            $am = require $langRoot . '/am/' . $domain . '.php';

            self::assertIsArray($en, "en/{$domain}.php must return array");
            self::assertIsArray($am, "am/{$domain}.php must return array");

            $enKeys = array_keys($en);
            $amKeys = array_keys($am);
            sort($enKeys);
            sort($amKeys);
            self::assertSame($enKeys, $amKeys, "Key mismatch between en and am in domain '{$domain}'");

            foreach ($en as $key => $enVal) {
                $amVal = $am[$key];
                if (is_string($enVal)) {
                    self::assertIsString($amVal, "am/{$domain}.{$key} must be string");
                    self::assertNotSame('', trim($amVal), "am/{$domain}.{$key} must not be empty");

                    preg_match_all('/:([a-zA-Z0-9_]+)/', $enVal, $enMatches);
                    preg_match_all('/:([a-zA-Z0-9_]+)/', $amVal, $amMatches);
                    $enPh = array_values(array_unique($enMatches[1]));
                    $amPh = array_values(array_unique($amMatches[1]));
                    sort($enPh);
                    sort($amPh);
                    self::assertSame($enPh, $amPh, "Placeholder mismatch for {$domain}.{$key}");
                }
            }
        }
    }

    public function testTranslatorTextEscapingChoiceAndMessagePatterns(): void
    {
        self::assertSame('Asset Dashboard', Translator::text('assets.dash_title'));
        self::assertSame('የንብረት አጠቃላይ እይታ', Translator::text('assets.dash_title', [], 'am'));
        self::assertSame('assets.does_not_exist_key', Translator::text('assets.does_not_exist_key'));

        // XSS escaping via Translator::e().
        $escaped = Translator::e('assets.reg_next_badge', ['code' => '<script>x</script>']);
        self::assertStringNotContainsString('<script>', $escaped);
        self::assertStringContainsString('&lt;script&gt;x&lt;/script&gt;', $escaped);

        // Singular / plural choice formatting.
        self::assertSame('1 individual asset will be created', Translator::choice('assets.will_create_one', 'assets.will_create_many', 1));
        self::assertSame('5 individual assets will be created', Translator::choice('assets.will_create_one', 'assets.will_create_many', 5));

        // Message translation is pass-through in English.
        self::assertSame('Amount cannot be negative.', Translator::message('Amount cannot be negative.', 'en'));
        self::assertSame(
            'የገንዘብ መጠን አሉታዊ ሊሆን አይችልም።',
            Translator::message('Amount cannot be negative.', 'am'),
        );

        // Regex rule & nested capture translation in Amharic.
        $pagumeErr = Translator::message('Invalid day 6 for Ethiopian month 13/2018 (max 5).', 'am');
        self::assertStringContainsString('13/2018', $pagumeErr);
        self::assertStringContainsString('6', $pagumeErr);
        self::assertStringContainsString('5', $pagumeErr);
        self::assertStringNotContainsString('Invalid day', $pagumeErr);

        $nested = Translator::message('Line 2: Unit cost — Amount cannot be negative.', 'am');
        self::assertSame('መስመር 2፡ የአንዱ ዋጋ — የገንዘብ መጠን አሉታዊ ሊሆን አይችልም።', $nested);

        $warranty = Translator::message('Warranty expiry: Invalid day 6 for Ethiopian month 13/2018 (max 5).', 'am');
        self::assertStringStartsWith('የዋስትና ማብቂያ ቀን፡ ', $warranty);
        self::assertStringNotContainsString('Invalid day', $warranty);

        // Unknown message passes through untouched.
        self::assertSame('Custom unmapped text', Translator::message('Custom unmapped text', 'am'));
    }

    public function testEthiopianCalendarLocalizedFormattingMonthGridAndPickerConfig(): void
    {
        // Parsing accepts both E.C. and ዓ.ም.
        $d = EthiopianDate::parse('08/04/2019 ዓ.ም.');
        self::assertSame('08/04/2019', $d->formatStorage());
        self::assertSame('08/04/2019 E.C.', $d->formatDisplay('en'));
        self::assertSame('08/04/2019 ዓ.ም.', $d->formatDisplay('am'));

        $leapPagume = EthiopianDate::parse('06/13/2019 ዓ.ም.');
        self::assertSame(13, $leapPagume->month);
        self::assertSame(6, $leapPagume->day);

        // Formal institutional Amharic month spelling (13 months, 0-indexed).
        $amMonths = EthiopianCalendar::monthNames('am');
        self::assertCount(13, $amMonths);
        self::assertTrue(array_is_list($amMonths));
        self::assertSame('መስከረም', $amMonths[0]);
        self::assertSame('ኅዳር', $amMonths[2]);
        self::assertSame('ታኅሣሥ', $amMonths[3]);
        self::assertSame('ሐምሌ', $amMonths[10]);
        self::assertSame('ጳጉሜን', $amMonths[12]);

        // Long date formatting (08/04/2019 E.C. = 2026-12-17 = Thursday).
        self::assertSame('Thursday, Tahsas 8, 2019 E.C.', EthiopianCalendar::formatLongDate($d, 'en'));
        self::assertSame('ሐሙስ፣ ታኅሣሥ 8 ቀን 2019 ዓ.ም.', EthiopianCalendar::formatLongDate($d, 'am'));
        self::assertSame('', EthiopianCalendar::formatLongDateFromStored('invalid'));
        self::assertSame('08/04/2019 ዓ.ም.', EthiopianCalendar::formatStoredDate('08/04/2019', 'am'));

        // Month grid backed by Kenat strips all Gregorian fields and handles Pagume 5 vs 6.
        $pagume2018 = EthiopianCalendar::monthGrid(2018, 13, 'am');
        self::assertSame(5, $pagume2018['days_in_month']);
        self::assertFalse($pagume2018['is_leap_year']);
        self::assertSame('ጳጉሜን', $pagume2018['month_name']);
        self::assertCount(5, array_filter($pagume2018['cells'], static fn (?array $c): bool => $c !== null));

        $pagume2019 = EthiopianCalendar::monthGrid(2019, 13, 'en');
        self::assertSame(6, $pagume2019['days_in_month']);
        self::assertTrue($pagume2019['is_leap_year']);
        $nonNull = array_values(array_filter($pagume2019['cells'], static fn (?array $c): bool => $c !== null));
        self::assertCount(6, $nonNull);
        self::assertArrayNotHasKey('gregorian', $nonNull[0]);
        self::assertArrayNotHasKey('holidays', $nonNull[0]);
        self::assertSame(6, $nonNull[5]['weekday']); // Saturday

        // Picker config is JSON-serializable, 0-indexed, Ethiopian-only.
        $cfg = EthiopianCalendar::pickerConfig('am');
        self::assertSame('am', $cfg['locale']);
        self::assertMatchesRegularExpression('/\A\d{2}\/\d{2}\/\d{4}\z/', $cfg['today']);
        self::assertSame(1900, $cfg['minYear']);
        self::assertSame(2090, $cfg['maxYear']);
        self::assertSame(1, $cfg['weekStart']);
        self::assertSame('ዓ.ም.', $cfg['era']);
        self::assertCount(13, $cfg['months']);
        self::assertCount(7, $cfg['weekdays']);
        self::assertCount(7, $cfg['weekdaysShort']);
        self::assertSame('እሑድ', $cfg['weekdays'][0]);
        self::assertArrayNotHasKey('gregorian', $cfg);
    }

    public function testEthiopianDateRejectsInvalidPagumeWithAmharicSuffix(): void
    {
        $this->expectException(InvalidArgumentException::class);
        EthiopianDate::parse('06/13/2018 ዓ.ም.');
    }

    public function testViewsAndComponentsRenderAmharicUnderStrictCsp(): void
    {
        Locale::set(Locale::AMHARIC);
        $publicRoot = dirname(__DIR__, 4) . '/public';
        $csrf = str_repeat('e', 64);

        // ErrorPage
        $errHtml = ErrorPage::html('QIDUS-403-TEST', 'መዳረሻ ተከልክሏል', 'ፈቃድ የለዎትም።', '/login', 'ወደ መግቢያ', null, $csrf, $csrf);
        self::assertStringContainsString('<html lang="am">', $errHtml);
        self::assertStringContainsString('/assets/css/i18n.css?v=', $errHtml);
        self::assertStringContainsString('action="/locale"', $errHtml);
        self::assertStringNotContainsString('<script', $errHtml);
        self::assertDoesNotMatchRegularExpression('/\sstyle\s*=|\son[a-z]+\s*=/i', $errHtml);

        // AssetDashboard
        $snap = new AssetDashboardSnapshot(
            schemaReady: true,
            period: AssetDashboardSnapshot::PERIOD_MONTH,
            fiscalYearLabel: '2019 E.C.',
            generatedEc: '08/04/2019 E.C. · 10:00',
            totalAssets: 0,
            inServiceCount: 0,
            underRepairCount: 0,
            retiredCount: 0,
            fullyDepreciatedCount: 0,
            totalCostCents: 0,
            totalDepreciationCents: 0,
            totalNbvCents: 0,
            awaitingCount: 0,
            urgentAwaitingCount: 0,
            pendingDisposalCount: 0,
            pendingPurchaseCount: 0,
            awaitingSummary: null,
            registerOpenedLabel: null,
            lastIssuedLabel: null,
            nextAssetNumber: 'AST-000001',
            activeCategoryCount: 0,
            categories: [],
            recentEvents: [],
            awaitingRequests: [],
            pipelineAdditions: [],
            attentionItems: [],
        );
        $dashHtml = AssetDashboardController::renderHtml($snap, 'ዮናስ', $csrf, $publicRoot);
        self::assertStringContainsString('<html lang="am">', $dashHtml);
        self::assertStringContainsString('የንብረት አጠቃላይ እይታ', $dashHtml);
        self::assertStringContainsString('2019 ዓ.ም.', $dashHtml);
        self::assertStringContainsString('ብር', $dashHtml);
        self::assertStringContainsString('action="/locale"', $dashHtml);
        self::assertStringNotContainsString('<script', $dashHtml);
        self::assertDoesNotMatchRegularExpression('/\sstyle\s*=|\son[a-z]+\s*=/i', $dashHtml);

        // SystemOverview
        $ovSnap = new SystemOverviewSnapshot(
            checkedAtUtc: '2026-12-17 10:00 UTC',
            environment: 'production',
            isProduction: true,
            httpsActive: true,
            phpVersion: '8.5.0',
            databaseEngine: 'MariaDB 11.4',
            databaseLatencyMs: 2,
            schemaVersion: '1.4.0',
            installedAtUtc: '2026-12-01 08:00 UTC',
            databaseStatus: 'connected',
            overallStatus: 'healthy_partial',
            verifiedChecksPassing: 1,
            verifiedChecksTotal: 1,
            unmonitoredServicesCount: 0,
            services: [],
            identity: [
                'total' => 1, 'active' => 1, 'disabled' => 0, 'locked' => 0,
                'super_admins_active' => 1, 'roles' => 1, 'policies' => 1,
                'assignments' => 1, 'active_throttles' => 0, 'failed_logins_24h' => 0,
                'last_login_at_utc' => null, 'mfa_status' => 'not_configured',
            ],
            auditAvailable: true,
            recentActivity: [],
            alerts: [],
            criticalAlertCount: 0,
            warningAlertCount: 0,
        );
        $ovHtml = SystemOverviewController::renderHtml($ovSnap, 'አስተዳዳሪ', $csrf, true, $publicRoot);
        self::assertStringContainsString('<html lang="am">', $ovHtml);
        self::assertStringContainsString('የሥርዓት አጠቃላይ እይታ', $ovHtml);
        self::assertStringNotContainsString('<script', $ovHtml);

        // UserManagement
        $umHtml = UserManagementController::renderHtml(
            ['id' => 1, 'display_name' => 'አስተዳዳሪ'],
            [],
            ['super_admin'],
            [['name' => 'super_admin', 'description' => '', 'is_system' => true, 'user_count' => 1]],
            ['total' => 1, 'active' => 1, 'disabled' => 0, 'locked' => 0, 'super_admins_active' => 1, 'roles' => 1],
            ['overview' => true, 'create' => true, 'update' => true, 'deactivate' => true, 'reset' => true],
            ['q' => '', 'status' => '', 'role' => '', 'page' => 1, 'page_size' => 25, 'total_pages' => 1, 'filtered_total' => 0, 'open_panel' => '', 'open_user_id' => 0],
            $csrf,
            null,
            'production',
            true,
            $publicRoot,
        );
        self::assertStringContainsString('<html lang="am">', $umHtml);
        self::assertStringContainsString('የተጠቃሚ መለያዎች', $umHtml);
        self::assertStringNotContainsString('<script', $umHtml);

        // Ethiopian datepicker component emits #qdp-locale-config only once across two inputs.
        $GLOBALS['__qdp_config_emitted'] = false;
        ob_start();
        $dpId = 'f-one';
        $dpName = 'date_one';
        $dpValue = '08/04/2019';
        $dpRequired = true;
        $dpPlaceholder = 'DD/MM/YYYY';
        $dpDescribedBy = null;
        $dpInputClass = 'ap-input';
        require dirname(__DIR__, 4) . '/resources/views/components/ethiopian-datepicker.php';
        $dpId = 'f-two';
        $dpName = 'date_two';
        $dpValue = '';
        $dpRequired = false;
        require dirname(__DIR__, 4) . '/resources/views/components/ethiopian-datepicker.php';
        $dpHtml = (string) ob_get_clean();

        self::assertSame(1, substr_count($dpHtml, 'id="qdp-locale-config"'));
        self::assertSame(2, substr_count($dpHtml, 'data-qdp="ethiopian"'));
        self::assertStringContainsString('ታኅሣሥ', $dpHtml);
        self::assertStringContainsString('ሐሙስ፣ ታኅሣሥ 8 ቀን 2019 ዓ.ም.', $dpHtml);
        self::assertStringNotContainsString('<script', $dpHtml);
        self::assertDoesNotMatchRegularExpression('/\sstyle\s*=|\son[a-z]+\s*=/i', $dpHtml);
    }
}
