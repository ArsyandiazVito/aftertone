@echo off
setlocal
title AFTERTONE - Stop
cd /d "%~dp0"

powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0tools\aftertone-launcher.ps1" stop
set "EXITCODE=%ERRORLEVEL%"

echo.
pause
exit /b %EXITCODE%
