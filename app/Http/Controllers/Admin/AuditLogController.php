<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Registro di accessi e azioni: chi ha fatto cosa e quando.
 */
class AuditLogController extends Controller
{
    public const GROUPS = [
        'accessi' => ['label' => 'Accessi e password', 'patterns' => ['login.%', 'logout', 'session.%', 'password.%', '2fa.%']],
        'contenuti' => ['label' => 'Sito e immagini', 'patterns' => ['content.%', 'media.%']],
        'clienti' => ['label' => 'Clienti, schede e abbonamenti', 'patterns' => ['client.%', 'plan.%', 'membership.%']],
        'amministratori' => ['label' => 'Amministratori', 'patterns' => ['admin.%']],
    ];

    public function __invoke(Request $request): View
    {
        $group = array_key_exists((string) $request->query('tipo'), self::GROUPS) ? (string) $request->query('tipo') : null;
        $userId = is_string($request->query('utente')) ? $request->query('utente') : null;

        $logs = AuditLog::with('user')
            ->when($group, fn ($query) => $query->where(function ($query) use ($group) {
                foreach (self::GROUPS[$group]['patterns'] as $pattern) {
                    $query->orWhere('event', 'like', $pattern);
                }
            }))
            ->when($userId, fn ($query) => $query->where('user_id', $userId))
            ->orderByDesc('id')
            ->paginate(50)
            ->withQueryString();

        return view('admin.audit.index', [
            'logs' => $logs,
            'groups' => self::GROUPS,
            'group' => $group,
            'userId' => $userId,
            'admins' => User::admins()->orderBy('first_name')->get(['id', 'first_name', 'last_name']),
        ]);
    }
}
