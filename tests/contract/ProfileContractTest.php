<?php

declare(strict_types=1);

namespace FinTrack\Tests\Contract;

use FinTrack\Domain\Profile\PasswordService;
use FinTrack\Domain\Profile\ProfileImageValidator;
use FinTrack\Domain\Profile\ProfilePhotoStorage;
use FinTrack\Domain\Profile\ProfileService;
use FinTrack\Http\Controllers\ProfileController;
use FinTrack\Http\Middleware\AuthMiddleware;
use FinTrack\Http\Middleware\ProfileSession;
use FinTrack\Http\Router;
use FinTrack\Persistence\ProfileRepository;
use PHPUnit\Framework\TestCase;

final class ProfileContractTest extends TestCase
{
    public function testProfileAndPhotoAreScopedToTheSessionOwner(): void
    {
        $repository = $this->createMock(ProfileRepository::class);
        $repository->expects(self::once())->method('profile')->with('42')->willReturn(['display_name' => 'Synthetic', 'photo_status' => 'active']);
        $repository->expects(self::once())->method('activePhoto')->with('42')->willReturn([
            'storage_key' => str_repeat('b', 64), 'mime_type' => 'image/png', 'checksum' => hash('sha256', 'synthetic image'),
        ]);
        $storage = $this->createMock(ProfilePhotoStorage::class);
        $storage->expects(self::once())->method('read')->with(str_repeat('b', 64))->willReturn('synthetic image');
        $router = $this->router($repository, $storage, $this->createMock(ProfileSession::class));
        $page = $router->dispatch('GET', '/profile', $this->context());
        self::assertSame(200, $page->status());
        self::assertStringContainsString('src="/profile/photo"', $page->body());
        self::assertStringNotContainsString(str_repeat('b', 64), $page->body());
        $photo = $router->dispatch('GET', '/profile/photo?owner_id=43', $this->context());
        self::assertSame(200, $photo->status());
        self::assertSame('synthetic image', $photo->body());
        self::assertSame('private, no-store', $photo->headers()['Cache-Control']);
        self::assertSame(401, $router->dispatch('GET', '/profile/photo', ['session' => []])->status());
    }

    public function testPhotoRemovalRequiresCsrfAndConfirmationAndShowsFallback(): void
    {
        $repository = $this->createMock(ProfileRepository::class);
        $repository->method('profile')->willReturn(['display_name' => 'Synthetic', 'photo_status' => 'none']);
        $repository->expects(self::once())->method('removePhoto')->with('42')->willReturn(null);
        $router = $this->router($repository, $this->createMock(ProfilePhotoStorage::class), $this->createMock(ProfileSession::class));
        $context = $this->context(['confirm' => '1']);
        unset($context['csrf_request_token']);
        self::assertSame(419, $router->dispatch('DELETE', '/profile/photo', $context)->status());
        self::assertSame(422, $router->dispatch('DELETE', '/profile/photo', $this->context())->status());
        self::assertSame(303, $router->dispatch('DELETE', '/profile/photo', $this->context(['confirm' => '1']))->status());
        self::assertStringContainsString('No profile photo', $router->dispatch('GET', '/profile', $this->context())->body());
    }

    public function testUploadRejectsCsrfAndNonUploadedFilesWithoutChangingThePhoto(): void
    {
        $repository = $this->createMock(ProfileRepository::class);
        $repository->method('profile')->willReturn(['display_name' => 'Synthetic', 'photo_status' => 'active']);
        $repository->expects(self::never())->method('replacePhoto');
        $router = $this->router($repository, $this->createMock(ProfilePhotoStorage::class), $this->createMock(ProfileSession::class));
        $context = $this->context();
        $context['files'] = ['photo' => ['error' => UPLOAD_ERR_OK, 'tmp_name' => 'not-an-upload', 'size' => 10]];
        unset($context['csrf_request_token']);
        self::assertSame(419, $router->dispatch('POST', '/profile/photo', $context)->status());
        $context['csrf_request_token'] = str_repeat('a', 64);
        $response = $router->dispatch('POST', '/profile/photo', $context);
        self::assertSame(422, $response->status());
        self::assertStringContainsString('Choose a JPEG, PNG, or WebP', $response->body());
        self::assertStringContainsString('src="/profile/photo"', $response->body());
    }

    public function testPasswordChangeRejectsForeignFieldsAndInvalidatesCurrentSessionOnSuccess(): void
    {
        $repository = $this->createMock(ProfileRepository::class);
        $repository->method('profile')->willReturn(['display_name' => 'Synthetic', 'photo_status' => 'none']);
        $hash = PasswordService::hashNewPassword('old synthetic pass', 'old synthetic pass');
        $repository->method('passwordHash')->with('42')->willReturn($hash);
        $repository->expects(self::once())->method('replacePassword')->with('42', $hash, self::isType('string'))->willReturn(true);
        $session = $this->createMock(ProfileSession::class);
        $session->expects(self::once())->method('invalidate');
        $router = $this->router($repository, $this->createMock(ProfilePhotoStorage::class), $session);
        $body = ['current_password' => 'old synthetic pass', 'new_password' => 'new synthetic pass', 'confirm_password' => 'new synthetic pass'];
        self::assertSame(422, $router->dispatch('POST', '/profile/password', $this->context($body + ['owner_id' => '43']))->status());
        $bad = $body;
        $bad['current_password'] = 'wrong';
        $rejected = $router->dispatch('POST', '/profile/password', $this->context($bad));
        self::assertSame(422, $rejected->status());
        self::assertStringNotContainsString('new synthetic pass', $rejected->body());
        $response = $router->dispatch('POST', '/profile/password', $this->context($body));
        self::assertSame(303, $response->status());
        self::assertSame('/login', $response->headers()['Location']);
    }

    private function router(ProfileRepository $repository, ProfilePhotoStorage $storage, ProfileSession $session): Router
    {
        $router = new Router();
        (new ProfileController(
            new ProfileService($repository, new ProfileImageValidator(), $storage),
            new PasswordService($repository),
            new AuthMiddleware(),
            $session
        ))->registerRoutes($router);
        return $router;
    }

    /** @param array<string, mixed> $body
     *  @return array<string, mixed>
     */
    private function context(array $body = []): array
    {
        $token = str_repeat('a', 64);
        return ['session' => ['user_id' => '42', 'csrf_token' => $token], 'csrf_request_token' => $token, 'body' => $body];
    }
}
