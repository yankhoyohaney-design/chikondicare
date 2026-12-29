@echo off
setlocal
title ChikondiCare - one-click setup
cd /d "%~dp0"

echo ==============================================================
echo   ChikondiCare Community Health Centre - setup (Group 8)
echo ==============================================================
echo.

rem --- 1. Right place? ------------------------------------------------
if /I not "%~dp0"=="C:\xampp\htdocs\chikondicare\" (
    echo [!] This folder must be exactly:  C:\xampp\htdocs\chikondicare
    echo     It is currently:              %~dp0
    echo.
    echo     Move or rename the folder, then run INSTALL.bat again.
    pause & exit /b 1
)
if not exist "C:\xampp\php\php.exe" (
    echo [!] XAMPP was not found in C:\xampp. Install XAMPP first, then run this again.
    pause & exit /b 1
)

rem --- 1b. PHP version and leftovers from another project ------------------
"C:\xampp\php\php.exe" -r "exit(PHP_VERSION_ID < 80100 ? 1 : 0);"
if errorlevel 1 (
    echo [!] Your XAMPP has PHP older than 8.1. Install a newer XAMPP ^(8.1 or later^), then run this again.
    pause & exit /b 1
)
if exist "app\bootstrap.php" (
    echo [!] This folder also contains files from a DIFFERENT project ^(app\bootstrap.php^).
    echo     Rename this folder to chikondicare-old, extract the zip again into C:\xampp\htdocs,
    echo     and run the new INSTALL.bat.
    pause & exit /b 1
)

if exist "public\index.php" (
    echo [!] This folder still contains the OLD version ^(public\index.php^). Rename it to chikondicare-old,
    echo     extract the new zip into C:\xampp\htdocs, and run the new INSTALL.bat.
    pause & exit /b 1
)

rem --- 2. Backend config file --------------------------------------------------
if not exist "backend\config\config.php" (
    copy /Y "backend\config\config.example.php" "backend\config\config.php" >nul
    echo [ok] Created backend\config\config.php
) else (
    echo [ok] backend\config\config.php already exists - kept as it is
)

rem --- 3. PHP extensions needed for PDF and Excel reports ------------------
powershell -NoProfile -Command ^
  "$f='C:\xampp\php\php.ini'; $t=Get-Content $f -Raw; $n=$t -replace '(?m)^;\s*extension=(gd|zip)\s*$','extension=$1'; if($n -ne $t){Set-Content $f $n -NoNewline; Write-Host '[ok] Turned on gd and zip in php.ini - RESTART Apache in XAMPP after this'} else {Write-Host '[ok] gd and zip already on'}"

rem --- 4. Database -------------------------------------------------------
echo.
echo Apache and MySQL must be STARTED in the XAMPP Control Panel now.
echo.
echo   1 = Small demo data (a few patients - fast)
echo   2 = Realistic data  (2,000 patients, 3 months of history - about 1 minute)
echo   3 = KEEP my existing ChikondiCare database (updating from an older version)
echo.
choice /C 123 /M "Choose"
if errorlevel 3 goto keepdata
if errorlevel 2 (set MODE=--demo --sample) else (set MODE=--demo)

echo.
echo Creating the database... (this DELETES any previous ChikondiCare data)
"C:\xampp\php\php.exe" backend\bin\setup.php %MODE%
if errorlevel 1 (
    echo.
    echo [!] Database setup failed. Is MySQL started in XAMPP? Start it and run INSTALL.bat again.
    pause & exit /b 1
)

goto done

:keepdata
echo.
echo [ok] Existing database kept. Any new columns are added automatically the first time the app opens.

:done
echo.
echo ==============================================================
echo   Done. Open:  http://localhost/chikondicare/frontend/
echo   Password for every demo account:  ChangeMe123
echo ==============================================================
start "" "http://localhost/chikondicare/frontend/"
pause
