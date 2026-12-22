<?php

use App\Http\Controllers\AccountingIntegrationController;
use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Auth\PasskeyController;
use App\Http\Controllers\Auth\TwoFactorController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\CostCodeController;
use App\Http\Controllers\CustomRoleController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DocumentPhotoController;
use App\Http\Controllers\EquipmentController;
use App\Http\Controllers\ExpenseClaimController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\FeedbackController;
use App\Http\Controllers\IntegrationController;
use App\Http\Controllers\IssueController;
use App\Http\Controllers\ItemUnitController;
use App\Http\Controllers\MaterialRequestController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\ProjectControlsController;
use App\Http\Controllers\PurchaseInvoiceController;
use App\Http\Controllers\PurchaseOrderController;
use App\Http\Controllers\PurchaseRequisitionController;
use App\Http\Controllers\PwaController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ScanController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\SiteReportController;
use App\Http\Controllers\StockController;
use App\Http\Controllers\StockCountController;
use App\Http\Controllers\StockReturnController;
use App\Http\Controllers\StockTransferController;
use App\Http\Controllers\StoreController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\SystemHealthController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

// Installable web app (PWA): manifest and home-screen icons, public so browsers can fetch them before sign-in.
Route::get('manifest.webmanifest', [PwaController::class, 'manifest'])->name('pwa.manifest');
Route::get('pwa/icon-{size}.png', [PwaController::class, 'icon'])->whereNumber('size')->name('pwa.icon');
Route::get('pwa/maskable-{size}.png', [PwaController::class, 'maskable'])->whereNumber('size')->name('pwa.maskable');
Route::get('apple-touch-icon.png', [PwaController::class, 'appleTouchIcon'])->name('pwa.apple');
Route::get('apple-touch-icon-precomposed.png', [PwaController::class, 'appleTouchIcon'])->name('pwa.apple-precomposed');

Route::get('health', [SystemHealthController::class, 'ping'])->middleware('throttle:30,1')->name('health');

Route::middleware('guest')->group(function () {
    Route::get('login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:20,1');
    // Fingerprint / face sign-in with a passkey (WebAuthn)
    Route::post('login/passkey/options', [PasskeyController::class, 'loginOptions'])->middleware('throttle:30,1')->name('passkey.login.options');
    Route::post('login/passkey', [PasskeyController::class, 'login'])->middleware('throttle:20,1')->name('passkey.login');
    Route::get('forgot-password', [AuthController::class, 'showForgot'])->name('password.request');
    Route::post('forgot-password', [AuthController::class, 'sendResetLink'])->middleware('throttle:5,1')->name('password.email');
    Route::get('reset-password/{token}', [AuthController::class, 'showReset'])->name('password.reset');
    Route::post('reset-password', [AuthController::class, 'reset'])->name('password.update');
    // Second step after the password when two-step sign-in is on
    Route::get('two-factor-challenge', [TwoFactorController::class, 'challenge'])->name('two-factor.challenge');
    Route::post('two-factor-challenge', [TwoFactorController::class, 'verify'])->middleware('throttle:20,1')->name('two-factor.verify');
});

// Per-user ceiling on requests; individual posting routes have tighter limits.
Route::middleware(['auth', 'usable', 'throttle:300,1'])->group(function () {
    Route::post('logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('password/change', [AuthController::class, 'showChange'])->name('password.change');
    Route::put('password/change', [AuthController::class, 'change'])->name('password.change.update');
    Route::post('account/passkeys/options', [PasskeyController::class, 'registerOptions'])->middleware('throttle:10,1')->name('passkeys.options');
    Route::post('account/passkeys', [PasskeyController::class, 'store'])->middleware('throttle:10,1')->name('passkeys.store');
    Route::delete('account/passkeys/{passkey}', [PasskeyController::class, 'destroy'])->whereNumber('passkey')->name('passkeys.destroy');
    Route::delete('account/devices/{key}', [PasskeyController::class, 'destroyDevice'])->whereNumber('key')->name('devices.destroy');
    Route::post('account/two-factor', [TwoFactorController::class, 'start'])->middleware('throttle:10,1')->name('two-factor.start');
    Route::post('account/two-factor/confirm', [TwoFactorController::class, 'confirm'])->middleware('throttle:10,1')->name('two-factor.confirm');
    Route::post('account/two-factor/recovery-codes', [TwoFactorController::class, 'recoveryCodes'])->middleware('throttle:5,1')->name('two-factor.recovery-codes');
    Route::delete('account/two-factor', [TwoFactorController::class, 'disable'])->middleware('throttle:10,1')->name('two-factor.disable');

    Route::get('/', DashboardController::class)->name('dashboard');
    Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('notifications/{id}', [NotificationController::class, 'open'])->whereUuid('id')->name('notifications.open');
    Route::post('notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::get('notifications-poll', [NotificationController::class, 'poll'])->middleware('throttle:20,1')->name('notifications.poll');
    Route::get('account/notifications', [NotificationController::class, 'settings'])->name('notifications.settings');
    Route::put('account/notifications', [NotificationController::class, 'updateSettings'])->name('notifications.settings.update');
    Route::post('account/notifications/test', [NotificationController::class, 'test'])->middleware('throttle:5,1')->name('notifications.test');
    Route::post('push-subscriptions', [NotificationController::class, 'subscribe'])->middleware('throttle:20,1')->name('push.subscribe');
    Route::delete('push-subscriptions/{subscription?}', [NotificationController::class, 'unsubscribe'])->name('push.unsubscribe');

    // Feedback: everyone sends and follows their own; admins reply
    Route::get('feedback', [FeedbackController::class, 'index'])->name('feedback.index');
    Route::get('feedback/create', [FeedbackController::class, 'create'])->name('feedback.create');
    Route::post('feedback', [FeedbackController::class, 'store'])->middleware('throttle:10,1')->name('feedback.store');
    Route::get('feedback/{feedback}', [FeedbackController::class, 'show'])->whereNumber('feedback')->name('feedback.show');
    Route::put('feedback/{feedback}/respond', [FeedbackController::class, 'respond'])->whereNumber('feedback')->name('feedback.respond');

    // Administration
    Route::resource('users', UserController::class)->except(['show', 'destroy']);
    Route::delete('users/{user}/two-factor', [TwoFactorController::class, 'reset'])->name('users.two-factor.reset');
    Route::get('users/roles', [CustomRoleController::class, 'index'])->name('users.roles');
    Route::post('users/roles', [CustomRoleController::class, 'store'])->name('users.roles.store');
    Route::put('users/roles/{customRole}', [CustomRoleController::class, 'update'])->name('users.roles.update');
    Route::delete('users/roles/{customRole}', [CustomRoleController::class, 'destroy'])->name('users.roles.destroy');
    Route::get('system/health', [SystemHealthController::class, 'show'])->name('system.health');
    Route::delete('system/errors/{report}', [SystemHealthController::class, 'resolve'])->name('system.errors.resolve');
    Route::delete('system/errors', [SystemHealthController::class, 'resolveAll'])->name('system.errors.resolve-all');
    Route::post('system/errors/bulk', [SystemHealthController::class, 'bulk'])->middleware('throttle:30,1')->name('system.errors.bulk');
    Route::get('integrations', [IntegrationController::class, 'index'])->name('integrations.index');
    Route::put('integrations/messaging', [IntegrationController::class, 'updateMessaging'])->name('integrations.messaging.update');
    Route::post('integrations/messaging/test', [IntegrationController::class, 'testMessage'])->middleware('throttle:10,1')->name('integrations.messaging.test');
    Route::put('integrations/accounting', [AccountingIntegrationController::class, 'update'])->name('integrations.accounting.update');
    Route::get('integrations/accounting/connect/{provider}', [AccountingIntegrationController::class, 'connect'])->whereIn('provider', ['quickbooks', 'sage'])->name('integrations.accounting.connect');
    Route::get('integrations/accounting/callback', [AccountingIntegrationController::class, 'callback'])->name('integrations.accounting.callback');
    Route::post('integrations/accounting/disconnect/{provider}', [AccountingIntegrationController::class, 'disconnect'])->whereIn('provider', ['quickbooks', 'sage'])->name('integrations.accounting.disconnect');
    Route::post('integrations/accounting/test', [AccountingIntegrationController::class, 'test'])->middleware('throttle:10,1')->name('integrations.accounting.test');
    Route::post('integrations/accounting/accounts', [AccountingIntegrationController::class, 'accounts'])->middleware('throttle:10,1')->name('integrations.accounting.accounts');
    Route::post('integrations/accounting/sync', [AccountingIntegrationController::class, 'syncNow'])->middleware('throttle:10,1')->name('integrations.accounting.sync');
    Route::post('integrations/accounting/retry-all', [AccountingIntegrationController::class, 'retryAll'])->name('integrations.accounting.retry-all');
    Route::post('integrations/accounting/syncs/{sync}/retry', [AccountingIntegrationController::class, 'retry'])->middleware('throttle:30,1')->name('integrations.accounting.retry');
    Route::get('settings', [SettingsController::class, 'edit'])->name('settings.edit');
    Route::put('settings', [SettingsController::class, 'update'])->name('settings.update');
    Route::post('settings/font', [SettingsController::class, 'storeFont'])->middleware('throttle:10,1')->name('settings.font.store');
    Route::delete('settings/font', [SettingsController::class, 'destroyFont'])->name('settings.font.destroy');
    Route::post('settings/expense-categories', [SettingsController::class, 'storeExpenseCategory'])->name('settings.expense-categories.store');
    Route::get('activity', [ActivityLogController::class, 'index'])->name('activity.index');
    Route::post('activity/prune', [ActivityLogController::class, 'prune'])->middleware('throttle:10,1')->name('activity.prune');

    // Projects
    Route::resource('projects', ProjectController::class)->except(['destroy']);
    Route::get('projects/{project}/controls', [ProjectControlsController::class, 'show'])->name('projects.controls');
    Route::put('projects/{project}/budgets', [ProjectControlsController::class, 'saveBudgets'])->name('projects.budgets.save');
    Route::post('projects/{project}/boq', [ProjectControlsController::class, 'storeBoq'])->name('projects.boq.store');
    Route::put('projects/{project}/boq/{boq}', [ProjectControlsController::class, 'updateBoq'])->name('projects.boq.update');
    Route::delete('projects/{project}/boq/{boq}', [ProjectControlsController::class, 'destroyBoq'])->name('projects.boq.destroy');
    Route::get('projects/{project}/boq-template', [ProjectControlsController::class, 'boqTemplate'])->name('projects.boq.template');
    Route::post('projects/{project}/boq-import', [ProjectControlsController::class, 'importBoq'])->name('projects.boq.import');
    Route::post('projects/{project}/milestones', [ProjectControlsController::class, 'storeMilestone'])->name('projects.milestones.store');
    Route::put('projects/{project}/milestones/{milestone}', [ProjectControlsController::class, 'completeMilestone'])->name('projects.milestones.complete');
    Route::get('cost-codes', [CostCodeController::class, 'index'])->name('cost-codes.index');
    Route::post('cost-codes', [CostCodeController::class, 'store'])->name('cost-codes.store');
    Route::put('cost-codes/{costCode}', [CostCodeController::class, 'update'])->name('cost-codes.update');

    // Site reports: daily / weekly / monthly, from the site team to the project manager to the Overall Manager
    Route::get('site-reports', [SiteReportController::class, 'index'])->name('site-reports.index');
    Route::get('site-reports/create', [SiteReportController::class, 'create'])->name('site-reports.create');
    Route::post('site-reports', [SiteReportController::class, 'store'])->middleware('throttle:30,1')->name('site-reports.store');
    Route::get('site-reports/{siteReport}', [SiteReportController::class, 'show'])->whereNumber('siteReport')->name('site-reports.show');
    Route::get('site-reports/{siteReport}/edit', [SiteReportController::class, 'edit'])->whereNumber('siteReport')->name('site-reports.edit');
    Route::put('site-reports/{siteReport}', [SiteReportController::class, 'update'])->whereNumber('siteReport')->middleware('throttle:30,1')->name('site-reports.update');
    Route::delete('site-reports/{siteReport}', [SiteReportController::class, 'destroy'])->whereNumber('siteReport')->name('site-reports.destroy');
    Route::post('site-reports/{siteReport}/review', [SiteReportController::class, 'review'])->whereNumber('siteReport')->name('site-reports.review');
    Route::post('site-reports/{siteReport}/send', [SiteReportController::class, 'send'])->whereNumber('siteReport')->name('site-reports.send');
    Route::get('site-reports/{siteReport}/pdf', [SiteReportController::class, 'pdf'])->whereNumber('siteReport')->middleware('throttle:30,1')->name('site-reports.pdf');

    // Catalog
    Route::get('catalog/setup', [CatalogController::class, 'setup'])->name('catalog.setup');
    Route::post('catalog/categories', [CatalogController::class, 'storeCategory'])->name('catalog.categories.store');
    Route::post('catalog/units', [CatalogController::class, 'storeUnit'])->name('catalog.units.store');
    Route::put('catalog/categories/{category}', [CatalogController::class, 'updateCategory'])->name('catalog.categories.update');
    Route::put('catalog/units/{unit}', [CatalogController::class, 'updateUnit'])->name('catalog.units.update');
    Route::post('catalog/expense-categories', [CatalogController::class, 'storeExpenseCategory'])->name('catalog.expense-categories.store');
    Route::put('catalog/expense-categories/{expenseCategory}', [CatalogController::class, 'updateExpenseCategory'])->name('catalog.expense-categories.update');
    Route::post('catalog/{type}/bulk-delete', [CatalogController::class, 'bulkDestroySetup'])->whereIn('type', ['categories', 'units', 'expense-categories'])->name('catalog.setup.bulk-delete');
    Route::delete('catalog/{type}/{id}', [CatalogController::class, 'destroySetup'])->whereIn('type', ['categories', 'units', 'expense-categories'])->whereNumber('id')->name('catalog.setup.destroy');
    Route::get('items', [CatalogController::class, 'index'])->name('items.index');
    Route::get('items/import-template', [CatalogController::class, 'importTemplate'])->name('items.import-template');
    Route::post('items/import', [CatalogController::class, 'import'])->name('items.import');
    Route::post('items/bulk-delete', [CatalogController::class, 'bulkDestroyItems'])->middleware('throttle:30,1')->name('items.bulk-delete');
    // Barcode / QR scanning and labels (before items/{item})
    Route::get('items/lookup', [ScanController::class, 'lookup'])->middleware('throttle:120,1')->name('items.lookup');
    Route::get('items/labels', [ScanController::class, 'labels'])->name('items.labels');
    Route::get('scan', [ScanController::class, 'open'])->name('scan.open');
    Route::get('items/create', [CatalogController::class, 'create'])->name('items.create');
    Route::post('items', [CatalogController::class, 'store'])->name('items.store');
    Route::get('items/{item}', [CatalogController::class, 'show'])->name('items.show');
    Route::get('items/{item}/edit', [CatalogController::class, 'edit'])->name('items.edit');
    Route::put('items/{item}', [CatalogController::class, 'update'])->name('items.update');
    Route::post('items/{item}/units', [ItemUnitController::class, 'store'])->name('items.units.store');
    Route::delete('items/{item}/units/{conversion}', [ItemUnitController::class, 'destroy'])->name('items.units.destroy');

    // Stores, transfers, returns, counts (authorization inside controllers + policies; store scoping inside services)
    Route::get('stores', [StoreController::class, 'index'])->name('stores.index');
    Route::get('stores/create', [StoreController::class, 'create'])->name('stores.create');
    Route::post('stores', [StoreController::class, 'store'])->name('stores.store');
    Route::get('stores/{store}', [StoreController::class, 'show'])->name('stores.show');
    Route::get('stores/{store}/edit', [StoreController::class, 'edit'])->name('stores.edit');
    Route::put('stores/{store}', [StoreController::class, 'update'])->name('stores.update');
    Route::get('transfers', [StockTransferController::class, 'index'])->name('transfers.index');
    Route::get('transfers/create', [StockTransferController::class, 'create'])->name('transfers.create');
    Route::post('transfers', [StockTransferController::class, 'store'])->middleware('throttle:30,1')->name('transfers.store');
    Route::get('transfers/{transfer}', [StockTransferController::class, 'show'])->name('transfers.show');
    Route::post('transfers/{transfer}/receive', [StockTransferController::class, 'receive'])->name('transfers.receive');
    Route::post('transfers/{transfer}/cancel', [StockTransferController::class, 'cancel'])->name('transfers.cancel');
    Route::get('returns', [StockReturnController::class, 'index'])->name('returns.index');
    Route::get('issues/{issue}/return', [StockReturnController::class, 'create'])->name('returns.create');
    Route::post('issues/{issue}/return', [StockReturnController::class, 'store'])->name('returns.store');
    Route::get('returns/{return}', [StockReturnController::class, 'show'])->name('returns.show');
    Route::get('counts', [StockCountController::class, 'index'])->name('counts.index');
    Route::get('counts/create', [StockCountController::class, 'create'])->name('counts.create');
    Route::post('counts', [StockCountController::class, 'store'])->name('counts.store');
    Route::get('counts/{count}', [StockCountController::class, 'show'])->name('counts.show');
    Route::put('counts/{count}', [StockCountController::class, 'update'])->name('counts.update');
    Route::post('counts/{count}/decide', [StockCountController::class, 'decide'])->name('counts.decide');

    // Tools & equipment
    Route::get('equipment', [EquipmentController::class, 'index'])->name('equipment.index');
    Route::get('equipment/create', [EquipmentController::class, 'create'])->name('equipment.create');
    Route::get('equipment/labels', [EquipmentController::class, 'labels'])->name('equipment.labels');
    Route::get('equipment/scan', [EquipmentController::class, 'scan'])->name('equipment.scan');
    Route::post('equipment', [EquipmentController::class, 'store'])->name('equipment.store');
    Route::get('equipment/{equipment}', [EquipmentController::class, 'show'])->whereNumber('equipment')->name('equipment.show');
    Route::get('equipment/{equipment}/edit', [EquipmentController::class, 'edit'])->whereNumber('equipment')->name('equipment.edit');
    Route::put('equipment/{equipment}', [EquipmentController::class, 'update'])->whereNumber('equipment')->name('equipment.update');
    Route::post('equipment/{equipment}/{action}', [EquipmentController::class, 'act'])->whereNumber('equipment')
        ->whereIn('action', ['check-out', 'check-in', 'repair', 'repaired', 'lost', 'found', 'retire'])->middleware('throttle:60,1')->name('equipment.act');

    // Stock receipts & adjustments
    Route::get('receipts', [StockController::class, 'index'])->name('receipts.index');
    Route::get('receipts/create', [StockController::class, 'create'])->name('receipts.create');
    Route::post('receipts', [StockController::class, 'store'])->name('receipts.store');
    Route::get('receipts/opening-template', [StockController::class, 'openingTemplate'])->name('receipts.opening-template');
    Route::post('receipts/opening-import', [StockController::class, 'importOpening'])->name('receipts.opening-import');
    Route::get('receipts/{receipt}', [StockController::class, 'show'])->name('receipts.show');
    Route::get('receipts/{receipt}/pdf', [StockController::class, 'pdf'])->name('receipts.pdf');
    Route::post('receipts/{receipt}/photos', [DocumentPhotoController::class, 'storeForReceipt'])->middleware('throttle:30,1')->name('receipts.photos.store');
    Route::get('adjustments/create', [StockController::class, 'createAdjustment'])->name('adjustments.create');
    Route::post('adjustments', [StockController::class, 'storeAdjustment'])->name('adjustments.store');

    // Material requests & approvals
    Route::get('requests', [MaterialRequestController::class, 'index'])->name('requests.index');
    Route::get('requests/create', [MaterialRequestController::class, 'create'])->name('requests.create');
    Route::post('requests', [MaterialRequestController::class, 'store'])->name('requests.store');
    Route::post('requests/bulk', [MaterialRequestController::class, 'bulk'])->middleware('throttle:30,1')->name('requests.bulk');
    // Multiple selection on list pages (each record re-checked on the server; used records are skipped).
    Route::post('projects/bulk', [ProjectController::class, 'bulk'])->middleware('throttle:30,1')->name('projects.bulk');
    Route::post('stores/bulk', [StoreController::class, 'bulk'])->middleware('throttle:30,1')->name('stores.bulk');
    Route::post('suppliers/bulk', [SupplierController::class, 'bulk'])->middleware('throttle:30,1')->name('suppliers.bulk');
    Route::post('cost-codes/bulk', [CostCodeController::class, 'bulk'])->middleware('throttle:30,1')->name('cost-codes.bulk');
    Route::post('counts/bulk', [StockCountController::class, 'bulk'])->middleware('throttle:30,1')->name('counts.bulk');
    Route::post('feedback/bulk', [FeedbackController::class, 'bulk'])->middleware('throttle:30,1')->name('feedback.bulk');
    Route::post('notifications/bulk-delete', [NotificationController::class, 'bulkDestroy'])->middleware('throttle:30,1')->name('notifications.bulk-delete');
    Route::post('users/bulk', [UserController::class, 'bulk'])->middleware('throttle:30,1')->name('users.bulk');
    // Owner/Admin select-and-delete (App\Services\RecordDeletion): only records nothing depends on.
    Route::post('expenses/bulk', [ExpenseController::class, 'bulk'])->middleware('throttle:30,1')->name('expenses.bulk');
    Route::post('supplier-invoices/bulk', [PurchaseInvoiceController::class, 'bulk'])->middleware('throttle:30,1')->name('invoices.bulk');
    Route::post('equipment/bulk', [EquipmentController::class, 'bulk'])->middleware('throttle:30,1')->name('equipment.bulk');
    Route::get('requests/{materialRequest}', [MaterialRequestController::class, 'show'])->name('requests.show');
    Route::get('requests/{materialRequest}/edit', [MaterialRequestController::class, 'edit'])->name('requests.edit');
    Route::put('requests/{materialRequest}', [MaterialRequestController::class, 'update'])->name('requests.update');
    Route::post('requests/{materialRequest}/submit', [MaterialRequestController::class, 'submit'])->name('requests.submit');
    Route::post('requests/{materialRequest}/cancel', [MaterialRequestController::class, 'cancel'])->name('requests.cancel');
    Route::post('requests/{materialRequest}/revise', [MaterialRequestController::class, 'revise'])->name('requests.revise');
    Route::post('requests/{materialRequest}/pm-decision', [MaterialRequestController::class, 'pmDecision'])->name('requests.pm-decision');
    Route::post('requests/{materialRequest}/overall-decision', [MaterialRequestController::class, 'overallDecision'])->name('requests.overall-decision');
    Route::get('approvals', [MaterialRequestController::class, 'approvals'])->name('approvals.index');

    // Issuance
    Route::get('issues', [IssueController::class, 'index'])->name('issues.index');
    Route::get('requests/{materialRequest}/issue', [IssueController::class, 'create'])->name('issues.create');
    Route::post('requests/{materialRequest}/issue', [IssueController::class, 'store'])->name('issues.store');
    Route::post('requests/{materialRequest}/restock', [IssueController::class, 'restock'])->middleware('throttle:30,1')->name('issues.restock');
    Route::get('issues/{issue}', [IssueController::class, 'show'])->name('issues.show');
    Route::get('issues/{issue}/pdf', [IssueController::class, 'pdf'])->name('issues.pdf');
    Route::post('issues/{issue}/photos', [DocumentPhotoController::class, 'storeForIssue'])->middleware('throttle:30,1')->name('issues.photos.store');
    Route::get('photos/{photo}', [DocumentPhotoController::class, 'show'])->name('photos.show');
    Route::post('issues/{issue}/acknowledge', [IssueController::class, 'acknowledge'])->name('issues.acknowledge');

    // Procurement
    Route::resource('suppliers', SupplierController::class)->except(['destroy']);
    Route::get('purchase-requisitions', [PurchaseRequisitionController::class, 'index'])->name('prs.index');
    Route::get('purchase-requisitions/create', [PurchaseRequisitionController::class, 'create'])->name('prs.create');
    Route::post('purchase-requisitions', [PurchaseRequisitionController::class, 'store'])->name('prs.store');
    Route::post('purchase-requisitions/bulk', [PurchaseRequisitionController::class, 'bulk'])->middleware('throttle:30,1')->name('prs.bulk');
    Route::get('purchase-requisitions/{pr}', [PurchaseRequisitionController::class, 'show'])->name('prs.show');
    Route::post('purchase-requisitions/{pr}/submit', [PurchaseRequisitionController::class, 'submit'])->name('prs.submit');
    Route::post('purchase-requisitions/{pr}/decide', [PurchaseRequisitionController::class, 'decide'])->name('prs.decide');
    Route::post('purchase-requisitions/{pr}/cancel', [PurchaseRequisitionController::class, 'cancel'])->name('prs.cancel');
    Route::post('purchase-requisitions/{pr}/quotes', [PurchaseRequisitionController::class, 'storeQuote'])->name('prs.quotes.store');
    Route::post('quotes/{quote}/select', [PurchaseRequisitionController::class, 'selectQuote'])->name('quotes.select');
    Route::get('purchase-orders', [PurchaseOrderController::class, 'index'])->name('pos.index');
    Route::get('purchase-orders/create', [PurchaseOrderController::class, 'create'])->name('pos.create');
    Route::post('purchase-orders', [PurchaseOrderController::class, 'store'])->name('pos.store');
    Route::post('purchase-orders/bulk', [PurchaseOrderController::class, 'bulk'])->middleware('throttle:30,1')->name('pos.bulk');
    Route::get('purchase-orders/{po}', [PurchaseOrderController::class, 'show'])->name('pos.show');
    Route::get('purchase-orders/{po}/pdf', [PurchaseOrderController::class, 'pdf'])->name('pos.pdf');
    Route::post('purchase-orders/{po}/decide', [PurchaseOrderController::class, 'decide'])->name('pos.decide');
    Route::post('purchase-orders/{po}/cancel', [PurchaseOrderController::class, 'cancel'])->name('pos.cancel');
    Route::post('purchase-orders/{po}/close', [PurchaseOrderController::class, 'close'])->name('pos.close');
    Route::get('purchase-orders/{po}/receive', [PurchaseOrderController::class, 'receiveForm'])->name('pos.receive');
    Route::post('purchase-orders/{po}/receive', [PurchaseOrderController::class, 'receive'])->middleware('throttle:30,1')->name('pos.receive.store');
    Route::get('purchase-orders/{po}/invoice', [PurchaseInvoiceController::class, 'create'])->name('invoices.create');
    Route::post('purchase-orders/{po}/invoice', [PurchaseInvoiceController::class, 'store'])->name('invoices.store');
    Route::get('supplier-invoices', [PurchaseInvoiceController::class, 'index'])->name('invoices.index');
    Route::get('supplier-invoices/{invoice}', [PurchaseInvoiceController::class, 'show'])->name('invoices.show');
    Route::get('supplier-invoices/{invoice}/attachment', [PurchaseInvoiceController::class, 'attachment'])->name('invoices.attachment');
    Route::post('supplier-invoices/{invoice}/approve-exception', [PurchaseInvoiceController::class, 'approveException'])->name('invoices.approve-exception');
    Route::post('supplier-invoices/{invoice}/payments', [PurchaseInvoiceController::class, 'pay'])->middleware('throttle:30,1')->name('invoices.pay');

    // Expense claims
    Route::get('claims', [ExpenseClaimController::class, 'index'])->name('claims.index');
    Route::get('claims/create', [ExpenseClaimController::class, 'create'])->name('claims.create');
    Route::post('claims', [ExpenseClaimController::class, 'store'])->name('claims.store');
    Route::post('claims/bulk', [ExpenseClaimController::class, 'bulk'])->middleware('throttle:30,1')->name('claims.bulk');
    Route::get('claims/{claim}', [ExpenseClaimController::class, 'show'])->name('claims.show');
    Route::get('claims/{claim}/edit', [ExpenseClaimController::class, 'edit'])->name('claims.edit');
    Route::put('claims/{claim}', [ExpenseClaimController::class, 'update'])->name('claims.update');
    Route::delete('claims/{claim}', [ExpenseClaimController::class, 'destroy'])->name('claims.destroy');
    Route::get('claims/{claim}/receipt', [ExpenseClaimController::class, 'receipt'])->name('claims.receipt');
    Route::post('claims/{claim}/decide', [ExpenseClaimController::class, 'decide'])->name('claims.decide');
    Route::post('claims/{claim}/pay', [ExpenseClaimController::class, 'pay'])->name('claims.pay');

    // Expenses
    Route::get('expenses', [ExpenseController::class, 'index'])->name('expenses.index');
    Route::get('expenses/create', [ExpenseController::class, 'create'])->name('expenses.create');
    Route::post('expenses', [ExpenseController::class, 'store'])->name('expenses.store');
    Route::get('expenses/{expense}/edit', [ExpenseController::class, 'edit'])->name('expenses.edit');
    Route::put('expenses/{expense}', [ExpenseController::class, 'update'])->name('expenses.update');
    Route::get('expenses/{expense}/proof', [ExpenseController::class, 'proof'])->name('expenses.proof');

    // Reports (append ?format=csv for export)
    Route::get('reports', [ReportController::class, 'index'])->name('reports.index');
    Route::get('reports/stock', [ReportController::class, 'stock'])->name('reports.stock');
    Route::get('reports/movements', [ReportController::class, 'movements'])->name('reports.movements');
    Route::get('reports/pending-approvals', [ReportController::class, 'pending'])->name('reports.pending');
    Route::get('reports/issued-by-project', [ReportController::class, 'issued'])->name('reports.issued');
    Route::get('reports/expenses-by-project', [ReportController::class, 'expenses'])->name('reports.expenses');
    Route::get('reports/project-cost', [ReportController::class, 'projectCost'])->name('reports.project-cost');
    Route::get('reports/cost-codes', [ReportController::class, 'costCodes'])->name('reports.cost-codes');
    Route::get('reports/boq-consumption', [ReportController::class, 'boqConsumption'])->name('reports.boq');
    Route::get('reports/commitments', [ReportController::class, 'commitments'])->name('reports.commitments');
    Route::get('reports/wastage', [ReportController::class, 'wastage'])->name('reports.wastage');
    Route::get('reports/stock-losses', [ReportController::class, 'shrinkage'])->name('reports.shrinkage');
    Route::get('reports/supplier-scorecard', [ReportController::class, 'suppliers'])->name('reports.suppliers');
    Route::get('reports/reorder', [ReportController::class, 'reorder'])->name('reports.reorder');
});
