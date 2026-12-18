<?php

declare(strict_types=1);

namespace App\Platform\Numbering;

use App\Platform\Audit\BusinessAuditWriter;
use PDO;
use Throwable;

/**
 * Atomic, concurrency-safe batch updater for document numbering series (S-04).
 *
 * Enforces:
 * - Forward-only `next_number` (can never move backward below current counter).
 * - Immutable `prefix` once a series has issued at least one code (`last_issued_code !== null` or `next_number > 1`).
 * - Unique prefixes across all configured series (case-insensitive).
 * - Uppercase ASCII prefix (`^[A-Z][A-Z0-9]{1,7}$`) and zero-pad width `4..12`.
 * - Formatted preview code length `<= 38` (fits VARCHAR(40) columns and QR payloads).
 * - Diff-only append-only business audit events (`entity_type = 'numbering_series'`).
 * - Series never reset yearly; resetting is intentionally unsupported.
 */
final class ManageNumberingSeriesUseCase
{
    public const int MIN_DIGITS = 4;
    public const int MAX_DIGITS = 12;
    public const int MAX_NEXT_NUMBER = 999_999_999_999;
    public const int MAX_FORMATTED_LENGTH = 38;

    public function __construct(
        private readonly PDO $pdo,
        private readonly BusinessAuditWriter $audit,
    ) {
    }

    public static function normalizePrefix(string $raw): string
    {
        return strtoupper(trim($raw));
    }

    public static function isValidPrefix(string $prefix): bool
    {
        return preg_match('/\A[A-Z][A-Z0-9]{1,7}\z/', $prefix) === 1;
    }

    /**
     * Returns true once a series has issued or advanced past its initial counter,
     * locking its prefix permanently so historical and future references stay consistent.
     *
     * @param array{next_number:int|string, last_issued_code:?string} $row
     */
    public static function isPrefixLocked(array $row): bool
    {
        return $row['last_issued_code'] !== null || (int) $row['next_number'] > 1;
    }

    /**
     * @param array<string, mixed> $input Expected shape: `series[KEY][prefix|digits|next_number]`.
     * @return array{updated:int, series_keys:list<string>}
     * @throws NumberingValidationException
     */
    public function saveBatch(array $input, int $actorUserId, string $actorName): array
    {
        $submitted = $input['series'] ?? null;
        if (!is_array($submitted) || $submitted === []) {
            throw new NumberingValidationException(['_form' => 'No numbering series were submitted.']);
        }

        $startedTx = !$this->pdo->inTransaction();
        if ($startedTx) {
            $this->pdo->beginTransaction();
        }

        try {
            $rows = $this->pdo->query(
                'SELECT series_key, prefix, digits, next_number, last_issued_code
                   FROM asset_sequences
                  ORDER BY series_key ASC
                    FOR UPDATE'
            )->fetchAll(PDO::FETCH_ASSOC);

            /** @var array<string, array{series_key:string, prefix:string, digits:int, next_number:int, last_issued_code:?string}> $currentByKey */
            $currentByKey = [];
            foreach ($rows as $row) {
                $key = (string) $row['series_key'];
                $currentByKey[$key] = [
                    'series_key' => $key,
                    'prefix' => (string) $row['prefix'],
                    'digits' => (int) $row['digits'],
                    'next_number' => (int) $row['next_number'],
                    'last_issued_code' => $row['last_issued_code'] !== null ? (string) $row['last_issued_code'] : null,
                ];
            }

            /** @var array<string, string> $errors */
            $errors = [];
            /** @var array<string, array{prefix:string, digits:int, next_number:int}> $proposed */
            $proposed = [];
            foreach ($currentByKey as $key => $cur) {
                $proposed[$key] = [
                    'prefix' => $cur['prefix'],
                    'digits' => $cur['digits'],
                    'next_number' => $cur['next_number'],
                ];
            }

            /** @var array<string, true> $submittedKeys */
            $submittedKeys = [];
            foreach ($submitted as $rawKey => $fields) {
                $key = strtoupper(trim((string) $rawKey));
                if (!isset($currentByKey[$key])) {
                    $errors['series.' . $key] = sprintf('Unknown numbering series "%s".', $key);
                    continue;
                }
                if (!is_array($fields)) {
                    $errors['series.' . $key] = sprintf('Invalid input submitted for series %s.', $key);
                    continue;
                }
                $submittedKeys[$key] = true;

                $cur = $currentByKey[$key];
                $locked = self::isPrefixLocked($cur);

                // Prefix: if locked and omitted (disabled input), keep current prefix.
                $rawPrefix = array_key_exists('prefix', $fields) ? trim((string) $fields['prefix']) : $cur['prefix'];
                $prefix = self::normalizePrefix($rawPrefix);
                if ($locked) {
                    if ($prefix !== strtoupper($cur['prefix'])) {
                        $errors[$key . '.prefix'] = sprintf(
                            'Prefix for %s cannot be changed after numbers have been issued.',
                            $key,
                        );
                    }
                    $prefix = $cur['prefix'];
                } elseif (!self::isValidPrefix($prefix)) {
                    $errors[$key . '.prefix'] = sprintf(
                        'Prefix for %s must be 2 to 8 uppercase letters or digits starting with a letter.',
                        $key,
                    );
                }

                // Digits: integer 4..12.
                $rawDigits = trim((string) ($fields['digits'] ?? (string) $cur['digits']));
                $digits = $cur['digits'];
                if (preg_match('/\A[0-9]+\z/', $rawDigits) !== 1) {
                    $errors[$key . '.digits'] = sprintf(
                        'Digits for %s must be a whole number between %d and %d.',
                        $key,
                        self::MIN_DIGITS,
                        self::MAX_DIGITS,
                    );
                } else {
                    $digits = (int) $rawDigits;
                    if ($digits < self::MIN_DIGITS || $digits > self::MAX_DIGITS) {
                        $errors[$key . '.digits'] = sprintf(
                            'Digits for %s must be a whole number between %d and %d.',
                            $key,
                            self::MIN_DIGITS,
                            self::MAX_DIGITS,
                        );
                    }
                }

                // Next number: forward-only integer >= current next_number.
                $rawNext = trim((string) ($fields['next_number'] ?? (string) $cur['next_number']));
                $rawNext = str_replace([',', ' '], '', $rawNext);
                $nextNum = $cur['next_number'];
                if (preg_match('/\A[0-9]+\z/', $rawNext) !== 1 || strlen($rawNext) > 12) {
                    $errors[$key . '.next_number'] = sprintf(
                        'Next number for %s must be a positive whole number.',
                        $key,
                    );
                } else {
                    $nextNum = (int) $rawNext;
                    if ($nextNum < $cur['next_number']) {
                        $errors[$key . '.next_number'] = sprintf(
                            'Next number for %s cannot be less than the current value (%d).',
                            $key,
                            $cur['next_number'],
                        );
                    } elseif ($nextNum > self::MAX_NEXT_NUMBER) {
                        $errors[$key . '.next_number'] = sprintf(
                            'Next number for %s cannot exceed %s.',
                            $key,
                            number_format(self::MAX_NEXT_NUMBER),
                        );
                    }
                }

                if (!isset($errors[$key . '.prefix']) && !isset($errors[$key . '.digits']) && !isset($errors[$key . '.next_number'])) {
                    $formatted = SequenceNumberGenerator::formatCode($prefix, $digits, $nextNum);
                    if (strlen($formatted) > self::MAX_FORMATTED_LENGTH) {
                        $errors[$key . '.prefix'] = sprintf(
                            'Formatted code for %s exceeds the maximum length of %d characters.',
                            $key,
                            self::MAX_FORMATTED_LENGTH,
                        );
                    }
                }

                $proposed[$key] = [
                    'prefix' => $prefix,
                    'digits' => $digits,
                    'next_number' => $nextNum,
                ];
            }

            // Cross-series prefix uniqueness across ALL configured rows (not only submitted subset).
            /** @var array<string, list<string>> $prefixOwners */
            $prefixOwners = [];
            foreach ($proposed as $key => $vals) {
                $isLocked = $current[$key]['last_issued_code'] !== null || $current[$key]['next_number'] > 1;
                if (isset($errors[$key . '.prefix']) && !$isLocked) {
                    continue;
                }
                if (!self::isValidPrefix($vals['prefix'])) {
                    continue;
                }
                $norm = strtoupper($vals['prefix']);
                $prefixOwners[$norm][] = $key;
            }
            foreach ($prefixOwners as $normPrefix => $owners) {
                if (count($owners) < 2) {
                    continue;
                }
                foreach ($owners as $ownerKey) {
                    if (isset($submittedKeys[$ownerKey]) && !isset($errors[$ownerKey . '.prefix'])) {
                        $others = array_values(array_filter($owners, static fn (string $k): bool => $k !== $ownerKey));
                        $errors[$ownerKey . '.prefix'] = sprintf(
                            'Prefix %s is already used by series %s.',
                            $normPrefix,
                            implode(', ', $others),
                        );
                    }
                }
            }

            if ($errors !== []) {
                throw new NumberingValidationException($errors);
            }

            $updateStmt = $this->pdo->prepare(
                'UPDATE asset_sequences
                    SET prefix = :prefix,
                        digits = :digits,
                        next_number = :next_number,
                        updated_at = UTC_TIMESTAMP(6)
                  WHERE series_key = :series_key'
            );

            $updatedKeys = [];
            foreach ($currentByKey as $key => $cur) {
                $next = $proposed[$key];
                if (
                    $next['prefix'] === $cur['prefix']
                    && $next['digits'] === $cur['digits']
                    && $next['next_number'] === $cur['next_number']
                ) {
                    continue;
                }

                $updateStmt->execute([
                    ':prefix' => $next['prefix'],
                    ':digits' => $next['digits'],
                    ':next_number' => $next['next_number'],
                    ':series_key' => $key,
                ]);

                $beforeCode = SequenceNumberGenerator::formatCode($cur['prefix'], $cur['digits'], $cur['next_number']);
                $afterCode = SequenceNumberGenerator::formatCode($next['prefix'], $next['digits'], $next['next_number']);
                $changes = [];
                if ($next['prefix'] !== $cur['prefix']) {
                    $changes[] = sprintf('prefix %s -> %s', $cur['prefix'], $next['prefix']);
                }
                if ($next['digits'] !== $cur['digits']) {
                    $changes[] = sprintf('digits %d -> %d', $cur['digits'], $next['digits']);
                }
                if ($next['next_number'] !== $cur['next_number']) {
                    $changes[] = sprintf('next_number %d -> %d (%s)', $cur['next_number'], $next['next_number'], $afterCode);
                }

                $this->audit->record(
                    'assets',
                    $actorUserId > 0 ? $actorUserId : null,
                    $actorName,
                    'update',
                    'numbering_series',
                    null,
                    $key,
                    sprintf('Updated numbering series %s: %s', $key, implode(', ', $changes)),
                    [
                        'prefix' => $cur['prefix'],
                        'digits' => $cur['digits'],
                        'next_number' => $cur['next_number'],
                        'next_code' => $beforeCode,
                    ],
                    [
                        'prefix' => $next['prefix'],
                        'digits' => $next['digits'],
                        'next_number' => $next['next_number'],
                        'next_code' => $afterCode,
                    ],
                );
                $updatedKeys[] = $key;
            }

            if ($startedTx) {
                $this->pdo->commit();
            }

            return [
                'updated' => count($updatedKeys),
                'series_keys' => $updatedKeys,
            ];
        } catch (Throwable $e) {
            if ($startedTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }
}
