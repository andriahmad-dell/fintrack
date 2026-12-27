<?php

declare(strict_types=1);

if (!isset($pageTitle) || !is_string($pageTitle) || trim($pageTitle) === '') {
    throw new InvalidArgumentException('A non-empty page title is required.');
}

if (!isset($currentPage) || !is_string($currentPage)) {
    throw new InvalidArgumentException('A current navigation page is required.');
}

if (!isset($contentRenderer) || !is_callable($contentRenderer)) {
    throw new InvalidArgumentException('A page content renderer is required.');
}

$navigationItems = [
    'dashboard' => ['label' => 'Dashboard', 'href' => '/dashboard'],
    'budgets' => ['label' => 'Budgets', 'href' => '/budgets'],
    'bills' => ['label' => 'Bills', 'href' => '/bills'],
    'income' => ['label' => 'Income', 'href' => '/salary'],
    'accounts' => ['label' => 'Accounts', 'href' => '/accounts'],
    'activity' => ['label' => 'Activity', 'href' => '/activity'],
    'payslips' => ['label' => 'Payslips', 'href' => '/payslips'],
    'consumption' => ['label' => 'Consumption', 'href' => '/consumption'],
    'rentals' => ['label' => 'Rentals', 'href' => '/rentals'],
    'goals' => ['label' => 'Goals', 'href' => '/goals'],
    'zakat' => ['label' => 'Zakat estimate', 'href' => '/zakat'],
    'contributions' => ['label' => 'Giving', 'href' => '/contributions'],
    'profile' => ['label' => 'Profile', 'href' => '/profile'],
];

if (!array_key_exists($currentPage, $navigationItems)) {
    throw new InvalidArgumentException('The current navigation page is invalid.');
}

$escape = static fn (string $value): string => htmlspecialchars(
    $value,
    ENT_QUOTES | ENT_SUBSTITUTE,
    'UTF-8'
);
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <title><?= $escape($pageTitle) ?> | FinTrack</title>
    <link rel="stylesheet" href="/assets/css/app.css">
    <script src="/assets/js/app.js" defer></script>
</head>
<body>
    <a class="skip-link" href="#main-content">Skip to main content</a>
    <header class="site-header">
        <div class="header-inner">
            <a class="brand" href="/dashboard" aria-label="FinTrack home">
                <span class="wordmark">FinTrack</span>
            </a>
            <button
                class="nav-toggle"
                type="button"
                data-nav-toggle
                aria-controls="primary-navigation"
                aria-expanded="false"
                aria-label="Open navigation menu"
            >
                <span aria-hidden="true" class="menu-icon"></span>
                <span>Menu</span>
            </button>
            <nav id="primary-navigation" class="primary-nav" aria-label="Primary navigation">
                <ul class="primary-nav-list">
                    <?php foreach ($navigationItems as $page => $item): ?>
                        <li>
                            <a
                                class="nav-link"
                                href="<?= $escape($item['href']) ?>"
                                <?= $currentPage === $page ? 'aria-current="page"' : '' ?>
                            ><?= $escape($item['label']) ?></a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </nav>
        </div>
    </header>
    <main id="main-content" class="app-main">
        <header class="page-heading">
            <p class="eyebrow">Household finances</p>
            <h1><?= $escape($pageTitle) ?></h1>
        </header>
        <?php $contentRenderer(); ?>
    </main>
</body>
</html>
