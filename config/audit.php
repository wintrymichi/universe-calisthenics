<?php

return [

    /*
    | Per quanti giorni si tengono le voci del registro attività (accessi e azioni degli
    | amministratori). Le più vecchie le cancella ogni notte il comando uc:pulisci-registro.
    */

    'retention_days' => (int) env('AUDIT_RETENTION_DAYS', 365),

];
