# =============================================================================
#  AFTERTONE launcher - Cloudflare Quick Tunnel (Windows, PowerShell 5.1+)
#  Used by START-AFTERTONE.bat / START-AFTERTONE-PRIVATE.bat / STOP-AFTERTONE.bat
#
#  start  : checks -> local server (127.0.0.1 only) -> readiness + security probes
#           -> Cloudflare Quick Tunnel -> public URL (clipboard) -> keeps running
#  stop   : stops ONLY the php / cloudflared processes this launcher started
#  status : shows what is running
# =============================================================================
param(
    [ValidateSet('start', 'stop', 'status')]
    [string]$Action = 'start',
    [switch]$Private,
    [switch]$NoBrowser
)

# 'Continue': Windows PowerShell 5.1 would otherwise abort on any stderr line of php/cloudflared.
$ErrorActionPreference = 'Continue'
try { [Net.ServicePointManager]::SecurityProtocol = [Net.SecurityProtocolType]::Tls12 } catch { }

$Root      = Split-Path -Parent $PSScriptRoot
$Public    = Join-Path $Root 'public'
$Router    = Join-Path $Root 'tools\aftertone-router.php'
$StateFile = Join-Path $Root 'storage\framework\aftertone-launcher.json'
$LogDir    = Join-Path $Root 'storage\logs'
$EnvFile   = Join-Path $Root '.env'
$EnvBackup = Join-Path $Root 'storage\framework\env-before-launcher.bak'
$MailsFile = Join-Path $Root 'cloudflare-allowed-emails.txt'
$MinPrivateCloudflared = [version]'2026.9.3'

# ----------------------------------------------------------------------------- output helpers
function Write-Title($text) {
    Write-Host ''
    Write-Host ('  ' + $text) -ForegroundColor Magenta
    Write-Host ('  ' + ('-' * $text.Length)) -ForegroundColor DarkMagenta
}
function Write-Ok($m)   { Write-Host ('  [ OK ] ' + $m) -ForegroundColor Green }
function Write-Info($m) { Write-Host ('  [ .. ] ' + $m) -ForegroundColor Gray }
function Write-Warn($m) { Write-Host ('  [ !! ] ' + $m) -ForegroundColor Yellow }
function Stop-Launch($message, $fix) {
    Write-Host ''
    Write-Host ('  [GAGAL] ' + $message) -ForegroundColor Red
    if ($fix) { Write-Host ('          Solusi: ' + $fix) -ForegroundColor Yellow }
    Write-Host ''
    Write-Host '  AFTERTONE TIDAK dipublikasikan. Perbaiki masalah di atas lalu jalankan lagi.' -ForegroundColor Red
    throw 'AFTERTONE_ABORT'
}

# ----------------------------------------------------------------------------- state
function Save-State($state) {
    $dir = Split-Path -Parent $StateFile
    if (-not (Test-Path $dir)) { New-Item -ItemType Directory -Path $dir -Force | Out-Null }
    ($state | ConvertTo-Json) | Set-Content -Path $StateFile -Encoding ASCII
}
function Read-State {
    if (-not (Test-Path $StateFile)) { return $null }
    try { return (Get-Content -Raw -Path $StateFile | ConvertFrom-Json) } catch { return $null }
}

# ----------------------------------------------------------------------------- process helpers
function Get-ProcessInfo([int]$ProcessId) {
    try { return Get-CimInstance Win32_Process -Filter ("ProcessId = " + $ProcessId) -ErrorAction Stop } catch { }
    try { return Get-WmiObject Win32_Process -Filter ("ProcessId = " + $ProcessId) -ErrorAction Stop } catch { }
    return $null
}
function Test-Ours($info, [string]$expectedName, [string]$marker) {
    if (-not $info) { return $false }
    if ($info.Name -ne $expectedName) { return $false }
    $cmd = [string]$info.CommandLine
    return ($cmd -and $cmd.ToLower().Contains($marker.ToLower()))
}
function Stop-Ours([int]$ProcessId, [string]$expectedName, [string]$marker, [string]$label) {
    if (-not $ProcessId) { return }
    $info = Get-ProcessInfo $ProcessId
    if (-not $info) { Write-Info ($label + ' sudah tidak berjalan.'); return }
    if (-not (Test-Ours $info $expectedName $marker)) {
        Write-Warn ($label + ': PID ' + $ProcessId + ' sekarang dipakai program lain - TIDAK dihentikan.')
        return
    }
    # Polite request first, then force.
    & taskkill.exe /PID $ProcessId /T 2>$null | Out-Null
    for ($i = 0; $i -lt 6; $i++) {
        Start-Sleep -Milliseconds 500
        if (-not (Get-Process -Id $ProcessId -ErrorAction SilentlyContinue)) { break }
    }
    if (Get-Process -Id $ProcessId -ErrorAction SilentlyContinue) {
        & taskkill.exe /PID $ProcessId /T /F 2>$null | Out-Null
    }
    Write-Ok ($label + ' dihentikan (PID ' + $ProcessId + ').')
}

# ----------------------------------------------------------------------------- http helpers
function Invoke-Probe([string]$Url, [int]$TimeoutSec = 8) {
    $result = [pscustomobject]@{ Status = 0; Body = ''; Error = '' }
    # curl.exe (built into Windows 10/11) reports redirects and 404s reliably and never follows redirects here.
    $curl = Join-Path $env:SystemRoot 'System32\curl.exe'
    if (Test-Path $curl) {
        $tmp = [System.IO.Path]::GetTempFileName()
        try {
            $code = & $curl -s --path-as-is -o $tmp -w '%{http_code}' --max-time $TimeoutSec $Url 2>$null
            if ($code -match '^\d{3}$') { $result.Status = [int]$code }
            if (Test-Path $tmp) { $result.Body = [string](Get-Content -Raw -Path $tmp -ErrorAction SilentlyContinue) }
        } finally { Remove-Item $tmp -Force -ErrorAction SilentlyContinue }
        return $result
    }
    try {
        $r = Invoke-WebRequest -Uri $Url -UseBasicParsing -TimeoutSec $TimeoutSec -MaximumRedirection 0 -ErrorAction Stop
        $result.Status = [int]$r.StatusCode
        $result.Body = [string]$r.Content
    } catch {
        $resp = $null
        try { $resp = $_.Exception.Response } catch { }
        if ($resp) {
            try { $result.Status = [int]$resp.StatusCode } catch { }
            try {
                $sr = New-Object System.IO.StreamReader($resp.GetResponseStream())
                $result.Body = $sr.ReadToEnd()
            } catch { }
        }
        $result.Error = $_.Exception.Message
    }
    return $result
}
function Test-PortFree([int]$Port) {
    $listener = $null
    try {
        $listener = New-Object System.Net.Sockets.TcpListener([System.Net.IPAddress]::Loopback, $Port)
        $listener.Start()
        return $true
    } catch {
        return $false
    } finally {
        if ($listener) { try { $listener.Stop() } catch { } }
    }
}

# ----------------------------------------------------------------------------- tool discovery
function Get-LaragonRoot {
    $m = [regex]::Match($Root, '^(.*?\\laragon)\\www\\', 'IgnoreCase')
    if ($m.Success) { return $m.Groups[1].Value }
    foreach ($c in @('C:\laragon', 'D:\laragon')) { if (Test-Path $c) { return $c } }
    return $null
}
function Get-PhpVersion([string]$exe) {
    try {
        $v = & $exe -r 'echo PHP_VERSION;' 2>$null
        if ($v -match '^(\d+\.\d+\.\d+)') { return [version]$Matches[1] }
    } catch { }
    return $null
}
function Find-Php {
    $candidates = New-Object System.Collections.ArrayList
    $cmd = Get-Command php -ErrorAction SilentlyContinue
    if ($cmd) { [void]$candidates.Add($cmd.Source) }
    $lg = Get-LaragonRoot
    if ($lg -and (Test-Path (Join-Path $lg 'bin\php'))) {
        Get-ChildItem -Path (Join-Path $lg 'bin\php') -Directory | Sort-Object Name -Descending | ForEach-Object {
            $exe = Join-Path $_.FullName 'php.exe'
            if (Test-Path $exe) { [void]$candidates.Add($exe) }
        }
    }
    foreach ($c in @('C:\xampp\php\php.exe', (Join-Path $env:ProgramFiles 'PHP\php.exe'))) { if (Test-Path $c) { [void]$candidates.Add($c) } }
    foreach ($exe in $candidates) {
        $v = Get-PhpVersion $exe
        if ($v -and $v -ge [version]'8.2.0') { return @{ Path = $exe; Version = $v } }
    }
    if ($candidates.Count -gt 0) { return @{ Path = $candidates[0]; Version = (Get-PhpVersion $candidates[0]) } }
    return $null
}
function Find-Composer {
    $cmd = Get-Command composer -ErrorAction SilentlyContinue
    if ($cmd) { return $cmd.Source }
    $lg = Get-LaragonRoot
    if ($lg) {
        foreach ($c in @('bin\composer\composer.bat', 'bin\composer\composer.phar')) {
            $p = Join-Path $lg $c
            if (Test-Path $p) { return $p }
        }
    }
    return $null
}
function Find-Cloudflared {
    $cmd = Get-Command cloudflared -ErrorAction SilentlyContinue
    if ($cmd) { return $cmd.Source }
    $list = @((Join-Path $Root 'tools\cloudflared.exe'))
    if (${env:ProgramFiles(x86)}) { $list += (Join-Path ${env:ProgramFiles(x86)} 'cloudflared\cloudflared.exe') }
    if ($env:ProgramFiles) { $list += (Join-Path $env:ProgramFiles 'cloudflared\cloudflared.exe') }
    if ($env:LOCALAPPDATA) { $list += (Join-Path $env:LOCALAPPDATA 'Microsoft\WinGet\Links\cloudflared.exe') }
    foreach ($p in $list) { if ($p -and (Test-Path $p)) { return $p } }
    return $null
}
function Get-CloudflaredVersion([string]$exe) {
    try {
        $out = (& $exe --version 2>&1 | Out-String)
        $m = [regex]::Match($out, '(\d{4}\.\d+\.\d+)')
        if ($m.Success) { return [version]$m.Groups[1].Value }
    } catch { }
    return $null
}

# ----------------------------------------------------------------------------- artisan helpers
function Invoke-Artisan([string[]]$ArgList, [switch]$Quiet) {
    if (-not $Quiet) {
        # Interactive commands (make-admin) talk to the console directly so prompts are visible.
        $line = 'artisan ' + ($ArgList -join ' ')
        $p = Start-Process -FilePath $script:Php -ArgumentList $line -WorkingDirectory $Root -NoNewWindow -Wait -PassThru
        return @{ Code = $p.ExitCode; Output = '' }
    }
    Push-Location $Root
    try {
        $out = & $script:Php 'artisan' @ArgList 2>&1 | Out-String
        return @{ Code = $LASTEXITCODE; Output = $out }
    } finally { Pop-Location }
}
function Get-DotEnvValue([string]$key) {
    if (-not (Test-Path $EnvFile)) { return $null }
    foreach ($line in Get-Content -Path $EnvFile) {
        if ($line -match ('^\s*' + [regex]::Escape($key) + '\s*=\s*(.*)$')) { return $Matches[1].Trim().Trim('"') }
    }
    return $null
}
function Set-DotEnvValue([string]$key, [string]$value) {
    if (-not (Test-Path $EnvBackup)) { Copy-Item -Path $EnvFile -Destination $EnvBackup -Force }
    $lines = @(Get-Content -Path $EnvFile)
    $found = $false
    for ($i = 0; $i -lt $lines.Count; $i++) {
        if ($lines[$i] -match ('^\s*' + [regex]::Escape($key) + '\s*=')) { $lines[$i] = $key + '=' + $value; $found = $true }
    }
    if (-not $found) { $lines += ($key + '=' + $value) }
    # UTF-8 without BOM: a BOM would corrupt the first .env key.
    [System.IO.File]::WriteAllLines($EnvFile, [string[]]$lines, (New-Object System.Text.UTF8Encoding($false)))
}

# ----------------------------------------------------------------------------- server control
function Start-AppServer([int]$Port) {
    $out = Join-Path $LogDir 'aftertone-server.out.log'
    $err = Join-Path $LogDir 'aftertone-server.log'
    $argLine = '-S 127.0.0.1:' + $Port + ' "' + $Router + '"'
    $p = Start-Process -FilePath $script:Php -ArgumentList $argLine -WorkingDirectory $Public -WindowStyle Hidden -PassThru `
        -RedirectStandardOutput $out -RedirectStandardError $err -ErrorAction Stop
    return $p
}
function Wait-Ready([string]$Base, [int]$Seconds) {
    $deadline = (Get-Date).AddSeconds($Seconds)
    $last = $null
    while ((Get-Date) -lt $deadline) {
        $r = Invoke-Probe ($Base + '/aftertone/ready') 5
        $last = $r
        if ($r.Status -eq 200 -and $r.Body -match '"app"\s*:\s*"aftertone"') { return $r }
        Start-Sleep -Milliseconds 700
    }
    return $last
}

# ============================================================================= STOP
function Invoke-Stop([switch]$Silent) {
    if (-not $Silent) { Write-Title 'AFTERTONE - stop' }
    $state = Read-State
    if (-not $state) {
        if (-not $Silent) { Write-Info 'Tidak ada catatan proses AFTERTONE yang sedang jalan.' }
    } else {
        Stop-Ours ([int]$state.cloudflared_pid) 'cloudflared.exe' ('127.0.0.1:' + $state.port) 'Cloudflare Tunnel'
        Stop-Ours ([int]$state.php_pid) 'php.exe' 'aftertone-router.php' 'Server AFTERTONE'
        Remove-Item -Path $StateFile -Force -ErrorAction SilentlyContinue
    }
    # Leftover servers of THIS project (router path is unique to this folder).
    $routerLower = $Router.ToLower()
    try {
        Get-CimInstance Win32_Process -Filter "Name = 'php.exe'" | Where-Object { $_.CommandLine -and $_.CommandLine.ToLower().Contains($routerLower) } | ForEach-Object {
            Stop-Ours ([int]$_.ProcessId) 'php.exe' 'aftertone-router.php' 'Server AFTERTONE (sisa)'
        }
    } catch { }
    if (Test-Path $EnvBackup) {
        Copy-Item -Path $EnvBackup -Destination $EnvFile -Force
        Remove-Item -Path $EnvBackup -Force
        Write-Ok '.env dikembalikan seperti sebelum launcher.'
    }
    if (-not $Silent) { Write-Ok 'Selesai. Proses PHP, MySQL, dan cloudflared lain tidak disentuh.' }
}

# ============================================================================= STATUS
function Invoke-Status {
    Write-Title 'AFTERTONE - status'
    $state = Read-State
    if (-not $state) { Write-Info 'AFTERTONE tidak sedang dipublikasikan.'; return }
    $phpAlive = Test-Ours (Get-ProcessInfo ([int]$state.php_pid)) 'php.exe' 'aftertone-router.php'
    $cfAlive = Test-Ours (Get-ProcessInfo ([int]$state.cloudflared_pid)) 'cloudflared.exe' ('127.0.0.1:' + $state.port)
    if ($phpAlive) { Write-Ok ('Server lokal jalan di http://127.0.0.1:' + $state.port) } else { Write-Warn 'Server lokal tidak jalan.' }
    if ($cfAlive) { Write-Ok ('Tunnel aktif: ' + $state.url) } else { Write-Warn 'Tunnel tidak aktif.' }
}

# ============================================================================= START
function Invoke-Start {
    Clear-Host
    Write-Host ''
    Write-Host '     A F T E R T O N E' -ForegroundColor Magenta
    Write-Host '     Every Sound Leaves Something Behind.' -ForegroundColor DarkGray
    if ($Private) { Write-Host '     Mode: PRIVATE BETA (login email Cloudflare)' -ForegroundColor Cyan } else { Write-Host '     Mode: publik (siapa pun yang punya link bisa membuka halaman login)' -ForegroundColor Cyan }

    $existing = Read-State
    if ($existing) {
        $alive = Test-Ours (Get-ProcessInfo ([int]$existing.php_pid)) 'php.exe' 'aftertone-router.php'
        if ($alive) {
            Write-Warn ('AFTERTONE sudah jalan: ' + $existing.url)
            $ans = Read-Host '  Hentikan yang lama dan mulai ulang? (Y/n)'
            if ($ans -and $ans.ToLower().StartsWith('n')) { return }
        }
        Invoke-Stop -Silent
    }

    # ------------------------------------------------------------------ 1. project
    Write-Title '1. Project'
    foreach ($f in @('artisan', 'composer.json', 'public\index.php', 'tools\aftertone-router.php')) {
        if (-not (Test-Path (Join-Path $Root $f))) { Stop-Launch ('File ' + $f + ' tidak ditemukan di ' + $Root) 'Jalankan START-AFTERTONE.bat dari folder project AFTERTONE (yang berisi file artisan).' }
    }
    Write-Ok ('Folder: ' + $Root)
    if (-not (Test-Path $LogDir)) { New-Item -ItemType Directory -Path $LogDir -Force | Out-Null }

    # ------------------------------------------------------------------ 2. tools
    Write-Title '2. Program yang dibutuhkan'
    $phpInfo = Find-Php
    if (-not $phpInfo) { Stop-Launch 'PHP tidak ditemukan.' 'Install Laragon (laragon.org) atau tambahkan php ke PATH.' }
    if (-not $phpInfo.Version -or $phpInfo.Version -lt [version]'8.2.0') { Stop-Launch ('PHP ' + $phpInfo.Version + ' terlalu lama (butuh 8.2+).') 'Laragon: klik kanan > PHP > Version > pilih 8.2 atau lebih baru.' }
    $script:Php = $phpInfo.Path
    Write-Ok ('PHP ' + $phpInfo.Version + '  (' + $script:Php + ')')

    $composer = Find-Composer
    if ($composer) { Write-Ok ('Composer  (' + $composer + ')') } else { Write-Warn 'Composer tidak ditemukan (hanya dibutuhkan kalau folder vendor belum ada).' }

    $node = Get-Command node -ErrorAction SilentlyContinue
    $npm = Get-Command npm -ErrorAction SilentlyContinue
    if ($node) { Write-Ok ('Node.js ' + (& node --version 2>$null)) } else { Write-Info 'Node.js tidak terpasang - tidak masalah, AFTERTONE tidak butuh build frontend.' }
    if ($npm) { Write-Ok ('npm ' + (& npm --version 2>$null)) }

    $cf = Find-Cloudflared
    if (-not $cf) {
        Write-Warn 'cloudflared belum terpasang.'
        $winget = Get-Command winget -ErrorAction SilentlyContinue
        if ($winget) {
            $ans = Read-Host '  Install cloudflared sekarang lewat winget? (Y/n)'
            if (-not ($ans -and $ans.ToLower().StartsWith('n'))) {
                & winget install --id Cloudflare.cloudflared -e --accept-source-agreements --accept-package-agreements
                $cf = Find-Cloudflared
            }
        }
        if (-not $cf) { Stop-Launch 'cloudflared tidak ditemukan.' 'Install: winget install --id Cloudflare.cloudflared  atau download cloudflared-windows-amd64.exe dari GitHub Cloudflare, ganti nama jadi cloudflared.exe, taruh di folder tools\ project ini.' }
    }
    $cfVersion = Get-CloudflaredVersion $cf
    Write-Ok ('cloudflared ' + $cfVersion + '  (' + $cf + ')')
    foreach ($cfg in @((Join-Path $env:USERPROFILE '.cloudflared\config.yml'), (Join-Path $env:USERPROFILE '.cloudflared\config.yaml'))) {
        if (Test-Path $cfg) { Stop-Launch ('Quick Tunnel tidak jalan kalau ada ' + $cfg) 'Ganti nama file itu sementara (mis. config.yml.off), lalu jalankan launcher lagi.' }
    }

    $allowed = @()
    if ($Private) {
        if (-not $cfVersion -or $cfVersion -lt $MinPrivateCloudflared) { Stop-Launch ('Mode private butuh cloudflared ' + $MinPrivateCloudflared + ' atau lebih baru.') 'Update: winget upgrade --id Cloudflare.cloudflared' }
        if (Test-Path $MailsFile) {
            $allowed = @(Get-Content -Path $MailsFile | ForEach-Object { $_.Trim() } | Where-Object { $_ -and -not $_.StartsWith('#') })
        }
        $bad = @($allowed | Where-Object { $_ -notmatch '^(\*|[^@\s,]+)@[^@\s,]+\.[^@\s,]+$' })
        if ($bad.Count -gt 0) { Stop-Launch ('Alamat email tidak valid di cloudflare-allowed-emails.txt: ' + ($bad -join ', ')) 'Satu alamat per baris, contoh: teman@gmail.com  atau  *@kampus.ac.id' }
        if ($allowed.Count -eq 0) { Stop-Launch 'Mode private aktif tapi daftar email kosong.' ('Isi ' + $MailsFile + ' (satu email per baris). Contoh ada di cloudflare-allowed-emails.example.txt') }
        Write-Ok ('Email yang diizinkan: ' + ($allowed -join ', '))
    }

    # ------------------------------------------------------------------ 3. dependencies & env
    Write-Title '3. Dependency & konfigurasi'
    if (-not (Test-Path (Join-Path $Root 'vendor\autoload.php'))) {
        if (-not $composer) { Stop-Launch 'Folder vendor belum ada dan Composer tidak ditemukan.' 'Jalankan "composer install" di folder project.' }
        Write-Info 'Menjalankan composer install...'
        Push-Location $Root
        try { & $composer install --no-interaction --prefer-dist } finally { Pop-Location }
        if (-not (Test-Path (Join-Path $Root 'vendor\autoload.php'))) { Stop-Launch 'composer install gagal.' 'Baca error di atas (biasanya koneksi internet atau ekstensi PHP).' }
    }
    Write-Ok 'Dependency PHP terpasang (vendor).'

    if (Test-Path (Join-Path $Root 'package.json')) {
        $pkg = Get-Content -Raw (Join-Path $Root 'package.json')
        if ($pkg -match '"build"\s*:') {
            if (-not $npm) { Stop-Launch 'package.json butuh build tapi npm tidak ada.' 'Install Node.js LTS dari nodejs.org.' }
            Write-Info 'Build aset frontend (npm ci + npm run build)...'
            Push-Location $Root
            try { & npm ci; & npm run build } finally { Pop-Location }
            if ($LASTEXITCODE -ne 0) { Stop-Launch 'Build frontend gagal.' 'Baca error npm di atas.' }
        }
    } else {
        Write-Ok 'Tidak ada build frontend yang diperlukan (CSS/JS sudah jadi di public/assets).'
    }

    if (-not (Test-Path $EnvFile)) {
        Copy-Item -Path (Join-Path $Root '.env.example') -Destination $EnvFile
        Write-Info '.env dibuat dari .env.example.'
    }
    if (-not (Get-DotEnvValue 'APP_KEY')) {
        Invoke-Artisan @('key:generate', '--force') -Quiet | Out-Null
        Write-Ok 'APP_KEY dibuat.'
    }

    # Settings for the exposed server only (the .env file stays as it is).
    $env:APP_ENV = 'production'
    $env:APP_DEBUG = 'false'
    $env:LOG_LEVEL = 'warning'
    $env:AFTERTONE_FIRST_USER_ADMIN = 'false'
    Remove-Item Env:\APP_URL -ErrorAction SilentlyContinue

    foreach ($c in @('config:clear', 'route:clear', 'view:clear')) { Invoke-Artisan @($c) -Quiet | Out-Null }
    Write-Ok 'Cache konfigurasi, route, dan view dibersihkan.'

    # ------------------------------------------------------------------ 4. doctor
    Write-Title '4. Pemeriksaan kesiapan & keamanan'
    $doc = $null
    for ($round = 0; $round -lt 6; $round++) {
        $res = Invoke-Artisan @('aftertone:doctor', '--public', '--json') -Quiet
        $jsonLine = ($res.Output -split "`r?`n" | Where-Object { $_.Trim().StartsWith('{') } | Select-Object -Last 1)
        if (-not $jsonLine) { Stop-Launch 'Laravel tidak bisa dijalankan.' ('Output: ' + $res.Output.Trim()) }
        $doc = $jsonLine | ConvertFrom-Json

        $mig = $doc.checks | Where-Object { $_.key -eq 'migrations' -and $_.status -ne 'ok' }
        $db = $doc.checks | Where-Object { $_.key -eq 'database' }
        if ($mig -and $db -and $db.status -eq 'ok') {
            Write-Info 'Menjalankan migrasi database...'
            $m = Invoke-Artisan @('migrate', '--force') -Quiet
            if ($m.Code -ne 0) { Stop-Launch 'Migrasi database gagal.' $m.Output.Trim() }
            Invoke-Artisan @('db:seed', '--force') -Quiet | Out-Null
            continue
        }
        $admin = $doc.checks | Where-Object { $_.key -eq 'admin' -and $_.status -eq 'fail' }
        if ($admin) {
            Write-Warn 'Belum ada akun admin. Buat sekarang supaya orang lain tidak bisa mengklaimnya.'
            Invoke-Artisan @('aftertone:make-admin') | Out-Null
            continue
        }
        $debugCheck = $doc.checks | Where-Object { $_.key -eq 'debug' -and $_.status -eq 'fail' }
        if ($debugCheck) {
            Write-Warn 'APP_DEBUG masih aktif lewat .env - dimatikan sementara (cadangan .env disimpan, dipulihkan oleh STOP).'
            Set-DotEnvValue 'APP_DEBUG' 'false'
            Invoke-Artisan @('config:clear') -Quiet | Out-Null
            continue
        }
        break
    }
    $failCount = 0
    foreach ($c in $doc.checks) {
        switch ($c.status) {
            'ok'   { Write-Ok $c.message }
            'info' { Write-Info $c.message }
            'warn' { Write-Warn ($c.message + $(if ($c.fix) { '  -> ' + $c.fix } else { '' })) }
            'fail' { Write-Host ('  [FAIL] ' + $c.message) -ForegroundColor Red; if ($c.fix) { Write-Host ('         -> ' + $c.fix) -ForegroundColor Yellow }; $failCount++ }
        }
    }
    if ($failCount -gt 0) { Stop-Launch ($failCount.ToString() + ' pemeriksaan gagal.') 'Lihat baris [FAIL] di atas.' }

    # ------------------------------------------------------------------ 5. local server
    Write-Title '5. Server lokal (hanya 127.0.0.1)'
    $port = 0
    for ($p = 8000; $p -le 8099; $p++) { if (Test-PortFree $p) { $port = $p; break } }
    if (-not $port) { Stop-Launch 'Tidak ada port kosong antara 8000-8099.' 'Tutup program lain yang memakai port itu.' }
    $base = 'http://127.0.0.1:' + $port
    try { $server = Start-AppServer $port } catch { Stop-Launch ('PHP server tidak bisa dijalankan: ' + $_.Exception.Message) 'Cek instalasi PHP.' }
    $ready = Wait-Ready $base 30
    if (-not $ready -or $ready.Status -ne 200) {
        try { Stop-Process -Id $server.Id -Force } catch { }
        $tail = ''
        $logPath = Join-Path $LogDir 'aftertone-server.log'
        if (Test-Path $logPath) { $tail = (Get-Content $logPath -Tail 8) -join ' | ' }
        Stop-Launch ('Server lokal tidak merespons di ' + $base) ('Cek storage\logs\laravel.log. ' + $tail)
    }
    $readyJson = $ready.Body | ConvertFrom-Json
    if ($readyJson.debug -or -not $readyJson.database) {
        try { Stop-Process -Id $server.Id -Force } catch { }
        Stop-Launch 'Server berjalan dengan debug aktif atau database tidak terhubung.' 'Pastikan MySQL jalan dan APP_DEBUG=false.'
    }
    Write-Ok ('Server siap di ' + $base + ' (debug OFF, database OK)')

    # Security probes on the exact server that will be exposed
    $mustBe404 = @('/.env', '/../.env', '/composer.json', '/artisan', '/storage/logs/laravel.log', '/.htaccess', '/tools/aftertone-router.php', '/vendor/autoload.php')
    foreach ($path in $mustBe404) {
        $r = Invoke-Probe ($base + $path) 5
        $leak = ($r.Status -eq 200) -or ($r.Body -match '<\?php|APP_KEY=|DB_PASSWORD|"require"\s*:')
        if ($r.Status -ne 404) { Write-Info ($path + ' -> HTTP ' + $r.Status + ' (bukan isi file)') }
        if ($leak) {
            try { Stop-Process -Id $server.Id -Force } catch { }
            Stop-Launch ('File sensitif bisa diakses: ' + $path + ' (HTTP ' + $r.Status + ')') 'Jangan taruh file rahasia di folder public. Laporkan ke developer.'
        }
    }
    Write-Ok '.env, source code, log, dan vendor tidak bisa diakses dari luar.'
    $adm = Invoke-Probe ($base + '/admin') 5
    if ($adm.Status -ne 302 -and $adm.Status -ne 401 -and $adm.Status -ne 403) {
        try { Stop-Process -Id $server.Id -Force } catch { }
        Stop-Launch ('/admin bisa dibuka tanpa login (HTTP ' + $adm.Status + ')') 'Jangan dipublikasikan. Laporkan ke developer.'
    }
    Write-Ok '/admin terkunci untuk pengunjung tanpa login.'

    # ------------------------------------------------------------------ 6. tunnel
    Write-Title '6. Cloudflare Quick Tunnel'
    $cfLog = Join-Path $LogDir 'cloudflared.log'
    $cfOut = Join-Path $LogDir 'cloudflared.out.log'
    Remove-Item $cfLog, $cfOut -ErrorAction SilentlyContinue
    $cfArgs = 'tunnel --no-autoupdate --url http://127.0.0.1:' + $port
    foreach ($mail in $allowed) { $cfArgs += ' --allowed-mail "' + $mail + '"' }
    try {
        $tunnel = Start-Process -FilePath $cf -ArgumentList $cfArgs -WindowStyle Hidden -PassThru -RedirectStandardError $cfLog -RedirectStandardOutput $cfOut -ErrorAction Stop
    } catch {
        try { Stop-Process -Id $server.Id -Force } catch { }
        Stop-Launch ('cloudflared tidak bisa dijalankan: ' + $_.Exception.Message) 'Install ulang cloudflared.'
    }

    Save-State ([pscustomobject]@{ php_pid = $server.Id; cloudflared_pid = $tunnel.Id; port = $port; url = ''; root = $Root; private = [bool]$Private; started = (Get-Date).ToString('s') })

    $url = $null
    $deadline = (Get-Date).AddSeconds(60)
    while ((Get-Date) -lt $deadline -and -not $url) {
        Start-Sleep -Milliseconds 700
        if ($tunnel.HasExited) { break }
        if (Test-Path $cfLog) {
            $text = Get-Content -Raw -Path $cfLog -ErrorAction SilentlyContinue
            if ($text) {
                $m = [regex]::Match($text, 'https://(?!api\.)[a-z0-9-]+\.trycloudflare\.com')
                if ($m.Success) { $url = $m.Value }
            }
        }
    }
    if (-not $url) {
        $tail = ''
        if (Test-Path $cfLog) { $tail = (Get-Content $cfLog -Tail 6) -join ' | ' }
        Invoke-Stop -Silent
        Stop-Launch 'Cloudflare tidak memberikan URL tunnel.' ('Cek koneksi internet / firewall. Detail: ' + $tail)
    }
    Write-Ok ('Tunnel dibuat: ' + $url)

    # Restart the server knowing its public URL (APP_URL), same port: the tunnel keeps working.
    $env:APP_URL = $url
    try { Stop-Process -Id $server.Id -Force } catch { }
    Start-Sleep -Milliseconds 400
    $server = Start-AppServer $port
    $ready = Wait-Ready $base 30
    if (-not $ready -or $ready.Status -ne 200) { Invoke-Stop -Silent; Stop-Launch 'Server gagal dijalankan ulang dengan URL publik.' 'Cek storage\logs\laravel.log' }
    Save-State ([pscustomobject]@{ php_pid = $server.Id; cloudflared_pid = $tunnel.Id; port = $port; url = $url; root = $Root; private = [bool]$Private; started = (Get-Date).ToString('s') })

    # Public checks (new trycloudflare names can take a little while to resolve)
    Write-Info 'Mengecek URL publik (bisa sampai 1 menit)...'
    $publicOk = $false
    $deadline = (Get-Date).AddSeconds(75)
    while ((Get-Date) -lt $deadline) {
        $r = Invoke-Probe ($url + '/aftertone/ready') 8
        if ($Private) {
            if ($r.Status -ne 0 -and $r.Body -notmatch '"app"\s*:\s*"aftertone"') { $publicOk = $true; break }
            if ($r.Body -match '"app"\s*:\s*"aftertone"') {
                Invoke-Stop -Silent
                Stop-Launch 'Mode private: aplikasi masih bisa dibuka tanpa login email!' 'Update cloudflared ke versi terbaru. Tunnel sudah dimatikan demi keamanan.'
            }
        } elseif ($r.Status -eq 200 -and $r.Body -match '"app"\s*:\s*"aftertone"') {
            $publicOk = $true
            if ($r.Body -notmatch '"https"\s*:\s*true') { Write-Warn 'Laravel tidak mendeteksi HTTPS di belakang tunnel (cookie Secure tidak aktif).' }
            break
        }
        Start-Sleep -Seconds 3
    }
    if ($publicOk) {
        if ($Private) { Write-Ok 'URL publik terlindungi login email Cloudflare.' } else { Write-Ok 'URL publik merespons lewat HTTPS.' }
        if (-not $Private) {
            $envProbe = Invoke-Probe ($url + '/.env') 8
            if ($envProbe.Status -eq 200) { Invoke-Stop -Silent; Stop-Launch '.env bisa diakses lewat URL publik!' 'Tunnel dimatikan demi keamanan.' }
        }
    } else {
        Write-Warn 'Komputer ini belum bisa membuka URL publiknya (DNS baru kadang butuh waktu). Coba buka dari HP pakai data seluler.'
    }

    # ------------------------------------------------------------------ 7. share
    try { Set-Clipboard -Value $url } catch { try { $url | clip.exe } catch { } }
    Write-Host ''
    Write-Host '  =====================================================================' -ForegroundColor Magenta
    Write-Host '   AFTERTONE ONLINE' -ForegroundColor White
    Write-Host ''
    Write-Host ('   ' + $url) -ForegroundColor Green
    Write-Host ''
    Write-Host '   Link sudah disalin ke clipboard - tinggal paste ke teman.' -ForegroundColor Gray
    if ($Private) { Write-Host '   Teman akan diminta email + kode PIN dari Cloudflare dulu.' -ForegroundColor Gray }
    Write-Host '   Link berubah setiap kali launcher dijalankan ulang.' -ForegroundColor DarkGray
    Write-Host '  =====================================================================' -ForegroundColor Magenta
    Write-Host ''

    if (-not $NoBrowser) {
        $ans = Read-Host '  Buka AFTERTONE di browser sekarang? (Y/n)'
        if (-not ($ans -and $ans.ToLower().StartsWith('n'))) { Start-Process $url }
    }

    # ------------------------------------------------------------------ 8. keep running
    Write-Host ''
    Write-Host '  AFTERTONE tetap online selama komputer menyala.' -ForegroundColor Gray
    Write-Host '  Tekan Q di jendela ini untuk mematikan, atau jalankan STOP-AFTERTONE.bat.' -ForegroundColor Gray
    Write-Host '  (Kalau jendela ini ditutup, AFTERTONE tetap online sampai STOP-AFTERTONE.bat dijalankan.)' -ForegroundColor DarkGray
    $restarts = 0
    while ($true) {
        Start-Sleep -Milliseconds 800
        $key = $null
        try { if ([Console]::KeyAvailable) { $key = [Console]::ReadKey($true) } } catch { }
        if ($key -and ($key.KeyChar -eq 'q' -or $key.KeyChar -eq 'Q')) { Invoke-Stop; return }

        if (-not (Get-Process -Id $server.Id -ErrorAction SilentlyContinue)) {
            if ($restarts -ge 3) { Invoke-Stop -Silent; Stop-Launch 'Server lokal berhenti berulang kali.' 'Cek storage\logs\laravel.log dan storage\logs\aftertone-server.log' }
            Write-Warn 'Server lokal berhenti - menjalankan ulang...'
            $server = Start-AppServer $port
            $restarts++
            Save-State ([pscustomobject]@{ php_pid = $server.Id; cloudflared_pid = $tunnel.Id; port = $port; url = $url; root = $Root; private = [bool]$Private; started = (Get-Date).ToString('s') })
        }
        if ($tunnel.HasExited) {
            Invoke-Stop -Silent
            Stop-Launch 'Cloudflare Tunnel terputus (link lama sudah tidak berlaku).' 'Cek internet, lalu jalankan START-AFTERTONE.bat lagi untuk link baru.'
        }
    }
}

# ============================================================================= main
try {
    switch ($Action) {
        'start'  { Invoke-Start }
        'stop'   { Invoke-Stop }
        'status' { Invoke-Status }
    }
    exit 0
} catch {
    if ($_.Exception.Message -ne 'AFTERTONE_ABORT') {
        Write-Host ''
        Write-Host ('  [ERROR] ' + $_.Exception.Message) -ForegroundColor Red
        Write-Host ('          di baris ' + $_.InvocationInfo.ScriptLineNumber) -ForegroundColor DarkGray
    }
    exit 1
}
