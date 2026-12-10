@echo off
setlocal
title AFTERTONE - Cloudflare Tunnel
cd /d "%~dp0"

if not exist "%~dp0tools\aftertone-launcher.ps1" (
    echo [GAGAL] tools\aftertone-launcher.ps1 tidak ditemukan. Jalankan file ini dari folder project AFTERTONE.
    pause
    exit /b 1
)

where powershell >nul 2>nul
if errorlevel 1 (
    echo [GAGAL] Windows PowerShell tidak ditemukan.
    pause
    exit /b 1
)

powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0tools\aftertone-launcher.ps1" start %*
set "EXITCODE=%ERRORLEVEL%"

echo.
if not "%EXITCODE%"=="0" echo Launcher berhenti karena ada masalah. Baca pesan merah di atas.
pause
exit /b %EXITCODE%
