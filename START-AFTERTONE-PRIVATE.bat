@echo off
setlocal
title AFTERTONE - Private Beta (Cloudflare email login)
cd /d "%~dp0"

if not exist "%~dp0cloudflare-allowed-emails.txt" (
    echo Buat dulu file cloudflare-allowed-emails.txt di folder ini:
    echo satu email per baris, atau *@domain.com untuk satu domain.
    echo Contoh ada di cloudflare-allowed-emails.example.txt
    echo.
    pause
    exit /b 1
)

powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0tools\aftertone-launcher.ps1" start -Private %*
set "EXITCODE=%ERRORLEVEL%"

echo.
if not "%EXITCODE%"=="0" echo Launcher berhenti karena ada masalah. Baca pesan merah di atas.
pause
exit /b %EXITCODE%
