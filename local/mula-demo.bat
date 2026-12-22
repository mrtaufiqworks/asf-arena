@echo off
REM ASF ARENA - mula ujian tempatan TANPA perlu menaip apa-apa (data rekaan sahaja).
REM Kata laluan akaun demo Kapten & Marshal: Ujian-Tempatan-2027
setlocal
cd /d "%~dp0.."
set "PHPEXE=php"
where php >nul 2>nul || set "PHPEXE=C:\php83\php.exe"
if not exist "%PHPEXE%" if /I not "%PHPEXE%"=="php" (
  echo PHP tidak dijumpai. Pasang PHP atau edit baris PHPEXE dalam fail ini.
  pause
  exit /b 1
)
set PORT=8080
set ASF_DEMO_PASSWORD=Ujian-Tempatan-2027
"%PHPEXE%" scripts\local-setup.php --port=%PORT% %1
if errorlevel 1 (
  pause
  exit /b 1
)
set ASF_DEMO_PASSWORD=
set ASF_ENV_FILE=%CD%\local-data\.env
echo.
echo Pelayan tempatan berjalan di http://127.0.0.1:%PORT%  (tutup tetingkap ini untuk berhenti)
start "" notepad "%CD%\local-data\LOGIN-INFO.txt"
start "" http://127.0.0.1:%PORT%/
"%PHPEXE%" -S 127.0.0.1:%PORT% -t public public\index.php
pause
