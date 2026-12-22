@echo off
setlocal
cd /d "%~dp0"
set "PHP=C:\xampp\php\php.exe"
set "MYSQL=C:\xampp\mysql\bin\mysql.exe"
if not exist "%PHP%" (
  echo [X] PHP XAMPP tidak dijumpai di %PHP%
  pause & exit /b 1
)
echo [0] Pasang .env localhost (asal dari hosting disimpan sebagai .env.ASAL-DARI-HOSTING)...
pushd "."
if exist "zz_localhost_env.txt" (
  if exist ".env" if not exist ".env.ASAL-DARI-HOSTING" ren ".env" ".env.ASAL-DARI-HOSTING"
  copy /y "zz_localhost_env.txt" ".env" >nul
  "%PHP%" "%~dp0jana_kunci.php" ".env"
)
popd
if not exist "%MYSQL%" (
  echo [X] MySQL XAMPP tidak dijumpai di %MYSQL%
  pause & exit /b 1
)
"%MYSQL%" -u root -e "SELECT 1" >nul 2>nul
if errorlevel 1 (
  echo [X] MySQL belum berjalan. Buka XAMPP Control Panel dan tekan Start pada MySQL.
  pause & exit /b 1
)
echo [1] Cipta semula pangkalan data zz_asfarena (data dummy sahaja)...
"%MYSQL%" -u root -e "DROP DATABASE IF EXISTS `zz_asfarena`; CREATE DATABASE `zz_asfarena` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
if errorlevel 1 ( echo [X] Gagal cipta DB & pause & exit /b 1 )
echo [2] Padam data tempatan lama (local-data) jika ada...
if exist "local-data" rmdir /s /q "local-data"
echo [3] Jana jadual + data rekaan (32 pasukan, ~384 pemain, jadual perlawanan). Tunggu 1-3 minit...
set "ASF_DEMO_PASSWORD=Demo-Tempatan-2027"
"%PHP%" scripts\zz-local-mysql-setup.php --port=8001
if errorlevel 1 ( echo [X] Setup gagal - lihat mesej di atas. & pause & exit /b 1 )
set "ASF_DEMO_PASSWORD="
echo.
echo SIAP. Maklumat log masuk: local-data\LOGIN-INFO.txt
echo Seterusnya klik dua kali zz_start.bat
start "" notepad "%CD%\local-data\LOGIN-INFO.txt"
pause
