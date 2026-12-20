<?php

declare(strict_types=1);

namespace App\Modules\Assets\Application\UseCases;

use App\Modules\Assets\Domain\AssetStockProfilePrintEligibility;
use App\Modules\Assets\Domain\AssetValidationException;
use App\Modules\Assets\Infrastructure\Repositories\AssetStockProfileRepository;

/** Resolves stock profiles for downstream label rendering without trusting status alone. */
final class SelectAssetStockProfileUseCase
{
    public function __construct(private readonly AssetStockProfileRepository $profiles)
    {
    }

    /**
     * Returns every configured profile with its eligibility diagnostics so invalid active
     * rows remain visible rather than being silently omitted from the print-selection UI.
     *
     * @return list<array{profile:array<string,mixed>,printable:bool,errors:array<string,string>}>
     */
    public function listCandidates(): array
    {
        $candidates = [];
        foreach ($this->profiles->listAll() as $profile) {
            $result = AssetStockProfilePrintEligibility::evaluate($profile);
            $normalizedProfile = $result['profile'];
            $normalizedProfile['id'] = (int) $profile['id'];
            $candidates[] = [
                'profile' => $normalizedProfile,
                'printable' => $result['printable'],
                'errors' => $result['errors'],
            ];
        }
        return $candidates;
    }

    /** @return array<string, mixed> */
    public function requirePrintable(int $id): array
    {
        $profile = $this->profiles->find($id);
        if ($profile === null) {
            throw new AssetValidationException(['stock_profile' => 'The selected stock profile was not found.']);
        }
        $result = AssetStockProfilePrintEligibility::evaluate($profile);
        if (!$result['printable']) {
            throw new AssetValidationException($result['errors']);
        }
        return $result['profile'];
    }
}
