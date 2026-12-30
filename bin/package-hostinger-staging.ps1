[CmdletBinding()]
param(
    [Parameter(Mandatory = $true)]
    [string]$OutputRoot,
    [string]$PhpExecutable = 'C:\laragon\bin\php\php-8.3.36-Win32-vs16-x64\php.exe',
    [string]$ComposerPhar = 'C:\laragon\bin\composer\composer.phar'
)

$ErrorActionPreference = 'Stop'

$repositoryRoot = (Resolve-Path -LiteralPath (Join-Path $PSScriptRoot '..')).Path
$expectedRoot = 'C:\fintrack-staging'
$expectedBranch = 'staging/hostinger'
$releaseId = 'e546b93f'
$trackedPackageInputs = @(
    'public/index.php',
    'public/assets/css/app.css',
    'public/assets/js/app.js',
    'composer.json',
    'composer.lock'
)

if (-not $repositoryRoot.Equals($expectedRoot, [StringComparison]::OrdinalIgnoreCase)) {
    throw "Packaging must run from $expectedRoot."
}

Push-Location -LiteralPath $repositoryRoot
try {
    $branch = (& git branch --show-current).Trim()
    if ($LASTEXITCODE -ne 0 -or $branch -ne $expectedBranch) {
        throw "Expected branch $expectedBranch; found $branch."
    }

    $sourceRevision = (& git rev-parse HEAD).Trim()
    if ($LASTEXITCODE -ne 0) {
        throw 'Could not read the source revision.'
    }

    & git merge-base --is-ancestor e546b93f HEAD
    if ($LASTEXITCODE -ne 0) {
        throw 'Expected staging base e546b93f is not an ancestor of HEAD.'
    }

    & git diff --quiet HEAD -- composer.lock
    if ($LASTEXITCODE -ne 0) {
        throw 'composer.lock has local changes; refusing to package.'
    }

    $composerManifest = Get-Content -LiteralPath 'composer.json' -Raw | ConvertFrom-Json
    if (@($composerManifest.autoload.classmap) -cnotcontains 'src/') {
        throw 'composer.json does not declare the expected src/ classmap.'
    }

    foreach ($relativePath in @('src', 'public/assets')) {
        $status = @(& git status --short --untracked-files=all -- $relativePath)
        if ($LASTEXITCODE -ne 0) {
            throw "Could not inspect package inputs under $relativePath."
        }

        if ($status.Count -gt 0) {
            throw "Unexpected local changes under $relativePath`: $($status -join '; ')"
        }
    }

    $untracked = @(& git ls-files --others --exclude-standard -- src public/assets)
    if ($LASTEXITCODE -ne 0 -or $untracked.Count -gt 0) {
        throw 'Untracked files exist under src/ or public/assets/.'
    }

    $sourceReparsePoints = @(
        Get-ChildItem -LiteralPath 'src' -Recurse -Force
        Get-ChildItem -LiteralPath 'public/assets' -Recurse -Force
    ) | Where-Object { $_.Attributes -band [IO.FileAttributes]::ReparsePoint }
    if ($sourceReparsePoints.Count -gt 0) {
        throw 'Reparse points exist in package inputs; refusing to follow them.'
    }

    foreach ($input in $trackedPackageInputs) {
        if (-not (Test-Path -LiteralPath (Join-Path $repositoryRoot $input) -PathType Leaf)) {
            throw "Required package input is missing: $input"
        }
    }

    $sensitiveSource = @(
        Get-ChildItem -LiteralPath 'src' -Recurse -Force |
            Where-Object {
                $_.Name -eq '.git' -or
                $_.Name -match '^\.env($|\.)' -or
                $_.Name -match '\.(zip|dump|bak|sql\.gz)$' -or
                $_.FullName -match '\\(uploads?|storage)\\'
            }
    )
    if ($sensitiveSource.Count -gt 0) {
        throw 'The source tree contains private runtime data or excluded artifacts.'
    }

    if (-not (Test-Path -LiteralPath $PhpExecutable -PathType Leaf)) {
        throw "PHP executable not found: $PhpExecutable"
    }

    if (-not (Test-Path -LiteralPath $ComposerPhar -PathType Leaf)) {
        throw "Composer PHAR not found: $ComposerPhar"
    }

    $phpDirectory = Split-Path -Parent $PhpExecutable
    $zipExtension = Join-Path $phpDirectory 'ext\php_zip.dll'
    if (-not (Test-Path -LiteralPath $zipExtension -PathType Leaf)) {
        throw "The existing PHP ZIP extension is required for fresh Composer installs: $zipExtension"
    }

    $outputPath = [IO.Path]::GetFullPath($OutputRoot)
    if (Test-Path -LiteralPath $outputPath) {
        throw "Output already exists; refusing to overwrite: $outputPath"
    }

    foreach ($checkout in @('C:\fintrack', 'C:\fintrack-staging')) {
        $normalizedCheckout = [IO.Path]::GetFullPath($checkout).TrimEnd('\')
        if (
            $outputPath.Equals($normalizedCheckout, [StringComparison]::OrdinalIgnoreCase) -or
            $outputPath.StartsWith($normalizedCheckout + '\', [StringComparison]::OrdinalIgnoreCase) -or
            $normalizedCheckout.StartsWith($outputPath.TrimEnd('\') + '\', [StringComparison]::OrdinalIgnoreCase)
        ) {
            throw "Output must be outside both Git checkouts: $outputPath"
        }
    }

    $publicRoot = Join-Path $outputPath 'public_html\fintrack'
    $privateReleaseRoot = Join-Path $outputPath "fintrack-staging-private\releases\$releaseId"
    New-Item -ItemType Directory -Path (Join-Path $publicRoot 'assets\css') -Force | Out-Null
    New-Item -ItemType Directory -Path (Join-Path $publicRoot 'assets\js') -Force | Out-Null
    New-Item -ItemType Directory -Path $privateReleaseRoot -Force | Out-Null

    Copy-Item -LiteralPath 'public\index.php' -Destination (Join-Path $publicRoot 'index.php')
    Copy-Item -LiteralPath 'public\assets\css\app.css' -Destination (Join-Path $publicRoot 'assets\css\app.css')
    Copy-Item -LiteralPath 'public\assets\js\app.js' -Destination (Join-Path $publicRoot 'assets\js\app.js')
    Copy-Item -LiteralPath 'src' -Destination $privateReleaseRoot -Recurse
    Copy-Item -LiteralPath 'composer.json' -Destination $privateReleaseRoot
    Copy-Item -LiteralPath 'composer.lock' -Destination $privateReleaseRoot

    $lockHashBefore = (Get-FileHash -LiteralPath 'composer.lock' -Algorithm SHA256).Hash
    & $PhpExecutable -d "extension=$zipExtension" $ComposerPhar install `
        --working-dir=$privateReleaseRoot `
        --no-dev `
        --no-interaction `
        --no-progress `
        --prefer-dist `
        --no-scripts `
        --optimize-autoloader
    if ($LASTEXITCODE -ne 0) {
        throw 'Composer install failed; candidate is incomplete and must not be used.'
    }

    if ((Get-FileHash -LiteralPath 'composer.lock' -Algorithm SHA256).Hash -ne $lockHashBefore) {
        throw 'Composer modified the source lock file.'
    }

    $classmapPath = Join-Path $privateReleaseRoot 'vendor\composer\autoload_classmap.php'
    $autoloadPath = Join-Path $privateReleaseRoot 'vendor\autoload.php'
    $accountPath = Join-Path $privateReleaseRoot 'src\domain\finance\Account.php'
    foreach ($path in @($classmapPath, $autoloadPath, $accountPath)) {
        if (-not (Test-Path -LiteralPath $path -PathType Leaf)) {
            throw "Composer output is missing: $path"
        }
    }

    $env:FINTRACK_PACKAGE_CLASSMAP = $classmapPath
    $env:FINTRACK_PACKAGE_AUTOLOAD = $autoloadPath
    $env:FINTRACK_PACKAGE_ACCOUNT = $accountPath
    try {
        $verifyClassmap = '$map = require getenv("FINTRACK_PACKAGE_CLASSMAP"); $expected = realpath(getenv("FINTRACK_PACKAGE_ACCOUNT")); $actual = realpath($map["FinTrack\\Domain\\Finance\\Account"] ?? ""); if ($expected === false || $actual !== $expected) { fwrite(STDERR, "FinTrack Account is absent from the generated classmap.\n"); exit(1); } require getenv("FINTRACK_PACKAGE_AUTOLOAD"); if (!class_exists("FinTrack\\Domain\\Finance\\Account")) { fwrite(STDERR, "FinTrack Account did not load.\n"); exit(1); }'
        & $PhpExecutable -r $verifyClassmap
        if ($LASTEXITCODE -ne 0) {
            throw 'The freshly generated Composer classmap failed verification.'
        }
    } finally {
        Remove-Item Env:\FINTRACK_PACKAGE_CLASSMAP -ErrorAction SilentlyContinue
        Remove-Item Env:\FINTRACK_PACKAGE_AUTOLOAD -ErrorAction SilentlyContinue
        Remove-Item Env:\FINTRACK_PACKAGE_ACCOUNT -ErrorAction SilentlyContinue
    }

    $publicFiles = @(Get-ChildItem -LiteralPath $publicRoot -File -Recurse -Force)
    $expectedPublic = @('index.php', 'assets\css\app.css', 'assets\js\app.js')
    $actualPublic = @(
        $publicFiles |
            ForEach-Object { [IO.Path]::GetRelativePath($publicRoot, $_.FullName).Replace('/', '\') } |
            Sort-Object
    )
    if (Compare-Object ($expectedPublic | Sort-Object) $actualPublic) {
        throw 'Public output does not exactly match the allowlist.'
    }

    $gitStatus = (& git status --short -- $trackedPackageInputs)
    if ($LASTEXITCODE -ne 0) {
        throw 'Could not record package input status.'
    }

    $localDiffs = @()
    foreach ($relativePath in @('composer.json', 'public/index.php')) {
        $diffText = (& git diff --no-ext-diff HEAD -- $relativePath | Out-String)
        if ($LASTEXITCODE -ne 0) {
            throw "Could not record the included local diff for $relativePath."
        }

        $localDiffs += [ordered]@{
            path = $relativePath
            status = (& git status --short -- $relativePath | Out-String).Trim()
            diff_sha256 = [Convert]::ToHexString(
                [Security.Cryptography.SHA256]::HashData([Text.Encoding]::UTF8.GetBytes($diffText))
            ).ToLowerInvariant()
            diff = $diffText.TrimEnd("`r", "`n")
        }
    }

    $forbiddenArtifacts = @(
        Get-ChildItem -LiteralPath $outputPath -Recurse -Force |
            Where-Object {
                $_.Name -eq '.git' -or
                $_.Name -match '^\.env($|\.)' -or
                $_.Name -match '\.(zip|dump|bak|sql\.gz)$' -or
                ($_.PSIsContainer -and $_.Name -match '^(uploads?|storage)$')
            }
    )
    if ($forbiddenArtifacts.Count -gt 0) {
        throw 'Git metadata, secrets, storage, uploads, archives, or dump artifacts were found in the candidate.'
    }

    $payloadFiles = @(
        Get-ChildItem -LiteralPath $publicRoot -File -Recurse -Force
        Get-ChildItem -LiteralPath $privateReleaseRoot -File -Recurse -Force
    )
    $checksums = @(
        $payloadFiles |
            Sort-Object FullName |
            ForEach-Object {
                [ordered]@{
                    path = [IO.Path]::GetRelativePath($outputPath, $_.FullName).Replace('/', '\')
                    bytes = $_.Length
                    sha256 = (Get-FileHash -LiteralPath $_.FullName -Algorithm SHA256).Hash.ToLowerInvariant()
                }
            }
    )

    $manifest = [ordered]@{
        package = 'fintrack-hostinger-staging'
        release_id = $releaseId
        source_revision = $sourceRevision
        branch = $branch
        source_status = $gitStatus.Trim()
        included_local_diffs = $localDiffs
        public_allowlist = @('index.php', 'assets/css/app.css', 'assets/js/app.js')
        private_release_files = @('src/', 'vendor/', 'composer.json', 'composer.lock')
        composer_install = 'composer install --no-dev --no-interaction --no-progress --prefer-dist --no-scripts --optimize-autoloader'
        composer_lock_sha256 = $lockHashBefore.ToLowerInvariant()
        generated_at_utc = [DateTime]::UtcNow.ToString('o')
        files = $checksums
    }
    $manifestPath = Join-Path $outputPath 'build-manifest.json'
    $json = $manifest | ConvertTo-Json -Depth 8
    [IO.File]::WriteAllText($manifestPath, $json + [Environment]::NewLine, [Text.UTF8Encoding]::new($false))

    Write-Output "Candidate created: $outputPath"
    Write-Output "Source revision: $sourceRevision (dirty local changes recorded; not a pristine commit build)"
    Write-Output "Public files: $($publicFiles.Count); checksummed payload files: $($checksums.Count)"
    Write-Output "Build manifest: $manifestPath"
} finally {
    Pop-Location
}
