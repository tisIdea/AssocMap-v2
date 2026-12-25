@echo off
powershell.exe -NoProfile -ExecutionPolicy Bypass -File "%~dp0LocalWorker.ps1" -Action Start
if errorlevel 1 pause
