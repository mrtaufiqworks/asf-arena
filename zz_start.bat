@echo off
setlocal
cd /d "%~dp0"
set "PHP=C:\xampp\php\php.exe"
set "MYSQL=C:\xampp\mysql\bin\mysql.exe"
if not exist "%PHP%" (
  echo [X] PHP XAMPP tidak dijumpai di %PHP%
  pause & exit /b 1
)
if not exist "local-data\LOGIN-INFO.txt" (
  echo Belum setup. Jalankan zz_setup.bat dahulu.
  pause & exit /b 1
)
echo ASF ARENA (demo) berjalan di http://127.0.0.1:8001  - tutup tetingkap ini untuk berhenti.
start "" http://127.0.0.1:8001/
"%PHP%" -S 127.0.0.1:8001 -t public public\index.php
pause
