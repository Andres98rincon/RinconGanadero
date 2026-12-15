<?php

use App\Http\Controllers\AccountDataExportController;
use App\Http\Controllers\Admin\ActivityLogController;
use App\Http\Controllers\Admin\BackupController;
use App\Http\Controllers\Admin\BreedController;
use App\Http\Controllers\Admin\PermissionController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\SpeciesController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\AnimalCatalogController;
use App\Http\Controllers\AnimalController;
use App\Http\Controllers\AnimalEventController;
use App\Http\Controllers\AnimalMovementController;
use App\Http\Controllers\AnimalValuationController;
use App\Http\Controllers\AssistantController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\CalendarController;
use App\Http\Controllers\CattlePriceController;
use App\Http\Controllers\CoverPhotoController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\FarmController;
use App\Http\Controllers\FarmLandmarkController;
use App\Http\Controllers\FarmMapController;
use App\Http\Controllers\FarmMapPaddockController;
use App\Http\Controllers\FinancialDashboardController;
use App\Http\Controllers\FinancialTransactionController;
use App\Http\Controllers\GeocodingController;
use App\Http\Controllers\GeospatialLookupController;
use App\Http\Controllers\GoogleAuthController;
use App\Http\Controllers\GoogleSignupController;
use App\Http\Controllers\HerdInsightController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\MedicationDoseController;
use App\Http\Controllers\MilkProductionController;
use App\Http\Controllers\MilkProductionRecordController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OfflineSyncController;
use App\Http\Controllers\PaddockController;
use App\Http\Controllers\Platform\AnnouncementController;
use App\Http\Controllers\Platform\CouponController;
use App\Http\Controllers\Platform\PaymentReviewController;
use App\Http\Controllers\Platform\PlanController;
use App\Http\Controllers\Platform\PlatformDashboardController;
use App\Http\Controllers\Platform\PlatformSettingsController;
use App\Http\Controllers\Platform\SubscriptionReportController;
use App\Http\Controllers\Platform\SupportTicketController;
use App\Http\Controllers\Platform\TenantController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReportsController;
use App\Http\Controllers\ReproductiveEventController;
use App\Http\Controllers\SupportController;
use App\Http\Controllers\TenantRegistrationController;
use App\Http\Controllers\TwoFactorAuthenticationController;
use App\Http\Controllers\VoiceCommandController;
use App\Http\Controllers\WeatherController;
use App\Http\Controllers\WeeklySummaryController;
use App\Http\Controllers\WeightController;
use App\Http\Controllers\WorkdayController;
use App\Http\Middleware\EnforceSubscription;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Models\Animal;
use App\Models\Farm;
use App\Models\Paddock;
use App\Models\User;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

Route::redirect('/', '/dashboard');

Route::view('terminos', 'legal.terms')->name('legal.terms');
Route::view('privacidad', 'legal.privacy')->name('legal.privacy');

Route::get('sitemap.xml', fn () => response()
    ->view('seo.sitemap', ['routes' => ['login', 'signup', 'legal.terms', 'legal.privacy']])
    ->header('Content-Type', 'application/xml'))->name('sitemap');
Route::get('robots.txt', fn () => response("User-agent: *\nDisallow:\n\nSitemap: ".route('sitemap')."\n")
    ->header('Content-Type', 'text/plain'))->name('robots');

Route::middleware(['guest', 'throttle:10,1'])->group(function (): void {
    Route::get('auth/google', [GoogleAuthController::class, 'redirect'])->name('google.redirect');
    Route::get('auth/google/callback', [GoogleAuthController::class, 'callback'])->name('google.callback');
    Route::get('crear-cuenta', [TenantRegistrationController::class, 'create'])->name('signup');
    Route::post('crear-cuenta', [TenantRegistrationController::class, 'store'])->name('signup.store');
    Route::get('crear-cuenta/google', [GoogleSignupController::class, 'create'])->name('signup.google');
    Route::get('invitacion/{user}', [InvitationController::class, 'show'])->name('invitations.show');
    Route::post('invitacion/{user}', [InvitationController::class, 'accept'])->name('invitations.accept');
    Route::post('crear-cuenta/google', [GoogleSignupController::class, 'store'])->name('signup.google.store');
});

Route::middleware(['auth', EnsureAccountIsActive::class, 'verified', EnforceSubscription::class])->group(function (): void {
    Route::prefix('mi-plan')->name('billing.')->group(function (): void {
        Route::get('/', [BillingController::class, 'index'])->middleware('can:billing.manage')->name('index');
        Route::post('cotizar', [BillingController::class, 'quote'])->middleware(['can:billing.manage', 'throttle:30,1'])->name('quote');
        Route::post('pagos', [BillingController::class, 'storePayment'])->middleware(['can:billing.manage', 'throttle:10,1'])->name('payments.store');
        Route::get('pagos/{payment}/comprobante', [BillingController::class, 'proof'])->middleware('can:billing.manage')->name('payments.proof');
        Route::get('facturas/{payment}', [BillingController::class, 'invoice'])->middleware('can:billing.manage')->name('invoices.show');
        Route::get('modulo/{module}', [BillingController::class, 'locked'])->name('locked');
    });

    Route::prefix('soporte')->name('support.')->middleware('can:support.use')->group(function (): void {
        Route::get('/', [SupportController::class, 'index'])->name('index');
        Route::get('nueva', [SupportController::class, 'create'])->name('create');
        Route::post('/', [SupportController::class, 'store'])->middleware('throttle:10,1')->name('store');
        Route::get('{ticket}', [SupportController::class, 'show'])->name('show');
        Route::post('{ticket}/responder', [SupportController::class, 'reply'])->middleware('throttle:20,1')->name('reply');
        Route::post('{ticket}/cerrar', [SupportController::class, 'close'])->name('close');
    });

    Route::prefix('plataforma')->name('platform.')->middleware('can:platform.manage')->group(function (): void {
        Route::get('/', [PlatformDashboardController::class, 'index'])->name('index');
        Route::get('clientes/nuevo', [TenantController::class, 'create'])->name('tenants.create');
        Route::post('clientes', [TenantController::class, 'store'])->name('tenants.store');
        Route::get('clientes/{tenant}', [TenantController::class, 'show'])->name('tenants.show');
        Route::put('clientes/{tenant}', [TenantController::class, 'update'])->name('tenants.update');
        Route::post('clientes/{tenant}/acciones', [TenantController::class, 'action'])->name('tenants.action');
        Route::get('avisos', [AnnouncementController::class, 'create'])->name('announcements.create');
        Route::post('avisos', [AnnouncementController::class, 'store'])->middleware('throttle:10,1')->name('announcements.store');
        Route::resource('planes', PlanController::class)->except(['show', 'destroy'])->parameters(['planes' => 'plan'])->names('plans');
        Route::resource('cupones', CouponController::class)->except(['show'])->parameters(['cupones' => 'coupon'])->names('coupons');
        Route::get('pagos', [PaymentReviewController::class, 'index'])->name('payments.index');
        Route::get('pagos/{payment}/comprobante', [PaymentReviewController::class, 'proof'])->name('payments.proof');
        Route::post('pagos/{payment}/aprobar', [PaymentReviewController::class, 'approve'])->name('payments.approve');
        Route::post('pagos/{payment}/rechazar', [PaymentReviewController::class, 'reject'])->name('payments.reject');
        Route::get('facturas/{payment}', [PaymentReviewController::class, 'invoice'])->name('invoices.show');
        Route::get('pqr', [SupportTicketController::class, 'index'])->name('support.index');
        Route::get('pqr/{ticket}', [SupportTicketController::class, 'show'])->name('support.show');
        Route::post('pqr/{ticket}/responder', [SupportTicketController::class, 'reply'])->name('support.reply');
        Route::post('pqr/{ticket}/cerrar', [SupportTicketController::class, 'close'])->name('support.close');
        Route::get('reportes', [SubscriptionReportController::class, 'index'])->name('reports.index');
        Route::get('reportes/exportar', [SubscriptionReportController::class, 'export'])->name('reports.export');
        Route::get('configuracion', [PlatformSettingsController::class, 'edit'])->name('settings.edit');
        Route::put('configuracion', [PlatformSettingsController::class, 'update'])->name('settings.update');
    });

    Route::post('locale', [LocaleController::class, 'update'])->name('locale.update');
    Route::get('profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password.update');
    Route::get('profile/mis-datos', AccountDataExportController::class)->middleware(['can:billing.manage', 'throttle:3,1'])->name('profile.data-export');
    Route::post('profile/dos-pasos', [TwoFactorAuthenticationController::class, 'store'])->middleware('throttle:10,1')->name('profile.two-factor.store');
    Route::post('profile/dos-pasos/confirmar', [TwoFactorAuthenticationController::class, 'confirm'])->middleware('throttle:6,1')->name('profile.two-factor.confirm');
    Route::post('profile/dos-pasos/codigos', [TwoFactorAuthenticationController::class, 'recoveryCodes'])->middleware('throttle:6,1')->name('profile.two-factor.recovery-codes');
    Route::delete('profile/dos-pasos', [TwoFactorAuthenticationController::class, 'destroy'])->middleware('throttle:6,1')->name('profile.two-factor.destroy');
    Route::get('admin/activity-log', [ActivityLogController::class, 'index'])
        ->middleware('can:activity-log.view')
        ->name('admin.activity-log.index');
    Route::get('admin/backups', [BackupController::class, 'index'])
        ->middleware('can:backups.manage')
        ->name('admin.backups.index');
    Route::post('admin/backups', [BackupController::class, 'store'])
        ->middleware('can:backups.manage')
        ->name('admin.backups.store');
    Route::get('admin/backups/{backupId}/download', [BackupController::class, 'download'])
        ->where('backupId', '[a-f0-9]{64}')
        ->middleware('can:backups.manage')
        ->name('admin.backups.download');

    Route::get('dashboard', [DashboardController::class, 'index'])
        ->middleware('can:dashboard.view')
        ->name('dashboard');
    Route::put('portada', [CoverPhotoController::class, 'update'])
        ->middleware(['can:farms.update', 'throttle:20,1'])
        ->name('cover-photo.update');
    Route::delete('portada', [CoverPhotoController::class, 'destroy'])
        ->middleware('can:farms.update')
        ->name('cover-photo.destroy');
    Route::get('voz', [VoiceCommandController::class, 'index'])->middleware('can:animals.view')->name('voice.index');
    Route::post('voz/interpretar', [VoiceCommandController::class, 'interpret'])->middleware(['can:animals.view', 'throttle:60,1'])->name('voice.interpret');
    Route::get('voz/lote', [VoiceCommandController::class, 'lotAnimals'])->middleware('can:weights.create')->name('voice.lot.animals');
    Route::post('voz/lote/linea', [VoiceCommandController::class, 'lotEntry'])->middleware(['can:weights.create', 'throttle:120,1'])->name('voice.lot.entry');
    Route::get('jornada', [WorkdayController::class, 'index'])->middleware('can:animals.view')->name('workday.index');
    Route::post('jornada', [WorkdayController::class, 'store'])->middleware('throttle:30,1')->name('workday.store');
    Route::get('alertas', [HerdInsightController::class, 'index'])
        ->middleware('can:animals.view')
        ->name('insights.index');
    Route::get('resumen-semanal', [WeeklySummaryController::class, 'show'])
        ->middleware('can:dashboard.view')
        ->name('weekly-summary.show');

    Route::get('calendar', [CalendarController::class, 'index'])
        ->middleware('can:animals.view')
        ->name('calendar.index');
    Route::post('calendar/reminders', [CalendarController::class, 'storeReminder'])
        ->middleware('can:animals.update')
        ->name('calendar.reminders.store');
    Route::view('instalar-app', 'install.guide')->name('install.guide');
    Route::get('notifications', [NotificationController::class, 'index'])->middleware('can:animals.view')->name('notifications.index');
    Route::put('notifications/preferences', [NotificationController::class, 'updatePreferences'])->middleware('can:animals.view')->name('notifications.preferences.update');
    Route::post('notifications/push-subscriptions', [NotificationController::class, 'subscribe'])->middleware('can:animals.view')->name('notifications.subscribe');
    Route::delete('notifications/push-subscriptions', [NotificationController::class, 'unsubscribe'])->middleware('can:animals.view')->name('notifications.unsubscribe');
    Route::post('assistant/ask', [AssistantController::class, 'ask'])->middleware('throttle:30,1')->name('assistant.ask');
    Route::get('offline/status', [OfflineSyncController::class, 'status'])->name('offline.status');
    Route::post('offline/sync', [OfflineSyncController::class, 'sync'])->middleware('throttle:30,1')->name('offline.sync');
    Route::get('offline/snapshot', [OfflineSyncController::class, 'snapshot'])->middleware(['can:animals.view', 'throttle:30,1'])->name('offline.snapshot');
    Route::view('offline', 'offline.app')->middleware('can:animals.view')->name('offline.app');
    Route::get('offline/operations', [OfflineSyncController::class, 'operations'])->name('offline.operations');
    Route::post('offline/operations/{operation}/resolve', [OfflineSyncController::class, 'resolve'])->whereUuid('operation')->name('offline.operations.resolve');

    Route::get('weather', [WeatherController::class, 'index'])
        ->middleware('can:farms.view')
        ->name('weather.index');
    Route::post('weather/readings', [WeatherController::class, 'storeReading'])
        ->middleware('can:farms.view')
        ->name('weather.readings.store');
    Route::get('geocoding/search', [GeocodingController::class, 'search'])
        ->middleware(['can:farms.view', 'throttle:20,1'])
        ->name('geocoding.search');
    Route::post('farms/{farm}/landmarks', [FarmLandmarkController::class, 'store'])
        ->middleware('can:manageMap,farm')
        ->name('farms.landmarks.store');
    Route::put('farms/{farm}/landmarks/{landmark}', [FarmLandmarkController::class, 'update'])
        ->middleware('can:manageMap,farm')
        ->scopeBindings()
        ->name('farms.landmarks.update');
    Route::delete('farms/{farm}/landmarks/{landmark}', [FarmLandmarkController::class, 'destroy'])
        ->middleware('can:manageMap,farm')
        ->scopeBindings()
        ->name('farms.landmarks.destroy');

    Route::get('farm-maps', [FarmMapController::class, 'index'])
        ->middleware('can:farm-maps.view')
        ->name('farm-maps.index');
    Route::prefix('farms/{farm}/map')->name('farms.map')->middleware('can:viewMap,farm')->group(function (): void {
        Route::get('/', [FarmMapController::class, 'show']);
        Route::get('report', [FarmMapController::class, 'report'])->name('.report');
        Route::get('export', [FarmMapController::class, 'export'])->name('.export');

        Route::middleware('throttle:geospatial')->group(function (): void {
            Route::get('cadastre', [GeospatialLookupController::class, 'cadastre'])->name('.cadastre');
            Route::get('cadastre/bounds', [GeospatialLookupController::class, 'cadastreInBounds'])->name('.cadastre.bounds');
            Route::post('terrain/profile', [GeospatialLookupController::class, 'terrainProfile'])->name('.terrain.profile');
            Route::get('terrain/grid', [GeospatialLookupController::class, 'terrainGrid'])->name('.terrain.grid');
            Route::get('soil', [GeospatialLookupController::class, 'soil'])->name('.soil');
            Route::get('hydrography', [GeospatialLookupController::class, 'openStreetMap'])->name('.hydrography');
        });

        Route::middleware('can:manageMap,farm')->group(function (): void {
            Route::put('boundary', [FarmMapController::class, 'updateBoundary'])->name('.boundary.update');
            Route::delete('boundary', [FarmMapController::class, 'destroyBoundary'])->name('.boundary.destroy');
            Route::post('paddocks', [FarmMapPaddockController::class, 'store'])->name('.paddocks.store');
            Route::put('paddocks/{paddock}', [FarmMapPaddockController::class, 'update'])->scopeBindings()->name('.paddocks.update');
            Route::delete('paddocks/{paddock}/boundary', [FarmMapPaddockController::class, 'destroyBoundary'])->scopeBindings()->name('.paddocks.boundary.destroy');
        });
    });

    Route::resource('farms', FarmController::class)
        ->middlewareFor(['index'], 'can:viewAny,'.Farm::class)
        ->middlewareFor(['show'], 'can:view,farm')
        ->middlewareFor(['create', 'store'], 'can:create,'.Farm::class)
        ->middlewareFor(['edit', 'update'], 'can:update,farm')
        ->middlewareFor(['destroy'], 'can:delete,farm');
    Route::get('farms/{farm}/paddock-options', [PaddockController::class, 'options'])
        ->middleware('can:viewAny,'.Paddock::class)
        ->name('farms.paddock-options');
    Route::resource('paddocks', PaddockController::class)
        ->except(['show'])
        ->middlewareFor(['index'], 'can:viewAny,'.Paddock::class)
        ->middlewareFor(['create', 'store'], 'can:create,'.Paddock::class)
        ->middlewareFor(['edit', 'update'], 'can:update,paddock')
        ->middlewareFor(['destroy'], 'can:delete,paddock');
    Route::post('animals/import', [AnimalController::class, 'import'])
        ->middleware(['can:animals.import', 'throttle:5,1'])
        ->name('animals.import');
    Route::get('animals/export/{format}', [AnimalController::class, 'export'])
        ->whereIn('format', ['xlsx', 'csv'])
        ->middleware('can:animals.export')
        ->name('animals.export');
    Route::get('animals/import-template', [AnimalController::class, 'template'])
        ->middleware('can:animals.import')
        ->name('animals.import-template');
    Route::get('animals/lookup', [AnimalController::class, 'lookup'])
        ->middleware('can:viewAny,'.Animal::class)
        ->name('animals.lookup');
    Route::get('animals/catalog', AnimalCatalogController::class)
        ->middleware('can:viewAny,'.Animal::class)
        ->name('animals.catalog');
    Route::get('animals/qr/{qrCode}', [AnimalController::class, 'resolveQr'])
        ->where('qrCode', '[A-Z0-9]{16}')
        ->middleware('can:viewAny,'.Animal::class)
        ->name('animals.qr.resolve');
    Route::get('animals/{animal}/qr-code.svg', [AnimalController::class, 'qrImage'])
        ->middleware('can:view,animal')
        ->name('animals.qr.image');
    Route::resource('animals', AnimalController::class)
        ->middlewareFor(['index'], 'can:viewAny,'.Animal::class)
        ->middlewareFor(['show'], 'can:view,animal')
        ->middlewareFor(['create', 'store'], 'can:create,'.Animal::class)
        ->middlewareFor(['edit', 'update'], 'can:update,animal')
        ->middlewareFor(['destroy'], 'can:delete,animal');

    Route::get('animal-movements', [AnimalMovementController::class, 'index'])
        ->middleware('can:animal-movements.view')
        ->name('animal-movements.index');
    Route::get('animal-movements/create', [AnimalMovementController::class, 'create'])
        ->middleware('can:animal-movements.create')
        ->name('animal-movements.create');
    Route::post('animal-movements', [AnimalMovementController::class, 'store'])
        ->middleware('can:animal-movements.create')
        ->name('animal-movements.store');
    Route::resource('reproduction', ReproductiveEventController::class)
        ->only(['index', 'create', 'store', 'show'])
        ->middlewareFor(['index', 'show'], 'can:reproduction.view')
        ->middlewareFor(['create', 'store'], 'can:reproduction.create');

    Route::get('milk-production', [MilkProductionController::class, 'index'])
        ->middleware('can:milk-production.view')
        ->name('milk-production.index');
    Route::get('milk-production/create', [MilkProductionController::class, 'create'])
        ->middleware('can:milk-production.create')
        ->name('milk-production.create');
    Route::post('milk-production', [MilkProductionController::class, 'store'])
        ->middleware('can:milk-production.create')
        ->name('milk-production.store');
    Route::get('medications/dose', [MedicationDoseController::class, 'index'])
        ->middleware('can:animals.view')
        ->name('medications.dose');
    Route::get('weights/estimate', [WeightController::class, 'estimateForm'])
        ->middleware('can:weights.view')
        ->name('weights.estimate');
    Route::post('weights/estimate', [WeightController::class, 'calculateEstimate'])
        ->middleware('can:weights.view')
        ->name('weights.estimate.calculate');
    Route::get('weights', [WeightController::class, 'index'])
        ->middleware('can:weights.view')
        ->name('weights.index');
    Route::get('weights/create', [WeightController::class, 'create'])
        ->middleware('can:weights.create')
        ->name('weights.create');
    Route::post('weights', [WeightController::class, 'store'])
        ->middleware('can:weights.create')
        ->name('weights.store');
    Route::get('cattle-prices', [CattlePriceController::class, 'index'])
        ->middleware('can:finance.view')
        ->name('cattle-prices.index');
    Route::get('cattle-prices/data', [CattlePriceController::class, 'data'])
        ->middleware('can:finance.view')
        ->name('cattle-prices.data');
    Route::get('cattle-prices/create', [CattlePriceController::class, 'create'])
        ->middleware('can:finance.valuations.create')
        ->name('cattle-prices.create');
    Route::post('cattle-prices', [CattlePriceController::class, 'store'])
        ->middleware('can:finance.valuations.create')
        ->name('cattle-prices.store');
    Route::get('finance', [FinancialDashboardController::class, 'index'])
        ->middleware('can:finance.view')
        ->name('finance.index');
    Route::get('reports/export', [ReportsController::class, 'export'])
        ->middleware('can:reports.export')
        ->name('reports.export');
    Route::get('reports', [ReportsController::class, 'index'])
        ->middleware('can:reports.view')
        ->name('reports.index');
    Route::get('finance/transactions/create', [FinancialTransactionController::class, 'create'])
        ->middleware('can:finance.transactions.create')
        ->name('finance.transactions.create');
    Route::post('finance/transactions', [FinancialTransactionController::class, 'store'])
        ->middleware('can:finance.transactions.create')
        ->name('finance.transactions.store');
    Route::get('finance/transactions/{transaction}/attachments/{media}', [FinancialTransactionController::class, 'attachment'])
        ->whereNumber('media')
        ->middleware('can:finance.view')
        ->name('finance.transactions.attachment');
    Route::get('finance/valuations/create', [AnimalValuationController::class, 'create'])
        ->middleware('can:finance.valuations.create')
        ->name('finance.valuations.create');
    Route::post('finance/valuations', [AnimalValuationController::class, 'store'])
        ->middleware('can:finance.valuations.create')
        ->name('finance.valuations.store');

    Route::get('animals/{animal}/production', [MilkProductionRecordController::class, 'index'])
        ->middleware('can:milk-production.view')
        ->name('animals.production.index');
    Route::post('animals/{animal}/production', [MilkProductionRecordController::class, 'store'])
        ->middleware('can:milk-production.create')
        ->name('animals.production.store');
    Route::get('animals/{animal}/production/{productionRecord}/edit', [MilkProductionRecordController::class, 'edit'])
        ->scopeBindings()
        ->middleware('can:milk-production.update')
        ->name('animals.production.edit');
    Route::put('animals/{animal}/production/{productionRecord}', [MilkProductionRecordController::class, 'update'])
        ->scopeBindings()
        ->middleware('can:milk-production.update')
        ->name('animals.production.update');
    Route::post('animals/{animal}/events', [AnimalEventController::class, 'store'])
        ->middleware('can:update,animal')
        ->name('animals.events.store');
    Route::delete('animals/{animal}/events/{event}', [AnimalEventController::class, 'destroy'])
        ->middleware('can:update,animal')
        ->name('animals.events.destroy');

    Route::resource('admin/species', SpeciesController::class)
        ->except(['show'])
        ->parameters(['species' => 'species'])
        ->names('admin.species')
        ->middleware('can:catalogs.manage');
    Route::resource('admin/breeds', BreedController::class)
        ->except(['show'])
        ->names('admin.breeds')
        ->middleware('can:catalogs.manage');

    Route::post('admin/users/{user}/invitation', [InvitationController::class, 'resend'])
        ->middleware(['can:update,user', 'throttle:6,1'])
        ->name('admin.users.invitation.resend');
    Route::resource('admin/users', UserController::class)
        ->except(['show'])
        ->parameters(['users' => 'user'])
        ->names('admin.users')
        ->middlewareFor(['index'], 'can:viewAny,'.User::class)
        ->middlewareFor(['create', 'store'], 'can:create,'.User::class)
        ->middlewareFor(['edit', 'update'], 'can:update,user')
        ->middlewareFor(['destroy'], 'can:delete,user');
    Route::resource('admin/roles', RoleController::class)
        ->except(['show'])
        ->parameters(['roles' => 'role'])
        ->names('admin.roles')
        ->middlewareFor(['index'], 'can:viewAny,'.Role::class)
        ->middlewareFor(['create', 'store'], 'can:create,'.Role::class)
        ->middlewareFor(['edit', 'update'], 'can:update,role')
        ->middlewareFor(['destroy'], 'can:delete,role');
    Route::resource('admin/permissions', PermissionController::class)
        ->only(['index', 'create', 'store', 'destroy'])
        ->parameters(['permissions' => 'permission'])
        ->names('admin.permissions')
        ->middlewareFor(['index'], 'can:viewAny,'.Permission::class)
        ->middlewareFor(['create', 'store'], 'can:create,'.Permission::class)
        ->middlewareFor(['destroy'], 'can:delete,permission');
});
