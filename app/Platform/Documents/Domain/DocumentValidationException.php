<?php

declare(strict_types=1);

namespace App\Platform\Documents\Domain;

use RuntimeException;

/**
 * Domain validation exception carrying field-keyed messages for document uploads and mutations.
 */
final class DocumentValidationException extends RuntimeException
{
    /** @param array<string, string> $errors */
    public function __construct(private readonly array $errors)
    {
        $first = reset($errors);
        parent::__construct(is_string($first) && $first !== '' ? $first : 'Document validation failed.');
    }

    /** @return array<string, string> */
    public function errors(): array
    {
        return $this->errors;
    }

    public function firstError(): string
    {
        foreach ($this->errors as $message) {
            if ($message !== '') {
                return $message;
            }
        }
        return 'Document validation failed.';
    }
}
