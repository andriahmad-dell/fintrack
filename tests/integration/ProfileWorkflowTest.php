<?php

declare(strict_types=1);

namespace FinTrack\Tests\Integration;

use DirectoryIterator;
use FinTrack\Domain\Profile\AuthenticationService;
use FinTrack\Domain\Profile\InitialPasswordService;
use FinTrack\Domain\Profile\PasswordService;
use FinTrack\Domain\Profile\ProfileImageValidator;
use FinTrack\Domain\Profile\ProfilePhotoStorage;
use FinTrack\Domain\Profile\ProfileService;
use FinTrack\Domain\Profile\ProfileValidationException;
use FinTrack\Http\Middleware\ProfileSession;
use FinTrack\Persistence\Database;
use FinTrack\Persistence\ProfileRepository;
use FinTrack\Support\HttpException;
use FinTrack\Tests\Support\ProfileMySqlTarget;
use PDO;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ProfileWorkflowTest extends TestCase
{
    private ?PDO $pdo = null;
    private ?TrackingProfilePhotoStorage $photoStorage = null;
    private ?string $sessionFile = null;
    /** @var list<string> */
    private array $owners = [];

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('FINTRACK_PROFILE_MYSQL_INTEGRATION') !== '1' || getenv('FINTRACK_PROFILE_T018_APPROVED') !== '1') {
            self::markTestSkipped('Profile integration requires separate T018 approval and opt-in.');
        }
        $this->pdo = ProfileMySqlTarget::connect();
        ProfileMySqlTarget::assertEmpty($this->pdo);
        $this->photoStorage = new TrackingProfilePhotoStorage(
            ProfileMySqlTarget::STORAGE,
            dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'public',
            true
        );
    }

    public function testPhotoLifecyclePreservesOwnersAndRejectedReplacement(): void
    {
        self::assertNotNull($this->pdo);
        $database = new Database($this->pdo);
        $owner = $this->owner($database, 'photo-owner@example.test');
        $other = $this->owner($database, 'photo-other@example.test');
        foreach ([$owner, $other] as $id) {
            $database->execute('INSERT INTO user_profiles (owner_id) VALUES (:owner)', ['owner' => $id]);
        }
        $repository = new ProfileRepository($database);
        $storage = $this->storage();
        $service = new ProfileService($repository, new ProfileImageValidator(), $storage);
        self::assertTrue($service->replace($owner, $this->image(10)));
        $first = $repository->activePhoto($owner);
        self::assertNotNull($first);
        self::assertSame('image/png', $service->photo($owner)['mime_type']);
        try {
            $service->photo($other);
            self::fail('Another owner could access the photo.');
        } catch (HttpException $exception) {
            self::assertSame(404, $exception->statusCode());
        }
        try {
            $service->replace($owner, 'invalid image');
            self::fail('Invalid photo was accepted.');
        } catch (ProfileValidationException $exception) {
            self::assertSame('photo', $exception->field);
        }
        self::assertTrue(hash_equals($first['storage_key'], $repository->activePhoto($owner)['storage_key']));
        try {
            $service->replace('999999999', $this->image(100));
            self::fail('A nonexistent profile accepted a photo.');
        } catch (RuntimeException $exception) {
            self::assertSame('The profile is unavailable.', $exception->getMessage());
        }
        self::assertTrue(hash_equals($first['storage_key'], $repository->activePhoto($owner)['storage_key']));
        self::assertTrue($service->replace($owner, $this->image(200)));
        $second = $repository->activePhoto($owner);
        self::assertNotNull($second);
        self::assertFalse(hash_equals($first['storage_key'], $second['storage_key']));
        self::assertTrue($service->remove($owner));
        self::assertNull($repository->activePhoto($owner));
        self::assertSame('none', $repository->profile($owner)['photo_status']);
        self::assertSame('none', $repository->profile($other)['photo_status']);
    }

    #[RunInSeparateProcess]
    public function testPasswordProvisionAndChangeInvalidateCurrentAndOtherSessions(): void
    {
        self::assertNotNull($this->pdo);
        $database = new Database($this->pdo);
        $owner = $this->owner($database, 'auth-owner@example.test');
        $other = $this->owner($database, 'auth-other@example.test');
        $repository = new ProfileRepository($database);
        $provision = new InitialPasswordService($repository);
        $provision->provision($owner, 'synthetic old passphrase', 'synthetic old passphrase');
        $provision->provision($other, 'synthetic other passphrase', 'synthetic other passphrase');
        $authentication = new AuthenticationService($repository);
        $identity = $authentication->authenticate('auth-owner@example.test', 'synthetic old passphrase');
        $foreign = $authentication->authenticate('auth-other@example.test', 'synthetic other passphrase');
        $oldSession = ['user_id' => $identity['id'], 'session_version' => $identity['session_version']];
        $otherSession = ['user_id' => $foreign['id'], 'session_version' => $foreign['session_version']];
        $authentication->requireCurrentSession($oldSession);
        try {
            $provision->provision($owner, 'replacement passphrase', 'replacement passphrase');
            self::fail('Existing credentials were overwritten.');
        } catch (RuntimeException $exception) {
            self::assertSame('The user is unavailable or already has a password.', $exception->getMessage());
        }
        foreach ([
            ['wrong password', 'synthetic new passphrase', 'synthetic new passphrase'],
            ['synthetic old passphrase', 'synthetic new passphrase', 'different confirmation'],
        ] as [$current, $new, $confirmation]) {
            try {
                (new PasswordService($repository))->change($owner, $current, $new, $confirmation);
                self::fail('Invalid credentials were accepted.');
            } catch (ProfileValidationException $exception) {
                self::assertContains($exception->field, ['current_password', 'confirm_password']);
            }
            self::assertSame($owner, $authentication->authenticate('auth-owner@example.test', 'synthetic old passphrase')['id']);
            $authentication->requireCurrentSession($oldSession);
        }
        session_save_path(ProfileMySqlTarget::STORAGE);
        $sessionId = bin2hex(random_bytes(16));
        $this->sessionFile = 'sess_' . $sessionId;
        if (file_exists(ProfileMySqlTarget::STORAGE . DIRECTORY_SEPARATOR . $this->sessionFile)) {
            throw new RuntimeException('T018 session file already exists.');
        }
        session_id($sessionId);
        self::assertTrue(session_start());
        $_SESSION = $oldSession;
        try {
            (new PasswordService($repository))->change($owner, 'synthetic old passphrase', 'synthetic new passphrase', 'synthetic new passphrase');
            (new ProfileSession())->invalidate();
            self::assertSame(PHP_SESSION_NONE, session_status());
            self::assertSame([], $_SESSION);
            try {
                $authentication->requireCurrentSession($oldSession);
                self::fail('Another old session was accepted.');
            } catch (HttpException $exception) {
                self::assertSame(401, $exception->statusCode());
            }
            $authentication->requireCurrentSession($otherSession);
            try {
                $authentication->authenticate('auth-owner@example.test', 'synthetic old passphrase');
                self::fail('The old password was accepted.');
            } catch (HttpException $exception) {
                self::assertSame(401, $exception->statusCode());
            }
            self::assertSame($owner, $authentication->authenticate('auth-owner@example.test', 'synthetic new passphrase')['id']);
        } finally {
            if (session_status() === PHP_SESSION_ACTIVE) {
                $_SESSION = [];
                session_destroy();
            }
        }
    }

    protected function tearDown(): void
    {
        try {
            if ($this->pdo !== null) {
                $database = new Database($this->pdo);
                foreach ($this->owners as $owner) {
                    $database->execute('DELETE FROM user_profiles WHERE owner_id = :owner', ['owner' => $owner]);
                    $database->execute('DELETE FROM profile_photos WHERE owner_id = :owner', ['owner' => $owner]);
                    $database->execute('DELETE FROM users WHERE id = :owner', ['owner' => $owner]);
                }
                ProfileMySqlTarget::assertStorage();
                $allowed = $this->photoStorage?->createdKeys() ?? [];
                if ($this->sessionFile !== null) {
                    $allowed[] = $this->sessionFile;
                }
                foreach (new DirectoryIterator(ProfileMySqlTarget::STORAGE) as $entry) {
                    if ($entry->isDot()) {
                        continue;
                    }
                    if (!$entry->isFile() || $entry->isLink() || !in_array($entry->getFilename(), $allowed, true)) {
                        throw new RuntimeException('T018 private storage contains an unexpected entry.');
                    }
                }
                foreach ($this->photoStorage?->createdKeys() ?? [] as $key) {
                    if (!$this->storage()->delete($key)) {
                        throw new RuntimeException('T018 private photo cleanup failed.');
                    }
                }
                if ($this->sessionFile !== null) {
                    $path = ProfileMySqlTarget::STORAGE . DIRECTORY_SEPARATOR . $this->sessionFile;
                    if (file_exists($path) && !unlink($path)) {
                        throw new RuntimeException('T018 session cleanup failed.');
                    }
                }
            }
        } finally {
            $this->pdo = null;
            if (getenv('FINTRACK_PROFILE_MYSQL_INTEGRATION') === '1' && getenv('FINTRACK_PROFILE_T018_APPROVED') === '1') {
                ProfileMySqlTarget::assertEmpty(ProfileMySqlTarget::connect());
            }
            parent::tearDown();
        }
    }

    private function owner(Database $database, string $email): string
    {
        $database->execute("INSERT INTO users (email, status, created_at) VALUES (:email, 'active', '2026-01-01 00:00:00')", ['email' => $email]);
        $id = (string) $this->pdo->lastInsertId();
        $this->owners[] = $id;
        return $id;
    }

    private function storage(): ProfilePhotoStorage
    {
        return $this->photoStorage ?? throw new RuntimeException('T018 private storage is not initialized.');
    }

    private function image(int $red): string
    {
        $image = imagecreatetruecolor(2, 2);
        imagefill($image, 0, 0, imagecolorallocate($image, $red, 0, 0));
        ob_start();
        try {
            imagepng($image);
            return (string) ob_get_contents();
        } finally {
            ob_end_clean();
            imagedestroy($image);
        }
    }
}

final class TrackingProfilePhotoStorage extends ProfilePhotoStorage
{
    /** @var list<string> */
    private array $keys = [];

    public function store(string $bytes): string
    {
        $key = parent::store($bytes);
        $this->keys[] = $key;
        return $key;
    }

    /** @return list<string> */
    public function createdKeys(): array
    {
        return $this->keys;
    }
}
