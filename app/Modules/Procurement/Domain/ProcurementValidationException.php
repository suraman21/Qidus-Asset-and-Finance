<?php

declare(strict_types=1);

namespace App\Modules\Procurement\Domain;

use RuntimeException;

/**
 * Carries field-level validation errors for Procurement use cases without leaking internals.
 */
final class ProcurementValidationException extends RuntimeException
{
    /** @param array<string, string> $errors */
    public function __construct(
        private readonly array $errors,
        string $message = 'Please review the highlighted fields.',
    ) {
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
