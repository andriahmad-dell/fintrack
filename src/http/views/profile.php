<?php

declare(strict_types=1);

$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<?php if ($error !== null): ?>
    <p class="field-error" role="alert" id="profile-error"><?= $escape($error->getMessage()) ?></p>
<?php endif; ?>
<?php if ($cleanupPending): ?>
    <p class="field-error" role="alert">The photo was updated, but private-file cleanup is still required. Contact an administrator.</p>
<?php endif; ?>
<section class="card">
    <h2>Profile photo</h2>
    <?php if ($profile['photo_status'] === 'active'): ?>
        <img class="profile-photo" src="/profile/photo" alt="Your profile photo">
        <form class="entry-form" action="/profile/photo/removal" method="post">
            <input type="hidden" name="_csrf" value="<?= $escape($csrfToken) ?>">
            <label><input type="checkbox" name="confirm" value="1" required> Confirm photo removal</label>
            <button class="button button-secondary" type="submit">Remove photo</button>
        </form>
    <?php else: ?>
        <p class="profile-photo-fallback" aria-label="No profile photo">No profile photo</p>
    <?php endif; ?>
    <form class="entry-form" action="/profile/photo" method="post" enctype="multipart/form-data">
        <input type="hidden" name="_csrf" value="<?= $escape($csrfToken) ?>">
        <p>Photos are re-encoded and may be compressed to fit private storage.</p>
        <div class="form-field"><label>Choose photo (JPEG, PNG, or WebP, up to 5 MiB)
            <input type="file" name="photo" accept="image/jpeg,image/png,image/webp" required
                <?= $error?->field === 'photo' ? 'aria-invalid="true" aria-describedby="profile-error"' : '' ?>>
        </label></div>
        <button class="button button-primary" type="submit">Save photo</button>
    </form>
</section>
<section class="card">
    <h2>Change password</h2>
    <p>Use at least 12 characters. Changing your password signs out all sessions.</p>
    <form class="entry-form" action="/profile/password" method="post">
        <input type="hidden" name="_csrf" value="<?= $escape($csrfToken) ?>">
        <?php foreach (['current_password' => 'Current password', 'new_password' => 'New password', 'confirm_password' => 'Confirm new password'] as $name => $label): ?>
            <div class="form-field"><label><?= $escape($label) ?>
                <input type="password" name="<?= $escape($name) ?>" autocomplete="<?= $name === 'current_password' ? 'current-password' : 'new-password' ?>" required
                    <?= $error?->field === $name ? 'aria-invalid="true" aria-describedby="profile-error"' : '' ?>>
            </label></div>
        <?php endforeach; ?>
        <button class="button button-primary" type="submit">Change password</button>
    </form>
</section>
