@echo off
setlocal
cd /d "%~dp0"
title CV Screening - setup
set "PHP_INI_SCAN_DIR=%~dp0php-ini"
where php >nul 2>nul || if exist C:\xampp\php\php.exe set "PATH=C:\xampp\php;C:\xampp\mysql\bin;%PATH%"
where php >nul 2>nul || (echo PHP was not found. Install XAMPP with PHP 8.4 or newer first. & goto fail)
where npm >nul 2>nul || (echo Node.js was not found. Install it from https://nodejs.org first. & goto fail)
if not exist .env copy .env.example .env >nul
echo Installing packages. This can take a few minutes.
php tools\composer.phar install --no-interaction || goto fail
findstr /b /c:"APP_KEY=base64" .env >nul || php artisan key:generate || goto fail
php artisan migrate --seed --force || (echo Could not reach the database. Start MySQL in the XAMPP Control Panel, then check DB_ values in .env. & goto fail)
call npm install --no-audit --no-fund || goto fail
call npm run build || goto fail
echo.
echo Setup is complete. If an Admin password is shown above, write it down now. Then open start.bat.
pause
exit /b 0
:fail
echo.
echo Setup stopped. Fix the problem above and run setup.bat again.
pause
exit /b 1
