<?php

declare(strict_types=1);

namespace FinTrack\Domain\Zakat;

use FinTrack\Domain\Finance\ContributionService;
use FinTrack\Domain\Finance\ContributionValidation;
use FinTrack\Domain\Finance\ContributionValidationException;
use FinTrack\Domain\Finance\Money;
use FinTrack\Persistence\ZakatRepository;

class ZakatWorkflowService
{
    private const FORMULA = 'For each selected source: max(sum of its income records - deduction, 0); '
        . 'if net meets its threshold, apply its selected percentage and round to whole rupiah; sum the results.';
    public const DISCLOSURE = 'This is an estimate for review, not a religious ruling, official advice, or a determination of what is owed.';

    public function __construct(
        private readonly ZakatRepository $repository,
        private readonly ContributionService $contributions,
        private readonly ZakatSettingsService $settings = new ZakatSettingsService(),
        private readonly ZakatEstimateService $calculator = new ZakatEstimateService(),
        private readonly ZakatReconciliationService $reconciliation = new ZakatReconciliationService()
    ) {
    }

    /** @return array<string, mixed> */
    public function settings(string $owner): array
    {
        ContributionValidation::id($owner, 'owner_id');
        $stored = $this->repository->settings($owner);
        return $stored === null ? $this->settings->defaults() : $this->settings->normalize($stored);
    }

    /** @param array<string, mixed> $input
     *  @return array<string, mixed>
     */
    public function saveSettings(string $owner, array $input): array
    {
        ContributionValidation::id($owner, 'owner_id');
        $settings = $this->settings->normalize($input);
        $this->repository->saveSettings($owner, $settings);
        return $settings;
    }

    /** @return list<array<string, mixed>> */
    public function sources(string $owner, string $period, string $basis): array
    {
        ContributionValidation::id($owner, 'owner_id');
        self::period($period);
        ZakatSettingsService::basis($basis);
        return $this->groupSources($this->repository->sources($owner, $period, $basis));
    }

    /** @return list<array<string, mixed>> */
    public function sourceOptions(string $owner): array
    {
        ContributionValidation::id($owner, 'owner_id');
        return $this->repository->sourceOptions($owner);
    }

    /** @param array<string, mixed> $input */
    public function assignSource(string $owner, array $input): void
    {
        ContributionValidation::id($owner, 'owner_id');
        if (array_diff(array_keys($input), ['income_id', 'source_id']) !== []) {
            throw new ZakatValidationException('request', 'The source assignment contains unsupported fields.');
        }
        try {
            $income = ContributionValidation::id($input['income_id'] ?? null, 'income_id');
            $source = ContributionValidation::id($input['source_id'] ?? null, 'source_id');
        } catch (ContributionValidationException $exception) {
            throw new ZakatValidationException($exception->field, $exception->getMessage());
        }
        $this->repository->assignSource($owner, $income, $source);
    }

    /** @return list<ZakatEstimate> */
    public function history(string $owner, string $period): array
    {
        ContributionValidation::id($owner, 'owner_id');
        self::period($period);
        return $this->repository->estimates($owner, $period);
    }

    /** @return array{estimate: array<string, mixed>, reconciliation: array<string, mixed>, disclosure: string}|null */
    public function summary(string $owner, string $period, string $today): ?array
    {
        ContributionValidation::id($owner, 'owner_id');
        self::period($period);
        $estimate = $this->repository->current($owner, $period);
        if ($estimate === null) {
            return null;
        }
        $reconciliation = $this->reconciliation->reconcile($owner, $estimate->toArray(), $this->contributions->findAll($owner), $today);
        if ($reconciliation === null) {
            throw new \LogicException('A current estimate must be reconciled.');
        }
        return ['estimate' => $estimate->toArray(), 'reconciliation' => $reconciliation, 'disclosure' => self::DISCLOSURE];
    }

    /** @param array<string, mixed> $input
     *  @return array{estimate: array<string, mixed>, reconciliation: array<string, mixed>, disclosure: string}
     */
    public function generate(string $owner, array $input, string $today): array
    {
        ContributionValidation::id($owner, 'owner_id');
        if (array_diff(array_keys($input), ['period', 'basis', 'sources']) !== []) {
            throw new ZakatValidationException('request', 'The estimate request contains unsupported fields.');
        }
        $period = self::period($input['period'] ?? null);
        $basis = ZakatSettingsService::basis($input['basis'] ?? null);
        $selected = $input['sources'] ?? null;
        if (!is_array($selected) || !array_is_list($selected) || $selected === []) {
            throw new ZakatValidationException('sources', 'Select at least one income source and its rate.');
        }
        return $this->repository->generationTransaction($owner, function () use ($owner, $period, $basis, $selected, $today): array {
            $available = [];
            foreach ($this->groupSources($this->repository->sources($owner, $period, $basis, true)) as $row) {
                if ($row['selectable']) {
                    $available[$row['id']] = $row;
                }
            }
            $sources = [];
            foreach ($selected as $selection) {
                if (!is_array($selection) || array_diff(array_keys($selection), ['id', 'rate', 'threshold', 'deduction']) !== []) {
                    throw new ZakatValidationException('sources', 'The source selection contains unsupported fields.');
                }
                $id = $selection['id'] ?? null;
                if (!is_string($id) || !isset($available[$id])) {
                    throw new ZakatValidationException('sources', 'Select only your identified income sources in the chosen period.');
                }
                $row = $available[$id];
                $sources[] = [
                    'id' => $id, 'kind' => (string) $row['kind'], 'amount' => (string) $row['amount'],
                    'rate' => $selection['rate'] ?? null, 'threshold' => $selection['threshold'] ?? null,
                    'deduction' => $selection['deduction'] ?? null,
                ];
            }
            $calculation = $this->calculator->calculate($sources);
            foreach ($calculation['sources'] as &$source) {
                $row = $available[$source['id']];
                $source['label'] = (string) $row['label'];
                $source['records'] = $row['records'];
            }
            unset($source);
            $applied = $this->reconciliation->reconcile(
                $owner,
                ['period' => $period, 'result' => $calculation['result']],
                $this->contributions->findAll($owner),
                $today
            );
            if ($applied === null) {
                throw new \LogicException('A generated estimate must be reconciled.');
            }
            $estimate = $this->repository->saveEstimate(
                $owner,
                $period,
                $calculation['sources'],
                ['basis' => $basis],
                self::FORMULA,
                $calculation['result'],
                ['as_of' => $today, 'paid' => $applied['paid'], 'payments' => $applied['payments']]
            );
            return ['estimate' => $estimate->toArray(), 'reconciliation' => $applied, 'disclosure' => self::DISCLOSURE];
        });
    }

    public static function period(mixed $period): string
    {
        if (!is_string($period) || preg_match('/\A[1-9][0-9]{3}-(?:0[1-9]|1[0-2])\z/', $period) !== 1) {
            throw new ZakatValidationException('period', 'Select a valid calendar month.');
        }
        return $period;
    }

    /** @param list<array<string, mixed>> $rows
     *  @return list<array<string, mixed>>
     */
    private function groupSources(array $rows): array
    {
        $groups = [];
        foreach ($rows as $row) {
            $recordId = (string) $row['id'];
            $movementProperty = $row['movement_property_id'] === null ? null : (string) $row['movement_property_id'];
            $firstChargeProperty = $row['first_charge_property_id'] === null ? null : (string) $row['first_charge_property_id'];
            $lastChargeProperty = $row['last_charge_property_id'] === null ? null : (string) $row['last_charge_property_id'];
            $conflict = $firstChargeProperty !== $lastChargeProperty
                || ($movementProperty !== null && $firstChargeProperty !== null && $movementProperty !== $firstChargeProperty);
            $property = $movementProperty ?? $firstChargeProperty;
            $sourceId = $row['resolved_source_id'] === null ? null : (string) $row['resolved_source_id'];
            if ($conflict) {
                $key = 'conflict:' . $recordId;
                $kind = 'conflict';
                $label = 'Conflicting rental property links';
            } elseif ($property !== null) {
                $key = 'rental:' . $property;
                $kind = 'rental';
                $label = $row['rental_label'] === null ? 'Rental property #' . $property : (string) $row['rental_label'];
            } elseif ($sourceId !== null) {
                $key = 'source:' . $sourceId;
                $kind = (string) $row['income_type'];
                $label = (string) $row['label'];
            } else {
                $key = 'unassigned:' . $recordId;
                $kind = 'unassigned';
                $label = (string) $row['label'];
            }
            if (!isset($groups[$key])) {
                $groups[$key] = [
                    'id' => $key, 'kind' => $kind, 'label' => $label, 'amount' => '0',
                    'selectable' => !in_array($kind, ['unassigned', 'conflict'], true), 'records' => [],
                ];
            } elseif ($groups[$key]['kind'] !== $kind) {
                $groups[$key]['kind'] = 'mixed';
            }
            try {
                $groups[$key]['amount'] = (string) Money::fromIdr($groups[$key]['amount'])->add(Money::fromIdr((string) $row['amount']));
            } catch (\InvalidArgumentException $exception) {
                throw new ZakatValidationException('sources', 'A source total exceeds supported rupiah precision.');
            }
            $groups[$key]['records'][] = [
                'id' => $recordId, 'amount' => (string) $row['amount'],
                'earning_period' => (string) $row['earning_period'],
                'received_date' => $row['received_date'] === null ? null : (string) $row['received_date'],
                'assignable' => !$conflict && $property === null && $row['original_source_id'] === null,
                'source_id' => $sourceId,
            ];
        }
        return array_values($groups);
    }
}
