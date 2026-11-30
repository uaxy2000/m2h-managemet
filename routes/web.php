<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\LeadController;
use App\Http\Controllers\LeadProgramController;
use App\Http\Controllers\LeadTagController;
use App\Http\Controllers\NoteController;
use App\Http\Controllers\Settings\CompanyController;
use App\Http\Controllers\Settings\MetaPageController;
use App\Http\Controllers\Settings\PipelineController;
use App\Http\Controllers\Settings\UserController;
use App\Http\Controllers\Settings\ProgramController;
use App\Http\Controllers\Settings\ProgramPricingController;
use App\Http\Controllers\Settings\StageController;
use App\Http\Controllers\Settings\SubStageController;
use App\Http\Controllers\Settings\CustomFieldController;
use App\Http\Controllers\Settings\TagController;
use App\Http\Controllers\Settings\TagGroupController;
use App\Http\Controllers\Settings\WaTemplateController;
use App\Http\Controllers\TaskController;
use App\Http\Controllers\InboxController;
use App\Http\Controllers\WhatsAppController;
use App\Http\Controllers\BoardController;
use App\Http\Controllers\BoardCardController;
use App\Http\Controllers\CardNoteController;
use App\Http\Controllers\LeadMergeController;
use App\Http\Controllers\CardTaskController;
use App\Http\Controllers\UnifiedTaskController;
use App\Http\Controllers\TodoListController;
use App\Http\Controllers\TodoListItemController;
use App\Http\Controllers\DailyReportController;
use App\Http\Controllers\MetaAdsController;
use App\Http\Controllers\MetaBillingController;
use App\Http\Controllers\ReportsController;
use App\Http\Controllers\PaymentsController;
use App\Http\Controllers\FinanceController;
use App\Http\Controllers\FinanceDocumentController;
use App\Http\Controllers\FinanceAccountController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\IncomeController;
use App\Http\Controllers\AccountTransferController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\AutomationController;
use App\Http\Controllers\MeetingController;
use App\Http\Controllers\GoogleCalendarController;
use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;

// ─── DB Backup (token-protected, no auth session required) ───────────────────
Route::get('/system/db-backup', function () {
    $token = request('token', '');
    $configured = config('services.backup.token', '');

    if (!$token || !$configured || !hash_equals($configured, $token)) {
        abort(403, 'Forbidden');
    }

    ini_set('memory_limit', '512M');
    set_time_limit(300);

    try {
        Artisan::call('db:backup');
        $output = Artisan::output();
        return response("OK\n\n" . $output, 200)->header('Content-Type', 'text/plain');
    } catch (\Throwable $e) {
        Log::error('DB backup failed via URL', ['error' => $e->getMessage()]);
        return response("ERROR: " . $e->getMessage(), 500)->header('Content-Type', 'text/plain');
    }
})->middleware('throttle:3,60');

// Meta webhook routes are registered in bootstrap/app.php with no middleware

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [LoginController::class, 'login']);
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'logout'])->name('logout');
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/inbox', [InboxController::class, 'index'])->name('inbox');
    Route::get('/tasks', [UnifiedTaskController::class, 'index'])->name('tasks.index');

    // Profile
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');

    // Google Calendar OAuth
    Route::get('/auth/google/calendar', [GoogleCalendarController::class, 'redirect'])->name('google.calendar.redirect');
    Route::get('/auth/google/calendar/callback', [GoogleCalendarController::class, 'callback'])->name('google.calendar.callback');
    Route::post('/auth/google/calendar/disconnect', [GoogleCalendarController::class, 'disconnect'])->name('google.calendar.disconnect');

    // Meetings
    Route::resource('meetings', MeetingController::class);
    Route::post('/meetings/check-conflicts', [MeetingController::class, 'checkConflicts'])->name('meetings.check-conflicts');
    Route::get('/api/meeting-participant-search', [MeetingController::class, 'participantSearch'])->name('meetings.participant-search');

    // Service-provider consultant calendars (who to book per program) + recording a booking on a lead
    Route::get('/consultant-calendars', [\App\Http\Controllers\SpMeetingController::class, 'directory'])->name('consultant-calendars');
    Route::post('/leads/{lead}/sp-meetings', [\App\Http\Controllers\SpMeetingController::class, 'store'])->name('leads.sp-meetings.store');

    // Notifications
    Route::get('/api/notifications/poll', [NotificationController::class, 'poll'])->name('notifications.poll');
    Route::post('/api/notifications/{notification}/read', [NotificationController::class, 'markRead'])->name('notifications.read');
    Route::post('/api/notifications/read-all', [NotificationController::class, 'markAllRead'])->name('notifications.read-all');

    // News (IMI Daily headlines) — internal users only, admin actions checked in the controller
    Route::get('/news', [\App\Http\Controllers\NewsController::class, 'index'])->name('news.index');
    Route::post('/news/refresh', [\App\Http\Controllers\NewsController::class, 'refresh'])->name('news.refresh');
    Route::get('/news/{article}/open', [\App\Http\Controllers\NewsController::class, 'open'])->name('news.open');
    Route::post('/news/{article}/read', [\App\Http\Controllers\NewsController::class, 'markRead'])->name('news.read');
    Route::post('/news/{article}/must-read', [\App\Http\Controllers\NewsController::class, 'toggleMustRead'])->name('news.must-read');
    Route::post('/news/{article}/tags', [\App\Http\Controllers\NewsController::class, 'updateTags'])->name('news.tags');
    Route::get('/news/{article}/report', [\App\Http\Controllers\NewsController::class, 'report'])->name('news.report');

    // ToDo Lists
    Route::resource('todo-lists', TodoListController::class)->except(['edit']);
    Route::post('todo-lists/{todoList}/items', [TodoListItemController::class, 'store'])->name('todo-lists.items.store');
    Route::put('todo-lists/{todoList}/items/{item}', [TodoListItemController::class, 'update'])->name('todo-lists.items.update');
    Route::post('todo-lists/{todoList}/items/{item}/toggle', [TodoListItemController::class, 'toggle'])->name('todo-lists.items.toggle');
    Route::delete('todo-lists/{todoList}/items/{item}', [TodoListItemController::class, 'destroy'])->name('todo-lists.items.destroy');

    Route::get('cost-calculator', [\App\Http\Controllers\CostCalculatorController::class, 'index'])->name('cost-calculator.index');
    Route::get('cost-calculator/{program}', [\App\Http\Controllers\CostCalculatorController::class, 'show'])->name('cost-calculator.show');

    // Reports
    Route::get('reports', [ReportsController::class, 'index'])->name('reports.index');
    Route::get('performance', [ReportsController::class, 'performance'])->name('performance.index');
    Route::get('performance/registered-leads/{userId}', [ReportsController::class, 'registeredLeads'])->name('performance.registered-leads');
    Route::get('reports/daily', [DailyReportController::class, 'index'])->name('reports.daily');
    Route::get('reports/emails', [\App\Http\Controllers\EmailReportController::class, 'index'])->name('reports.emails');
    Route::get('reports/meeting-imports', [\App\Http\Controllers\Reports\MeetingImportController::class, 'index'])->name('reports.meeting-imports');
    Route::get('reports/meeting-imports/more', [\App\Http\Controllers\Reports\MeetingImportController::class, 'more'])->name('reports.meeting-imports.more');
    Route::get('reports/meta-ads', [MetaAdsController::class, 'index'])->name('reports.meta-ads');
    Route::post('reports/meta-ads/sync', [MetaAdsController::class, 'sync'])->name('reports.meta-ads.sync');
    Route::post('reports/meta-ads/sync-day', [MetaAdsController::class, 'syncDay'])->name('reports.meta-ads.sync-day');
    Route::get('reports/meta-ads/missing-days', [MetaAdsController::class, 'missingDays'])->name('reports.meta-ads.missing-days');
    Route::get('reports/meta-ads/preview/{adId}', [MetaAdsController::class, 'preview'])->name('reports.meta-ads.preview');

    // Finance
    Route::get('finance', [FinanceController::class, 'index'])->name('finance.index');
    Route::get('finance/accounts', [FinanceAccountController::class, 'index'])->name('finance.accounts.index');
    Route::get('finance/categories', [FinanceAccountController::class, 'categoriesIndex'])->name('finance.categories.index');
    Route::post('finance/accounts', [FinanceAccountController::class, 'store'])->name('finance.accounts.store');
    Route::put('finance/accounts/{account}', [FinanceAccountController::class, 'update'])->name('finance.accounts.update');
    Route::delete('finance/accounts/{account}', [FinanceAccountController::class, 'destroy'])->name('finance.accounts.destroy');
    Route::get('finance/accounts/{account}', [FinanceAccountController::class, 'show'])->name('finance.accounts.show');
    Route::post('finance/groups', [FinanceAccountController::class, 'storeGroup'])->name('finance.groups.store');
    Route::delete('finance/groups/{group}', [FinanceAccountController::class, 'destroyGroup'])->name('finance.groups.destroy');
    Route::post('finance/categories', [FinanceAccountController::class, 'storeCategory'])->name('finance.categories.store');
    Route::delete('finance/categories/{category}', [FinanceAccountController::class, 'destroyCategory'])->name('finance.categories.destroy');
    Route::get('finance/my-account', [FinanceController::class, 'myAccount'])->name('finance.my-account');
    Route::get('finance/meta-billing', [MetaBillingController::class, 'index'])->name('finance.meta-billing');
    Route::post('finance/meta-billing/import', [MetaBillingController::class, 'import'])->name('finance.meta-billing.import');
    Route::get('finance/document/{type}/{id}', [FinanceDocumentController::class, 'show'])->name('finance.document');
    Route::get('finance/expenses', [ExpenseController::class, 'index'])->name('finance.expenses.index');
    Route::post('finance/expenses', [ExpenseController::class, 'store'])->name('finance.expenses.store');
    Route::post('finance/expenses/{expense}/approve', [ExpenseController::class, 'approve'])->name('finance.expenses.approve');
    Route::post('finance/expenses/{expense}/reject', [ExpenseController::class, 'reject'])->name('finance.expenses.reject');
    Route::delete('finance/expenses/{expense}', [ExpenseController::class, 'destroy'])->name('finance.expenses.destroy');
    Route::get('finance/incomes', [IncomeController::class, 'index'])->name('finance.incomes.index');
    Route::post('finance/incomes', [IncomeController::class, 'store'])->name('finance.incomes.store');
    Route::delete('finance/incomes/{income}', [IncomeController::class, 'destroy'])->name('finance.incomes.destroy');
    Route::get('finance/transfers', [AccountTransferController::class, 'index'])->name('finance.transfers.index');
    Route::post('finance/transfers', [AccountTransferController::class, 'store'])->name('finance.transfers.store');
    Route::delete('finance/transfers/{transfer}', [AccountTransferController::class, 'destroy'])->name('finance.transfers.destroy');

    // Payments
    Route::get('payments', [PaymentsController::class, 'index'])->name('payments.index');
    Route::post('payments', [PaymentsController::class, 'store'])->name('payments.store');
    Route::delete('payments/{payment}', [PaymentsController::class, 'destroy'])->name('payments.destroy');

    Route::get('/', fn () => redirect()->route('dashboard'));

    // Boards
    Route::resource('boards', BoardController::class);
    Route::post('boards/{board}/mark-read', [BoardController::class, 'markRead'])->name('boards.mark-read');
    Route::post('boards/{board}/cards', [BoardCardController::class, 'store'])->name('boards.cards.store');
    Route::put('boards/{board}/cards/{card}', [BoardCardController::class, 'update'])->name('boards.cards.update');
    Route::delete('boards/{board}/cards/{card}', [BoardCardController::class, 'destroy'])->name('boards.cards.destroy');
    Route::post('boards/{board}/cards/{card}/notes', [CardNoteController::class, 'store'])->name('boards.cards.notes.store');
    Route::delete('boards/{board}/cards/{card}/notes/{note}', [CardNoteController::class, 'destroy'])->name('boards.cards.notes.destroy');
    Route::post('boards/{board}/cards/{card}/links', [\App\Http\Controllers\CardLinkController::class, 'store'])->name('boards.cards.links.store');
    Route::post('boards/{board}/cards/{card}/links/{link}/recording', [\App\Http\Controllers\CardLinkController::class, 'toggleRecording'])->name('boards.cards.links.recording');
    Route::delete('boards/{board}/cards/{card}/links/{link}', [\App\Http\Controllers\CardLinkController::class, 'destroy'])->name('boards.cards.links.destroy');
    Route::post('boards/{board}/cards/{card}/tasks', [CardTaskController::class, 'store'])->name('boards.cards.tasks.store');
    Route::post('boards/{board}/cards/{card}/tasks/{task}/toggle', [CardTaskController::class, 'toggle'])->name('boards.cards.tasks.toggle');
    Route::delete('boards/{board}/cards/{card}/tasks/{task}', [CardTaskController::class, 'destroy'])->name('boards.cards.tasks.destroy');

    // Leads
    Route::post('leads/{lead}/move', [LeadController::class, 'move'])->name('leads.move');
    Route::put('leads/{lead}/collaborators', [\App\Http\Controllers\LeadCollaboratorController::class, 'update'])->name('leads.collaborators.update');
    Route::get('kanban-cards/{stage}', [LeadController::class, 'kanbanCards'])->name('leads.kanban-cards');
    Route::resource('leads', LeadController::class);

    // Notes (nested under lead)
    Route::post('leads/{lead}/notes', [NoteController::class, 'store'])->name('leads.notes.store');
    Route::delete('leads/{lead}/notes/{note}', [NoteController::class, 'destroy'])->name('leads.notes.destroy');
    Route::put('leads/{lead}/notes/{note}', [NoteController::class, 'update'])->name('leads.notes.update');

    // Tasks (nested under lead)
    Route::post('leads/{lead}/tasks', [TaskController::class, 'store'])->name('leads.tasks.store');
    Route::post('leads/{lead}/tasks/{task}/toggle', [TaskController::class, 'toggle'])->name('leads.tasks.toggle');
    Route::delete('leads/{lead}/tasks/{task}', [TaskController::class, 'destroy'])->name('leads.tasks.destroy');

    // WhatsApp
    Route::post('leads/{lead}/whatsapp/send', [WhatsAppController::class, 'send'])->name('leads.whatsapp.send');
    Route::post('leads/{lead}/whatsapp/send-template', [WhatsAppController::class, 'sendTemplate'])->name('leads.whatsapp.send-template');

    // Email
    Route::post('leads/{lead}/email/send', [\App\Http\Controllers\LeadEmailController::class, 'send'])->name('leads.email.send');
    Route::get('leads/{lead}/email/templates', [\App\Http\Controllers\LeadEmailController::class, 'templates'])->name('leads.email.templates');

    // Tags (nested under lead)
    Route::post('leads/{lead}/tags/{tag}/toggle', [LeadTagController::class, 'toggle'])->name('leads.tags.toggle');
    Route::put('leads/{lead}/tags', [LeadTagController::class, 'sync'])->name('leads.tags.sync');

    // Lead assignment actions
    Route::patch('leads/{lead}/assign-user', [LeadController::class, 'assignUser'])->name('leads.assign-user');
    Route::patch('leads/{lead}/assign-company', [LeadController::class, 'assignCompany'])->name('leads.assign-company');

    // Lead custom field values
    Route::patch('leads/{lead}/custom-values', [LeadController::class, 'updateCustomValues'])->name('leads.custom-values.update');

    // Programs (nested under lead)
    Route::post('leads/{lead}/clear-duplicate', [LeadController::class, 'clearDuplicateFlag'])->name('leads.clear-duplicate');
    Route::post('leads/{lead}/merge', [LeadMergeController::class, 'merge'])->name('leads.merge');
    Route::delete('leads/{lead}/status-history/{entry}', [\App\Http\Controllers\LeadStatusHistoryController::class, 'destroy'])->name('leads.status-history.destroy');

    Route::post('leads/{lead}/programs', [LeadProgramController::class, 'store'])->name('leads.programs.store');
    Route::post('leads/{lead}/programs/{leadProgram}/primary', [LeadProgramController::class, 'setPrimary'])->name('leads.programs.primary');
    Route::delete('leads/{lead}/programs/{leadProgram}', [LeadProgramController::class, 'destroy'])->name('leads.programs.destroy');

    // Automations (admin only)
    Route::middleware('role:super_admin,admin')->group(function () {
        Route::resource('automations', AutomationController::class);
        Route::post('automations/{automation}/toggle', [AutomationController::class, 'toggleActive'])->name('automations.toggle');
        Route::post('automations/{automation}/duplicate', [AutomationController::class, 'duplicate'])->name('automations.duplicate');
        Route::get('automations/{automation}/preview', [AutomationController::class, 'preview'])->name('automations.preview');
        Route::post('automations/{automation}/run', [AutomationController::class, 'run'])->name('automations.run');
    });

    Route::middleware('role:super_admin,admin')
        ->prefix('settings')
        ->name('settings.')
        ->group(function () {

            Route::get('permissions', fn () => view('settings.permissions'))->name('permissions');

            // Pipelines
            Route::get('pipelines', [PipelineController::class, 'index'])->name('pipelines.index');
            Route::get('pipelines/create', [PipelineController::class, 'create'])->name('pipelines.create');
            Route::post('pipelines', [PipelineController::class, 'store'])->name('pipelines.store');
            Route::post('pipelines/sort', [PipelineController::class, 'sort'])->name('pipelines.sort');
            Route::get('pipelines/{pipeline}/edit', [PipelineController::class, 'edit'])->name('pipelines.edit');
            Route::put('pipelines/{pipeline}', [PipelineController::class, 'update'])->name('pipelines.update');
            Route::delete('pipelines/{pipeline}', [PipelineController::class, 'destroy'])->name('pipelines.destroy');

            // Stages (nested under pipeline)
            Route::post('pipelines/{pipeline}/stages/sort', [StageController::class, 'sort'])->name('stages.sort');
            Route::post('pipelines/{pipeline}/stages', [StageController::class, 'store'])->name('stages.store');
            Route::put('pipelines/{pipeline}/stages/{stage}', [StageController::class, 'update'])->name('stages.update');
            Route::delete('pipelines/{pipeline}/stages/{stage}', [StageController::class, 'destroy'])->name('stages.destroy');

            // Sub-stages (nested under stage)
            Route::post('stages/{stage}/sub-stages/sort', [SubStageController::class, 'sort'])->name('sub-stages.sort');
            Route::post('stages/{stage}/sub-stages', [SubStageController::class, 'store'])->name('sub-stages.store');
            Route::put('stages/{stage}/sub-stages/{subStage}', [SubStageController::class, 'update'])->name('sub-stages.update');
            Route::delete('stages/{stage}/sub-stages/{subStage}', [SubStageController::class, 'destroy'])->name('sub-stages.destroy');

            // Tags
            Route::get('tags', [TagController::class, 'index'])->name('tags.index');
            Route::get('tags/create', [TagController::class, 'create'])->name('tags.create');
            Route::post('tags', [TagController::class, 'store'])->name('tags.store');
            Route::get('tags/{tag}/edit', [TagController::class, 'edit'])->name('tags.edit');
            Route::put('tags/{tag}', [TagController::class, 'update'])->name('tags.update');
            Route::delete('tags/{tag}', [TagController::class, 'destroy'])->name('tags.destroy');

            // Tag Groups
            Route::post('tag-groups', [TagGroupController::class, 'store'])->name('tag-groups.store');
            Route::put('tag-groups/{tagGroup}', [TagGroupController::class, 'update'])->name('tag-groups.update');
            Route::delete('tag-groups/{tagGroup}', [TagGroupController::class, 'destroy'])->name('tag-groups.destroy');

            // Programs
            Route::get('programs', [ProgramController::class, 'index'])->name('programs.index');
            Route::get('programs/pricing-overview', [ProgramController::class, 'pricingOverview'])->name('programs.pricing-overview');
            Route::get('programs/create', [ProgramController::class, 'create'])->name('programs.create');
            Route::post('programs', [ProgramController::class, 'store'])->name('programs.store');
            Route::get('programs/{program}/edit', [ProgramController::class, 'edit'])->name('programs.edit');
            Route::put('programs/{program}', [ProgramController::class, 'update'])->name('programs.update');
            Route::delete('programs/{program}', [ProgramController::class, 'destroy'])->name('programs.destroy');
            Route::post('programs/{program}/pricing', [ProgramPricingController::class, 'store'])->name('programs.pricing.store');
            Route::delete('programs/{program}/pricing/{pricing}', [ProgramPricingController::class, 'destroy'])->name('programs.pricing.destroy');

            // Service-provider consultants (booking pages + program routing)
            Route::get('sp-consultants', [\App\Http\Controllers\Settings\SpConsultantController::class, 'index'])->name('sp-consultants.index');
            Route::post('sp-consultants', [\App\Http\Controllers\Settings\SpConsultantController::class, 'store'])->name('sp-consultants.store');
            Route::put('sp-consultants/routing', [\App\Http\Controllers\Settings\SpConsultantController::class, 'saveRouting'])->name('sp-consultants.routing');
            Route::put('sp-consultants/{spConsultant}', [\App\Http\Controllers\Settings\SpConsultantController::class, 'update'])->name('sp-consultants.update');
            Route::post('sp-consultants/{spConsultant}/refresh-availability', [\App\Http\Controllers\Settings\SpConsultantController::class, 'refreshAvailability'])->name('sp-consultants.refresh-availability');
            Route::delete('sp-consultants/{spConsultant}', [\App\Http\Controllers\Settings\SpConsultantController::class, 'destroy'])->name('sp-consultants.destroy');

            // Companies
            Route::get('companies', [CompanyController::class, 'index'])->name('companies.index');
            Route::get('companies/create', [CompanyController::class, 'create'])->name('companies.create');
            Route::post('companies', [CompanyController::class, 'store'])->name('companies.store');
            Route::get('companies/{company}/edit', [CompanyController::class, 'edit'])->name('companies.edit');
            Route::put('companies/{company}', [CompanyController::class, 'update'])->name('companies.update');
            Route::delete('companies/{company}', [CompanyController::class, 'destroy'])->name('companies.destroy');

            // Users
            Route::get('users', [UserController::class, 'index'])->name('users.index');
            Route::get('users/create', [UserController::class, 'create'])->name('users.create');
            Route::post('users', [UserController::class, 'store'])->name('users.store');
            Route::get('users/{user}/edit', [UserController::class, 'edit'])->name('users.edit');
            Route::put('users/{user}', [UserController::class, 'update'])->name('users.update');
            Route::delete('users/{user}', [UserController::class, 'destroy'])->name('users.destroy');

            // Custom Fields
            Route::get('custom-fields', [CustomFieldController::class, 'index'])->name('custom-fields.index');
            Route::post('custom-fields', [CustomFieldController::class, 'store'])->name('custom-fields.store');
            Route::put('custom-fields/{customField}', [CustomFieldController::class, 'update'])->name('custom-fields.update');
            Route::delete('custom-fields/{customField}', [CustomFieldController::class, 'destroy'])->name('custom-fields.destroy');
            Route::post('custom-fields/{customField}/options', [CustomFieldController::class, 'storeOption'])->name('custom-fields.options.store');
            Route::put('custom-fields/{customField}/options/{option}', [CustomFieldController::class, 'updateOption'])->name('custom-fields.options.update');
            Route::delete('custom-fields/{customField}/options/{option}', [CustomFieldController::class, 'destroyOption'])->name('custom-fields.options.destroy');
            Route::post('custom-fields/{customField}/mappings', [CustomFieldController::class, 'storeMapping'])->name('custom-fields.mappings.store');
            Route::delete('custom-fields/mappings/{mapping}', [CustomFieldController::class, 'destroyMapping'])->name('custom-fields.mappings.destroy');

            // WhatsApp Templates
            Route::get('wa-templates', [WaTemplateController::class, 'index'])->name('wa-templates.index');
            Route::post('wa-templates/sync', [WaTemplateController::class, 'sync'])->name('wa-templates.sync');
            Route::put('wa-templates/{waTemplate}', [WaTemplateController::class, 'update'])->name('wa-templates.update');

            // Email Settings
            Route::get('email', [\App\Http\Controllers\Settings\EmailSettingController::class, 'index'])->name('email.index');
            Route::put('email', [\App\Http\Controllers\Settings\EmailSettingController::class, 'update'])->name('email.update');
            Route::post('email/test', [\App\Http\Controllers\Settings\EmailSettingController::class, 'test'])->name('email.test');

            // Email Templates
            Route::get('email-templates', [\App\Http\Controllers\Settings\EmailTemplateController::class, 'index'])->name('email-templates.index');
            Route::post('email-templates', [\App\Http\Controllers\Settings\EmailTemplateController::class, 'store'])->name('email-templates.store');
            Route::put('email-templates/{emailTemplate}', [\App\Http\Controllers\Settings\EmailTemplateController::class, 'update'])->name('email-templates.update');
            Route::delete('email-templates/{emailTemplate}', [\App\Http\Controllers\Settings\EmailTemplateController::class, 'destroy'])->name('email-templates.destroy');
            Route::delete('email-template-files/{emailTemplateFile}', [\App\Http\Controllers\Settings\EmailTemplateController::class, 'destroyFile'])->name('email-template-files.destroy');
            Route::get('email-template-files/{emailTemplateFile}/download', [\App\Http\Controllers\Settings\EmailTemplateController::class, 'downloadFile'])->name('email-template-files.download');

            // Email IMAP Sync
            Route::get('email-imap', [\App\Http\Controllers\Settings\ImapSettingController::class, 'index'])->name('email-imap.index');
            Route::put('email-imap', [\App\Http\Controllers\Settings\ImapSettingController::class, 'update'])->name('email-imap.update');
            Route::post('email-imap/regenerate-token', [\App\Http\Controllers\Settings\ImapSettingController::class, 'regenerateToken'])->name('email-imap.regenerate-token');
            Route::put('email-imap/users/{user}', [\App\Http\Controllers\Settings\ImapSettingController::class, 'updateUser'])->name('email-imap.update-user');
            Route::post('email-imap/sync-now', [\App\Http\Controllers\Settings\ImapSettingController::class, 'syncNow'])->name('email-imap.sync-now');
            Route::post('email-imap/reset-sync-date', [\App\Http\Controllers\Settings\ImapSettingController::class, 'resetSyncDate'])->name('email-imap.reset-sync-date');

            // Meeting Rooms
            Route::get('meeting-rooms', [\App\Http\Controllers\Settings\MeetingRoomController::class, 'index'])->name('meeting-rooms.index');
            Route::post('meeting-rooms', [\App\Http\Controllers\Settings\MeetingRoomController::class, 'store'])->name('meeting-rooms.store');
            Route::put('meeting-rooms/{meetingRoom}', [\App\Http\Controllers\Settings\MeetingRoomController::class, 'update'])->name('meeting-rooms.update');
            Route::delete('meeting-rooms/{meetingRoom}', [\App\Http\Controllers\Settings\MeetingRoomController::class, 'destroy'])->name('meeting-rooms.destroy');

            // Meta Integration
            Route::get('meta', [MetaPageController::class, 'index'])->name('meta.index');
            Route::post('meta/pages', [MetaPageController::class, 'store'])->name('meta.pages.store');
            Route::put('meta/pages/{metaPage}', [MetaPageController::class, 'update'])->name('meta.pages.update');
            Route::delete('meta/pages/{metaPage}', [MetaPageController::class, 'destroy'])->name('meta.pages.destroy');
            Route::post('meta/pages/{metaPage}/subscribe', [MetaPageController::class, 'subscribe'])->name('meta.pages.subscribe');
            Route::post('meta/pages/{metaPage}/mappings', [MetaPageController::class, 'storeMapping'])->name('meta.mappings.store');
            Route::delete('meta/pages/{metaPage}/mappings/{mapping}', [MetaPageController::class, 'destroyMapping'])->name('meta.mappings.destroy');
        });
});
