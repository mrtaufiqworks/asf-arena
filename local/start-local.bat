@echo off
REM ASF ARENA - ujian tempatan di Windows (data rekaan sahaja)
REM Klik dua kali fail ini. Untuk mula semula dengan data baharu: start-local.bat --reset
setlocal
cd /d "%~dp0.."
where php >nul 2>nul
if errorlevel 1 (
  echo.
  echo PHP tidak dijumpai. Sila pasang PHP 8.1+ dahulu - lihat local\BACA-SAYA.md
  echo.
  pause
  exit /b 1
)
set PORT=8080
php scripts\local-setup.php --port=%PORT% %1
if errorlevel 1 (
  pause
  exit /b 1
)
set ASF_ENV_FILE=%CD%\local-data\.env
echo.
echo Pelayan tempatan berjalan di http://127.0.0.1:%PORT%  (tutup tetingkap ini untuk berhenti)
start "" http://127.0.0.1:%PORT%/
php -S 127.0.0.1:%PORT% -t public public\index.php
pause
