@echo off
title Restart ngrok (No Authentication)
color 0E

echo ========================================
echo    Restarting ngrok Tunnel
echo ========================================
echo.

:: Kill existing ngrok processes
echo Stopping existing ngrok...
taskkill /f /im ngrok.exe 2>nul

:: Wait a moment
timeout /t 2 /nobreak >nul

:: Kill PHP if needed
echo Stopping PHP server...
taskkill /f /im php.exe 2>nul

:: Start PHP server
echo.
echo Starting PHP server...
start /B php -S 127.0.0.1:8000 -t C:\xampp\htdocs\HostelConnect

:: Wait for PHP to start
timeout /t 3 /nobreak >nul

:: Start ngrok WITHOUT authentication
echo.
echo Starting ngrok tunnel...
echo.
echo ========================================
echo    ngrok Tunnel is starting...
echo    Access your app via the ngrok URL
echo    Press Ctrl+C to stop
echo ========================================
echo.

ngrok http 8000

pause