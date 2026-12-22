@echo off
cd /d "%~dp0"
title CV Screening
set "PHP_INI_SCAN_DIR=%~dp0php-ini"
where php >nul 2>nul || if exist C:\xampp\php\php.exe set "PATH=C:\xampp\php;%PATH%"
where php >nul 2>nul || (echo PHP was not found. & pause & exit /b 1)
php artisan db:show >nul 2>nul || (echo The database is not running. Open the XAMPP Control Panel, press Start next to MySQL, then run start.bat again. & pause & exit /b 1)
start "CV reader 1 - keep open" /min cmd /c "for /l %%i in (0,0,1) do (php artisan queue:work --timeout=1800 --max-time=3600 & timeout /t 3 >nul)"
start "CV reader 2 - keep open" /min cmd /c "for /l %%i in (0,0,1) do (php artisan queue:work --timeout=1800 --max-time=3600 & timeout /t 3 >nul)"
start "CV scheduler - keep open" /min php artisan schedule:work
start "" cmd /c "timeout /t 3 >nul & start http://127.0.0.1:8000"
echo.
echo The system is opening at http://127.0.0.1:8000
echo Keep this window and the three small windows open while you work. Close all four to stop.
echo.
php artisan serve --host=127.0.0.1 --port=8000
pause
