@echo off
setlocal
cd /d "%~dp0"
set "PHP_EXE=C:\xampp\php\php.exe"
if defined XAMPP_PHP set "PHP_EXE=%XAMPP_PHP%"
if not exist "%PHP_EXE%" if exist "D:\xampp\php\php.exe" set "PHP_EXE=D:\xampp\php\php.exe"
if not exist "%PHP_EXE%" if exist "E:\xampp\php\php.exe" set "PHP_EXE=E:\xampp\php\php.exe"
if not exist "%PHP_EXE%" goto no_php
"%PHP_EXE%" "tests\smoke.php"
pause
exit /b %errorlevel%
:no_php
echo Nie znaleziono PHP z XAMPP.
pause
exit /b 1
