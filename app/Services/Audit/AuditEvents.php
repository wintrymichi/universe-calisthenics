<?php

namespace App\Services\Audit;

/**
 * Testo leggibile per ogni tipo di evento del registro.
 */
final class AuditEvents
{
    public const LABELS = [
        'login.success' => 'Accesso',
        'login.failed' => 'Accesso non riuscito',
        'login.throttled' => 'Troppi tentativi di accesso',
        'logout' => 'Uscita',
        'session.expired' => 'Sessione scaduta per inattività',
        'password.changed' => 'Password cambiata',
        'password.reset' => 'Password reimpostata con il link via email',
        'password.reset_requested' => 'Richiesta di reset password',
        '2fa.enabled' => '2FA attivata',
        '2fa.failed' => 'Codice 2FA errato',
        '2fa.recovery_used' => 'Usato un codice di recupero 2FA',
        '2fa.recovery_regenerated' => 'Nuovi codici di recupero 2FA',
        'content.updated' => 'Bozza modificata',
        'content.published' => 'Contenuto pubblicato',
        'content.discarded' => 'Bozza scartata',
        'content.restored' => 'Versione precedente ripristinata come bozza',
        'content.unpublished' => 'Pagina tolta dal sito',
        'content.created' => 'Pagina creata',
        'content.deleted' => 'Pagina eliminata',
        'media.uploaded' => 'Immagine caricata',
        'media.updated' => 'Immagine modificata',
        'media.deleted' => 'Immagine eliminata',
        'client.created' => 'Cliente creato',
        'client.updated' => 'Dati cliente modificati',
        'client.deactivated' => 'Cliente disattivato',
        'client.activated' => 'Cliente riattivato',
        'client.password_reset' => 'Password temporanea generata',
        'client.reset_link_sent' => 'Link per la password inviato',
        'client.exported' => 'Dati cliente esportati',
        'client.deleted' => 'Cliente eliminato',
        'client.self_export' => 'Il cliente ha scaricato i suoi dati',
        'plan.created' => 'Scheda creata',
        'plan.updated' => 'Scheda modificata (bozza)',
        'plan.published' => 'Scheda pubblicata',
        'plan.discarded' => 'Bozza della scheda scartata',
        'plan.restored' => 'Versione della scheda ripristinata come bozza',
        'plan.deleted' => 'Scheda eliminata',
        'plan.file_uploaded' => 'Allegato caricato',
        'membership.created' => 'Abbonamento creato',
        'membership.updated' => 'Abbonamento modificato',
        'membership.deleted' => 'Abbonamento eliminato',
        'membership.entry_added' => 'Entrata registrata',
        'membership.entry_removed' => 'Entrata tolta',
        'membership.entries_exported' => 'Elenco delle entrate scaricato',
        'message.deleted' => 'Messaggio dal sito eliminato',
        'admin.created' => 'Amministratore creato',
        'admin.deactivated' => 'Amministratore disattivato',
        'admin.activated' => 'Amministratore riattivato',
        'admin.password_reset' => 'Password temporanea di un amministratore generata',
        'admin.2fa_reset' => '2FA di un amministratore azzerata',
        'admin.unlocked' => 'Accesso di un amministratore sbloccato dal server',
    ];

    public static function label(string $event): string
    {
        return self::LABELS[$event] ?? $event;
    }
}
