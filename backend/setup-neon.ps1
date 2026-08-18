#requires -Version 5.1
<#
.SYNOPSIS
  Set up PDMS to use Neon PostgreSQL.
.DESCRIPTION
  Prompts for Neon connection details, writes them to .env, and runs migrations + seeders.
  Run from the backend directory:
    .\setup-neon.ps1
#>

$ErrorActionPreference = 'Stop'

Write-Host "Neon PostgreSQL setup for PDMS" -ForegroundColor Cyan
Write-Host ""

$hostName = Read-Host "Enter your Neon hostname (e.g. ep-cool-darkness-123456.us-east-2.aws.neon.tech)"
$database = Read-Host "Enter your Neon database name (default: neondb)"
if ([string]::IsNullOrWhiteSpace($database)) { $database = 'neondb' }
$username = Read-Host "Enter your Neon username (e.g. neondb_owner)"
$password = Read-Host "Enter your Neon password" -AsSecureString
$BSTR = [System.Runtime.InteropServices.Marshal]::SecureStringToBSTR($password)
$plainPassword = [System.Runtime.InteropServices.Marshal]::PtrToStringAuto($BSTR)

$envPath = Join-Path $PSScriptRoot '.env'

if (-not (Test-Path $envPath)) {
    Write-Host "Creating .env from .env.example..." -ForegroundColor Yellow
    Copy-Item (Join-Path $PSScriptRoot '.env.example') $envPath
}

$lines = Get-Content $envPath
$newLines = @()
$replaced = @{
    'DB_CONNECTION=' = "DB_CONNECTION=pgsql"
    'DB_HOST=' = "DB_HOST=$hostName"
    'DB_PORT=' = 'DB_PORT=5432'
    'DB_DATABASE=' = "DB_DATABASE=$database"
    'DB_USERNAME=' = "DB_USERNAME=$username"
    'DB_PASSWORD=' = "DB_PASSWORD=$plainPassword"
    'DB_SSLMODE=' = 'DB_SSLMODE=require'
    'DB_URL=' = "# DB_URL=postgresql://$username`:$plainPassword@$hostName/$database`?sslmode=require"
}

foreach ($line in $lines) {
    $matched = $false
    foreach ($prefix in $replaced.Keys) {
        if ($line -match "^$([regex]::Escape($prefix))") {
            $newLines += $replaced[$prefix]
            $matched = $true
            break
        }
    }
    if (-not $matched) {
        $newLines += $line
    }
}

Set-Content -Path $envPath -Value $newLines -Encoding UTF8

Write-Host ""
Write-Host ".env updated. Running migrations..." -ForegroundColor Cyan

& php artisan config:clear
& php artisan migrate:fresh --seed

Write-Host ""
Write-Host "Setup complete. Testing connection..." -ForegroundColor Cyan
& php artisan tinker --execute="echo DB::connection()->getName();"
