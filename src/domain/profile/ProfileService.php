<?php

declare(strict_types=1);

namespace FinTrack\Domain\Profile;

use FinTrack\Persistence\ProfileRepository;
use FinTrack\Support\HttpException;
use RuntimeException;
use Throwable;

final class ProfileService
{
    public function __construct(
        private readonly ProfileRepository $repository,
        private readonly ProfileImageValidator $validator,
        private readonly ProfilePhotoStorage $storage
    ) {
    }

    /** @return array{display_name: string, photo_status: string} */
    public function profile(string $owner): array
    {
        return $this->repository->profile($owner) ?? throw new HttpException(404, 'The profile is unavailable.');
    }

    /** @return array{mime_type: string, bytes: string} */
    public function photo(string $owner): array
    {
        $photo = $this->repository->activePhoto($owner);
        if ($photo === null) {
            throw new HttpException(404, 'The profile photo is unavailable.');
        }
        $bytes = $this->storage->read($photo['storage_key']);
        if (!hash_equals($photo['checksum'], hash('sha256', $bytes))) {
            throw new RuntimeException('The private photo failed its integrity check.');
        }
        return ['mime_type' => $photo['mime_type'], 'bytes' => $bytes];
    }

    public function replace(string $owner, string $input): bool
    {
        $image = $this->validator->validate($input);
        $key = $this->storage->store($image['bytes']);
        try {
            $old = $this->repository->replacePhoto(
                $owner,
                $key,
                $image['mime_type'],
                strlen($image['bytes']),
                hash('sha256', $image['bytes'])
            );
        } catch (Throwable $exception) {
            if (!$this->storage->delete($key)) {
                throw new RuntimeException('The replacement failed and private photo cleanup is required.', 0, $exception);
            }
            throw $exception;
        }
        return $old === null || $this->storage->delete($old);
    }

    public function remove(string $owner): bool
    {
        $old = $this->repository->removePhoto($owner);
        return $old === null || $this->storage->delete($old);
    }
}
