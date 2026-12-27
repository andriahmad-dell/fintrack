<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Sign in | FinTrack</title>
    <link rel="stylesheet" href="/assets/css/app.css">
</head>
<body>
    <main class="app-main">
        <h1>Sign in to FinTrack</h1>
        <section class="card">
            <?php if ($invalid): ?><p role="alert">The email or password is incorrect.</p><?php endif; ?>
            <form class="entry-form" action="/login" method="post">
                <input type="hidden" name="_csrf" value="<?= $csrfToken ?>">
                <div class="form-field"><label>Email <input type="email" name="email" autocomplete="username" required></label></div>
                <div class="form-field"><label>Password <input type="password" name="password" autocomplete="current-password" required></label></div>
                <button class="button button-primary" type="submit">Sign in</button>
            </form>
        </section>
    </main>
</body>
</html>
