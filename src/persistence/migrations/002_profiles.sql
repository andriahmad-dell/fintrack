CREATE TABLE profile_photos (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    owner_id BIGINT UNSIGNED NOT NULL,
    storage_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    mime_type ENUM('image/jpeg', 'image/png', 'image/webp') NOT NULL,
    size_bytes INT UNSIGNED NOT NULL,
    checksum CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    status ENUM('active', 'removed') NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_profile_photos_owner_id (owner_id, id),
    UNIQUE KEY uq_profile_photos_storage_key (storage_key),
    CONSTRAINT ck_profile_photos_size CHECK (size_bytes BETWEEN 1 AND 5242880),
    CONSTRAINT fk_profile_photos_owner FOREIGN KEY (owner_id) REFERENCES users (id)
        ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE user_profiles (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    owner_id BIGINT UNSIGNED NOT NULL,
    display_name VARCHAR(120) NOT NULL DEFAULT '',
    photo_reference BIGINT UNSIGNED NULL,
    photo_status ENUM('none', 'active') NOT NULL DEFAULT 'none',
    password_hash VARCHAR(255) CHARACTER SET ascii COLLATE ascii_bin NULL,
    password_updated_at DATETIME NULL,
    session_version BIGINT UNSIGNED NOT NULL DEFAULT 1,
    PRIMARY KEY (id),
    UNIQUE KEY uq_user_profiles_owner (owner_id),
    CONSTRAINT fk_user_profiles_owner FOREIGN KEY (owner_id) REFERENCES users (id)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_user_profiles_photo FOREIGN KEY (owner_id, photo_reference)
        REFERENCES profile_photos (owner_id, id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT ck_user_profiles_photo CHECK (
        (photo_status = 'none' AND photo_reference IS NULL)
        OR (photo_status = 'active' AND photo_reference IS NOT NULL)
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
