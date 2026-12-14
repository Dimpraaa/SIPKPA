@echo off
rem Klik dua kali untuk menjalankan SIPKPA. Bagian atas ini batch; setelah penanda
rem PS di bawah, isinya PowerShell yang dibaca dari file ini juga.
rem Opsional: SIPKPA_LARAVEL_PORT (bawaan 8000) dan SIPKPA_ML_PORT (bawaan 8001).
setlocal EnableExtensions DisableDelayedExpansion
title SIPKPA
set "SIPKPA_BAT=%~f0"
set "SIPKPA_ROOT=%~dp0"
"%SystemRoot%\System32\WindowsPowerShell\v1.0\powershell.exe" -NoProfile -ExecutionPolicy Bypass -Command "$t=[IO.File]::ReadAllText($env:SIPKPA_BAT); . ([scriptblock]::Create($t.Substring($t.LastIndexOf('#'+'PS#')+4)))"
if not errorlevel 1 exit /b 0
echo.
echo Tekan sembarang tombol untuk menutup jendela ini.
pause >nul
exit /b 1

#PS#
$ErrorActionPreference = 'Stop'
$ProgressPreference = 'SilentlyContinue'
$root = $env:SIPKPA_ROOT
$webapp = Join-Path $root 'webapp'
$mlDir = Join-Path $root 'ml-service'
$port = 8000
$mlPort = 8001
$web = $null; $ml = $null; $mysql = $null; $mysqlAdmin = $null
$kode = 0
$mlMasalah = ''; $hentikan = $false

function Write-Info($teks) { Write-Host "[INFO]  $teks" }

# Nilai terakhir sebuah kunci di webapp\.env.
function Get-EnvValue($kunci, $bawaan) {
    $nilai = $bawaan
    foreach ($baris in [IO.File]::ReadAllLines((Join-Path $webapp '.env'))) {
        if ($baris -match "^\s*$kunci\s*=\s*(.*?)\s*$") {
            $isi = $Matches[1]
            if ($isi -match '^"(.*?)"' -or $isi -match "^'(.*?)'") { $nilai = $Matches[1] }
            else { $nilai = $isi -replace '(^|\s+)#.*$', '' }
        }
    }
    $nilai
}

function Test-Port($alamat, $nomor) {
    $klien = New-Object Net.Sockets.TcpClient
    try { $klien.ConnectAsync($alamat, $nomor).Wait(700) -and $klien.Connected } catch { $false } finally { $klien.Dispose() }
}

# 'mati', 'siap' (menjawab dengan salam protokol MySQL), atau 'lain'.
function Get-MysqlState($alamat, $nomor) {
    $klien = New-Object Net.Sockets.TcpClient
    try {
        if (-not $klien.ConnectAsync($alamat, $nomor).Wait(1500)) { return 'mati' }
        $klien.ReceiveTimeout = 3000
        $data = New-Object byte[] 64
        $jumlah = $klien.GetStream().Read($data, 0, 64)
        if ($jumlah -ge 5 -and ($data[4] -eq 10 -or $data[4] -eq 255)) { return 'siap' }
        return 'lain'
    } catch {
        if ($klien.Connected) { return 'lain' }
        return 'mati'
    } finally { $klien.Dispose() }
}

function Get-PortOwner($nomor) {
    $k = Get-NetTCPConnection -LocalPort $nomor -State Listen -ErrorAction SilentlyContinue | Select-Object -First 1
    if ($k) { $p = Get-Process -Id $k.OwningProcess -ErrorAction SilentlyContinue; if ($p) { return "$($p.ProcessName).exe (PID $($p.Id))" } }
    'program lain'
}

function Get-Page($alamat) {
    try {
        $r = Invoke-WebRequest -Uri $alamat -UseBasicParsing -TimeoutSec 20
        return @{ Kode = [int]$r.StatusCode; Isi = [string]$r.Content }
    } catch {
        $r = $_.Exception.Response
        if (-not $r) { return @{ Kode = 0; Isi = '' } }
        $isi = [string]$_.ErrorDetails.Message
        try { $s = $r.GetResponseStream(); $s.Position = 0; $isi += (New-Object IO.StreamReader($s)).ReadToEnd() } catch {}
        return @{ Kode = [int]$r.StatusCode; Isi = $isi }
    }
}

# Semua lokasi sebuah program: PATH dulu, lalu folder pemasangan yang umum.
function Find-Program($nama, $pola) {
    @(Get-Command $nama -All -CommandType Application -ErrorAction SilentlyContinue | ForEach-Object { $_.Source }) +
    @(Get-ChildItem $pola -ErrorAction SilentlyContinue | Sort-Object FullName -Descending | ForEach-Object { $_.FullName })
}

function Read-PortSetting($nama, $bawaan) {
    $nilai = [Environment]::GetEnvironmentVariable($nama)
    if (-not $nilai) { return $bawaan }
    $angka = 0
    if (-not [int]::TryParse($nilai, [ref]$angka) -or $angka -lt 1 -or $angka -gt 65535) { throw "Nilai $nama ('$nilai') bukan nomor port yang sah." }
    $angka
}

function Stop-Tree($proses) {
    if ($proses -and -not $proses.HasExited) { & "$env:SystemRoot\System32\taskkill.exe" /PID $proses.Id /T /F | Out-Null }
}

# Alamat layanan klasifikasi menjawab sebagai layanan SIPKPA.
function Test-Ml { (Get-Page "http://127.0.0.1:$mlPort/health").Isi -match 'SIPKPA Klasifikasi' }

# Menyalakan layanan klasifikasi Python. Kegagalan tidak menghentikan aplikasi, hanya mengisi $mlMasalah.
function Start-Ml {
    if (Test-Port '127.0.0.1' $mlPort) {
        if (Test-Ml) { Write-Info "Layanan klasifikasi sudah menyala di port $mlPort." }
        else { $script:mlMasalah = "Port $mlPort sedang dipakai $(Get-PortOwner $mlPort), bukan oleh layanan klasifikasi SIPKPA. Tutup program itu, lalu jalankan file ini lagi." }
        return
    }
    if (-not (Test-Path -LiteralPath (Join-Path $mlDir 'main.py'))) { $script:mlMasalah = 'Folder ml-service tidak lengkap: main.py tidak ditemukan.'; return }
    $python = @('venv', '.venv') | ForEach-Object { Join-Path $mlDir "$_\Scripts\python.exe" } | Where-Object { Test-Path -LiteralPath $_ } | Select-Object -First 1
    if (-not $python) {
        $script:mlMasalah = 'Lingkungan Python (venv) belum ada. Di folder ml-service jalankan "python -m venv venv", lalu "venv\Scripts\python.exe -m pip install -r requirements.txt".'
        return
    }
    $kurang = & $python -c "import sys, importlib.util as u; print(', '.join(n for n in sys.argv[1:] if u.find_spec(n) is None))" fastapi uvicorn sklearn pandas joblib
    if ($LASTEXITCODE -ne 0) { $script:mlMasalah = 'Python di ml-service\venv tidak dapat dijalankan. Hapus folder venv, lalu buat lagi sesuai README.md.'; return }
    if ($kurang) {
        $script:mlMasalah = "Paket Python belum terpasang: $($kurang -replace 'sklearn', 'scikit-learn'). Di folder ml-service jalankan `"venv\Scripts\python.exe -m pip install -r requirements.txt`"."
        return
    }
    Write-Info "Menyalakan layanan klasifikasi di port $mlPort..."
    $mlLog = Join-Path $env:TEMP "sipkpa-ml-$mlPort"
    $script:ml = Start-Process -FilePath $python -ArgumentList "-m uvicorn main:app --host 127.0.0.1 --port $mlPort" -WorkingDirectory $mlDir -NoNewWindow -PassThru -RedirectStandardOutput "$mlLog.out.log" -RedirectStandardError "$mlLog.err.log"
    $batas = (Get-Date).AddSeconds(60)
    while (-not $script:ml.HasExited -and (Get-Date) -lt $batas) {
        if ((Test-Port '127.0.0.1' $mlPort) -and (Test-Ml)) { Write-Info 'Layanan klasifikasi siap.'; return }
        Start-Sleep -Milliseconds 500
    }
    Stop-Tree $script:ml; $script:ml = $null
    $script:mlMasalah = "Layanan klasifikasi gagal menyala. Lihat $mlLog.err.log"
}

function Show-MlWarning($sebab) {
    Write-Host ''
    Write-Host '[PERINGATAN] Pelatihan model dan klasifikasi TIDAK BISA dipakai. Bagian lain tetap berjalan.' -ForegroundColor Red
    Write-Host "             $sebab" -ForegroundColor Red
}

# Mematikan server di sebuah port, hanya bila prosesnya berasal dari folder SIPKPA ini.
function Stop-Server($nomor, $folder) {
    $k = Get-NetTCPConnection -LocalPort $nomor -State Listen -ErrorAction SilentlyContinue | Select-Object -First 1
    if (-not $k) { return }
    $anak = Get-CimInstance Win32_Process -Filter "ProcessId=$($k.OwningProcess)"
    if (-not $anak) { return }
    $induk = Get-CimInstance Win32_Process -Filter "ProcessId=$($anak.ParentProcessId)"
    if (-not "$($anak.CommandLine) $($induk.CommandLine)".Replace('/', '\').ToLower().Contains("$folder\".ToLower())) { return }
    $id = if ($induk.CommandLine -match 'artisan"? serve|-m uvicorn') { $induk.ProcessId } else { $anak.ProcessId }
    & "$env:SystemRoot\System32\taskkill.exe" /PID $id /T /F | Out-Null
}

# Kedua server sudah mati, berarti tombol S ditekan di jendela SIPKPA lain.
function Test-BothStopped {
    $batas = (Get-Date).AddSeconds(5)
    while ((Get-Date) -lt $batas) {
        if (-not (Test-Port '127.0.0.1' $port) -and -not (Test-Port '127.0.0.1' $mlPort)) { return $true }
        Start-Sleep -Milliseconds 300
    }
    $false
}

try {
    Write-Host ''
    Write-Host '=== SIPKPA PROPINDO ==='
    $port = Read-PortSetting 'SIPKPA_LARAVEL_PORT' $port
    $mlPort = Read-PortSetting 'SIPKPA_ML_PORT' $mlPort
    $url = "http://127.0.0.1:$port/login"

    # 1. Periksa semua syarat sebelum menyalakan apa pun.
    if (-not (Test-Path -LiteralPath (Join-Path $webapp 'artisan'))) { throw 'Folder webapp tidak ditemukan. Letakkan file ini di folder utama proyek SIPKPA.' }
    if (-not (Test-Path -LiteralPath (Join-Path $webapp '.env'))) { throw 'File webapp\.env belum ada. Ikuti bagian pemasangan di README.md.' }

    $sudahJalan = $false
    if (Test-Port '127.0.0.1' $port) {
        if ((Get-Page $url).Isi -notmatch 'sipkpa') {
            throw "Port $port sedang dipakai $(Get-PortOwner $port), bukan oleh SIPKPA. Tutup program itu, lalu coba lagi."
        }
        $sudahJalan = $true
    }

    if (-not $sudahJalan) {
        if (-not (Test-Path -LiteralPath (Join-Path $webapp 'vendor\autoload.php'))) { throw 'Dependensi Laravel belum ada. Jalankan "composer install" di folder webapp.' }
        $semuaPhp = @(Find-Program 'php.exe' @('C:\laragon\bin\php\*\php.exe', "$env:USERPROFILE\.config\herd\bin\php*\php.exe", 'C:\xampp\php\php.exe'))
        if (-not $semuaPhp) { throw 'PHP tidak ditemukan. Pasang Laragon dengan PHP 8.5, atau tambahkan folder PHP ke PATH.' }
        $php = $null
        foreach ($calon in $semuaPhp) {
            & $calon -r "exit(PHP_VERSION_ID >= 80500 && extension_loaded('pdo_mysql') ? 0 : 1);" | Out-Null
            if ($LASTEXITCODE -eq 0) { $php = $calon; break }
        }
        if (-not $php) { throw "PHP ditemukan ($($semuaPhp[0])), tetapi bukan versi 8.5 ke atas atau ekstensi pdo_mysql belum aktif." }

        if (-not (Test-Path -LiteralPath (Join-Path $webapp 'public\build\manifest.json'))) {
            $npm = @(Find-Program 'npm.cmd' @("$env:ProgramFiles\nodejs\npm.cmd")) | Select-Object -First 1
            if (-not $npm) { throw 'Aset tampilan belum dibangun dan npm tidak ditemukan. Pasang Node.js terlebih dahulu.' }
            if (-not (Test-Path -LiteralPath (Join-Path $webapp 'node_modules'))) { throw 'Aset tampilan belum dibangun. Jalankan "npm install" di folder webapp, lalu coba lagi.' }
            Write-Info 'Membangun aset tampilan (hanya bila belum ada)...'
            Push-Location -LiteralPath $webapp
            try { & $npm run build | Out-Host } finally { Pop-Location }
            if ($LASTEXITCODE -ne 0) { throw '"npm run build" gagal. Lihat pesan di atas.' }
        }
        if (Test-Path -LiteralPath (Join-Path $webapp 'public\hot')) {
            Write-Info 'Ada file webapp\public\hot sisa "npm run dev". Bila tampilan rusak, hapus file itu.'
        }
    }

    # 2. MySQL: nyalakan hanya bila belum menyala.
    if ((Get-EnvValue 'DB_CONNECTION' 'sqlite') -in 'mysql', 'mariadb') {
        $dbHost = Get-EnvValue 'DB_HOST' '127.0.0.1'
        $dbPort = [int](Get-EnvValue 'DB_PORT' '3306')
        $keadaan = Get-MysqlState $dbHost $dbPort
        if ($keadaan -eq 'lain') { throw "Port $dbPort sedang dipakai $(Get-PortOwner $dbPort), bukan oleh MySQL. Tutup program itu, lalu coba lagi." }
        if ($keadaan -eq 'siap') { Write-Info "MySQL sudah menyala di port $dbPort." }
        else {
            if ($dbHost -notin '127.0.0.1', 'localhost') { throw "MySQL di $dbHost port $dbPort tidak menjawab. Server itu di komputer lain, jadi tidak bisa dinyalakan dari sini." }
            $mysqld = @(Find-Program 'mysqld.exe' @('C:\laragon\bin\mysql\*\bin\mysqld.exe', 'C:\xampp\mysql\bin\mysqld.exe')) | Select-Object -First 1
            if (-not $mysqld) { throw 'MySQL belum menyala dan mysqld.exe tidak ditemukan. Pasang Laragon, atau nyalakan MySQL sendiri lalu coba lagi.' }
            Write-Info "Menyalakan MySQL di port $dbPort..."
            $mysqlAdmin = Join-Path (Split-Path $mysqld) 'mysqladmin.exe'
            # Jendela tersembunyi sendiri, supaya MySQL tidak mati paksa bila jendela ini ditutup.
            $mysql = Start-Process -FilePath $mysqld -ArgumentList "--port=$dbPort" -WindowStyle Hidden -PassThru
            $batas = (Get-Date).AddSeconds(90)
            while ((Get-MysqlState $dbHost $dbPort) -ne 'siap') {
                if ($mysql.HasExited) { throw 'MySQL berhenti saat dinyalakan. Coba nyalakan lewat Laragon untuk melihat sebabnya, atau baca file .err/.log di folder data MySQL.' }
                if ((Get-Date) -gt $batas) { throw 'MySQL belum siap setelah 90 detik.' }
                Start-Sleep -Milliseconds 500
            }
            if ($mysql.HasExited) { $mysql = $null }
            Write-Info 'MySQL siap.'
        }
    }

    # 3. Layanan klasifikasi, juga bila aplikasinya sudah berjalan.
    Start-Ml
    $env:ML_SERVICE_URL = "http://127.0.0.1:$mlPort"

    if (-not $sudahJalan) {
        # 4. Laravel. Catatan permintaan masuk ke file supaya petunjuk di jendela tetap terlihat.
        Write-Info 'Menjalankan aplikasi...'
        $log = Join-Path $env:TEMP "sipkpa-laravel-$port"
        $web = Start-Process -FilePath $php -ArgumentList "artisan serve --host=127.0.0.1 --port=$port --tries=1 --no-reload --no-interaction" -WorkingDirectory $webapp -NoNewWindow -PassThru -RedirectStandardOutput "$log.out.log" -RedirectStandardError "$log.err.log"
        $batas = (Get-Date).AddSeconds(90)
        while ($true) {
            if ($web.HasExited) { throw "Laravel berhenti saat dinyalakan. Lihat $log.out.log dan $log.err.log" }
            if (Test-Port '127.0.0.1' $port) {
                $hasil = Get-Page $url
                if ($hasil.Kode -eq 200) { break }
                if ($hasil.Kode -ge 400) { throw "Halaman login menjawab kesalahan $($hasil.Kode). Biasanya database '$(Get-EnvValue 'DB_DATABASE' '')' belum dibuat/dimigrasi atau isian DB_ di webapp\.env salah. Rinciannya di webapp\storage\logs\laravel.log" }
            }
            if ((Get-Date) -gt $batas) { throw 'Halaman login belum menjawab setelah 90 detik.' }
            Start-Sleep -Milliseconds 500
        }
    } else {
        $hasil = Get-Page $url
        if ($hasil.Kode -ne 200) { throw "SIPKPA sudah berjalan di port $port, tetapi halaman login menjawab kesalahan $($hasil.Kode). Lihat webapp\storage\logs\laravel.log" }
        Write-Info 'Aplikasi sudah berjalan.'
    }

    Start-Process $url
    Write-Host ''
    Write-Host "SIPKPA siap: $url" -ForegroundColor Green
    if ($mlMasalah) { Show-MlWarning $mlMasalah }

    if ($web -or $ml -or $mysql) {
        Write-Host ''
        Write-Host 'CARA MENGHENTIKAN: klik jendela ini, lalu tekan tombol S. Aplikasi dan layanan klasifikasi ikut mati.' -ForegroundColor Yellow
        if ($mysql) { Write-Host 'MySQL yang dinyalakan file ini ikut dimatikan. (Bila jendela ditutup dengan X, MySQL tetap menyala.)' }
        else { Write-Host 'MySQL sudah menyala sebelumnya, jadi dibiarkan menyala.' }
        Write-Host 'Biarkan jendela ini terbuka selama aplikasi dipakai.'
        [Console]::TreatControlCAsInput = $true
        while ($true) {
            if (($web -and $web.HasExited) -or ($ml -and $ml.HasExited)) {
                if (Test-BothStopped) { Write-Info 'SIPKPA dihentikan dari jendela lain.'; break }
            }
            if ($ml -and $ml.HasExited) {
                $ml = $null
                Show-MlWarning 'Layanan klasifikasi berhenti sendiri. Jalankan file ini sekali lagi untuk menyalakannya.'
            }
            if ($web -and $web.HasExited) { throw "Aplikasi berhenti sendiri. Lihat $log.out.log dan $log.err.log" }
            if ([Console]::KeyAvailable) {
                $tombol = [Console]::ReadKey($true)
                if ($tombol.Key -eq 'S' -or ($tombol.Key -eq 'C' -and $tombol.Modifiers -eq 'Control')) { $hentikan = $true; break }
            }
            Start-Sleep -Milliseconds 200
        }
    } else {
        Write-Host 'Untuk menghentikannya, tekan S di jendela SIPKPA yang pertama. Jendela ini menutup sendiri.'
        Start-Sleep -Seconds $(if ($mlMasalah) { 30 } else { 5 })
    }
} catch {
    $kode = 1
    Write-Host ''
    Write-Host "[GAGAL] $($_.Exception.Message)" -ForegroundColor Red
} finally {
    if ($web -or $ml -or $mysql) { Write-Host ''; Write-Info 'Menghentikan yang dinyalakan oleh file ini...' }
    Stop-Tree $web
    Stop-Tree $ml
    if ($hentikan) {
        # Termasuk server yang dinyalakan dari jendela SIPKPA lain.
        Stop-Server $port $webapp
        Stop-Server $mlPort $mlDir
    }
    if ($mysql -and -not $mysql.HasExited) {
        # Dimatikan secara wajar, tidak pernah dipaksa, supaya data aman. Password dibaca dari .env saat berjalan.
        $ErrorActionPreference = 'Continue'
        $env:MYSQL_PWD = Get-EnvValue 'DB_PASSWORD' ''
        & $mysqlAdmin '--protocol=tcp' "--host=$dbHost" "--port=$dbPort" "--user=$(Get-EnvValue 'DB_USERNAME' 'root')" shutdown 2>$null | Out-Null
        $env:MYSQL_PWD = $null
        if ($mysql.WaitForExit(60000)) { Write-Info 'MySQL berhenti.' }
        else { $kode = 1; Write-Host '[GAGAL] MySQL belum berhenti dan dibiarkan menyala agar data aman. Matikan lewat Laragon (Stop).' -ForegroundColor Red }
    }
    if ($web -or $ml -or $hentikan) { Write-Info 'Aplikasi dan layanan klasifikasi berhenti.' }
}
exit $kode
