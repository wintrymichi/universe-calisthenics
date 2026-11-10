<?php

namespace App\Http\Controllers\Admin;

use App\Content\ContentRepository;
use App\Content\Documents;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\ContactMessage;
use App\Models\ContentEntry;
use App\Models\User;
use App\Models\WorkoutPlan;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(): View
    {
        $plans = ContentEntry::where('key', Documents::PLANS)->first()?->working()['items'] ?? [];
        $schedule = ContentEntry::where('key', Documents::SCHEDULE)->first()?->working() ?? [];

        return view('admin.dashboard', [
            'drafts' => ContentEntry::whereNotNull('draft')->with('draftAuthor')->orderByDesc('draft_updated_at')->get(),
            'planDrafts' => WorkoutPlan::whereNotNull('draft')->with(['client', 'draftAuthor'])->orderByDesc('draft_updated_at')->limit(10)->get(),
            'plansToVerify' => count(array_filter($plans, fn ($plan) => $plan['da_verificare'] ?? false)),
            'scheduleToVerify' => (bool) ($schedule['da_verificare'] ?? false),
            'activeClients' => User::clients()->where('is_active', true)->count(),
            'publishedPlans' => WorkoutPlan::published()->count(),
            'unreadMessages' => ContactMessage::unread()->count(),
            'recent' => AuditLog::with('user')->orderByDesc('id')->limit(12)->get(),
        ]);
    }
}
