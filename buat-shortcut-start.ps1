# Membuat shortcut "SIPKPA" di Start Menu dan memperbarui shortcut Desktop "Jalankan SIPKPA"
# supaya menjalankan jalankan-sipkpa.ps1. Setelah itu cari "SIPKPA" di Start, klik kanan, Pin to Start.
#   powershell -NoProfile -ExecutionPolicy Bypass -File .\buat-shortcut-start.ps1
$ErrorActionPreference = 'Stop'
$skrip = Join-Path $PSScriptRoot 'jalankan-sipkpa.ps1'
$ikon = Join-Path $PSScriptRoot 'webapp\public\favicon.ico'
if (-not (Test-Path -LiteralPath $ikon)) { $ikon = "$env:SystemRoot\System32\imageres.dll,-1023" }
$shell = New-Object -ComObject WScript.Shell

function Set-Shortcut($lokasi) {
    $s = $shell.CreateShortcut($lokasi)
    $s.TargetPath = "$env:SystemRoot\System32\WindowsPowerShell\v1.0\powershell.exe"
    $s.Arguments = "-NoProfile -ExecutionPolicy Bypass -File `"$skrip`""
    $s.WorkingDirectory = $PSScriptRoot
    $s.IconLocation = $ikon
    $s.Description = 'Jalankan SIPKPA PROPINDO'
    $s.Save()
    Write-Host "Shortcut dibuat: $lokasi"
}

Set-Shortcut (Join-Path ([Environment]::GetFolderPath('Programs')) 'SIPKPA.lnk')
Set-Shortcut (Join-Path ([Environment]::GetFolderPath('Desktop')) 'Jalankan SIPKPA.lnk')
