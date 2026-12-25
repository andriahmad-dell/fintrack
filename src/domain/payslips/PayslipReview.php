<?php

declare(strict_types=1);

namespace FinTrack\Domain\Payslips;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

final readonly class PayslipReview
{
    public function __construct(
        public string $id,
        public string $ownerId,
        public ?string $salaryRecordId,
        public ?string $fileName,
        public ?string $fileHash,
        public ?string $sourceFileReference,
        public string $sourceRetentionChoice,
        public string $extractionStatus,
        public ?array $extractedFields,
        public ?array $lineItems,
        public ?array $reviewedFields,
        public ?array $confidenceByField,
        public ?array $unknownFields,
        public ?array $corrections,
        public string $approvalStatus,
        public string $sourceStatus,
        public ?string $sourceTextReference,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $draftExpiresAt,
        public ?DateTimeImmutable $approvedAt,
        public ?DateTimeImmutable $retentionExpiresAt
    ) {
        self::assertId($id, 'PayslipReview.id');
        self::assertId($ownerId, 'PayslipReview.owner_id');
        self::assertNullableId($salaryRecordId, 'PayslipReview.salary_record_id');

        if (
            $fileHash !== null && preg_match('/\A[a-f0-9]{64}\z/', $fileHash) !== 1
        ) {
            throw new InvalidArgumentException('PayslipReview.file_hash must be a lowercase SHA-256 digest.');
        }

        foreach (['sourceFileReference' => $sourceFileReference, 'sourceTextReference' => $sourceTextReference] as $name => $reference) {
            if ($reference !== null && preg_match('/\A[a-f0-9]{64}\z/', $reference) !== 1) {
                throw new InvalidArgumentException('PayslipReview.' . $name . ' must be an opaque reference.');
            }
        }

        if (!in_array($sourceRetentionChoice, ['delete', 'retain'], true)) {
            throw new InvalidArgumentException('PayslipReview.source_retention_choice is invalid.');
        }

        if (!in_array($extractionStatus, ['uploaded', 'extracting', 'extracted', 'unavailable', 'failed'], true)) {
            throw new InvalidArgumentException('PayslipReview.extraction_status is invalid.');
        }

        if (!in_array($approvalStatus, ['pending', 'approved', 'rejected', 'expired'], true)) {
            throw new InvalidArgumentException('PayslipReview.approval_status is invalid.');
        }

        if (!in_array($sourceStatus, ['temporary', 'retained', 'delete_pending', 'deleted'], true)) {
            throw new InvalidArgumentException('PayslipReview.source_status is invalid.');
        }

        if ($createdAt >= $draftExpiresAt) {
            throw new InvalidArgumentException('PayslipReview.draft_expires_at must follow created_at.');
        }

        if ($approvalStatus === 'approved' && ($salaryRecordId === null || $approvedAt === null)) {
            throw new InvalidArgumentException('An approved PayslipReview requires its salary link and approval time.');
        }

        if ($approvalStatus !== 'approved' && $salaryRecordId !== null) {
            throw new InvalidArgumentException('Only an approved PayslipReview can have a salary link.');
        }
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function fromRow(array $row): self
    {
        return new self(
            id: (string) $row['id'],
            ownerId: (string) $row['owner_id'],
            salaryRecordId: $row['salary_record_id'] === null ? null : (string) $row['salary_record_id'],
            fileName: $row['file_name'] === null ? null : (string) $row['file_name'],
            fileHash: $row['file_hash'] === null ? null : (string) $row['file_hash'],
            sourceFileReference: $row['source_file_reference'] === null
                ? null
                : (string) $row['source_file_reference'],
            sourceRetentionChoice: (string) $row['source_retention_choice'],
            extractionStatus: (string) $row['extraction_status'],
            extractedFields: self::decodeNullableArray($row['extracted_fields']),
            lineItems: self::decodeNullableArray($row['line_items']),
            reviewedFields: self::decodeNullableArray($row['reviewed_fields']),
            confidenceByField: self::decodeNullableArray($row['confidence_by_field']),
            unknownFields: self::decodeNullableArray($row['unknown_fields']),
            corrections: self::decodeNullableArray($row['corrections']),
            approvalStatus: (string) $row['approval_status'],
            sourceStatus: (string) $row['source_status'],
            sourceTextReference: $row['source_text_reference'] === null
                ? null
                : (string) $row['source_text_reference'],
            createdAt: self::dateTime($row['created_at']),
            draftExpiresAt: self::dateTime($row['draft_expires_at']),
            approvedAt: $row['approved_at'] === null ? null : self::dateTime($row['approved_at']),
            retentionExpiresAt: $row['retention_expires_at'] === null
                ? null
                : self::dateTime($row['retention_expires_at'])
        );
    }

    public function isExpiredAt(DateTimeImmutable $now): bool
    {
        return $this->approvalStatus === 'pending' && $now >= $this->draftExpiresAt;
    }

    public function visibleState(): string
    {
        if ($this->approvalStatus !== 'pending') {
            return $this->approvalStatus;
        }

        return match ($this->extractionStatus) {
            'uploaded', 'extracting' => 'awaiting_extraction',
            'extracted' => 'needs_review',
            'unavailable' => 'extraction_unavailable',
            'failed' => 'extraction_failed',
        };
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(?string $sourceText = null): array
    {
        $excludedPaymentIdentifier = false;
        $extractedFields = $this->safeTextFields($this->extractedFields ?? [], $excludedPaymentIdentifier);

        if (is_array($extractedFields['components'] ?? null)) {
            $extractedFields['components'] = $this->safeComponents(
                $extractedFields['components'],
                $excludedPaymentIdentifier
            );
        }

        $lineItems = $this->safeComponents($this->lineItems ?? [], $excludedPaymentIdentifier);
        $corrections = $this->safeTextFields($this->corrections ?? [], $excludedPaymentIdentifier);

        if (is_array($corrections['components'] ?? null)) {
            $corrections['components'] = $this->safeComponents(
                $corrections['components'],
                $excludedPaymentIdentifier
            );
        }

        $unknownFields = $this->unknownFields ?? [];

        if ($excludedPaymentIdentifier) {
            $unknownFields[] = ['field' => 'payment_identifier', 'reason' => 'excluded_sensitive_value'];
        }

        if ($sourceText !== null) {
            $redactedSource = PayslipSensitiveData::redactPaymentIdentifierLines($sourceText);
            $sourceText = $redactedSource['text'];

            if ($redactedSource['excluded_identifier']) {
                $unknownFields[] = ['field' => 'payment_identifier', 'reason' => 'excluded_sensitive_value'];
            }
        }

        return [
            'id' => $this->id,
            'state' => $this->visibleState(),
            'extraction_status' => $this->extractionStatus,
            'approval_status' => $this->approvalStatus,
            'source_status' => $this->sourceStatus,
            'draft_expires_at' => $this->draftExpiresAt->format('Y-m-d H:i:s'),
            'approved_at' => $this->approvedAt?->format('Y-m-d H:i:s'),
            'retention_expires_at' => $this->retentionExpiresAt?->format('Y-m-d H:i:s'),
            'salary_record_id' => $this->salaryRecordId,
            'extracted_fields' => $extractedFields,
            'line_items' => $lineItems,
            'reviewed_fields' => $this->reviewedFields ?? [],
            'confidence_by_field' => $this->confidenceByField ?? [],
            'unknown_fields' => array_values(array_unique($unknownFields, SORT_REGULAR)),
            'corrections' => $corrections,
            'source_text' => $this->approvalStatus === 'pending' ? $sourceText : null,
        ];
    }

    /**
     * @param array<string, mixed> $fields
     * @return array<string, mixed>
     */
    private function safeTextFields(array $fields, bool &$excludedPaymentIdentifier): array
    {
        foreach ($fields as $field => $value) {
            if (!is_string($value)) {
                continue;
            }

            $redacted = PayslipSensitiveData::redactPaymentIdentifierLines($value);

            if ($redacted['excluded_identifier']) {
                unset($fields[$field]);
                $excludedPaymentIdentifier = true;
            }
        }

        return $fields;
    }

    /**
     * @param array<mixed> $components
     * @return list<mixed>
     */
    private function safeComponents(array $components, bool &$excludedPaymentIdentifier): array
    {
        $safe = [];

        foreach ($components as $component) {
            if (
                is_array($component)
                && PayslipSensitiveData::componentContainsPaymentIdentifier($component)
            ) {
                $excludedPaymentIdentifier = true;
                continue;
            }

            $safe[] = $component;
        }

        return array_values($safe);
    }

    private static function assertId(string $id, string $field): void
    {
        if (
            preg_match('/\A[1-9][0-9]{0,19}\z/', $id) !== 1
            || self::compareDigits($id, '18446744073709551615') > 0
        ) {
            throw new InvalidArgumentException($field . ' must be a positive BIGINT UNSIGNED identifier.');
        }
    }

    private static function assertNullableId(?string $id, string $field): void
    {
        if ($id !== null) {
            self::assertId($id, $field);
        }
    }

    private static function decodeNullableArray(mixed $value): ?array
    {
        if ($value === null) {
            return null;
        }

        if (is_array($value)) {
            return $value;
        }

        if (!is_string($value)) {
            throw new InvalidArgumentException('PayslipReview JSON fields must be arrays or JSON text.');
        }

        $decoded = json_decode($value, true, flags: JSON_THROW_ON_ERROR);

        if (!is_array($decoded)) {
            throw new InvalidArgumentException('PayslipReview JSON fields must contain JSON arrays or objects.');
        }

        return $decoded;
    }

    private static function dateTime(mixed $value): DateTimeImmutable
    {
        if ($value instanceof DateTimeImmutable) {
            return $value;
        }

        if (!is_string($value) || trim($value) === '') {
            throw new InvalidArgumentException('PayslipReview timestamps must be valid date-time values.');
        }

        return new DateTimeImmutable($value, new DateTimeZone('UTC'));
    }

    private static function compareDigits(string $left, string $right): int
    {
        $lengthComparison = strlen($left) <=> strlen($right);

        return $lengthComparison !== 0 ? $lengthComparison : strcmp($left, $right);
    }
}
