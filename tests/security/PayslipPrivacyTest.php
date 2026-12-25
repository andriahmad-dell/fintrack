<?php

declare(strict_types=1);

namespace FinTrack\Tests\Security;

use FinTrack\Domain\Payslips\PayslipFileService;
use FinTrack\Domain\Payslips\PayslipReviewService;
use FinTrack\Domain\Payslips\PayslipValidationException;
use FinTrack\Http\Controllers\PayslipController;
use FinTrack\Http\Middleware\SecurityMiddleware;
use FinTrack\Http\Router;
use FinTrack\Support\ErrorHandler;
use FinTrack\Support\HttpException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class PayslipPrivacyTest extends TestCase
{
    private string $root;
    private string $uploadPath;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'fintrack-payslip-' . bin2hex(random_bytes(12));
        $this->uploadPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'fintrack-upload-' . bin2hex(random_bytes(12));
        mkdir($this->root . DIRECTORY_SEPARATOR . 'public', 0700, true);
        file_put_contents(
            $this->uploadPath,
            base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+j8n8AAAAASUVORK5CYII=', true)
        );
    }

    protected function tearDown(): void
    {
        if (is_file($this->uploadPath)) {
            unlink($this->uploadPath);
        }

        $this->removeDirectory($this->root);
    }

    public function testOriginalAndEvidenceUseOpaquePrivateReferencesAndCanBeDeletedIdempotently(): void
    {
        $webRoot = $this->root . DIRECTORY_SEPARATOR . 'public';
        $storageRoot = $this->root . DIRECTORY_SEPARATOR . 'private';
        $files = new PayslipFileService($storageRoot, $webRoot);
        $stored = $files->storeOriginal($this->uploadPath, '..\\synthetic-payroll.png');
        $sourceText = "Synthetic employer\nTake Home Pay: Rp 10.000";
        $textReference = $files->storeSourceText($stored['source_file_reference'], $sourceText);

        self::assertMatchesRegularExpression('/\A[a-f0-9]{64}\z/', $stored['source_file_reference']);
        self::assertMatchesRegularExpression('/\A[a-f0-9]{64}\z/', $textReference);
        self::assertSame('synthetic-payroll.png', $stored['file_name']);
        self::assertSame('image/png', $stored['mime_type']);
        self::assertSame(
            $sourceText,
            $files->sourceText($stored['source_file_reference'], $textReference)
        );
        self::assertStringNotContainsString($storageRoot, $stored['source_file_reference']);
        self::assertStringNotContainsString($storageRoot, $textReference);
        self::assertFileExists($files->originalPath($stored['source_file_reference']));
        self::assertTrue($files->deleteOriginal($stored['source_file_reference']));
        self::assertTrue($files->deleteOriginal($stored['source_file_reference']));
        self::assertTrue($files->deleteSourceText($stored['source_file_reference'], $textReference));
        self::assertTrue($files->deleteSourceText($stored['source_file_reference'], $textReference));
    }

    public function testStorageInsideWebRootIsRejected(): void
    {
        $webRoot = $this->root . DIRECTORY_SEPARATOR . 'public';
        $files = new PayslipFileService($webRoot . DIRECTORY_SEPARATOR . 'uploads', $webRoot);

        $this->expectException(RuntimeException::class);
        $files->storeOriginal($this->uploadPath, 'synthetic.png');
    }

    public function testRetentionPurgesEvidenceButKeepsOnlyTheOptedInOriginal(): void
    {
        $files = new PayslipFileService(
            $this->root . DIRECTORY_SEPARATOR . 'private',
            $this->root . DIRECTORY_SEPARATOR . 'public'
        );
        $stored = $files->storeOriginal($this->uploadPath, 'synthetic.png');
        $textReference = $files->storeSourceEvidence(
            $stored['source_file_reference'],
            'Synthetic source text',
            [['text' => 'Synthetic', 'confidence' => 91.0]]
        );

        self::assertTrue($files->deleteSourceMaterial($stored['source_file_reference'], true));
        self::assertFileExists($files->originalPath($stored['source_file_reference']));
        self::assertTrue($files->deleteSourceText($stored['source_file_reference'], $textReference));
        self::assertTrue($files->deleteOriginal($stored['source_file_reference']));
    }

    public function testDerivedPurgeIsIdempotentWhenTheSourceDirectoryIsAlreadyGone(): void
    {
        $files = new PayslipFileService(
            $this->root . DIRECTORY_SEPARATOR . 'private',
            $this->root . DIRECTORY_SEPARATOR . 'public'
        );
        $stored = $files->storeOriginal($this->uploadPath, 'synthetic.png');

        self::assertTrue($files->deleteOriginal($stored['source_file_reference']));
        self::assertTrue($files->purgeDerivedMaterial($stored['source_file_reference']));
    }

    public function testStoredFileNameIsValidUtf8AndLimitedByCharacters(): void
    {
        $files = new PayslipFileService(
            $this->root . DIRECTORY_SEPARATOR . 'private',
            $this->root . DIRECTORY_SEPARATOR . 'public'
        );
        $stored = $files->storeOriginal($this->uploadPath, str_repeat('é', 260) . '.png');

        self::assertSame(str_repeat('é', 255), $stored['file_name']);
        self::assertSame(1, preg_match('//u', $stored['file_name']));
        self::assertTrue($files->deleteOriginal($stored['source_file_reference']));
    }

    public function testUploadRejectsUnsupportedAndOversizedFiles(): void
    {
        $unsupportedPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'fintrack-unsupported-' . bin2hex(random_bytes(12));
        $oversizedPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'fintrack-oversized-' . bin2hex(random_bytes(12));
        file_put_contents($unsupportedPath, 'synthetic non-payslip content');
        $handle = fopen($oversizedPath, 'wb');

        if (!is_resource($handle) || !ftruncate($handle, 10 * 1024 * 1024 + 1)) {
            self::fail('Synthetic upload fixtures could not be prepared.');
        }

        fclose($handle);
        $files = new PayslipFileService(
            $this->root . DIRECTORY_SEPARATOR . 'private',
            $this->root . DIRECTORY_SEPARATOR . 'public'
        );

        try {
            $files->storeOriginal($unsupportedPath, 'synthetic.txt');
            self::fail('An unsupported file type was accepted.');
        } catch (PayslipValidationException $exception) {
            self::assertSame('file', $exception->field);
        }

        try {
            $files->storeOriginal($oversizedPath, 'synthetic.pdf');
            self::fail('An oversized file was accepted.');
        } catch (PayslipValidationException $exception) {
            self::assertSame('file', $exception->field);
        } finally {
            unlink($unsupportedPath);
            unlink($oversizedPath);
        }
    }

    public function testOwnerScopeProtectsDraftReadsWritesApprovalAndSourceAccess(): void
    {
        $draftVersion = 1;
        $service = $this->createMock(PayslipReviewService::class);
        $service->expects(self::exactly(2))
            ->method('getReview')
            ->willReturnCallback(static function (string $ownerId, string $reviewId): array {
                if ($reviewId !== '12' || $ownerId !== '42') {
                    throw new HttpException(404, 'The payslip review was not found.');
                }

                return [
                    'id' => '12',
                    'state' => 'needs_review',
                    'extraction_status' => 'extracted',
                    'approval_status' => 'pending',
                    'source_status' => 'temporary',
                    'draft_expires_at' => '2026-01-02 12:00:00',
                    'approved_at' => null,
                    'retention_expires_at' => null,
                    'salary_record_id' => null,
                    'extracted_fields' => [],
                    'line_items' => [],
                    'reviewed_fields' => [],
                    'confidence_by_field' => [],
                    'unknown_fields' => [],
                    'corrections' => [],
                    'source_text' => 'Synthetic owner A evidence',
                    'native_ocr_word_confidence' => [],
                ];
            });
        $service->expects(self::exactly(2))
            ->method('saveReview')
            ->willReturnCallback(static function (
                string $ownerId,
                string $reviewId,
                array $corrections,
                array $reviewedFields
            ) use (&$draftVersion): \FinTrack\Domain\Payslips\PayslipReview {
                if ($ownerId !== '42' || $reviewId !== '12') {
                    throw new HttpException(404, 'The payslip review was not found.');
                }

                $draftVersion++;

                return self::syntheticReview();
            });
        $service->expects(self::once())
            ->method('approve')
            ->with('99', '12', true)
            ->willThrowException(new HttpException(404, 'The payslip review was not found.'));
        $service->expects(self::once())
            ->method('deleteSource')
            ->with('99', '12')
            ->willThrowException(new HttpException(404, 'The payslip review was not found.'));

        $router = new Router(new ErrorHandler(static function (): void {
        }), new SecurityMiddleware());
        (new PayslipController($service, false))->registerRoutes($router);
        $ownerRead = $router->dispatch('GET', '/payslips/12/review', $this->contextForOwner('42'));
        $otherRead = $router->dispatch('GET', '/payslips/12/review', $this->contextForOwner('99'));
        $beforeDeniedWrite = $draftVersion;
        $deniedUpdate = $router->dispatch(
            'PUT',
            '/payslips/12/review',
            $this->contextForOwner('99', [
                'corrections' => ['amount' => '999999'],
                'reviewed_fields' => ['amount'],
            ])
        );
        $afterDeniedWrite = $draftVersion;
        $ownUpdate = $router->dispatch(
            'PUT',
            '/payslips/12/review',
            $this->contextForOwner('42', [
                'corrections' => ['amount' => '8500000'],
                'reviewed_fields' => ['amount'],
            ])
        );
        $deniedApproval = $router->dispatch(
            'POST',
            '/payslips/12/approval',
            $this->contextForOwner('99', ['confirmed' => true])
        );
        $deniedSource = $router->dispatch(
            'DELETE',
            '/payslips/12/source',
            $this->contextForOwner('99')
        );

        self::assertSame(200, $ownerRead->status());
        self::assertStringContainsString('Synthetic owner A evidence', $ownerRead->body());
        self::assertSame(404, $otherRead->status());
        self::assertStringNotContainsString('Synthetic owner A evidence', $otherRead->body());
        self::assertSame(404, $deniedUpdate->status());
        self::assertSame($beforeDeniedWrite, $afterDeniedWrite);
        self::assertSame(200, $ownUpdate->status());
        self::assertSame($beforeDeniedWrite + 1, $draftVersion);
        self::assertSame(404, $deniedApproval->status());
        self::assertSame(404, $deniedSource->status());
    }

    /**
     * @param array<string, mixed> $body
     * @return array<string, mixed>
     */
    private function contextForOwner(string $ownerId, array $body = []): array
    {
        $token = str_repeat('d', 64);
        $body['_csrf'] = $token;

        return [
            'session' => ['user_id' => $ownerId, 'csrf_token' => $token],
            'csrf_token' => $token,
            'csrf_request_token' => $token,
            'body' => $body,
        ];
    }

    private static function syntheticReview(): \FinTrack\Domain\Payslips\PayslipReview
    {
        return new \FinTrack\Domain\Payslips\PayslipReview(
            id: '12',
            ownerId: '42',
            salaryRecordId: null,
            fileName: null,
            fileHash: null,
            sourceFileReference: str_repeat('b', 64),
            sourceRetentionChoice: 'delete',
            extractionStatus: 'extracted',
            extractedFields: [],
            lineItems: [],
            reviewedFields: [],
            confidenceByField: [],
            unknownFields: [],
            corrections: [],
            approvalStatus: 'pending',
            sourceStatus: 'temporary',
            sourceTextReference: null,
            createdAt: new \DateTimeImmutable('2026-01-01 12:00:00', new \DateTimeZone('UTC')),
            draftExpiresAt: new \DateTimeImmutable('2026-01-02 12:00:00', new \DateTimeZone('UTC')),
            approvedAt: null,
            retentionExpiresAt: null
        );
    }

    private function removeDirectory(string $path): void
    {
        if (!is_dir($path)) {
            return;
        }

        foreach (new \DirectoryIterator($path) as $entry) {
            if ($entry->isDot()) {
                continue;
            }

            if ($entry->isDir() && !$entry->isLink()) {
                $this->removeDirectory($entry->getPathname());
                continue;
            }

            unlink($entry->getPathname());
        }

        rmdir($path);
    }
}
