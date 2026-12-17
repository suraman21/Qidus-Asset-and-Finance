<?php

declare(strict_types=1);

namespace App\Platform\Identity;

use InvalidArgumentException;

final class PasswordPolicy
{
    public const MIN_CHARACTERS = 12;

    public static function validate(string $password): void
    {
        if (!mb_check_encoding($password, 'UTF-8')) {
            throw new InvalidArgumentException('Password must be valid UTF-8.');
        }
        if (mb_strlen($password, 'UTF-8') < self::MIN_CHARACTERS) {
            throw new InvalidArgumentException('Password must contain at least 12 characters.');
        }
        // PASSWORD_DEFAULT may be bcrypt on supported shared hosts; bcrypt only
        // processes 72 bytes. Reject longer input rather than silently truncate.
        if (strlen($password) > 72) {
            throw new InvalidArgumentException('Password must not exceed 72 UTF-8 bytes on this deployment.');
        }
    }
}
