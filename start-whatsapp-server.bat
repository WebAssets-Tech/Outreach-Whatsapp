@echo off
title WhatsApp Web Baileys Microservice
cd /d "%~dp0whatsapp-server"
echo ========================================================
echo  Starting WhatsApp Web Baileys Microservice on Port 3010
echo  Database: whatsapp_ovowpp
echo ========================================================
node app.js
pause
