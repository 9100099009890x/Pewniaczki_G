@echo off
setlocal
cd /d "%~dp0"
title PEWNIACZKI v4 - automatyczny start
chcp 65001 >nul
echo ================================================
echo   PEWNIACZKI v4 - START NA CZYSTYM KOMPUTERZE
echo ================================================
echo.
set "PHP_EXE="
if defined XAMPP_PHP if exist "%XAMPP_PHP%" set "PHP_EXE=%XAMPP_PHP%"
if not defined PHP_EXE if exist "C:\xampp\php\php.exe" set "PHP_EXE=C:\xampp\php\php.exe"
if not defined PHP_EXE if exist "D:\xampp\php\php.exe" set "PHP_EXE=D:\xampp\php\php.exe"
if not defined PHP_EXE if exist "E:\xampp\php\php.exe" set "PHP_EXE=E:\xampp\php\php.exe"
if not defined PHP_EXE for %%I in (php.exe) do if not "%%~$PATH:I"=="" set "PHP_EXE=%%~$PATH:I"
if not defined PHP_EXE goto no_php
"%PHP_EXE%" -r "if (!extension_loaded('mysqli')) {fwrite(STDERR,'Brak mysqli w PHP.');exit(1);}"
if errorlevel 1 goto no_mysqli
echo [1/3] Przygotowuje baze danych i konto admin...
"%PHP_EXE%" "tools\setup.php"
if errorlevel 1 goto error
echo.
echo [2/3] Uruchamiam lokalny backend i interfejs...
start "PEWNIACZKI v4 - SERWER" "%PHP_EXE%" -S 127.0.0.1:8088 -t public public/router.php
timeout /t 3 /nobreak >nul
echo [3/3] Otwieram przegladarke...
start "" "http://127.0.0.1:8088"
echo.
echo GOTOWE. Adres: http://127.0.0.1:8088
echo HASLO ADMINA: private\ADMIN_PIERWSZE_LOGOWANIE.txt
echo Jesli przegladarka nie dziala - sprawdz okno PEWNIACZKI v4 - SERWER.
pause
exit /b 0
:no_php
echo BLAD: Nie znaleziono php.exe z XAMPP.
echo Zainstaluj XAMPP w C:\xampp lub podaj zmienna XAMPP_PHP.
goto error
:no_mysqli
echo BLAD: Nie wykryto rozszerzenia mysqli w PHP.
goto error
:error
echo.
echo NIE UDALO SIE URUCHOMIC. Sprawdz MySQL w XAMPP i komunikaty powyzej.
pause
exit /b 1
