@echo off
rem Aggiorna Universe Calisthenics all'ultima versione (git), con backup e ritorno alla versione di prima
rem se qualcosa va storto. Opzioni: aggiorna.bat -Controlla, aggiorna.bat -Forza. Guida: docs\installazione-automatica.md
setlocal
rem Con un doppio clic la finestra resta aperta alla fine, per leggere il risultato.
set PAUSA=
echo %cmdcmdline% | find /i "/c" >nul && set PAUSA=-Pausa
powershell.exe -NoProfile -ExecutionPolicy Bypass -File "%~dp0gestisci.ps1" aggiorna %* %PAUSA%
set CODICE=%ERRORLEVEL%
endlocal & exit /b %CODICE%
