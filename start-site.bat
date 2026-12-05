@echo off
rem Double-click to run the whole site locally with PHP: the website, the booking page,
rem the admin panel (/admin/) and the POS (/pos). Press Ctrl+C to stop.
cd /d "%~dp0"

set "PHP=php"
set "PHP_FLAGS=-d extension=gd"
if exist "C:\xampp\php\php.exe" set "PHP=C:\xampp\php\php.exe"
if exist "D:\xampp\php\php.exe" set "PHP=D:\xampp\php\php.exe"
if exist "D:\Softwares\xampp\php\php.exe" (
  set "PHP=D:\Softwares\xampp\php\php.exe"
  set "PHP_FLAGS=-n -d extension_dir=D:\Softwares\xampp\php\ext -d extension=mbstring -d extension=openssl -d extension=pdo_sqlite -d extension=sqlite3 -d extension=exif -d extension=fileinfo -d extension=gd"
)

if not exist ".env" (
  echo No .env file yet. Copy .env.example to .env first, and for a quick local copy set
  echo DB_CONNECTION=sqlite in it ^(no database server needed^). See README.md.
  pause
  exit /b 1
)

echo.
echo   Top Mountain Resort is running at http://localhost:8080/
echo   Admin panel: http://localhost:8080/admin/    POS: http://localhost:8080/pos
echo   Press Ctrl+C to stop.
echo.
start "" http://localhost:8080/
"%PHP%" %PHP_FLAGS% -S localhost:8080 -t public public/index.php
if errorlevel 1 (
  echo.
  echo Could not start. Make sure PHP 8.1+ is installed ^(XAMPP works^), or that port 3100 is free.
)
pause
