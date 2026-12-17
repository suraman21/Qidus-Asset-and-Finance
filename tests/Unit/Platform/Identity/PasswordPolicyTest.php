<?php

declare(strict_types=1);

namespace App\Tests\Unit\Platform\Identity;

use App\Platform\Identity\PasswordPolicy;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PasswordPolicyTest extends TestCase
{
    public function testAcceptsLongPassphraseWithoutCompositionRules(): void
    {
        PasswordPolicy::validate('a secure passphrase');
        self::assertTrue(true);
    }

    #[DataProvider('invalidPasswords')]
    public function testRejectsPasswordsOutsidePolicy(string $password): void
    {
        $this->expectException(InvalidArgumentException::class);
        PasswordPolicy::validate($password);
    }

    public static function invalidPasswords(): iterable
    {
        yield 'too short' => ['short'];
        yield 'bcrypt byte ceiling' => [str_repeat('é', 37)];
    }
}
