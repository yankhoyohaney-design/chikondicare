@echo off
title ChikondiCare - load sample data
echo This RESETS the database and loads 2,000 sample patients with 3 months of activity.
echo Apache and MySQL must be running in XAMPP.
echo.
choice /M "Continue"
if errorlevel 2 exit /b
cd /d "%~dp0.."
C:\xampp\php\php.exe bin\setup.php --demo --sample
echo.
pause
