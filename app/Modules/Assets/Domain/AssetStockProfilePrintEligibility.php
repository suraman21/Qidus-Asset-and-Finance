<?php

declare(strict_types=1);

namespace App\Modules\Assets\Domain;

/** Shared server-side guard for label print selection and SVG generation. */
final class AssetStockProfilePrintEligibility
{
    /**
     * @param array<string, mixed> $profile
     * @return array{printable:bool, profile:array<string,mixed>, errors:array<string,string>}
     */
    public static function evaluate(array $profile): array
    {
        $errors = [];
        if (($profile['status'] ?? null) !== 'active') {
            $errors['status'] = 'Only active stock profiles can be used for printing.';
        }

        $validated = AssetStockProfileGeometry::normalize($profile, true);
        $errors = array_merge($errors, $validated['errors']);
        $normalized = $validated['profile'];
        $normalized['status'] = (string) ($profile['status'] ?? '');

        return [
            'printable' => $errors === [],
            'profile' => $normalized,
            'errors' => $errors,
        ];
    }
}
