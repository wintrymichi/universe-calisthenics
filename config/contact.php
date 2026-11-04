<?php

return [

    /*
    | Messaggi arrivati dal modulo di contatto del sito. Restano nel pannello («Messaggi») per
    | questo numero di mesi, poi li cancella ogni notte il comando uc:pulisci-messaggi.
    */

    'retention_months' => (int) env('CONTACT_RETENTION_MONTHS', 12),

    /*
    | Limiti per chi scrive, contati per indirizzo IP, e un tetto per tutto il sito: oltre, il
    | modulo chiede di riprovare più tardi o di telefonare. Servono a fermare chi manda spam a raffica.
    */

    'per_ip_per_hour' => 3,
    'per_ip_per_day' => 10,
    'site_per_day' => 200,

    // Chi invia il modulo prima di questi secondi dall'apertura della pagina è quasi sempre un programma.
    'min_seconds' => 3,

];
