$ErrorActionPreference = "Stop"
Set-Location (Split-Path -Parent $PSScriptRoot)

$File = $null
if ($args.Count -ge 1) {
  $File = $args[0]
} elseif (Test-Path "mivlgu-webdev.tar.gz") {
  $File = "mivlgu-webdev.tar.gz"
} elseif (Test-Path "mivlgu-webdev.tar") {
  $File = "mivlgu-webdev.tar"
} else {
  Write-Error "Не найден mivlgu-webdev.tar. Укажите путь: .\scripts\load-image.ps1 C:\path\file.tar"
}

if (-not (Test-Path $File)) {
  Write-Error "Файл не найден: $File"
}

Write-Host "Загружаю образ из $File (интернет не нужен)..."
docker load -i $File
Write-Host ""
Write-Host "Запуск: docker compose up"
