<?php

declare(strict_types=1);

namespace FinTrack\Tests\Contract;

use FinTrack\Domain\Profile\AuthenticationService;
use FinTrack\Domain\Profile\PasswordService;
use FinTrack\Http\Controllers\AuthController;
use FinTrack\Http\Middleware\ProfileSession;
use FinTrack\Http\Router;
use FinTrack\Persistence\ProfileRepository;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

final class ProfileAuthContractTest extends TestCase
{
    #[RunInSeparateProcess]
    public function testSignInPreservesCsrfAndAddsIdentityToTheSession(): void
    {
        session_save_path(sys_get_temp_dir());
        session_id(bin2hex(random_bytes(16)));
        self::assertTrue(session_start());
        $_SESSION = ['csrf_token' => str_repeat('a', 64)];
        (new ProfileSession())->signIn('42', '7');
        self::assertSame('42', $_SESSION['user_id']);
        self::assertSame('7', $_SESSION['session_version']);
        self::assertSame(str_repeat('a', 64), $_SESSION['csrf_token']);
        $_SESSION = [];
        session_destroy();
    }

    public function testLoginRequiresCsrfAndNeverReturnsThePasswordOrHash(): void
    {
        $hash = PasswordService::hashNewPassword('synthetic passphrase', 'synthetic passphrase');
        $repository = $this->createMock(ProfileRepository::class);
        $repository->method('loginDetails')->willReturn(['id' => '42', 'password_hash' => $hash, 'session_version' => '7']);
        $session = $this->createMock(ProfileSession::class);
        $session->expects(self::once())->method('signIn')->with('42', '7');
        $router = new Router();
        (new AuthController(new AuthenticationService($repository), $session))->registerRoutes($router);
        $token = str_repeat('a', 64);
        $context = ['session' => ['csrf_token' => $token], 'body' => ['email' => 'synthetic@example.test', 'password' => 'synthetic passphrase']];
        self::assertSame(419, $router->dispatch('POST', '/login', $context)->status());
        $context['csrf_request_token'] = $token;
        $response = $router->dispatch('POST', '/login', $context);
        self::assertSame(303, $response->status());
        self::assertSame('/profile', $response->headers()['Location']);
        self::assertStringNotContainsString('synthetic passphrase', $response->body());
        self::assertStringNotContainsString($hash, $response->body());
    }

    public function testWrongPasswordReturnsAGenericError(): void
    {
        $repository = $this->createMock(ProfileRepository::class);
        $repository->method('loginDetails')->willReturn(null);
        $session = $this->createMock(ProfileSession::class);
        $session->expects(self::never())->method('signIn');
        $router = new Router();
        (new AuthController(new AuthenticationService($repository), $session))->registerRoutes($router);
        $token = str_repeat('a', 64);
        $response = $router->dispatch('POST', '/login', [
            'session' => ['csrf_token' => $token], 'csrf_request_token' => $token,
            'body' => ['email' => 'synthetic@example.test', 'password' => 'synthetic passphrase'],
        ]);
        self::assertSame(401, $response->status());
        self::assertStringContainsString('email or password is incorrect', $response->body());
        self::assertStringNotContainsString('synthetic passphrase', $response->body());
    }
}
