@echo off
rem Mostra se il sito e' acceso, a quale indirizzo e se parte da solo all'accensione.
rem Guida: docs\installazione-automatica.md
setlocal
rem Con un doppio clic la finestra resta aperta alla fine, per leggere il risultato.
set PAUSA=
echo %cmdcmdline% | find /i "/c" >nul && set PAUSA=-Pausa
powershell.exe -NoProfile -ExecutionPolicy Bypass -File "%~dp0gestisci.ps1" stato %PAUSA%
set CODICE=%ERRORLEVEL%
endlocal & exit /b %CODICE%
