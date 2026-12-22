@echo off
REM ASF ARENA - jalankan semua ujian automatik
cd /d "%~dp0.."
php tests\run.php
echo.
echo Keputusan penuh: tests\results\latest.json
pause
