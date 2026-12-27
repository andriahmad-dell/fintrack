<?php

declare(strict_types=1);

namespace FinTrack\Persistence;

class ProfileRepository
{
    public function __construct(private readonly Database $database)
    {
    }

    public function passwordHash(string $owner): ?string
    {
        $row = $this->database->fetchOne(
            "SELECT p.password_hash FROM user_profiles p JOIN users u ON u.id = p.owner_id "
            . "WHERE p.owner_id = :owner AND u.status = 'active'",
            ['owner' => $owner]
        );

        return isset($row['password_hash']) && is_string($row['password_hash']) ? $row['password_hash'] : null;
    }

    public function replacePassword(string $owner, string $expectedHash, string $newHash): bool
    {
        return $this->database->execute(
            "UPDATE user_profiles p JOIN users u ON u.id = p.owner_id SET p.password_hash = :new_hash, "
            . 'p.password_updated_at = CURRENT_TIMESTAMP, p.session_version = p.session_version + 1 '
            . "WHERE p.owner_id = :owner AND p.password_hash = :expected_hash AND u.status = 'active'",
            ['new_hash' => $newHash, 'owner' => $owner, 'expected_hash' => $expectedHash]
        )->rowCount() === 1;
    }

    public function provisionPassword(string $owner, string $hash): bool
    {
        return $this->database->execute(
            "INSERT INTO user_profiles (owner_id, password_hash, password_updated_at) "
            . "SELECT id, :hash, CURRENT_TIMESTAMP FROM users WHERE id = :owner AND status = 'active' "
            . 'ON DUPLICATE KEY UPDATE password_updated_at = IF(password_hash IS NULL, CURRENT_TIMESTAMP, password_updated_at), '
            . 'password_hash = IF(password_hash IS NULL, VALUES(password_hash), password_hash)',
            ['hash' => $hash, 'owner' => $owner]
        )->rowCount() > 0;
    }

    /** @return array{id: string, password_hash: string, session_version: string}|null */
    public function loginDetails(string $email): ?array
    {
        $row = $this->database->fetchOne(
            "SELECT u.id, p.password_hash, p.session_version FROM users u "
            . "JOIN user_profiles p ON p.owner_id = u.id WHERE u.email = :email AND u.status = 'active' "
            . 'AND p.password_hash IS NOT NULL',
            ['email' => $email]
        );
        if ($row === null) {
            return null;
        }

        return ['id' => (string) $row['id'], 'password_hash' => (string) $row['password_hash'], 'session_version' => (string) $row['session_version']];
    }

    public function sessionIsCurrent(string $owner, string $version): bool
    {
        return $this->database->fetchOne(
            "SELECT p.id FROM user_profiles p JOIN users u ON u.id = p.owner_id "
            . "WHERE p.owner_id = :owner AND p.session_version = :version AND p.password_hash IS NOT NULL AND u.status = 'active'",
            ['owner' => $owner, 'version' => $version]
        ) !== null;
    }

    /** @return array{display_name: string, photo_status: string}|null */
    public function profile(string $owner): ?array
    {
        $row = $this->database->fetchOne(
            "SELECT p.display_name, p.photo_status FROM user_profiles p JOIN users u ON u.id = p.owner_id "
            . "WHERE p.owner_id = :owner AND u.status = 'active'",
            ['owner' => $owner]
        );
        return $row === null ? null : ['display_name' => (string) $row['display_name'], 'photo_status' => (string) $row['photo_status']];
    }

    /** @return array{storage_key: string, mime_type: string, checksum: string}|null */
    public function activePhoto(string $owner): ?array
    {
        $row = $this->database->fetchOne(
            "SELECT f.storage_key, f.mime_type, f.checksum FROM user_profiles p "
            . "JOIN profile_photos f ON f.owner_id = p.owner_id AND f.id = p.photo_reference AND f.status = 'active' "
            . "JOIN users u ON u.id = p.owner_id AND u.status = 'active' WHERE p.owner_id = :owner AND p.photo_status = 'active'",
            ['owner' => $owner]
        );
        return $row === null ? null : ['storage_key' => (string) $row['storage_key'], 'mime_type' => (string) $row['mime_type'], 'checksum' => (string) $row['checksum']];
    }

    public function replacePhoto(string $owner, string $key, string $mime, int $size, string $checksum): ?string
    {
        return $this->database->transaction(function () use ($owner, $key, $mime, $size, $checksum): ?string {
            $old = $this->lockPhoto($owner);
            $this->database->execute(
                "INSERT INTO profile_photos (owner_id, storage_key, mime_type, size_bytes, checksum, status) "
                . "VALUES (:owner, :storage_key, :mime, :size, :checksum, 'active')",
                ['owner' => $owner, 'storage_key' => $key, 'mime' => $mime, 'size' => $size, 'checksum' => $checksum]
            );
            $id = (string) $this->database->fetchOne('SELECT LAST_INSERT_ID() AS id')['id'];
            $this->database->execute(
                "UPDATE user_profiles SET photo_reference = :photo, photo_status = 'active' WHERE owner_id = :owner",
                ['photo' => $id, 'owner' => $owner]
            );
            $this->retirePhoto($owner, $old);
            return $old['storage_key'] ?? null;
        });
    }

    public function removePhoto(string $owner): ?string
    {
        return $this->database->transaction(function () use ($owner): ?string {
            $old = $this->lockPhoto($owner);
            $this->database->execute(
                "UPDATE user_profiles SET photo_reference = NULL, photo_status = 'none' WHERE owner_id = :owner",
                ['owner' => $owner]
            );
            $this->retirePhoto($owner, $old);
            return $old['storage_key'] ?? null;
        });
    }

    /** @return array{id: string, storage_key: string}|null */
    private function lockPhoto(string $owner): ?array
    {
        $profile = $this->database->fetchOne(
            "SELECT p.photo_reference FROM user_profiles p JOIN users u ON u.id = p.owner_id "
            . "WHERE p.owner_id = :owner AND u.status = 'active' FOR UPDATE",
            ['owner' => $owner]
        );
        if ($profile === null) {
            throw new \RuntimeException('The profile is unavailable.');
        }
        if ($profile['photo_reference'] === null) {
            return null;
        }
        $photo = $this->database->fetchOne(
            "SELECT id, storage_key FROM profile_photos WHERE owner_id = :owner AND id = :id AND status = 'active' FOR UPDATE",
            ['owner' => $owner, 'id' => (string) $profile['photo_reference']]
        );
        if ($photo === null) {
            throw new \RuntimeException('The active photo is unavailable.');
        }
        return ['id' => (string) $photo['id'], 'storage_key' => (string) $photo['storage_key']];
    }

    /** @param array{id: string, storage_key: string}|null $old */
    private function retirePhoto(string $owner, ?array $old): void
    {
        if ($old !== null) {
            $this->database->execute(
                "UPDATE profile_photos SET status = 'removed' WHERE owner_id = :owner AND id = :id AND status = 'active'",
                ['owner' => $owner, 'id' => $old['id']]
            );
        }
    }
}
