@echo off
setlocal
cd /d "%~dp0"
set "PHP_EXE=C:\xampp\php\php.exe"
if defined XAMPP_PHP set "PHP_EXE=%XAMPP_PHP%"
if not exist "%PHP_EXE%" if exist "D:\xampp\php\php.exe" set "PHP_EXE=D:\xampp\php\php.exe"
if not exist "%PHP_EXE%" goto no_php
"%PHP_EXE%" "tools\backup.php"
if errorlevel 1 goto failed
pause
exit /b 0
:no_php
echo Nie wykryto php.exe z XAMPP.
:failed
pause
exit /b 1
