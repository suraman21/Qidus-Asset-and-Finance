<?php

declare(strict_types=1);

namespace App\Platform\Numbering;

use RuntimeException;

/**
 * Field-keyed validation error raised when updating document numbering series.
 */
final class NumberingValidationException extends RuntimeException
{
    /** @param array<string, string> $errors */
    public function __construct(private readonly array $errors, string $message = 'Numbering configuration validation failed.')
    {
        parent::__construct($message);
    }

    /** @return array<string, string> */
    public function errors(): array
    {
        return $this->errors;
    }

    public function firstError(): string
    {
        foreach ($this->errors as $err) {
            return $err;
        }
        return $this->getMessage();
    }
}
