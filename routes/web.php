<?php

use App\Domains\Integrations\Http\Controllers\GoogleCalendarController;
use App\Domains\Integrations\Http\Controllers\WebsiteWidgetController;
use App\Livewire\Admin\PlatformOverview;
use App\Livewire\Agents\CustomAgentBuilder;
use App\Livewire\Analytics\OutcomesAnalytics;
use App\Livewire\Appointments\AppointmentsManager;
use App\Livewire\Auth\ForgotPassword;
use App\Livewire\Auth\Login;
use App\Livewire\Auth\Register;
use App\Livewire\Auth\ResetPassword;
use App\Livewire\Dashboard;
use App\Livewire\Inbox\TeamInbox;
use App\Livewire\Integrations\CalendarIntegrations;
use App\Livewire\Integrations\IntegrationsHub;
use App\Livewire\KnowledgeHub\KnowledgeManager;
use App\Livewire\Marketplace\AgentDetail;
use App\Livewire\Marketplace\Catalogue;
use App\Livewire\Marketplace\InstalledAgentsDashboard;
use App\Livewire\Marketplace\OnboardingWizard;
use App\Livewire\Profile\UserProfile;
use App\Livewire\Team\TeamManager;
use App\Livewire\Templates\MessageTemplatesManager;
use App\Livewire\WhatsApp\AccountsManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', function (): RedirectResponse {
    if (Auth::check()) {
        return Auth::user()?->isSuperAdmin()
            ? redirect()->route('admin.overview')
            : redirect()->route('dashboard');
    }

    return redirect()->route('login');
});

Route::get('/widget/{slug}.js', [WebsiteWidgetController::class, 'script'])
    ->where('slug', '[a-zA-Z0-9\-_]+')
    ->name('widget.whatsapp.js');

Route::middleware('guest')->group(function (): void {
    Route::get('/login', Login::class)->name('login');
    Route::get('/register', Register::class)->name('register');
    Route::get('/forgot-password', ForgotPassword::class)->name('password.request');
    Route::get('/reset-password/{token}', ResetPassword::class)->name('password.reset');
});

Route::middleware('auth')->group(function (): void {
    Route::get('/dashboard', Dashboard::class)->name('dashboard');
    Route::get('/inbox', TeamInbox::class)->name('inbox.index');
    Route::get('/appointments', AppointmentsManager::class)->name('appointments.index');
    Route::get('/analytics', OutcomesAnalytics::class)->name('analytics.index');
    Route::get('/whatsapp', AccountsManager::class)->name('whatsapp.accounts');
    Route::get('/calendar-sync', CalendarIntegrations::class)->name('calendar.index');
    Route::get('/profile', UserProfile::class)->name('profile.index');
    Route::get('/settings', fn (): RedirectResponse => redirect()->route('profile.index'))->name('settings.index');
    Route::get('/integrations/google-calendar/connect', [GoogleCalendarController::class, 'redirect'])->name('integrations.google.connect');
    Route::get('/integrations/google-calendar/callback', [GoogleCalendarController::class, 'callback'])->name('integrations.google.callback');

    Route::post('/workspace/switch', function (Request $request): RedirectResponse {
        $businessId = (int) $request->input('business_id');
        $user = Auth::user();

        if ($user !== null && $user->businesses()->whereKey($businessId)->exists()) {
            session(['current_business_id' => $businessId]);
        }

        return redirect()->route('dashboard');
    })->name('workspace.switch');

    Route::get('/marketplace', Catalogue::class)->name('marketplace.index');
    Route::get('/marketplace/{slug}', AgentDetail::class)->name('marketplace.show');
    Route::get('/agents', InstalledAgentsDashboard::class)->name('agents.index');
    Route::get('/agents/custom/{installedAgent?}', CustomAgentBuilder::class)->name('agents.custom');
    Route::get('/agents/{installedAgent}/onboarding', OnboardingWizard::class)->name('agents.onboarding');
    Route::get('/knowledge', KnowledgeManager::class)->name('knowledge.index');
    Route::get('/templates', MessageTemplatesManager::class)->name('templates.index');

    Route::get('/integrations', IntegrationsHub::class)->name('integrations.index');
    Route::get('/team', TeamManager::class)->name('team.index');

    Route::middleware('super_admin')->prefix('admin')->group(function (): void {
        Route::get('/', PlatformOverview::class)->name('admin.overview');
    });

    Route::post('/logout', function (Request $request): RedirectResponse {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    })->name('logout');
});
