@echo off
setlocal EnableDelayedExpansion

rem ------------------------------------------------------------
rem  ScienceMUN Ecosystem - launcher (Windows)
rem  macOS / Linux users: run launch.sh instead.
rem
rem  Optional environment variables:
rem    PHPEXE              path to a specific php.exe
rem    SCIMUN_HOST         bind address (default 127.0.0.1)
rem    SCIMUN_PORT         preferred port (default 8090; auto-bumps if busy)
rem    SCIMUN_TZ           timezone (default: your PHP/OS default)
rem    SCIMUN_SHOW_DEMOS   set to 1 to show demo logins on welcome screen
rem
rem  Examples (run these BEFORE launch.bat, in the same cmd window):
rem    set SCIMUN_PORT=9090
rem    set PHPEXE=C:\php\php.exe
rem    set SCIMUN_SHOW_DEMOS=1
rem ------------------------------------------------------------
cd /d "%~dp0"

if defined PHPEXE (
    if not exist "%PHPEXE%" (
        echo [ERROR] PHPEXE points to a missing file: %PHPEXE%
        pause
        exit /b 1
    )
    set "PHP_BIN=%PHPEXE%"
) else (
    set "PHP_BIN=php"
    where php >nul 2>nul
    if errorlevel 1 (
        if exist "C:\xampp\php\php.exe" ( set "PHP_BIN=C:\xampp\php\php.exe" ) else (
            echo [ERROR] PHP not found. Install PHP or set PHPEXE to point to php.exe.
            pause
            exit /b 1
        )
    )
)

if not defined SCIMUN_HOST set "SCIMUN_HOST=127.0.0.1"
if not defined SCIMUN_PORT set "SCIMUN_PORT=8090"

rem ---- find a free port starting from SCIMUN_PORT ----
set "PORT=%SCIMUN_PORT%"
set /a "TRIES=0"
:find_port
set /a "TRIES+=1"
if !TRIES! GTR 30 (
    echo [ERROR] Could not find a free port near %SCIMUN_PORT%.
    pause
    exit /b 1
)
netstat -ano | findstr /R /C:":!PORT! .*LISTENING" >nul 2>nul
if not errorlevel 1 (
    if !TRIES! EQU 1 (
        echo   Port !PORT! is busy - looking for a free one...
    )
    set /a "PORT+=1"
    goto find_port
)
set "SCIMUN_PORT=!PORT!"

echo ============================================================
echo   ScienceMUN Ecosystem  -  local server
echo ============================================================
echo   PHP: %PHP_BIN%
echo   DB : data\scimun.db  (SQLite - no MySQL needed)
echo   URL: http://%SCIMUN_HOST%:!SCIMUN_PORT!
echo   Stop: close this window or press Ctrl+C
echo ------------------------------------------------------------

if not exist "data" mkdir data

echo   Seeding database (idempotent - safe to re-run)...
"%PHP_BIN%" install.php
if errorlevel 1 (
    echo [ERROR] Database setup failed.
    pause
    exit /b 1
)

echo   Starting server at http://%SCIMUN_HOST%:!SCIMUN_PORT!
start "" "http://%SCIMUN_HOST%:!SCIMUN_PORT!"

"%PHP_BIN%" -S %SCIMUN_HOST%:!SCIMUN_PORT! -t "%~dp0"
echo   Server stopped.
endlocal
