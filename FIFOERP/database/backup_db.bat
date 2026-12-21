@echo off
setlocal enabledelayedexpansion
set BACKUP_DIR=%~dp0backups
if not exist "%BACKUP_DIR%" mkdir "%BACKUP_DIR%"

for /f %%i in ('powershell -NoProfile -Command "Get-Date -Format yyyyMMdd_HHmmss"') do set TS=%%i

echo Backing up fifonew to "%BACKUP_DIR%\fifonew_%TS%.sql"...
C:\xampp\mysql\bin\mysqldump.exe -h 127.0.0.1 -u root --routines --triggers --single-transaction --default-character-set=utf8mb4 --result-file="%BACKUP_DIR%\fifonew_%TS%.sql" fifonew
if errorlevel 1 (
  echo [ERROR] Backup failed! Make sure MySQL is running in XAMPP.
  exit /b 1
)

for %%D in (fifonew_831_victoria fifonew_832_kothmale fifonew_833_ukuwela fifonew_834_bowatenna fifonew_835_rantambe_randenigala fifonew_837_nillambe fifonew_838_upper_kothmale) do (
  C:\xampp\mysql\bin\mysql.exe -h 127.0.0.1 -u root -e "USE %%D" 2>nul
  if not errorlevel 1 (
    C:\xampp\mysql\bin\mysqldump.exe -h 127.0.0.1 -u root --routines --triggers --single-transaction --default-character-set=utf8mb4 --result-file="%BACKUP_DIR%\%%D_%TS%.sql" %%D
  )
)

echo [OK] Backups saved in "%BACKUP_DIR%".
endlocal
