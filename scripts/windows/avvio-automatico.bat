@echo off
rem Uso: avvio-automatico.bat attiva  oppure  avvio-automatico.bat disattiva
rem Guida: docs\installazione-automatica.md
setlocal
rem Con un doppio clic la finestra resta aperta alla fine, per leggere il risultato.
set PAUSA=
echo %cmdcmdline% | find /i "/c" >nul && set PAUSA=-Pausa
powershell.exe -NoProfile -ExecutionPolicy Bypass -File "%~dp0gestisci.ps1" avvio-automatico %* %PAUSA%
set CODICE=%ERRORLEVEL%
endlocal & exit /b %CODICE%
