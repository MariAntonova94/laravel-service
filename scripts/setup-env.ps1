[CmdletBinding()]
param(
    [switch]$Force
)

$ErrorActionPreference = 'Stop'
$Project = Split-Path -Parent $PSScriptRoot
$Example = Join-Path $Project '.env.example'
$EnvironmentFile = Join-Path $Project '.env'

if (-not (Test-Path -LiteralPath $Example)) {
    throw "Missing file: $Example"
}

if ((Test-Path -LiteralPath $EnvironmentFile) -and -not $Force) {
    throw '.env already exists. Run with -Force only when replacement is intended.'
}

function New-HexSecret {
    param([int]$Bytes)

    $buffer = New-Object byte[] $Bytes
    $random = [System.Security.Cryptography.RandomNumberGenerator]::Create()
    try {
        $random.GetBytes($buffer)
    }
    finally {
        $random.Dispose()
    }

    return ([System.BitConverter]::ToString($buffer)).Replace('-', '').ToLowerInvariant()
}

function New-AppKey {
    $buffer = New-Object byte[] 32
    $random = [System.Security.Cryptography.RandomNumberGenerator]::Create()
    try {
        $random.GetBytes($buffer)
    }
    finally {
        $random.Dispose()
    }

    return 'base64:' + [Convert]::ToBase64String($buffer)
}

$values = @{
    APP_KEY = New-AppKey
    DB_PASSWORD = New-HexSecret -Bytes 24
    REDIS_PASSWORD = New-HexSecret -Bytes 24
}

$lines = Get-Content -LiteralPath $Example
$updated = foreach ($line in $lines) {
    if ($line -match '^([A-Z0-9_]+)=') {
        $key = $Matches[1]
        if ($values.ContainsKey($key)) {
            "$key=$($values[$key])"
            continue
        }
    }

    $line
}

$utf8NoBom = New-Object System.Text.UTF8Encoding($false)
[System.IO.File]::WriteAllLines($EnvironmentFile, $updated, $utf8NoBom)
Write-Host "Created secure local environment: $EnvironmentFile" -ForegroundColor Green
