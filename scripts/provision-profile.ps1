param(
    [Parameter(Mandatory = $true)]
    [string] $UserId,
    [string] $PhpPath = 'php'
)

if ([Console]::IsInputRedirected) {
    throw 'Run this command interactively from a console.'
}

function Read-PrivatePassword([string] $Prompt) {
    [Console]::Error.Write($Prompt)
    $value = [System.Text.StringBuilder]::new()
    while ($true) {
        $key = [Console]::ReadKey($true)
        if ($key.Key -eq [ConsoleKey]::Enter) {
            [Console]::Error.WriteLine()
            return $value.ToString()
        }
        if ($key.Key -eq [ConsoleKey]::Backspace) {
            if ($value.Length -gt 0) {
                [void] $value.Remove($value.Length - 1, 1)
            }
        } elseif (-not [char]::IsControl($key.KeyChar)) {
            [void] $value.Append($key.KeyChar)
        }
    }
}

$password = Read-PrivatePassword 'Initial password: '
$confirmation = Read-PrivatePassword 'Confirm password: '
try {
    $payload = @{ password = $password; confirmation = $confirmation } | ConvertTo-Json -Compress
    $OutputEncoding = [System.Text.UTF8Encoding]::new($false)
    $payload | & $PhpPath (Join-Path $PSScriptRoot 'provision-profile.php') $UserId
    exit $LASTEXITCODE
} finally {
    $password = $null
    $confirmation = $null
    $payload = $null
}
