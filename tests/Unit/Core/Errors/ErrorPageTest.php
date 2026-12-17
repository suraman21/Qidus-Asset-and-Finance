<?php

declare(strict_types=1);

namespace App\Tests\Unit\Core\Errors;

use App\Core\Errors\ErrorPage;
use PHPUnit\Framework\TestCase;

final class ErrorPageTest extends TestCase
{
    public function testRendersReferenceCodeActionAndSafeUserMessage(): void
    {
        $html = ErrorPage::html(
            'QIDUS-APP-ABC123',
            'Something went wrong',
            'Please try again.',
            '/login',
            'Go to sign in',
        );

        self::assertStringContainsString('QIDUS-APP-ABC123', $html);
        self::assertStringContainsString('Please try again.', $html);
        self::assertStringContainsString('href="/login"', $html);
        self::assertStringContainsString('Go to sign in', $html);
        self::assertStringContainsString('/assets/css/error.css?v=', $html);
        self::assertStringNotContainsString('Slim Application Error', $html);
    }

    public function testEscapesErrorDetailsAndRejectsExternalActionUrl(): void
    {
        $html = ErrorPage::html(
            'QIDUS-APP-ABC123',
            '<script>alert(1)</script>',
            'A <b>safe</b> message',
            '//attacker.example',
            'Continue',
        );

        self::assertStringNotContainsString('<script>alert(1)</script>', $html);
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
        self::assertStringContainsString('A &lt;b&gt;safe&lt;/b&gt; message', $html);
        self::assertStringContainsString('href="/login"', $html);
        self::assertStringNotContainsString('href="//attacker.example"', $html);
    }

    public function testCanShowActionableInstructionsWithoutAButton(): void
    {
        $html = ErrorPage::html(
            'QIDUS-SEC-ABC123',
            'Secure connection required',
            'Use HTTPS and reload.',
            null,
            null,
            'Open the HTTPS version of the site.',
        );

        self::assertStringContainsString('Use HTTPS and reload.', $html);
        self::assertStringContainsString('Open the HTTPS version of the site.', $html);
        self::assertStringNotContainsString('class="error-action"', $html);
        self::assertStringNotContainsString('action="/logout"', $html);
    }

    public function testRendersOptionalEscapedSignOutFormAlongsidePrimaryAction(): void
    {
        $html = ErrorPage::html(
            'QIDUS-403-ABC123',
            'You do not have access to this page',
            'Your current account is not authorized.',
            '/admin/users',
            'Go to user accounts',
            'Contact your Super Administrator.',
            'tok"en<123>',
        );

        self::assertStringContainsString('class="error-actions"', $html);
        self::assertStringContainsString('href="/admin/users"', $html);
        self::assertStringContainsString('method="post" action="/logout"', $html);
        self::assertStringContainsString('value="tok&quot;en&lt;123&gt;"', $html);
        self::assertStringContainsString('Sign out', $html);
    }
}
