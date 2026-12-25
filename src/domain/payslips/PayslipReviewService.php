<?php

declare(strict_types=1);

namespace FinTrack\Domain\Payslips;

use Closure;
use DateTimeImmutable;
use DateTimeZone;
use FinTrack\Domain\Finance\IncomeRecord;
use FinTrack\Domain\Finance\SalaryService;
use FinTrack\Domain\Finance\SalaryValidationException;
use FinTrack\Persistence\PayslipReviewRepository;
use FinTrack\Support\HttpException;
use RuntimeException;

class PayslipReviewService
{
    private readonly Closure $clock;

    public function __construct(
        private readonly PayslipReviewRepository $repository,
        private readonly PayslipFileService $files,
        private readonly PayslipExtractionService $extraction,
        private readonly SalaryService $salaryService,
        ?Closure $clock = null
    ) {
        $this->clock = $clock ?? static fn (): DateTimeImmutable => new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }

    public function createFromUpload(
        string $ownerId,
        string $temporaryPath,
        string $fileName,
        string $retentionChoice
    ): PayslipReview {
        if (!in_array($retentionChoice, ['delete', 'retain'], true)) {
            throw new PayslipValidationException('source_retention_choice', 'Choose a valid original-retention option.');
        }

        $stored = $this->files->storeOriginal($temporaryPath, $fileName);
        $created = false;

        try {
            $review = $this->repository->create(
                $ownerId,
                $stored['file_name'],
                $stored['file_hash'],
                $stored['source_file_reference'],
                $retentionChoice,
                ($this->clock)()
            );
            $created = true;
        } finally {
            if (!$created && !$this->files->deleteSourceMaterial($stored['source_file_reference'])) {
                throw new RuntimeException('A failed payslip review could not clean up its private source.');
            }
        }

        $workDirectory = $this->files->createWorkingDirectory($stored['source_file_reference']);

        try {
            $result = $this->extraction->extract(
                $this->files->originalPath($stored['source_file_reference']),
                $stored['mime_type'],
                $workDirectory
            );
            $textReference = $this->files->storeSourceEvidence(
                $stored['source_file_reference'],
                $result->sourceText,
                $result->nativeWordConfidences
            );
            $review = $this->repository->saveExtraction(
                $ownerId,
                $review->id,
                'extracted',
                $result->extractedFields,
                $result->lineItems,
                $result->confidenceByField,
                $result->unknownFields,
                $textReference,
                ($this->clock)()
            );
        } catch (PayslipExtractionUnavailableException) {
            $review = $this->repository->saveExtraction(
                $ownerId,
                $review->id,
                'unavailable',
                [],
                [],
                [],
                [
                    ['field' => 'document', 'reason' => 'local_extraction_unavailable'],
                ],
                null,
                ($this->clock)()
            );
        } catch (PayslipExtractionFailedException) {
            $review = $this->repository->saveExtraction(
                $ownerId,
                $review->id,
                'failed',
                [],
                [],
                [],
                [
                    ['field' => 'document', 'reason' => 'local_extraction_failed'],
                ],
                null,
                ($this->clock)()
            );
        } finally {
            $this->files->removeWorkingDirectory($stored['source_file_reference'], $workDirectory);
        }

        if ($review->approvalStatus === 'expired') {
            $this->files->purgeDerivedMaterial($stored['source_file_reference']);
            throw new HttpException(410, 'The payslip review has expired.');
        }

        return $review;
    }

    /**
     * @return array<string, mixed>
     */
    public function getReview(string $ownerId, string $reviewId): array
    {
        $review = $this->repository->findForOwnerAt($ownerId, $reviewId, ($this->clock)());

        if ($review === null) {
            throw new HttpException(404, 'The payslip review was not found.');
        }

        if ($review->approvalStatus === 'expired') {
            throw new HttpException(410, 'The payslip review has expired.');
        }

        $sourceText = null;
        $nativeWordConfidence = [];

        if (
            $review->approvalStatus === 'pending'
            && $review->sourceStatus === 'temporary'
            && $review->sourceFileReference !== null
            && $review->sourceTextReference !== null
        ) {
            $sourceText = $this->files->sourceText(
                $review->sourceFileReference,
                $review->sourceTextReference
            );
            $redactedSource = PayslipSensitiveData::redactPaymentIdentifierLines($sourceText);
            $sourceText = $redactedSource['text'];
            $nativeWordConfidence = $redactedSource['excluded_identifier']
                ? []
                : $this->files->sourceConfidence(
                    $review->sourceFileReference,
                    $review->sourceTextReference
                );
        }

        $payload = $review->toArray($sourceText);
        $payload['native_ocr_word_confidence'] = $nativeWordConfidence;

        return $payload;
    }

    /**
     * @param array<string, mixed> $corrections
     * @param list<string> $reviewedFields
     */
    public function saveReview(
        string $ownerId,
        string $reviewId,
        array $corrections,
        array $reviewedFields
    ): PayslipReview {
        $this->validateCorrections($corrections);
        $this->validateReviewedFields($reviewedFields);
        $review = $this->repository->saveReview(
            $ownerId,
            $reviewId,
            $corrections,
            array_values(array_unique($reviewedFields)),
            ($this->clock)()
        );

        if ($review->approvalStatus === 'expired') {
            throw new HttpException(410, 'The payslip review has expired.');
        }

        return $review;
    }

    /**
     * @return array{income: IncomeRecord, created: bool, source_cleanup_pending: bool}
     */
    public function approve(string $ownerId, string $reviewId, bool $confirmed): array
    {
        if (!$confirmed) {
            throw new HttpException(422, 'Confirm that you reviewed the payslip values before approval.');
        }

        $result = $this->repository->approve(
            $ownerId,
            $reviewId,
            ($this->clock)(),
            fn (PayslipReview $review): IncomeRecord => $this->salaryService->createWithinTransaction(
                $ownerId,
                $this->salaryInput($review)
            )
        );

        if ($result['status'] === 'expired') {
            throw new HttpException(410, 'The payslip review has expired.');
        }

        $income = $result['salary'] ?? $this->salaryService->findByOwnerAndId(
            $ownerId,
            $result['salary_id'] ?? ''
        );

        if ($income === null) {
            throw new RuntimeException('The approved salary record could not be loaded.');
        }

        $cleanupPending = false;

        if ($result['status'] === 'created') {
            $sourceReference = $result['source_file_reference'];
            if ($sourceReference === null) {
                $this->repository->updateSourceStatus(
                    $ownerId,
                    $reviewId,
                    null,
                    true,
                    false,
                    ($this->clock)()
                );
            } elseif (!$this->files->deleteSourceMaterial($sourceReference, $result['retain_source'])) {
                $cleanupPending = true;
                $this->repository->markSourceDeletePending($ownerId, $reviewId);
            } else {
                $this->repository->updateSourceStatus(
                    $ownerId,
                    $reviewId,
                    $sourceReference,
                    !$result['retain_source'],
                    $result['retain_source'],
                    ($this->clock)()
                );
            }
        }

        return [
            'income' => $income,
            'created' => $result['status'] === 'created',
            'source_cleanup_pending' => $cleanupPending,
        ];
    }

    public function deleteSource(string $ownerId, string $reviewId): void
    {
        $review = $this->repository->prepareSourceDeletion($ownerId, $reviewId, ($this->clock)());

        if ($review === null) {
            throw new HttpException(404, 'The payslip review was not found.');
        }

        if ($review->sourceFileReference === null) {
            return;
        }

        if (!$this->files->deleteSourceMaterial($review->sourceFileReference)) {
            $this->repository->markSourceDeletePending($ownerId, $reviewId);
            throw new HttpException(503, 'The payslip source could not be removed; cleanup will retry.');
        }

        $this->repository->updateSourceStatus(
            $ownerId,
            $reviewId,
            $review->sourceFileReference,
            true,
            false,
            ($this->clock)()
        );
    }

    /**
     * @return array{examined: int, deleted: int, retained: int, pending: int}
     */
    public function cleanupExpired(int $limit = 100): array
    {
        $now = ($this->clock)();
        $candidates = $this->repository->findCleanupCandidates($now, $limit);
        $counts = ['examined' => 0, 'deleted' => 0, 'retained' => 0, 'pending' => 0];

        foreach ($candidates as $candidate) {
            $counts['examined']++;
            $review = $this->repository->expireForCleanup($candidate->ownerId, $candidate->id, $now);

            if ($review === null || $review->sourceFileReference === null) {
                continue;
            }

            $keepOriginal = $review->approvalStatus === 'approved'
                && $review->sourceRetentionChoice === 'retain'
                && $review->retentionExpiresAt !== null
                && $review->retentionExpiresAt > $now;
            $removed = $this->files->deleteSourceMaterial($review->sourceFileReference, $keepOriginal);

            if (!$removed) {
                $this->repository->markSourceDeletePending($review->ownerId, $review->id);
                $counts['pending']++;
                continue;
            }

            $this->repository->updateSourceStatus(
                $review->ownerId,
                $review->id,
                $review->sourceFileReference,
                !$keepOriginal,
                $keepOriginal,
                $now
            );
            $counts[$keepOriginal ? 'retained' : 'deleted']++;
        }

        return $counts;
    }

    /**
     * @param array<string, mixed> $corrections
     */
    private function validateCorrections(array $corrections): void
    {
        $allowed = ['amount', 'earning_period', 'received_date', 'source_name', 'notes', 'components'];

        foreach ($corrections as $field => $value) {
            if (!is_string($field) || !in_array($field, $allowed, true)) {
                throw new PayslipValidationException('corrections', 'The correction contains an unsupported field.');
            }

            if ($field === 'components') {
                if (!is_array($value) || !array_is_list($value) || count($value) > 100) {
                    throw new PayslipValidationException('components', 'Salary components must be a list.');
                }

                foreach ($value as $component) {
                    if (!is_array($component)) {
                        throw new PayslipValidationException('components', 'Each salary component must be an object.');
                    }

                    foreach ($component as $key => $componentValue) {
                        if (
                            !is_string($key)
                            || !in_array($key, ['component_type', 'amount', 'notes'], true)
                            || ($componentValue !== null && !is_string($componentValue))
                        ) {
                            throw new PayslipValidationException(
                                'components',
                                'A salary component contains an unsupported value.'
                            );
                        }
                    }

                    if (PayslipSensitiveData::componentContainsPaymentIdentifier($component)) {
                        throw new PayslipValidationException(
                            'components',
                            'Payment identifiers cannot be saved as salary components.'
                        );
                    }
                }

                continue;
            }

            if ($value !== null && !is_string($value)) {
                throw new PayslipValidationException($field, 'Corrections must contain text values.');
            }

            if (is_string($value) && PayslipSensitiveData::containsPaymentIdentifierLine($value)) {
                throw new PayslipValidationException(
                    $field,
                    'Payment identifiers cannot be saved in payslip corrections.'
                );
            }
        }
    }

    /**
     * @param list<string> $reviewedFields
     */
    private function validateReviewedFields(array $reviewedFields): void
    {
        if (!array_is_list($reviewedFields)) {
            throw new PayslipValidationException('reviewed_fields', 'Reviewed fields must be a list.');
        }

        foreach ($reviewedFields as $field) {
            if (
                !is_string($field)
                || preg_match(
                    '/\A(?:amount|earning_period|received_date|source_name|notes|components\.[0-9]+\.(?:component_type|amount|notes))\z/',
                    $field
                ) !== 1
            ) {
                throw new PayslipValidationException('reviewed_fields', 'A reviewed field identifier is invalid.');
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function salaryInput(PayslipReview $review): array
    {
        $fields = $review->extractedFields ?? [];
        $corrections = $review->corrections ?? [];

        foreach ($corrections as $field => $value) {
            $fields[$field] = $value;
        }

        foreach ($fields as $field => $value) {
            if (is_string($value) && PayslipSensitiveData::containsPaymentIdentifierLine($value)) {
                throw new PayslipValidationException(
                    (string) $field,
                    'Payment identifiers cannot be saved from a payslip review.'
                );
            }
        }

        $reviewedFields = $review->reviewedFields ?? [];
        $components = $fields['components'] ?? $review->lineItems ?? [];

        if (!is_array($components) || !array_is_list($components)) {
            throw new PayslipValidationException('components', 'Salary components must be a list.');
        }

        foreach (['amount', 'earning_period'] as $required) {
            if (!array_key_exists($required, $fields) || !is_string($fields[$required]) || $fields[$required] === '') {
                throw new PayslipValidationException($required, 'Review or correct this required salary field.');
            }
        }

        foreach (['amount', 'earning_period', 'received_date', 'source_name', 'notes'] as $field) {
            if (
                array_key_exists($field, $fields)
                && $fields[$field] !== null
                && !in_array($field, $reviewedFields, true)
            ) {
                throw new PayslipValidationException($field, 'Review this value before approving the payslip.');
            }
        }

        $salaryComponents = [];

        foreach ($components as $index => $component) {
            if (
                !is_array($component)
                || !is_string($component['component_type'] ?? null)
                || !is_string($component['amount'] ?? null)
            ) {
                throw new PayslipValidationException(
                    'components.' . $index,
                    'Review or correct every salary component before approval.'
                );
            }

            if (PayslipSensitiveData::componentContainsPaymentIdentifier($component)) {
                throw new PayslipValidationException(
                    'components.' . $index,
                    'Payment identifiers cannot be saved as salary components.'
                );
            }

            foreach (['component_type', 'amount'] as $field) {
                if (!in_array('components.' . $index . '.' . $field, $reviewedFields, true)) {
                    throw new PayslipValidationException(
                        'components.' . $index . '.' . $field,
                        'Review this salary component before approval.'
                    );
                }
            }

            if (
                isset($component['notes'])
                && !in_array('components.' . $index . '.notes', $reviewedFields, true)
            ) {
                throw new PayslipValidationException(
                    'components.' . $index . '.notes',
                    'Review this salary component note before approving the payslip.'
                );
            }

            $salaryComponents[] = [
                'component_type' => $component['component_type'],
                'amount' => $component['amount'],
                'notes' => isset($component['notes']) && is_string($component['notes'])
                    ? $component['notes']
                    : null,
            ];
        }

        return [
            'amount' => $fields['amount'],
            'earning_period' => $fields['earning_period'],
            'received_date' => $fields['received_date'] ?? null,
            'source_name' => $fields['source_name'] ?? null,
            'notes' => $fields['notes'] ?? null,
            'components' => $salaryComponents,
        ];
    }
}
