<?php

declare(strict_types=1);

namespace FinTrack\Persistence;

use DateTimeImmutable;
use DateTimeZone;
use FinTrack\Domain\Finance\IncomeRecord;
use FinTrack\Domain\Payslips\PayslipReview;
use FinTrack\Support\HttpException;
use RuntimeException;

class PayslipReviewRepository
{
    public function __construct(private readonly Database $database)
    {
    }

    public function create(
        string $ownerId,
        string $fileName,
        string $fileHash,
        string $sourceFileReference,
        string $retentionChoice,
        DateTimeImmutable $now
    ): PayslipReview {
        $now = self::utc($now);
        $this->database->execute(
            'INSERT INTO payslip_reviews '
            . '(owner_id, file_name, file_hash, source_file_reference, source_retention_choice, '
            . 'extraction_status, approval_status, source_status, created_at, draft_expires_at) '
            . 'VALUES (:owner_id, :file_name, :file_hash, :source_file_reference, :retention_choice, '
            . ':extraction_status, :approval_status, :source_status, :created_at, :draft_expires_at)',
            [
                'owner_id' => $ownerId,
                'file_name' => $fileName,
                'file_hash' => $fileHash,
                'source_file_reference' => $sourceFileReference,
                'retention_choice' => $retentionChoice,
                'extraction_status' => 'uploaded',
                'approval_status' => 'pending',
                'source_status' => 'temporary',
                'created_at' => $now->format('Y-m-d H:i:s'),
                'draft_expires_at' => $now->modify('+24 hours')->format('Y-m-d H:i:s'),
            ]
        );
        $id = $this->lastInsertedId();
        $review = $this->findForOwner($ownerId, $id);

        if ($review === null) {
            throw new RuntimeException('The new payslip review could not be loaded.');
        }

        return $review;
    }

    public function findForOwner(string $ownerId, string $reviewId): ?PayslipReview
    {
        $row = $this->database->fetchOne(
            'SELECT * FROM payslip_reviews WHERE owner_id = :owner_id AND id = :review_id',
            ['owner_id' => $ownerId, 'review_id' => $reviewId]
        );

        return $row === null ? null : PayslipReview::fromRow($row);
    }

    public function findForOwnerAt(string $ownerId, string $reviewId, DateTimeImmutable $now): ?PayslipReview
    {
        return $this->database->transaction(function (Database $database) use ($ownerId, $reviewId, $now): ?PayslipReview {
            $row = $this->lockForOwner($database, $ownerId, $reviewId);

            if ($row === null) {
                return null;
            }

            $review = PayslipReview::fromRow($row);

            if ($review->isExpiredAt(self::utc($now))) {
                $this->scrubExpired($database, $ownerId, $reviewId);
                $row = $this->lockForOwner($database, $ownerId, $reviewId);
            }

            return $row === null ? null : PayslipReview::fromRow($row);
        });
    }

    /**
     * @param array<string, mixed> $extractedFields
     * @param list<array<string, mixed>> $lineItems
     * @param array<string, mixed> $confidenceByField
     * @param list<array<string, mixed>> $unknownFields
     */
    public function saveExtraction(
        string $ownerId,
        string $reviewId,
        string $extractionStatus,
        array $extractedFields,
        array $lineItems,
        array $confidenceByField,
        array $unknownFields,
        ?string $sourceTextReference,
        DateTimeImmutable $now
    ): PayslipReview {
        return $this->database->transaction(function (Database $database) use (
            $ownerId,
            $reviewId,
            $extractionStatus,
            $extractedFields,
            $lineItems,
            $confidenceByField,
            $unknownFields,
            $sourceTextReference,
            $now
        ): PayslipReview {
            $row = $this->lockForOwner($database, $ownerId, $reviewId);

            if ($row === null) {
                throw new HttpException(404, 'The payslip review was not found.');
            }

            $review = PayslipReview::fromRow($row);

            if ($review->isExpiredAt(self::utc($now))) {
                $this->scrubExpired($database, $ownerId, $reviewId);
                $row = $this->lockForOwner($database, $ownerId, $reviewId);

                if ($row === null) {
                    throw new RuntimeException('The expired payslip review could not be loaded after scrubbing.');
                }

                return PayslipReview::fromRow($row);
            }

            if ($review->approvalStatus !== 'pending') {
                throw new HttpException(409, 'The payslip review can no longer be changed.');
            }

            $database->execute(
                'UPDATE payslip_reviews SET extraction_status = :status, extracted_fields = :extracted_fields, '
                . 'line_items = :line_items, confidence_by_field = :confidence, unknown_fields = :unknown, '
                . 'source_text_reference = :source_text_reference '
                . 'WHERE owner_id = :owner_id AND id = :review_id AND approval_status = :approval_status',
                [
                    'status' => $extractionStatus,
                    'extracted_fields' => self::json($extractedFields),
                    'line_items' => self::json($lineItems),
                    'confidence' => self::json($confidenceByField),
                    'unknown' => self::json($unknownFields),
                    'source_text_reference' => $sourceTextReference,
                    'owner_id' => $ownerId,
                    'review_id' => $reviewId,
                    'approval_status' => 'pending',
                ]
            );
            $updated = $this->lockForOwner($database, $ownerId, $reviewId);

            if ($updated === null) {
                throw new RuntimeException('The updated payslip review could not be loaded.');
            }

            return PayslipReview::fromRow($updated);
        });
    }

    /**
     * @param array<string, mixed> $corrections
     * @param list<string> $reviewedFields
     */
    public function saveReview(
        string $ownerId,
        string $reviewId,
        array $corrections,
        array $reviewedFields,
        DateTimeImmutable $now
    ): PayslipReview {
        return $this->database->transaction(function (Database $database) use (
            $ownerId,
            $reviewId,
            $corrections,
            $reviewedFields,
            $now
        ): PayslipReview {
            $row = $this->lockForOwner($database, $ownerId, $reviewId);

            if ($row === null) {
                throw new HttpException(404, 'The payslip review was not found.');
            }

            $review = PayslipReview::fromRow($row);

            if ($review->isExpiredAt(self::utc($now))) {
                $this->scrubExpired($database, $ownerId, $reviewId);
                $row = $this->lockForOwner($database, $ownerId, $reviewId);

                if ($row === null) {
                    throw new RuntimeException('The expired payslip review could not be loaded after scrubbing.');
                }

                return PayslipReview::fromRow($row);
            }

            if ($review->approvalStatus !== 'pending' || $review->extractionStatus !== 'extracted') {
                throw new HttpException(409, 'The payslip review is not ready for correction.');
            }

            $database->execute(
                'UPDATE payslip_reviews SET corrections = :corrections, reviewed_fields = :reviewed_fields '
                . 'WHERE owner_id = :owner_id AND id = :review_id AND approval_status = :approval_status',
                [
                    'corrections' => self::json($corrections),
                    'reviewed_fields' => self::json($reviewedFields),
                    'owner_id' => $ownerId,
                    'review_id' => $reviewId,
                    'approval_status' => 'pending',
                ]
            );
            $updated = $this->lockForOwner($database, $ownerId, $reviewId);

            if ($updated === null) {
                throw new RuntimeException('The corrected payslip review could not be loaded.');
            }

            return PayslipReview::fromRow($updated);
        });
    }

    /**
     * @param callable(PayslipReview): IncomeRecord $createSalary
     * @return array{
     *     status: string,
     *     salary: ?IncomeRecord,
     *     salary_id: ?string,
     *     source_file_reference: ?string,
     *     source_text_reference: ?string,
     *     retain_source: bool
     * }
     */
    public function approve(
        string $ownerId,
        string $reviewId,
        DateTimeImmutable $now,
        callable $createSalary
    ): array {
        return $this->database->transaction(function (Database $database) use (
            $ownerId,
            $reviewId,
            $now,
            $createSalary
        ): array {
            $row = $this->lockForOwner($database, $ownerId, $reviewId);

            if ($row === null) {
                throw new HttpException(404, 'The payslip review was not found.');
            }

            $review = PayslipReview::fromRow($row);

            if ($review->approvalStatus === 'approved') {
                return [
                    'status' => 'existing',
                    'salary' => null,
                    'salary_id' => $review->salaryRecordId,
                    'source_file_reference' => null,
                    'source_text_reference' => null,
                    'retain_source' => false,
                ];
            }

            if ($review->isExpiredAt(self::utc($now))) {
                $this->scrubExpired($database, $ownerId, $reviewId);

                return [
                    'status' => 'expired',
                    'salary' => null,
                    'salary_id' => null,
                    'source_file_reference' => null,
                    'source_text_reference' => null,
                    'retain_source' => false,
                ];
            }

            if ($review->approvalStatus !== 'pending') {
                throw new HttpException(409, 'The payslip review cannot be approved.');
            }

            $salary = $createSalary($review);
            $approvedAt = self::utc($now);
            $retentionExpiresAt = $review->sourceRetentionChoice === 'retain'
                ? $approvedAt->modify('+30 days')
                : null;

            $database->execute(
                'UPDATE payslip_reviews SET salary_record_id = :salary_id, approval_status = :approved, '
                . 'source_status = :source_status, approved_at = :approved_at, '
                . 'retention_expires_at = :retention_expires_at, file_name = NULL, file_hash = NULL, '
                . 'extracted_fields = NULL, line_items = NULL, reviewed_fields = NULL, '
                . 'confidence_by_field = NULL, unknown_fields = NULL, corrections = NULL, '
                . 'source_text_reference = NULL '
                . 'WHERE owner_id = :owner_id AND id = :review_id AND approval_status = :pending',
                [
                    'salary_id' => $salary->id,
                    'approved' => 'approved',
                    'source_status' => 'delete_pending',
                    'approved_at' => $approvedAt->format('Y-m-d H:i:s'),
                    'retention_expires_at' => $retentionExpiresAt?->format('Y-m-d H:i:s'),
                    'owner_id' => $ownerId,
                    'review_id' => $reviewId,
                    'pending' => 'pending',
                ]
            );

            return [
                'status' => 'created',
                'salary' => $salary,
                'salary_id' => $salary->id,
                'source_file_reference' => $review->sourceFileReference,
                'source_text_reference' => $review->sourceTextReference,
                'retain_source' => $retentionExpiresAt !== null,
            ];
        });
    }

    public function prepareSourceDeletion(
        string $ownerId,
        string $reviewId,
        DateTimeImmutable $now
    ): ?PayslipReview {
        return $this->database->transaction(function (Database $database) use (
            $ownerId,
            $reviewId,
            $now
        ): ?PayslipReview {
            $row = $this->lockForOwner($database, $ownerId, $reviewId);

            if ($row === null) {
                return null;
            }

            $review = PayslipReview::fromRow($row);
            $now = self::utc($now);

            if ($review->isExpiredAt($now)) {
                $this->scrubExpired($database, $ownerId, $reviewId);
                $row = $this->lockForOwner($database, $ownerId, $reviewId);

                if ($row === null) {
                    throw new RuntimeException('The expired payslip review could not be loaded after scrubbing.');
                }

                $review = PayslipReview::fromRow($row);
            }

            if ($review->sourceFileReference === null) {
                return $review;
            }

            $database->execute(
                'UPDATE payslip_reviews SET source_retention_choice = :choice, '
                . 'source_status = :source_status, retention_expires_at = NULL '
                . 'WHERE owner_id = :owner_id AND id = :review_id',
                [
                    'choice' => 'delete',
                    'source_status' => 'delete_pending',
                    'owner_id' => $ownerId,
                    'review_id' => $reviewId,
                ]
            );

            $updated = $this->lockForOwner($database, $ownerId, $reviewId);

            return $updated === null ? null : PayslipReview::fromRow($updated);
        });
    }

    /**
     * @return list<PayslipReview>
     */
    public function findCleanupCandidates(DateTimeImmutable $now, int $limit = 100): array
    {
        if ($limit < 1 || $limit > 1000) {
            throw new RuntimeException('The payslip cleanup batch size is invalid.');
        }

        $now = self::utc($now);
        $rows = $this->database->fetchAll(
            'SELECT * FROM payslip_reviews WHERE source_file_reference IS NOT NULL AND ('
            . '(approval_status = :pending AND draft_expires_at <= :now) '
            . 'OR source_status = :delete_pending '
            . 'OR (approval_status = :approved AND source_status = :retained '
            . 'AND retention_expires_at IS NOT NULL AND retention_expires_at <= :retention_now)) '
            . 'ORDER BY draft_expires_at, id LIMIT :limit',
            [
                'pending' => 'pending',
                'now' => $now->format('Y-m-d H:i:s'),
                'retention_now' => $now->format('Y-m-d H:i:s'),
                'delete_pending' => 'delete_pending',
                'approved' => 'approved',
                'retained' => 'retained',
                'limit' => $limit,
            ]
        );

        return array_map(PayslipReview::fromRow(...), $rows);
    }

    public function updateSourceStatus(
        string $ownerId,
        string $reviewId,
        ?string $expectedSourceReference,
        bool $deleted,
        bool $retained,
        DateTimeImmutable $now
    ): void {
        if ($deleted === $retained) {
            throw new RuntimeException('Payslip source cleanup must select exactly one final state.');
        }

        $this->database->execute(
            'UPDATE payslip_reviews SET source_status = :source_status, '
            . 'source_file_reference = :next_source_reference, source_text_reference = NULL '
            . 'WHERE owner_id = :owner_id AND id = :review_id '
            . 'AND source_file_reference <=> :expected_source_reference '
            . 'AND source_status IN (:temporary_status, :delete_pending_status, :retained_status) '
            . 'AND (:retention_requested = 0 OR (approval_status = :approved_status '
            . 'AND source_retention_choice = :retain_choice AND retention_expires_at > :retention_cutoff))',
            [
                'source_status' => $deleted ? 'deleted' : 'retained',
                'next_source_reference' => $deleted ? null : $expectedSourceReference,
                'owner_id' => $ownerId,
                'review_id' => $reviewId,
                'expected_source_reference' => $expectedSourceReference,
                'temporary_status' => 'temporary',
                'delete_pending_status' => 'delete_pending',
                'retained_status' => 'retained',
                'retention_requested' => $retained ? 1 : 0,
                'approved_status' => 'approved',
                'retain_choice' => 'retain',
                'retention_cutoff' => self::utc($now)->format('Y-m-d H:i:s'),
            ]
        );
    }

    public function markSourceDeletePending(string $ownerId, string $reviewId): void
    {
        $this->database->execute(
            'UPDATE payslip_reviews SET source_status = :source_status '
            . 'WHERE owner_id = :owner_id AND id = :review_id AND source_file_reference IS NOT NULL',
            [
                'source_status' => 'delete_pending',
                'owner_id' => $ownerId,
                'review_id' => $reviewId,
            ]
        );
    }

    public function expireForCleanup(string $ownerId, string $reviewId, DateTimeImmutable $now): ?PayslipReview
    {
        return $this->findForOwnerAt($ownerId, $reviewId, $now);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function lockForOwner(Database $database, string $ownerId, string $reviewId): ?array
    {
        return $database->fetchOne(
            'SELECT * FROM payslip_reviews WHERE owner_id = :owner_id AND id = :review_id FOR UPDATE',
            ['owner_id' => $ownerId, 'review_id' => $reviewId]
        );
    }

    private function scrubExpired(Database $database, string $ownerId, string $reviewId): void
    {
        $database->execute(
            'UPDATE payslip_reviews SET approval_status = :expired, '
            . 'source_status = CASE WHEN source_file_reference IS NULL THEN :deleted ELSE :delete_pending END, '
            . 'file_name = NULL, file_hash = NULL, extracted_fields = NULL, line_items = NULL, '
            . 'reviewed_fields = NULL, confidence_by_field = NULL, unknown_fields = NULL, '
            . 'corrections = NULL, source_text_reference = NULL, retention_expires_at = NULL '
            . 'WHERE owner_id = :owner_id AND id = :review_id AND approval_status = :pending',
            [
                'expired' => 'expired',
                'deleted' => 'deleted',
                'delete_pending' => 'delete_pending',
                'owner_id' => $ownerId,
                'review_id' => $reviewId,
                'pending' => 'pending',
            ]
        );
    }

    private function lastInsertedId(): string
    {
        $row = $this->database->fetchOne('SELECT LAST_INSERT_ID() AS id');

        if ($row === null || (!is_string($row['id']) && !is_int($row['id']))) {
            throw new RuntimeException('The new payslip review identifier could not be loaded.');
        }

        return (string) $row['id'];
    }

    private static function json(array $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private static function utc(DateTimeImmutable $dateTime): DateTimeImmutable
    {
        return $dateTime->setTimezone(new DateTimeZone('UTC'));
    }
}
