<#
    Universe Calisthenics su Windows: installazione completa e gestione del sito.
    Si usa attraverso i file .bat della stessa cartella (installa.bat, aggiorna.bat, avvia.bat,
    ferma.bat, stato.bat, avvio-automatico.bat). Solo l'installazione, l'aggiornamento e l'avvio
    automatico chiedono i permessi di amministratore; il sito gira sempre con l'utente normale.

    Tutto quello che serve (PHP 8.3, Composer, Node 22, MariaDB, Caddy per l'HTTPS) viene scaricato
    dai siti ufficiali, confrontato con il checksum pubblicato sullo stesso sito e messo nella cartella
    .windows del progetto:
    non si installa niente nel resto del sistema, tranne il Visual C++ Redistributable di Microsoft
    che serve a PHP e MariaDB. Guida: docs/installazione-automatica.md
#>

[CmdletBinding()]
param(
    [Parameter(Position = 0)]
    [ValidateSet('installa', 'aggiorna', 'avvia', 'ferma', 'stato', 'avvio-automatico', 'supervisore', 'aiuto')]
    [string]$Comando = 'aiuto',

    [Parameter(Position = 1)]
    [ValidateSet('attiva', 'disattiva', 'stato')]
    [string]$Azione = '',

    [switch]$HttpLan,
    [string]$Indirizzo = '',
    [int]$Porta = 0,
    [ValidateSet('staging', 'production')]
    [string]$Ambiente = '',
    [string]$AdminEmail = '',
    [string]$AdminNome = '',
    [string]$AdminCognome = '',
    [switch]$SenzaAvvioAutomatico,
    [switch]$SenzaFirewall,
    [switch]$Si,
    [switch]$NonAprire,
    [switch]$Pausa,
    [string]$Utente = '',
    [switch]$Forza,
    [switch]$Controlla,
    [switch]$Elevato
)

# Dentro una funzione $PSBoundParameters sarebbe quello della funzione: servono quelli dello script.
$ParametriScript = $PSBoundParameters

Set-StrictMode -Version 1.0
$ErrorActionPreference = 'Stop'
# I programmi (PHP, MariaDB) scrivono in UTF-8: senza questo gli accenti arrivano storpiati.
try { [Console]::OutputEncoding = New-Object System.Text.UTF8Encoding($false) } catch { }
$ProgressPreference = 'SilentlyContinue'
[Net.ServicePointManager]::SecurityProtocol = [Net.ServicePointManager]::SecurityProtocol -bor [Net.SecurityProtocolType]::Tls12

$Progetto = (Resolve-Path (Join-Path $PSScriptRoot '..\..')).Path
$Base = Join-Path $Progetto '.windows'
$Cartelle = @{
    Php       = Join-Path $Base 'php'
    Node      = Join-Path $Base 'node'
    Composer  = Join-Path $Base 'composer'
    MariaDB   = Join-Path $Base 'mariadb'
    Dati      = Join-Path $Base 'mariadb-dati'
    Caddy     = Join-Path $Base 'caddy'
    CaddyDati = Join-Path $Base 'caddy-dati'
    Log       = Join-Path $Base 'log'
    Pid       = Join-Path $Base 'pid'
    Scaricati = Join-Path $Base 'scaricati'
    Backup    = Join-Path $Base 'backup'
}
$FileImpostazioni = Join-Path $Base 'impostazioni.json'
$FileCredenziali = Join-Path $Base 'credenziali.txt'
$FileEnv = Join-Path $Progetto '.env'
$NomeAttivita = 'Universe Calisthenics'
$NomeRegolaFirewall = 'Universe Calisthenics'
$PortaPhpInterna = 8800
$PortaMariaDB = 3307
$FileVersione = Join-Path $Base 'versione.txt'
# Durante un aggiornamento l'installazione non fa domande.
$Aggiornamento = $false
$Aggiornato = $false
$RipristinoRiuscito = $false

# --- Messaggi -------------------------------------------------------------------------------------

function Passo([string]$testo) { Write-Host ''; Write-Host "==> $testo" -ForegroundColor White }
function Info([string]$testo) { Write-Host "    $testo" }
function Avviso([string]$testo) { Write-Host "    ATTENZIONE: $testo" -ForegroundColor Yellow }
function Errore([string]$testo) { throw $testo }

function Aiuto {
    @'
Uso (dalla cartella scripts\windows, oppure con un doppio clic sul file .bat):

  installa.bat [opzioni]          Installa tutto e avvia il sito (si può rilanciare per aggiornare)
  aggiorna.bat                    Scarica la versione nuova (git), fa un backup e aggiorna; se qualcosa
                                  va storto rimette la versione di prima
  aggiorna.bat -Controlla         Dice solo se c'è una versione nuova
  aggiorna.bat -Forza             Aggiorna anche senza novità (per esempio dopo aver estratto un nuovo ZIP)
  avvia.bat                       Avvia il sito
  ferma.bat                       Ferma il sito
  stato.bat                       Mostra se il sito è acceso e a quale indirizzo
  avvio-automatico.bat attiva     Il sito parte da solo all'accensione del computer
  avvio-automatico.bat disattiva  Il sito non parte più da solo

Opzioni di installa.bat:
  -HttpLan                 Niente HTTPS, solo per prove in rete locale (ALLOW_HTTP_LAN=true)
  -Indirizzo IP_O_NOME     Indirizzo del sito (predefinito: l'IP del computer nella rete locale)
  -Porta NUMERO            Porta del sito (predefinita: 443 in HTTPS, 80 con -HttpLan)
  -Ambiente staging|production   Predefinito: staging (con -HttpLan sempre staging)
  -AdminEmail EMAIL -AdminNome NOME -AdminCognome COGNOME   Crea il primo amministratore
  -SenzaAvvioAutomatico    Non far partire il sito all'accensione del computer
  -SenzaFirewall           Non aprire la porta nel firewall di Windows
  -Si                      Nessuna domanda
'@ | Write-Host
}

# --- Permessi di amministratore -------------------------------------------------------------------

function E-Amministratore {
    $identita = [Security.Principal.WindowsIdentity]::GetCurrent()
    return (New-Object Security.Principal.WindowsPrincipal($identita)).IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)
}

function Rilancia-ComeAmministratore {
    $argomenti = @('-NoProfile', '-ExecutionPolicy', 'Bypass', '-File', "`"$PSCommandPath`"", $Comando)
    if ($Azione) { $argomenti += $Azione }
    foreach ($chiave in $ParametriScript.Keys) {
        if ($chiave -in @('Comando', 'Azione')) { continue }
        $valore = $ParametriScript[$chiave]
        if ($valore -is [System.Management.Automation.SwitchParameter]) {
            if ($valore.IsPresent) { $argomenti += "-$chiave" }
        } else {
            $argomenti += "-$chiave"
            $argomenti += "`"$valore`""
        }
    }
    # L'avvio automatico va registrato per chi ha lanciato lo script, non per l'amministratore.
    if (-not $Utente) { $argomenti += @('-Utente', "`"$env:USERDOMAIN\$env:USERNAME`"") }
    $argomenti += '-Elevato'
    try {
        $processo = Start-Process -FilePath 'powershell.exe' -ArgumentList $argomenti -Verb RunAs -Wait -PassThru
        return $processo.ExitCode
    } catch {
        Write-Host 'Servono i permessi di amministratore: rilancia e rispondi Sì alla richiesta di Windows.' -ForegroundColor Red
        return 1
    }
}

# --- Utilità --------------------------------------------------------------------------------------

function Casuale([int]$lunghezza = 32) {
    $caratteri = [char[]]'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789'
    $byte = New-Object byte[] $lunghezza
    $rng = [System.Security.Cryptography.RandomNumberGenerator]::Create()
    $rng.GetBytes($byte)
    $rng.Dispose()
    return -join ($byte | ForEach-Object { $caratteri[$_ % $caratteri.Length] })
}

function Scarica([string]$url, [string]$destinazione) {
    if (-not $url.StartsWith('https://')) { Errore "indirizzo non sicuro: $url" }
    for ($tentativo = 1; $tentativo -le 4; $tentativo++) {
        try {
            Invoke-WebRequest -Uri $url -OutFile $destinazione -UseBasicParsing -Headers @{ 'User-Agent' = 'universe-calisthenics-installa' }
            return
        } catch {
            if ($tentativo -eq 4) { Errore "download non riuscito: $url ($($_.Exception.Message))" }
            Start-Sleep -Seconds ([math]::Pow(2, $tentativo))
        }
    }
}

function Leggi-Json([string]$url) {
    $file = Join-Path $Cartelle.Scaricati ([IO.Path]::GetRandomFileName())
    Scarica $url $file
    $json = Get-Content -Raw -Encoding UTF8 $file | ConvertFrom-Json
    Remove-Item $file -Force
    return $json
}

# Il checksum viene dallo stesso sito del file: scopre un download rovinato o manomesso per strada,
# non un sito compromesso.
function Controlla-Hash([string]$file, [string]$atteso, [string]$algoritmo = 'SHA256') {
    $calcolato = (Get-FileHash -Path $file -Algorithm $algoritmo).Hash
    if ($calcolato -ne $atteso.Trim().ToUpperInvariant()) {
        Remove-Item $file -Force
        Errore "il file $(Split-Path -Leaf $file) non corrisponde al checksum $algoritmo pubblicato: download non sicuro, interrotto"
    }
}

function Estrai-Zip([string]$zip, [string]$destinazione) {
    # Lo zip contiene di solito una sola cartella: il suo contenuto va direttamente in $destinazione.
    $temporanea = Join-Path $Cartelle.Scaricati ('estratto-' + [IO.Path]::GetRandomFileName())
    Expand-Archive -Path $zip -DestinationPath $temporanea -Force
    $voci = @(Get-ChildItem $temporanea)
    $origine = $temporanea
    if ($voci.Count -eq 1 -and $voci[0].PSIsContainer) { $origine = $voci[0].FullName }
    if (Test-Path $destinazione) { Remove-Item $destinazione -Recurse -Force }
    Move-Item $origine $destinazione
    if (Test-Path $temporanea) { Remove-Item $temporanea -Recurse -Force }
}

function Esegui([string]$programma, [string[]]$argomenti, [string]$cartella = $Progetto, [switch]$Silenzioso) {
    # Con 'Stop', in Windows PowerShell 5 ogni riga che un programma scrive sullo standard error
    # diventerebbe un errore: qui conta solo il codice di uscita.
    $ErrorActionPreference = 'Continue'
    Push-Location $cartella
    try {
        if ($Silenzioso) { $uscita = & $programma @argomenti 2>&1 } else { & $programma @argomenti }
        if ($LASTEXITCODE -ne 0) {
            if ($Silenzioso) { $uscita | Write-Host }
            Errore "il comando non è riuscito: $(Split-Path -Leaf $programma) $($argomenti -join ' ')"
        }
    } finally {
        Pop-Location
    }
}

function Nativo([scriptblock]$blocco) {
    # Un programma esterno con lo standard error rediretto, senza che PowerShell 5 lo tratti da errore.
    $ErrorActionPreference = 'Continue'
    & $blocco
}

function Php { return Join-Path $Cartelle.Php 'php.exe' }

function Artisan([string[]]$argomenti) { Esegui (Php) (@('artisan') + $argomenti) }

function Imposta-Path {
    # Aggiunge solo le cartelle che mancano: il supervisore la chiama di continuo.
    $presenti = $env:Path -split ';'
    $mancanti = @($Cartelle.Php, $Cartelle.Node, (Join-Path $Cartelle.MariaDB 'bin'), $Cartelle.Caddy) | Where-Object { $_ -notin $presenti }
    if ($mancanti) { $env:Path = (@($mancanti) + $env:Path) -join ';' }
}

function Opzioni-Root {
    # La password di root di MariaDB sta in un file di opzioni, mai nella riga di comando.
    $file = Join-Path $Base 'mariadb-root.cnf'
    if (-not (Test-Path $file)) {
        $testo = "[client]`r`nuser=root`r`npassword=$(Leggi-Credenziale 'MARIADB_ROOT')`r`n"
        [IO.File]::WriteAllText($file, $testo, (New-Object System.Text.ASCIIEncoding))
    }
    return "--defaults-extra-file=$file"
}

function Env-Leggi([string]$chiave) {
    if (-not (Test-Path $FileEnv)) { return '' }
    $riga = Get-Content -Encoding UTF8 $FileEnv | Where-Object { $_ -match "^$([regex]::Escape($chiave))=" } | Select-Object -Last 1
    if (-not $riga) { return '' }
    $valore = $riga.Substring($chiave.Length + 1)
    if ($valore.Length -ge 2 -and (($valore[0] -eq '"' -and $valore[-1] -eq '"') -or ($valore[0] -eq "'" -and $valore[-1] -eq "'"))) {
        $valore = $valore.Substring(1, $valore.Length - 2)
    }
    return $valore
}

function Env-Scrivi([string]$chiave, [string]$valore) {
    if ($valore -eq '' -or $valore -match '^[A-Za-z0-9_./:@,+\\-]+$') { $riga = "$chiave=$valore" }
    elseif ($valore -notmatch "'") { $riga = "$chiave='$valore'" }
    else { $riga = "$chiave=`"" + ($valore -replace '\\', '\\' -replace '"', '\"' -replace '\$', '\$$') + '"' }

    $righe = [System.Collections.Generic.List[string]]::new()
    $trovata = $false
    foreach ($r in (Get-Content -Encoding UTF8 $FileEnv)) {
        if ($r.StartsWith("$chiave=")) { $righe.Add($riga); $trovata = $true } else { $righe.Add($r) }
    }
    if (-not $trovata) { $righe.Add($riga) }
    # UTF-8 senza BOM e a capo Unix, come il resto del progetto.
    [IO.File]::WriteAllText($FileEnv, (($righe -join "`n") + "`n"), (New-Object System.Text.UTF8Encoding($false)))
}

function Leggi-Impostazioni {
    if (-not (Test-Path $FileImpostazioni)) { Errore 'il sito non è ancora installato: lancia prima installa.bat' }
    return Get-Content -Raw -Encoding UTF8 $FileImpostazioni | ConvertFrom-Json
}

function Ip-Locale {
    $ip = Get-NetIPConfiguration -ErrorAction SilentlyContinue |
        Where-Object { $_.IPv4DefaultGateway -and $_.NetAdapter.Status -eq 'Up' } |
        ForEach-Object { $_.IPv4Address.IPAddress } | Select-Object -First 1
    if (-not $ip) { $ip = '127.0.0.1' }
    return $ip
}

function Porta-Libera([int]$porta) {
    $occupata = Get-NetTCPConnection -State Listen -LocalPort $porta -ErrorAction SilentlyContinue |
        Where-Object { $_.OwningProcess -notin (Pid-Del-Sito) }
    return -not $occupata
}

# --- Processi del sito ----------------------------------------------------------------------------

function File-Pid([string]$nome) { return Join-Path $Cartelle.Pid "$nome.pid" }

$Eseguibili = @{ mariadb = 'mariadbd'; php = 'php'; pianificatore = 'php'; caddy = 'caddy'; supervisore = 'powershell' }

function Processo-Attivo([string]$nome) {
    $file = File-Pid $nome
    if (-not (Test-Path $file)) { return $null }
    $id = [int](Get-Content $file)
    $processo = Get-Process -Id $id -ErrorAction SilentlyContinue
    # Il numero di un processo chiuso può passare a un altro programma: si controlla anche il nome.
    if ($processo -and -not $processo.HasExited -and $processo.ProcessName -eq $Eseguibili[$nome]) { return $processo }
    return $null
}

function Pid-Del-Sito {
    $id = @()
    foreach ($nome in @('mariadb', 'php', 'pianificatore', 'caddy')) {
        $processo = Processo-Attivo $nome
        if ($processo) { $id += $processo.Id }
    }
    return $id
}

function Avvia-Processo([string]$nome, [string]$programma, [string[]]$argomenti, [string]$cartella = $Progetto) {
    if (Processo-Attivo $nome) { return }
    $log = Join-Path $Cartelle.Log "$nome.log"
    $logErrori = Join-Path $Cartelle.Log "$nome-errori.log"
    # Registri oltre 10 MB: si tiene solo la copia precedente.
    foreach ($file in @($log, $logErrori)) {
        if ((Test-Path $file) -and (Get-Item $file).Length -gt 10MB) { Move-Item $file "$file.1" -Force }
    }
    $processo = Start-Process -FilePath $programma -ArgumentList $argomenti -WorkingDirectory $cartella `
        -WindowStyle Hidden -RedirectStandardOutput $log -RedirectStandardError $logErrori -PassThru
    Set-Content -Path (File-Pid $nome) -Value $processo.Id -Encoding ASCII
}

function Ferma-Processo([string]$nome) {
    $ErrorActionPreference = 'Continue'
    $processo = Processo-Attivo $nome
    if ($processo) {
        # Anche gli eventuali processi figli (php artisan schedule:work ne lancia uno al minuto).
        & taskkill.exe /PID $processo.Id /T /F 2>&1 | Out-Null
    }
    Remove-Item (File-Pid $nome) -Force -ErrorAction SilentlyContinue
}

function MariaDB-Risponde {
    $ErrorActionPreference = 'Continue'
    $admin = Join-Path $Cartelle.MariaDB 'bin\mariadb-admin.exe'
    & $admin --host=127.0.0.1 --port=$PortaMariaDB --user=ping --connect-timeout=2 ping 2>&1 | Out-Null
    # ping risponde 0 anche quando l'accesso è rifiutato: basta che il server sia acceso.
    return $LASTEXITCODE -eq 0
}

function Avvia-MariaDB {
    if (-not (Processo-Attivo 'mariadb')) {
        Avvia-Processo 'mariadb' (Join-Path $Cartelle.MariaDB 'bin\mariadbd.exe') @("--defaults-file=`"$(Join-Path $Cartelle.Dati 'my.ini')`"", '--console')
    }
    for ($i = 0; $i -lt 60; $i++) {
        if (MariaDB-Risponde) { return }
        Start-Sleep -Seconds 1
    }
    Errore "MariaDB non parte: vedi $(Join-Path $Cartelle.Log 'mariadb-errori.log')"
}

function Avvia-Sito {
    $impostazioni = Leggi-Impostazioni
    Avvia-MariaDB

    $router = Join-Path $Progetto 'vendor\laravel\framework\src\Illuminate\Foundation\resources\server.php'
    $pubblica = Join-Path $Progetto 'public'
    if ($impostazioni.HttpLan) {
        $ascolto = "0.0.0.0:$($impostazioni.Porta)"
    } else {
        $ascolto = "127.0.0.1:$PortaPhpInterna"
    }
    # Il router di Laravel usa la cartella di lavoro come cartella pubblica (come php artisan serve).
    Avvia-Processo 'php' (Php) @('-S', $ascolto, '-t', "`"$pubblica`"", "`"$router`"") $pubblica
    Avvia-Processo 'pianificatore' (Php) @('artisan', 'schedule:work')

    if (-not $impostazioni.HttpLan) {
        $caddyfile = Join-Path $Base 'Caddyfile'
        $env:XDG_DATA_HOME = $Cartelle.CaddyDati
        $env:XDG_CONFIG_HOME = $Cartelle.CaddyDati
        Avvia-Processo 'caddy' (Join-Path $Cartelle.Caddy 'caddy.exe') @('run', '--config', "`"$caddyfile`"", '--adapter', 'caddyfile')
    }
}

function Ferma-Sito {
    $ErrorActionPreference = 'Continue'
    foreach ($nome in @('caddy', 'pianificatore', 'php')) { Ferma-Processo $nome }
    if (Processo-Attivo 'mariadb') {
        # Chiusura ordinata del database, poi forzata se non basta.
        & (Join-Path $Cartelle.MariaDB 'bin\mariadb-admin.exe') (Opzioni-Root) --host=127.0.0.1 --port=$PortaMariaDB shutdown 2>&1 | Out-Null
        for ($i = 0; $i -lt 20 -and (Processo-Attivo 'mariadb'); $i++) { Start-Sleep -Seconds 1 }
        Ferma-Processo 'mariadb'
    }
}

function Accendi {
    Imposta-Path
    $attivita = Get-ScheduledTask -TaskName $NomeAttivita -ErrorAction SilentlyContinue
    if (E-Amministratore) {
        # Il sito non deve girare con i permessi di amministratore: lo accende l'attività pianificata,
        # che usa l'utente normale.
        if (-not $attivita) { Errore 'avvia il sito con avvia.bat da una finestra normale, non da amministratore' }
        if (-not (Processo-Attivo 'supervisore')) { Start-ScheduledTask -TaskName $NomeAttivita }
    } elseif (-not $attivita) {
        Avvia-Sito
        return
    } elseif (-not (Processo-Attivo 'supervisore')) {
        # Con l'avvio automatico attivo il sito lo tiene acceso il supervisore, che riaccende i processi chiusi.
        Avvia-Processo 'supervisore' 'powershell.exe' @('-NoProfile', '-ExecutionPolicy', 'Bypass', '-WindowStyle', 'Hidden', '-File', "`"$PSCommandPath`"", 'supervisore')
    }
    $impostazioni = Leggi-Impostazioni
    for ($i = 0; $i -lt 60; $i++) {
        $pronto = (Processo-Attivo 'php') -and (Processo-Attivo 'pianificatore') -and ($impostazioni.HttpLan -or (Processo-Attivo 'caddy'))
        if ($pronto) { return }
        Start-Sleep -Seconds 1
    }
    Errore "il sito non parte: vedi i registri in $($Cartelle.Log)"
}

function Spegni {
    # Prima il supervisore, che altrimenti riaccenderebbe il resto.
    Ferma-Processo 'supervisore'
    Ferma-Sito
}

function Url-Sito($impostazioni) {
    if ($impostazioni.HttpLan) {
        if ($impostazioni.Porta -eq 80) { return "http://$($impostazioni.Indirizzo)" }
        return "http://$($impostazioni.Indirizzo):$($impostazioni.Porta)"
    }
    if ($impostazioni.Porta -eq 443) { return "https://$($impostazioni.Indirizzo)" }
    return "https://$($impostazioni.Indirizzo):$($impostazioni.Porta)"
}

function Leggi-Credenziale([string]$chiave) {
    if (-not (Test-Path $FileCredenziali)) { return '' }
    $riga = Get-Content -Encoding UTF8 $FileCredenziali | Where-Object { $_ -like "$chiave=*" } | Select-Object -Last 1
    if ($riga) { return $riga.Substring($chiave.Length + 1) }
    return ''
}

function Scrivi-Credenziale([string]$chiave, [string]$valore) {
    $righe = @()
    if (Test-Path $FileCredenziali) { $righe = @(Get-Content -Encoding UTF8 $FileCredenziali | Where-Object { $_ -notlike "$chiave=*" }) }
    $righe += "$chiave=$valore"
    [IO.File]::WriteAllText($FileCredenziali, (($righe -join "`r`n") + "`r`n"), (New-Object System.Text.UTF8Encoding($false)))
}

# --- Avvio automatico -----------------------------------------------------------------------------

function Avvio-Automatico([string]$azione) {
    switch ($azione) {
        'attiva' {
            $argomenti = "-NoProfile -ExecutionPolicy Bypass -WindowStyle Hidden -File `"$PSCommandPath`" supervisore"
            $azioneAttivita = New-ScheduledTaskAction -Execute 'powershell.exe' -Argument $argomenti -WorkingDirectory $Progetto
            $avvio = New-ScheduledTaskTrigger -AtStartup
            $avvio.Delay = 'PT30S'
            # Con l'utente che ha installato il sito e senza privilegi: i file del progetto li può modificare
            # quell'utente, quindi non devono mai girare come SYSTEM o come amministratore.
            $chi = $Utente
            if (-not $chi) { $chi = "$env:USERDOMAIN\$env:USERNAME" }
            $regole = New-ScheduledTaskSettingsSet -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries `
                -ExecutionTimeLimit ([TimeSpan]::Zero) -RestartCount 3 -RestartInterval (New-TimeSpan -Minutes 1) -StartWhenAvailable
            $descrizione = 'Avvia Universe Calisthenics (MariaDB, PHP, operazioni pianificate, HTTPS) all''accensione del computer.'
            try {
                # S4U: parte all'accensione senza che l'utente acceda e senza salvare la sua password.
                $utente = New-ScheduledTaskPrincipal -UserId $chi -LogonType S4U -RunLevel Limited
                Register-ScheduledTask -TaskName $NomeAttivita -Action $azioneAttivita -Trigger $avvio -Principal $utente -Settings $regole `
                    -Description $descrizione -Force -ErrorAction Stop | Out-Null
                Write-Host "Avvio automatico attivo: il sito parte da solo all'accensione del computer, anche senza accedere a Windows (utente $chi)."
            } catch {
                # Se Windows non lo permette (per esempio per un account di dominio), parte quando l'utente accede.
                $utente = New-ScheduledTaskPrincipal -UserId $chi -LogonType Interactive -RunLevel Limited
                $accesso = New-ScheduledTaskTrigger -AtLogOn -User $chi
                Register-ScheduledTask -TaskName $NomeAttivita -Action $azioneAttivita -Trigger $accesso -Principal $utente -Settings $regole `
                    -Description $descrizione -Force | Out-Null
                Write-Host "Avvio automatico attivo: il sito parte da solo quando $chi accede a Windows."
            }
        }
        'disattiva' {
            if (Get-ScheduledTask -TaskName $NomeAttivita -ErrorAction SilentlyContinue) {
                Unregister-ScheduledTask -TaskName $NomeAttivita -Confirm:$false
            }
            Write-Host "Avvio automatico spento: dopo un riavvio il sito si accende con avvia.bat."
        }
        default {
            if (Get-ScheduledTask -TaskName $NomeAttivita -ErrorAction SilentlyContinue) {
                Write-Host 'Avvio automatico: attivo'
            } else {
                Write-Host 'Avvio automatico: spento'
            }
        }
    }
}

function Supervisore {
    # Lanciato dall'attività pianificata o da avvia.bat: accende il sito e lo riaccende se un processo si chiude.
    Set-Content -Path (File-Pid 'supervisore') -Value $PID -Encoding ASCII
    Imposta-Path
    while ($true) {
        try { Avvia-Sito } catch { Add-Content -Path (Join-Path $Cartelle.Log 'supervisore.log') -Value "$(Get-Date -Format s) $($_.Exception.Message)" }
        Start-Sleep -Seconds 30
    }
}

# --- Installazione --------------------------------------------------------------------------------

function Installa-VisualC {
    $chiave = 'HKLM:\SOFTWARE\Microsoft\VisualStudio\14.0\VC\Runtimes\X64'
    $presente = Get-ItemProperty -Path $chiave -ErrorAction SilentlyContinue
    if ($presente -and $presente.Installed -eq 1 -and $presente.Minor -ge 30) {
        Info "Visual C++ Redistributable già presente ($($presente.Version))"
        return
    }
    Info 'installo il Microsoft Visual C++ Redistributable (serve a PHP e MariaDB)'
    $file = Join-Path $Cartelle.Scaricati 'vc_redist.x64.exe'
    Scarica 'https://aka.ms/vs/17/release/vc_redist.x64.exe' $file
    $firma = Get-AuthenticodeSignature $file
    if ($firma.Status -ne 'Valid' -or $firma.SignerCertificate.Subject -notmatch 'O=Microsoft Corporation') {
        Errore 'il Visual C++ Redistributable scaricato non ha una firma valida di Microsoft'
    }
    $processo = Start-Process -FilePath $file -ArgumentList '/install', '/quiet', '/norestart' -Wait -PassThru
    if ($processo.ExitCode -notin @(0, 1638, 3010)) { Errore "installazione del Visual C++ Redistributable non riuscita (codice $($processo.ExitCode))" }
}

function Installa-Php {
    $rilasci = Leggi-Json 'https://downloads.php.net/~windows/releases/releases.json'
    $ramo = $rilasci.'8.3'
    $pacchetto = $ramo.'nts-vs16-x64'.zip
    $versioneInstallata = ''
    if (Test-Path (Php)) { $versioneInstallata = (& (Php) -n -r 'echo PHP_VERSION;') }
    if ($versioneInstallata -eq $ramo.version) {
        Info "PHP $versioneInstallata già presente"
    } else {
        $zip = Join-Path $Cartelle.Scaricati $pacchetto.path
        Scarica "https://downloads.php.net/~windows/releases/$($pacchetto.path)" $zip
        Controlla-Hash $zip $pacchetto.sha256
        Estrai-Zip $zip $Cartelle.Php
        Remove-Item $zip -Force
        Info "PHP $($ramo.version) installato"
    }

    # Certificati delle autorità per le connessioni HTTPS e SMTP di PHP.
    $cacert = Join-Path $Cartelle.Php 'cacert.pem'
    Scarica 'https://curl.se/ca/cacert.pem' $cacert
    $hashAtteso = (Invoke-WebRequest -Uri 'https://curl.se/ca/cacert.pem.sha256' -UseBasicParsing).Content
    if ($hashAtteso -is [byte[]]) { $hashAtteso = [Text.Encoding]::ASCII.GetString($hashAtteso) }
    Controlla-Hash $cacert ($hashAtteso -split '\s+')[0]

    $estensioni = @('curl', 'fileinfo', 'gd', 'mbstring', 'openssl', 'pdo_mysql', 'pdo_sqlite', 'sodium', 'zip')
    $ini = @(
        '; Scritto da scripts\windows\gestisci.ps1: le modifiche a mano si perdono a ogni installazione.'
        '[PHP]'
        'engine = On'
        'short_open_tag = Off'
        'expose_php = Off'
        'memory_limit = 256M'
        'max_execution_time = 60'
        'error_reporting = E_ALL & ~E_DEPRECATED'
        'display_errors = Off'
        'display_startup_errors = Off'
        'log_errors = On'
        'variables_order = "GPCS"'
        'request_order = "GP"'
        'file_uploads = On'
        'upload_max_filesize = 16M'
        'post_max_size = 64M'
        'max_file_uploads = 20'
        'default_charset = "UTF-8"'
        "extension_dir = `"$(Join-Path $Cartelle.Php 'ext')`""
    )
    $ini += $estensioni | ForEach-Object { "extension = $_" }
    $ini += @(
        'zend_extension = opcache'
        'opcache.enable = 1'
        'opcache.enable_cli = 1'
        "curl.cainfo = `"$cacert`""
        "openssl.cafile = `"$cacert`""
        'date.timezone = Europe/Zurich'
    )
    [IO.File]::WriteAllLines((Join-Path $Cartelle.Php 'php.ini'), $ini)

    foreach ($estensione in $estensioni + @('ctype', 'dom', 'filter', 'session', 'tokenizer', 'xml')) {
        & (Php) -r "exit(extension_loaded('$estensione') ? 0 : 1);"
        if ($LASTEXITCODE -ne 0) { Errore "manca l'estensione PHP $estensione" }
    }
    & (Php) -r 'exit(function_exists("imagewebp") ? 0 : 1);'
    if ($LASTEXITCODE -ne 0) { Errore 'la libreria GD di PHP non supporta WebP' }
}

function Installa-Composer {
    $phar = Join-Path $Cartelle.Composer 'composer.phar'
    New-Item -ItemType Directory -Force -Path $Cartelle.Composer | Out-Null
    $hash = (Invoke-WebRequest -Uri 'https://getcomposer.org/download/latest-stable/composer.phar.sha256sum' -UseBasicParsing).Content
    if ($hash -is [byte[]]) { $hash = [Text.Encoding]::ASCII.GetString($hash) }
    $hash = ($hash -split '\s+')[0]
    if ((Test-Path $phar) -and (Get-FileHash $phar -Algorithm SHA256).Hash -eq $hash.ToUpperInvariant()) {
        Info 'Composer già aggiornato'
        return
    }
    Scarica 'https://getcomposer.org/download/latest-stable/composer.phar' $phar
    Controlla-Hash $phar $hash
    Info 'Composer installato'
}

function Installa-Node {
    $nodeExe = Join-Path $Cartelle.Node 'node.exe'
    $rilasci = Leggi-Json 'https://nodejs.org/dist/index.json'
    $rilascio = $rilasci | Where-Object { $_.version -like 'v22.*' -and $_.files -contains 'win-x64-zip' } | Select-Object -First 1
    if (-not $rilascio) { Errore 'non trovo Node 22 su nodejs.org' }
    if ((Test-Path $nodeExe) -and ((& $nodeExe --version) -eq $rilascio.version)) {
        Info "Node $($rilascio.version) già presente"
        return
    }
    $nome = "node-$($rilascio.version)-win-x64.zip"
    $zip = Join-Path $Cartelle.Scaricati $nome
    Scarica "https://nodejs.org/dist/$($rilascio.version)/$nome" $zip
    $somme = Join-Path $Cartelle.Scaricati 'SHASUMS256.txt'
    Scarica "https://nodejs.org/dist/$($rilascio.version)/SHASUMS256.txt" $somme
    $riga = Get-Content $somme | Where-Object { $_ -match "\s$([regex]::Escape($nome))$" } | Select-Object -First 1
    if (-not $riga) { Errore "checksum di $nome non trovato" }
    Controlla-Hash $zip ($riga -split '\s+')[0]
    Estrai-Zip $zip $Cartelle.Node
    Remove-Item $zip, $somme -Force
    Info "Node $($rilascio.version) installato"
}

function Installa-MariaDB {
    $risposta = Leggi-Json 'https://downloads.mariadb.org/rest-api/mariadb/11.4/latest/'
    $versione = @($risposta.releases.PSObject.Properties)[0].Value
    $file = $versione.files | Where-Object { $_.file_name -like '*-winx64.zip' } | Select-Object -First 1
    if (-not $file) { Errore 'non trovo MariaDB 11.4 per Windows' }
    $mariadbd = Join-Path $Cartelle.MariaDB 'bin\mariadbd.exe'
    $installata = ''
    if (Test-Path $mariadbd) { $installata = Nativo { & $mariadbd --version 2>&1 | Out-String } }
    if ($installata -match [regex]::Escape($versione.release_id)) {
        Info "MariaDB $($versione.release_id) già presente"
    } else {
        $databaseAcceso = [bool](Processo-Attivo 'mariadb')
        if ($databaseAcceso) { Ferma-Sito }
        $zip = Join-Path $Cartelle.Scaricati $file.file_name
        Scarica ($file.file_download_url -replace '^http://', 'https://') $zip
        Controlla-Hash $zip $file.checksum.sha256sum
        Estrai-Zip $zip $Cartelle.MariaDB
        Remove-Item $zip -Force
        Info "MariaDB $($versione.release_id) installato"
    }

    # I backup (spatie/laravel-backup) cercano mysqldump; MariaDB 11 lo chiama mariadb-dump.
    $bin = Join-Path $Cartelle.MariaDB 'bin'
    foreach ($coppia in @(@('mariadb-dump.exe', 'mysqldump.exe'), @('mariadb.exe', 'mysql.exe'))) {
        $origine = Join-Path $bin $coppia[0]
        $copia = Join-Path $bin $coppia[1]
        if ((Test-Path $origine) -and -not (Test-Path $copia)) { Copy-Item $origine $copia }
    }

    if (-not (Test-Path (Join-Path $Cartelle.Dati 'my.ini'))) {
        $root = Casuale 32
        Scrivi-Credenziale 'MARIADB_ROOT' $root
        # mariadb-install-db accetta la password solo così; dura un istante e solo su questo computer.
        # Dopo si usa sempre il file di opzioni (Opzioni-Root).
        Esegui (Join-Path $bin 'mariadb-install-db.exe') @("--datadir=$($Cartelle.Dati)", "--password=$root", "--port=$PortaMariaDB") -Silenzioso
        $ini = Join-Path $Cartelle.Dati 'my.ini'
        $contenuto = (Get-Content -Raw $ini) -replace '\[mysqld\]', "[mysqld]`r`nbind-address=127.0.0.1`r`ncharacter-set-server=utf8mb4`r`ncollation-server=utf8mb4_unicode_ci"
        [IO.File]::WriteAllText($ini, $contenuto)
        Info 'database inizializzato (porta 3307, solo da questo computer)'
    }
}

function Installa-Caddy {
    $caddyExe = Join-Path $Cartelle.Caddy 'caddy.exe'
    $rilascio = Leggi-Json 'https://api.github.com/repos/caddyserver/caddy/releases/latest'
    $versione = $rilascio.tag_name.TrimStart('v')
    if ((Test-Path $caddyExe) -and ((Nativo { & $caddyExe version 2>&1 | Out-String }) -match [regex]::Escape("v$versione"))) {
        Info "Caddy $versione già presente"
        return
    }
    $nome = "caddy_${versione}_windows_amd64.zip"
    $zip = Join-Path $Cartelle.Scaricati $nome
    $somme = Join-Path $Cartelle.Scaricati 'caddy_checksums.txt'
    Scarica "https://github.com/caddyserver/caddy/releases/download/v$versione/$nome" $zip
    Scarica "https://github.com/caddyserver/caddy/releases/download/v$versione/caddy_${versione}_checksums.txt" $somme
    $riga = Get-Content $somme | Where-Object { $_ -match "\s$([regex]::Escape($nome))$" } | Select-Object -First 1
    if (-not $riga) { Errore "checksum di $nome non trovato" }
    Controlla-Hash $zip ($riga -split '\s+')[0] 'SHA512'
    if (Test-Path $Cartelle.Caddy) { Remove-Item $Cartelle.Caddy -Recurse -Force }
    New-Item -ItemType Directory -Force -Path $Cartelle.Caddy | Out-Null
    Expand-Archive -Path $zip -DestinationPath $Cartelle.Caddy -Force
    Remove-Item $zip, $somme -Force
    Info "Caddy $versione installato (HTTPS con un certificato creato sul posto)"
}

function Scrivi-Caddyfile($impostazioni) {
    $nomi = @("https://$($impostazioni.Indirizzo):$($impostazioni.Porta)", "https://localhost:$($impostazioni.Porta)")
    $nomePc = $env:COMPUTERNAME.ToLowerInvariant()
    if ($nomePc -and $impostazioni.Indirizzo -ne $nomePc) { $nomi += "https://${nomePc}:$($impostazioni.Porta)" }
    $testo = @"
# Scritto da scripts\windows\gestisci.ps1: le modifiche a mano si perdono a ogni installazione.
{
	storage file_system "$($Cartelle.CaddyDati -replace '\\', '/')"
	default_sni $($impostazioni.Indirizzo)
	http_port $($impostazioni.PortaHttp)
	https_port $($impostazioni.Porta)
	# Nessuna API di amministrazione: Caddy si ferma chiudendo il processo.
	admin off
	# Il certificato non viene aggiunto ai certificati affidabili di Windows (vedi la guida).
	skip_install_trust
}

$($nomi -join ', ') {
	tls internal
	reverse_proxy 127.0.0.1:$PortaPhpInterna
	log {
		output file "$((Join-Path $Cartelle.Log 'caddy-accessi.log') -replace '\\', '/')"
	}
}
"@
    [IO.File]::WriteAllText((Join-Path $Base 'Caddyfile'), $testo, (New-Object System.Text.UTF8Encoding($false)))
}

function Installa {
    if (-not [Environment]::Is64BitOperatingSystem) { Errore 'serve Windows a 64 bit' }
    if ($HttpLan -and $Ambiente -eq 'production') { Errore '-HttpLan non si può usare con -Ambiente production: serve solo per prove in rete locale' }
    if ($AdminEmail -and (-not $AdminNome -or -not $AdminCognome)) { Errore 'con -AdminEmail servono anche -AdminNome e -AdminCognome' }
    if (-not $Ambiente) { $script:Ambiente = 'staging' }
    if ($HttpLan) { $script:Ambiente = 'staging' }

    foreach ($cartella in $Cartelle.Values) { New-Item -ItemType Directory -Force -Path $cartella | Out-Null }
    $registro = Join-Path $Cartelle.Log "installazione-$(Get-Date -Format 'yyyyMMdd-HHmmss').log"
    Start-Transcript -Path $registro | Out-Null
    $completata = $false

    try {
        Write-Host ''
        Write-Host "Universe Calisthenics: installazione su Windows del $(Get-Date -Format 'dd.MM.yyyy HH:mm')" -ForegroundColor White
        Info "Progetto: $Progetto"

        if (-not $Indirizzo) { $script:Indirizzo = Ip-Locale }
        if ($Indirizzo -notmatch '^[A-Za-z0-9.-]+$') { Errore "indirizzo non valido: $Indirizzo" }

        # Se il sito è acceso lo si ferma: i file di PHP e MariaDB vanno sostituiti.
        if (Pid-Del-Sito) { Info 'fermo il sito per aggiornarlo' }
        Spegni

        if (-not $Porta) {
            if ($HttpLan) { $script:Porta = 80 } else { $script:Porta = 443 }
            if (-not (Porta-Libera $Porta)) {
                $alternativa = if ($HttpLan) { 8080 } else { 8443 }
                Avviso "la porta $Porta è già usata da un altro programma: uso la $alternativa"
                $script:Porta = $alternativa
            }
        } elseif (-not (Porta-Libera $Porta)) {
            Errore "la porta $Porta è già usata da un altro programma: scegline un'altra con -Porta"
        }
        $portaHttp = 80
        if (-not $HttpLan -and -not (Porta-Libera 80)) { $portaHttp = 8081 }

        $impostazioni = [pscustomobject]@{
            HttpLan   = [bool]$HttpLan
            Indirizzo = $Indirizzo
            Porta     = $Porta
            PortaHttp = $portaHttp
            Ambiente  = $Ambiente
        }
        $url = Url-Sito $impostazioni
        Info "Indirizzo del sito: $url"
        if ($HttpLan) { Avviso 'modalità HTTP per la rete locale: il traffico non è cifrato. Solo per prove.' }

        Passo 'Componenti di sistema'
        Installa-VisualC

        Passo 'PHP 8.3'
        Installa-Php

        Passo 'Composer'
        Installa-Composer

        Passo 'Node 22 (per compilare CSS e JavaScript)'
        Installa-Node

        Passo 'MariaDB 11.4'
        Installa-MariaDB

        if (-not $HttpLan) {
            Passo 'Caddy (HTTPS)'
            Installa-Caddy
        }

        Imposta-Path

        Passo 'Database'
        Avvia-MariaDB
        if (-not (Test-Path $FileEnv)) { Copy-Item (Join-Path $Progetto '.env.example') $FileEnv }
        $dbPassword = Env-Leggi 'DB_PASSWORD'
        if (-not $dbPassword) { $dbPassword = Casuale 32 }
        $sql = @"
CREATE DATABASE IF NOT EXISTS universe_calisthenics CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS 'universe'@'localhost' IDENTIFIED BY '$dbPassword';
CREATE USER IF NOT EXISTS 'universe'@'127.0.0.1' IDENTIFIED BY '$dbPassword';
ALTER USER 'universe'@'localhost' IDENTIFIED BY '$dbPassword';
ALTER USER 'universe'@'127.0.0.1' IDENTIFIED BY '$dbPassword';
GRANT ALL PRIVILEGES ON universe_calisthenics.* TO 'universe'@'localhost';
GRANT ALL PRIVILEGES ON universe_calisthenics.* TO 'universe'@'127.0.0.1';
FLUSH PRIVILEGES;
"@
        $sql | & (Join-Path $Cartelle.MariaDB 'bin\mariadb.exe') (Opzioni-Root) --host=127.0.0.1 --port=$PortaMariaDB
        if ($LASTEXITCODE -ne 0) { Errore 'non sono riuscito a creare il database' }
        Info 'database universe_calisthenics, utente universe'

        Passo 'Configurazione del sito (.env)'
        Env-Scrivi 'APP_ENV' $Ambiente
        Env-Scrivi 'APP_DEBUG' 'false'
        Env-Scrivi 'APP_URL' $url
        Env-Scrivi 'ALLOW_HTTP_LAN' $(if ($HttpLan) { 'true' } else { 'false' })
        Env-Scrivi 'SESSION_SECURE_COOKIE' 'true'
        # In HTTPS le richieste arrivano da Caddy, sullo stesso computer.
        Env-Scrivi 'TRUSTED_PROXIES' $(if ($HttpLan) { '' } else { '127.0.0.1' })
        Env-Scrivi 'DB_CONNECTION' 'mysql'
        Env-Scrivi 'DB_HOST' '127.0.0.1'
        Env-Scrivi 'DB_PORT' "$PortaMariaDB"
        Env-Scrivi 'DB_DATABASE' 'universe_calisthenics'
        Env-Scrivi 'DB_USERNAME' 'universe'
        Env-Scrivi 'DB_PASSWORD' $dbPassword
        & (Php) -r 'exit(defined("PASSWORD_ARGON2ID") ? 0 : 1);'
        if ($LASTEXITCODE -eq 0) { Env-Scrivi 'HASH_DRIVER' 'argon2id' } else { Env-Scrivi 'HASH_DRIVER' 'bcrypt'; Avviso 'questo PHP non supporta Argon2id: le password useranno bcrypt' }
        if (-not (Env-Leggi 'MAIL_HOST')) {
            Env-Scrivi 'MAIL_MAILER' 'log'
            Avviso 'nessun server di posta: le email vengono solo scritte in storage\logs (si configura nel file .env)'
        }
        if (-not (Env-Leggi 'BACKUP_LOCAL_PATH')) { Env-Scrivi 'BACKUP_LOCAL_PATH' $Cartelle.Backup }
        if (-not (Env-Leggi 'BACKUP_ARCHIVE_PASSWORD')) { Env-Scrivi 'BACKUP_ARCHIVE_PASSWORD' (Casuale 40) }
        if ($AdminEmail -and -not (Env-Leggi 'BACKUP_NOTIFICATION_EMAIL')) { Env-Scrivi 'BACKUP_NOTIFICATION_EMAIL' $AdminEmail }

        Passo 'Dipendenze PHP (composer install)'
        # Le cache della versione di prima (configurazione, rotte, eventi, pacchetti) potrebbero non andare
        # bene con le dipendenze nuove, per esempio dopo un cambio di versione di Laravel: si tolgono prima
        # di lanciare artisan, e alla fine si rifanno.
        Get-ChildItem -Path (Join-Path $Progetto 'bootstrap\cache') -Filter '*.php' -File -ErrorAction SilentlyContinue | Remove-Item -Force
        $env:COMPOSER_HOME = Join-Path $Cartelle.Composer 'home'
        Esegui (Php) @((Join-Path $Cartelle.Composer 'composer.phar'), 'install', '--no-dev', '--optimize-autoloader', '--no-interaction', '--no-progress')

        Passo 'Dipendenze JavaScript e build (npm ci, npm run build)'
        $npm = Join-Path $Cartelle.Node 'npm.cmd'
        Esegui $npm @('ci', '--no-audit', '--no-fund')
        Esegui $npm @('run', 'build')

        Passo 'Preparazione del sito (chiave, tabelle, contenuti)'
        Artisan @('config:clear')
        if (-not (Env-Leggi 'APP_KEY')) { Artisan @('key:generate', '--force') }
        Artisan @('migrate', '--force')
        Artisan @('db:seed', '--force')

        $amministratori = & (Join-Path $Cartelle.MariaDB 'bin\mariadb.exe') (Opzioni-Root) --host=127.0.0.1 --port=$PortaMariaDB -N -B universe_calisthenics -e "SELECT COUNT(*) FROM users WHERE role = 'admin'"
        if ("$amministratori".Trim() -eq '0' -and -not $AdminEmail -and -not $Si -and -not $Aggiornamento) {
            Write-Host ''
            Write-Host 'Nessun amministratore: creo il primo (Invio vuoto per saltare).'
            $script:AdminEmail = Read-Host '    Email'
            if ($AdminEmail) {
                $script:AdminNome = Read-Host '    Nome'
                $script:AdminCognome = Read-Host '    Cognome'
            }
        }
        $passwordAdmin = ''
        if ($AdminEmail) {
            Push-Location $Progetto
            $uscita = Nativo { & (Php) artisan uc:crea-admin "--nome=$AdminNome" "--cognome=$AdminCognome" "--email=$AdminEmail" 2>&1 | Out-String }
            $codice = $LASTEXITCODE
            Pop-Location
            if ($codice -eq 0) {
                if ($uscita -match 'Password temporanea: (\S+)') { $passwordAdmin = $Matches[1] }
                Info "amministratore creato: $AdminEmail"
                Scrivi-Credenziale 'AMMINISTRATORE' "$AdminEmail password temporanea $passwordAdmin (vale 7 giorni)"
            } elseif ($uscita -match 'già usata') {
                Info "l'amministratore $AdminEmail esiste già"
            } else {
                Write-Host $uscita
                Errore "non sono riuscito a creare l'amministratore"
            }
            if (-not (Env-Leggi 'BACKUP_NOTIFICATION_EMAIL')) { Env-Scrivi 'BACKUP_NOTIFICATION_EMAIL' $AdminEmail }
        } elseif ("$amministratori".Trim() -eq '0') {
            Avviso 'nessun amministratore: crealo con  .windows\php\php.exe artisan uc:crea-admin  dalla cartella del progetto'
        }

        Artisan @('config:cache')
        Artisan @('route:cache')
        Artisan @('view:cache')
        # Versione installata, per aggiorna.bat.
        if (Test-Path (Join-Path $Progetto '.git')) {
            $commit = @(Git-Progetto @('rev-parse', 'HEAD'))
            if ($CodiceGit -eq 0) { Set-Content -Path $FileVersione -Value $commit[0] -Encoding ASCII }
        }

        $impostazioni | ConvertTo-Json | Set-Content -Path $FileImpostazioni -Encoding UTF8
        if (-not $HttpLan) { Scrivi-Caddyfile $impostazioni }

        if (-not $SenzaFirewall) {
            Passo 'Firewall di Windows'
            Get-NetFirewallRule -DisplayName $NomeRegolaFirewall -ErrorAction SilentlyContinue | Remove-NetFirewallRule
            $porte = @("$Porta")
            if (-not $HttpLan) { $porte += "$portaHttp" }
            New-NetFirewallRule -DisplayName $NomeRegolaFirewall -Direction Inbound -Action Allow -Protocol TCP `
                -LocalPort $porte -Profile Private, Domain | Out-Null
            Info "porta $($porte -join ' e ') aperta per le reti private (casa, ufficio)"
            $pubblica = Get-NetConnectionProfile -ErrorAction SilentlyContinue | Where-Object { $_.NetworkCategory -eq 'Public' }
            if ($pubblica) { Avviso "la rete '$($pubblica[0].Name)' è impostata come pubblica: gli altri dispositivi non raggiungono il sito finché non la imposti come privata nelle Impostazioni di Windows" }
        }

        Passo "Avvio automatico all'accensione"
        if ($SenzaAvvioAutomatico) { Avvio-Automatico 'disattiva' } else { Avvio-Automatico 'attiva' }

        Passo 'Controllo della configurazione (php artisan uc:controlla)'
        Push-Location $Progetto
        Nativo { & (Php) artisan uc:controlla }
        Pop-Location

        Scrivi-Credenziale 'APP_KEY' (Env-Leggi 'APP_KEY')
        Scrivi-Credenziale 'BACKUP_ARCHIVE_PASSWORD' (Env-Leggi 'BACKUP_ARCHIVE_PASSWORD')
        Scrivi-Credenziale 'DB_PASSWORD' $dbPassword

        # Il database si spegne: il sito lo riaccende l'utente normale, senza permessi di amministratore.
        Ferma-Sito
        $completata = $true
    } finally {
        Stop-Transcript | Out-Null
    }

    # Fuori dal registro: la password temporanea non deve finire in un file.
    if ($completata) {
        Write-Host ''
        Write-Host 'Installazione completata.' -ForegroundColor Green
        Write-Host ''
        Write-Host "  Sito:           $url"
        Write-Host "  Accesso:        $url/accedi"
        if ($passwordAdmin) {
            Write-Host "  Amministratore: $AdminEmail"
            Write-Host "  Password temporanea (vale 7 giorni, al primo accesso si cambia e si attiva la 2FA): $passwordAdmin"
        }
        Write-Host "  Segreti:        $FileCredenziali (copiali in un gestore di password)"
        Write-Host "  Registro:       $registro"
        if ($HttpLan) {
            Write-Host ''
            Write-Host '  Modalità HTTP per la rete locale: non usarla su un computer raggiungibile da Internet.' -ForegroundColor Yellow
        } else {
            Write-Host ''
            Write-Host '  Il certificato HTTPS non è riconosciuto dai browser: la prima volta va confermata l''eccezione.'
        }
    }
}

# --- Aggiornamento --------------------------------------------------------------------------------

function Git-Progetto([string[]]$argomenti) {
    # Da amministratore il progetto può appartenere all'utente normale: git lo rifiuterebbe come
    # "dubious ownership" senza safe.directory.
    $ErrorActionPreference = 'Continue'
    $script:CodiceGit = 1
    if (-not (Get-Command git -ErrorAction SilentlyContinue)) { return @() }
    $env:GIT_TERMINAL_PROMPT = '0'
    $uscita = & git -c "safe.directory=$($Progetto -replace '\\', '/')" -C $Progetto @argomenti 2>&1
    $script:CodiceGit = $LASTEXITCODE
    return @($uscita | ForEach-Object { "$_" })
}

function MariaDB-Client { return Join-Path $Cartelle.MariaDB 'bin\mariadb.exe' }

function Ripristina-Aggiornamento([string]$copia, [string]$prima) {
    # Il risultato va in $script:RipristinoRiuscito: quello che una funzione restituisce conterrebbe
    # anche l'output dei programmi lanciati dall'installazione.
    Passo 'Ripristino della versione precedente'
    $riuscito = $true
    try {
        Spegni
        if ($prima) {
            Git-Progetto @('reset', '--keep', '--quiet', $prima) | Write-Host
            if ($CodiceGit -eq 0) { Info 'codice rimesso alla versione di prima' }
            else { $riuscito = $false; Avviso 'non riesco a rimettere il codice di prima (git reset)' }
        }
        Copy-Item (Join-Path $copia '.env') $FileEnv -Force
        Imposta-Path
        Avvia-MariaDB
        $dump = (Join-Path $copia 'database.sql') -replace '\\', '/'
        Nativo { & (MariaDB-Client) (Opzioni-Root) --host=127.0.0.1 --port=$PortaMariaDB -e "DROP DATABASE IF EXISTS universe_calisthenics; source $dump" 2>&1 | Write-Host }
        if ($LASTEXITCODE -eq 0) { Info "database rimesso com'era prima dell'aggiornamento" }
        else { $riuscito = $false; Avviso "database non ripristinato: il backup è in $copia" }
        if ($prima) {
            # Dipendenze e build della versione di prima.
            Installa
        } else {
            Avviso "senza git il codice non si può rimettere com'era: estrai di nuovo lo ZIP della versione di prima e lancia aggiorna.bat -Forza"
            $riuscito = $false
        }
    } catch {
        $riuscito = $false
        Avviso "ripristino interrotto: $($_.Exception.Message)"
    }
    $script:RipristinoRiuscito = $riuscito
}

function Aggiorna {
    # $script:Aggiornato dice se è stata installata una versione (il sito va poi riacceso).
    $script:Aggiornato = $false
    $impostazioni = Leggi-Impostazioni
    $conGit = [bool](Get-Command git -ErrorAction SilentlyContinue) -and (Test-Path (Join-Path $Progetto '.git'))
    $installata = ''
    if (Test-Path $FileVersione) { $installata = (Get-Content -Raw $FileVersione).Trim() }
    $prima = ''
    $nuova = ''

    Passo 'Versione nuova'
    if ($conGit) {
        $modificati = @(Git-Progetto @('status', '--porcelain', '--untracked-files=no'))
        if ($modificati.Count -gt 0) {
            $modificati | Write-Host
            Errore 'nella cartella del progetto ci sono file modificati a mano (elencati qui sopra): salvali o annullali e rilancia'
        }
        $prima = @(Git-Progetto @('rev-parse', 'HEAD'))[0]
        Git-Progetto @('rev-parse', '--abbrev-ref', '@{u}') | Out-Null
        if ($CodiceGit -ne 0) { Errore 'il ramo del progetto non segue un ramo remoto (git branch --set-upstream-to)' }
        Git-Progetto @('fetch', '--quiet') | Write-Host
        if ($CodiceGit -ne 0) { Errore 'non riesco a scaricare le novità (git fetch): controlla la rete e l''accesso al repository' }
        $nuova = @(Git-Progetto @('rev-parse', '@{u}'))[0]
        Git-Progetto @('merge-base', '--is-ancestor', $prima, $nuova) | Out-Null
        if ($CodiceGit -ne 0) { Errore 'il ramo del progetto ha commit che il remoto non ha: sistemalo a mano (git status) e rilancia' }
        if ($installata) { Info "installata:  $(@(Git-Progetto @('log', '-1', '--format=%h %cd %s', '--date=format:%d.%m.%Y', $installata))[0])" }
        else { Info 'installata:  versione non registrata' }
        Info "disponibile: $(@(Git-Progetto @('log', '-1', '--format=%h %cd %s', '--date=format:%d.%m.%Y', $nuova))[0])"
        if ($installata -eq $nuova -and -not $Forza) {
            Write-Host ''
            Write-Host 'Il sito è già all''ultima versione.' -ForegroundColor Green
            return
        }
        if ($installata) {
            Git-Progetto @('merge-base', '--is-ancestor', $installata, $nuova) | Out-Null
            if ($CodiceGit -eq 0) {
                Info 'novità:'
                Git-Progetto @('log', '-n', '30', '--format=      %h %s', "$installata..$nuova") | Write-Host
            }
        }
        if ($Controlla) {
            Write-Host ''
            Write-Host 'C''è una versione nuova: per installarla lancia aggiorna.bat' -ForegroundColor Green
            return
        }
    } else {
        if ($Controlla -or -not $Forza) {
            Errore ('per scaricare le versioni nuove servono Git per Windows (https://git-scm.com) e il progetto preso con git clone. ' +
                'Senza git: estrai il nuovo ZIP sopra questa cartella e lancia aggiorna.bat -Forza')
        }
        Info 'senza git: aggiorno i file che ci sono nella cartella'
    }

    # Le scelte dell'installazione restano quelle di prima, se non se ne indicano di nuove.
    if (-not $ParametriScript.ContainsKey('HttpLan')) { $script:HttpLan = [switch][bool]$impostazioni.HttpLan }
    if (-not $Indirizzo) { $script:Indirizzo = $impostazioni.Indirizzo }
    if (-not $Porta) { $script:Porta = [int]$impostazioni.Porta }
    if (-not $Ambiente) { $script:Ambiente = $impostazioni.Ambiente }
    if (-not (Get-ScheduledTask -TaskName $NomeAttivita -ErrorAction SilentlyContinue)) { $script:SenzaAvvioAutomatico = [switch]$true }
    if (-not (Get-NetFirewallRule -DisplayName $NomeRegolaFirewall -ErrorAction SilentlyContinue)) { $script:SenzaFirewall = [switch]$true }
    $script:Aggiornamento = $true

    Passo 'Backup prima dell''aggiornamento'
    $copia = Join-Path $Cartelle.Backup ('aggiornamento-' + (Get-Date -Format 'yyyyMMdd-HHmmss'))
    New-Item -ItemType Directory -Force -Path $copia | Out-Null
    Spegni
    Imposta-Path
    Avvia-MariaDB
    $dump = Join-Path $copia 'database.sql'
    Nativo { & (Join-Path $Cartelle.MariaDB 'bin\mariadb-dump.exe') (Opzioni-Root) --host=127.0.0.1 --port=$PortaMariaDB `
        --single-transaction --routines --triggers --events --databases universe_calisthenics "--result-file=$dump" 2>&1 | Write-Host }
    if ($LASTEXITCODE -ne 0 -or -not (Test-Path $dump) -or -not (Select-String -Path $dump -Pattern 'CREATE TABLE' -Quiet)) {
        Errore 'backup del database non riuscito: non aggiorno'
    }
    Copy-Item $FileEnv (Join-Path $copia '.env')
    if ($prima) { Set-Content -Path (Join-Path $copia 'commit.txt') -Value $prima -Encoding ASCII }
    Info "backup in $copia"

    Passo 'Aggiornamento'
    try {
        if ($conGit -and $prima -ne $nuova) {
            Git-Progetto @('merge', '--ff-only', '--quiet', $nuova) | Write-Host
            if ($CodiceGit -ne 0) { Errore 'git non riesce a portare il progetto alla versione nuova' }
            Info 'codice nuovo scaricato'
        }
        Installa
    } catch {
        $motivo = $_.Exception.Message
        Write-Host ''
        Write-Host "Aggiornamento non riuscito: $motivo" -ForegroundColor Red
        Ripristina-Aggiornamento $copia $prima
        if ($RipristinoRiuscito) {
            Errore "aggiornamento non riuscito ($motivo). È stata rimessa la versione precedente; backup in $copia"
        }
        Errore "aggiornamento non riuscito ($motivo) e ripristino incompleto: backup del database e del .env in $copia"
    }

    # Si tengono le ultime 5 copie fatte dall'aggiornamento.
    Get-ChildItem $Cartelle.Backup -Directory -Filter 'aggiornamento-*' | Sort-Object Name -Descending |
        Select-Object -Skip 5 | Remove-Item -Recurse -Force
    Write-Host ''
    Write-Host 'Aggiornamento completato.' -ForegroundColor Green
    Write-Host "  Backup di prima: $copia"
    $script:Aggiornato = $true
}

function Dopo-Installazione {
    # Con l'utente normale: accende il sito, lo prova e lo apre nel browser.
    Passo 'Avvio del sito'
    Accendi
    $impostazioni = Leggi-Impostazioni
    $url = Url-Sito $impostazioni
    if ($impostazioni.HttpLan) {
        $prova = "http://127.0.0.1:$($impostazioni.Porta)/"
        $intestazioni = @{ Host = $impostazioni.Indirizzo }
    } else {
        $prova = "http://127.0.0.1:$PortaPhpInterna/"
        $intestazioni = @{}
    }
    $codice = 0
    for ($i = 0; $i -lt 30 -and $codice -ne 200; $i++) {
        try {
            $codice = (Invoke-WebRequest -Uri $prova -UseBasicParsing -MaximumRedirection 0 -Headers $intestazioni -TimeoutSec 10).StatusCode
        } catch {
            if ($_.Exception.Response) { $codice = [int]$_.Exception.Response.StatusCode }
        }
        if ($codice -ne 200) { Start-Sleep -Seconds 2 }
    }
    if ($codice -ne 200) { Errore "la pagina iniziale non risponde (codice $codice): vedi i registri in $($Cartelle.Log)" }
    Info 'la pagina iniziale risponde (200)'
    Write-Host ''
    Write-Host "Sito acceso: $url" -ForegroundColor Green
    if (-not $NonAprire) { Start-Process $url }
}

# --- Comandi --------------------------------------------------------------------------------------

if ($Comando -eq 'aiuto') { Aiuto; exit 0 }

# Solo l'installazione e l'avvio automatico servono da amministratore; il resto gira con l'utente normale.
$serveAmministratore = $Comando -eq 'installa' -or ($Comando -eq 'aggiorna' -and -not $Controlla) -or ($Comando -eq 'avvio-automatico' -and $Azione -in @('attiva', 'disattiva'))
if ($serveAmministratore -and -not (E-Amministratore)) {
    $codice = Rilancia-ComeAmministratore
    # 3: aggiorna.bat non ha trovato niente da aggiornare, il sito resta com'è.
    if ($Comando -eq 'aggiorna' -and $codice -eq 3) { exit 0 }
    if ($codice -ne 0 -or $Comando -notin @('installa', 'aggiorna')) { exit $codice }
    # Installazione riuscita: il sito lo accende questa finestra, con l'utente normale.
    $codiceUscita = 0
    try { Dopo-Installazione } catch {
        Write-Host ''
        Write-Host "ERRORE: $($_.Exception.Message)" -ForegroundColor Red
        $codiceUscita = 1
    }
    if ($Pausa) { Write-Host ''; Read-Host 'Premi Invio per chiudere' | Out-Null }
    exit $codiceUscita
}

$codiceUscita = 0
try {
    foreach ($cartella in @($Cartelle.Log, $Cartelle.Pid, $Cartelle.Scaricati)) { New-Item -ItemType Directory -Force -Path $cartella | Out-Null }
    switch ($Comando) {
        'installa' {
            Installa
            # Lanciato già da amministratore: il sito si accende solo tramite l'attività pianificata.
            if (-not $Elevato) {
                if (Get-ScheduledTask -TaskName $NomeAttivita -ErrorAction SilentlyContinue) { Dopo-Installazione }
                else { Write-Host ''; Write-Host 'Accendi il sito con avvia.bat da una finestra normale (non da amministratore).' }
            }
        }
        'aggiorna' {
            Aggiorna
            if ($Aggiornato -and -not $Elevato) {
                if (Get-ScheduledTask -TaskName $NomeAttivita -ErrorAction SilentlyContinue) { Dopo-Installazione }
                else { Write-Host ''; Write-Host 'Accendi il sito con avvia.bat da una finestra normale (non da amministratore).' }
            }
        }
        'avvia' {
            Accendi
            Write-Host "Sito acceso: $(Url-Sito (Leggi-Impostazioni))"
        }
        'ferma' {
            Spegni
            Write-Host 'Sito fermo.'
        }
        'stato' {
            $impostazioni = Leggi-Impostazioni
            foreach ($nome in @('mariadb', 'php', 'pianificatore', 'caddy')) {
                if ($nome -eq 'caddy' -and $impostazioni.HttpLan) { continue }
                $stato = if (Processo-Attivo $nome) { 'acceso' } else { 'spento' }
                Write-Host ('  {0,-14} {1}' -f $nome, $stato)
            }
            Write-Host "  Indirizzo:     $(Url-Sito $impostazioni)"
            Avvio-Automatico 'stato'
        }
        'avvio-automatico' {
            if (-not $Azione) { $Azione = 'stato' }
            Avvio-Automatico $Azione
        }
        'supervisore' { Supervisore }
    }
} catch {
    Write-Host ''
    Write-Host "ERRORE: $($_.Exception.Message)" -ForegroundColor Red
    Write-Host 'Si può rilanciare lo script dopo aver corretto il problema: riprende da dove serve.'
    $codiceUscita = 1
}

# Da amministratore, un aggiornamento senza novità lo dice alla finestra normale, che così non riaccende il sito.
if ($Elevato -and $Comando -eq 'aggiorna' -and $codiceUscita -eq 0 -and -not $Aggiornato) { $codiceUscita = 3 }

if (($Elevato -or $Pausa) -and $Comando -ne 'supervisore' -and -not $Si) {
    Write-Host ''
    Read-Host 'Premi Invio per chiudere' | Out-Null
}
exit $codiceUscita
