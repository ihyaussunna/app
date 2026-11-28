@echo off
title AL MAHABAH Desktop Software Installer
echo ========================================================
echo   AL MAHABAH - Desktop Software Installer
echo   Ihyaussunna Markaz Students Union
echo ========================================================
echo.
echo Installing AL MAHABAH Desktop App on your Windows PC...
echo.

set TARGET_URL=http://localhost:3005/
set SCRIPT_DIR=%~dp0
set SHORTCUT_NAME=AL MAHABAH.lnk
set DESKTOP_PATH=%USERPROFILE%\Desktop\%SHORTCUT_NAME%
set STARTMENU_PATH=%APPDATA%\Microsoft\Windows\Start Menu\Programs\%SHORTCUT_NAME%

:: Create VBScript to generate standalone Windows App shortcut
set VBS_SCRIPT=%TEMP%\create_mahabah_shortcut.vbs
(
echo Set oWS = WScript.CreateObject^("WScript.Shell"^)
echo sLinkFile = "%DESKTOP_PATH%"
echo Set oLink = oWS.CreateShortcut^(sLinkFile^)
echo oLink.TargetPath = "msedge.exe"
echo oLink.Arguments = "--app=""%TARGET_URL%"" --window-size=1366,768"
echo oLink.Description = "AL MAHABAH Fund Collection Management System"
echo oLink.Save
) > "%VBS_SCRIPT%"

:: Execute VBScript
cscript //nologo "%VBS_SCRIPT%"
del "%VBS_SCRIPT%"

:: Copy to Start Menu
copy "%DESKTOP_PATH%" "%STARTMENU_PATH%" >nul 2>&1

echo [SUCCESS] Desktop icon created on your Desktop!
echo [SUCCESS] Start Menu shortcut added!
echo.
echo Launching AL MAHABAH Desktop Software in standalone window...
start "" "%DESKTOP_PATH%"
echo.
echo You can now open AL MAHABAH directly from your Desktop icon anytime!
timeout /t 5
