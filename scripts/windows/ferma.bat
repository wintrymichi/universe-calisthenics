@echo off
rem Ferma il sito.
rem Guida: docs\installazione-automatica.md
setlocal
rem Con un doppio clic la finestra resta aperta alla fine, per leggere il risultato.
set PAUSA=
echo %cmdcmdline% | find /i "/c" >nul && set PAUSA=-Pausa
powershell.exe -NoProfile -ExecutionPolicy Bypass -File "%~dp0gestisci.ps1" ferma %PAUSA%
set CODICE=%ERRORLEVEL%
endlocal & exit /b %CODICE%
