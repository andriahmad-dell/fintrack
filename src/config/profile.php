<?php

declare(strict_types=1);

$storage = getenv('FINTRACK_PROFILE_PHOTO_STORAGE_PATH');
$aclVerified = DIRECTORY_SEPARATOR !== '\\' || getenv('FINTRACK_PROFILE_PHOTO_ACL_VERIFIED') === '1';

return [
    'storage_root' => is_string($storage) ? $storage : '',
    'storage_enabled' => is_string($storage) && trim($storage) !== '' && $aclVerified,
];
