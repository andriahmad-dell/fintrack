<?php

declare(strict_types=1);

namespace FinTrack\Domain\Zakat;

use FinTrack\Domain\Finance\ContributionValidation;
use InvalidArgumentException;

final readonly class ZakatEstimate
{
    /**
     * @param list<array<string, mixed>> $sourceBreakdown
     * @param array<string, mixed> $assumptions
     * @param array<string, mixed> $priorPaymentsApplied
     */
    public function __construct(
        public string $id,
        public string $ownerId,
        public string $period,
        public array $sourceBreakdown,
        public array $assumptions,
        public string $formula,
        public string $result,
        public array $priorPaymentsApplied,
        public string $status
    ) {
        ContributionValidation::id($id, 'id');
        ContributionValidation::id($ownerId, 'owner_id');
        ZakatWorkflowService::period($period);
        ZakatSettingsService::basis($assumptions['basis'] ?? null);
        ZakatSettingsService::amount($result, 'result');
        if ($sourceBreakdown === [] || !array_is_list($sourceBreakdown) || trim($formula) === ''
            || !in_array($status, ['current', 'superseded'], true)
            || !isset($priorPaymentsApplied['as_of'], $priorPaymentsApplied['paid'], $priorPaymentsApplied['payments'])
            || !is_array($priorPaymentsApplied['payments']) || !array_is_list($priorPaymentsApplied['payments'])) {
            throw new InvalidArgumentException('The estimate snapshot is invalid.');
        }
        ContributionValidation::date($priorPaymentsApplied['as_of']);
        ZakatSettingsService::amount($priorPaymentsApplied['paid'], 'prior_payments_applied');
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id, 'period' => $this->period,
            'source_breakdown' => $this->sourceBreakdown, 'assumptions' => $this->assumptions,
            'formula' => $this->formula, 'result' => $this->result,
            'prior_payments_applied' => $this->priorPaymentsApplied, 'status' => $this->status,
        ];
    }
}
