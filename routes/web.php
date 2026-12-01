<?php

use App\Http\Controllers\AssetAgreementController;
use App\Http\Controllers\AssetController;
use App\Http\Controllers\BrandController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DirectoryController;
use App\Http\Controllers\DirectoryContactController;
use App\Http\Controllers\DepartmentController;
use App\Http\Controllers\DigitalProductController;
use App\Http\Controllers\GiftCardController;
use App\Http\Controllers\LocationController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\EmployeeOnboardingController;
use App\Http\Controllers\HeadcountController;
use App\Http\Controllers\PeopleCalendarController;
use App\Http\Controllers\FloorPlanController;
use App\Http\Controllers\OutcomeAdminController;
use App\Http\Controllers\OutcomeController;
use App\Http\Controllers\ClientController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\TaskController;
use App\Http\Controllers\TeamController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\WorkstationController;
use Illuminate\Support\Facades\Route;

// Auth routes
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'showLogin'])->name('login');
    Route::post('/login', [LoginController::class, 'login']);
});

Route::post('/logout', [LoginController::class, 'logout'])->name('logout')->middleware('auth');

// Public asset agreement e-signature (no login required — accessed via emailed link)
Route::get('/agreements/{token}', [AssetAgreementController::class, 'show'])->name('agreements.show');
Route::post('/agreements/{token}', [AssetAgreementController::class, 'store'])->name('agreements.store');

// Authenticated routes
Route::middleware('auth')->group(function () {
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/search', [SearchController::class, 'index'])->name('search.index');
    Route::get('/directory', [DirectoryController::class, 'index'])->name('directory.index');
    Route::resource('directory-contacts', DirectoryContactController::class)->except(['index', 'show']);
    Route::get('/settings', [UserController::class, 'settings'])->name('settings.edit');
    Route::put('/settings', [UserController::class, 'updateSettings'])->name('settings.update');

    // Outcome Based (contingent worker role)
    Route::get('/outcome-based', [OutcomeController::class, 'index'])->name('outcome.index');
    Route::post('/outcome-based', [OutcomeController::class, 'store'])->name('outcome.store');
    Route::patch('/outcome-based/{outcomeTask}/toggle', [OutcomeController::class, 'toggle'])->name('outcome.toggle');

    // Outcome Based admin (superadmin/manager only)
    Route::prefix('outcome-based')->name('outcome.')->group(function () {
        Route::get('/categories', [OutcomeAdminController::class, 'categories'])->name('categories.index');
        Route::post('/categories', [OutcomeAdminController::class, 'storeCategory'])->name('categories.store');
        Route::patch('/categories/{outcomeCategory}', [OutcomeAdminController::class, 'updateCategory'])->name('categories.update');
        Route::delete('/categories/{outcomeCategory}', [OutcomeAdminController::class, 'destroyCategory'])->name('categories.destroy');

        Route::get('/departments', [OutcomeAdminController::class, 'departments'])->name('departments.index');
        Route::post('/departments', [OutcomeAdminController::class, 'storeDepartment'])->name('departments.store');
        Route::patch('/departments/{outcomeDepartment}', [OutcomeAdminController::class, 'updateDepartment'])->name('departments.update');
        Route::delete('/departments/{outcomeDepartment}', [OutcomeAdminController::class, 'destroyDepartment'])->name('departments.destroy');

        Route::get('/report', [OutcomeAdminController::class, 'report'])->name('report');
        Route::get('/report/export', [OutcomeAdminController::class, 'exportReport'])->name('report.export');
        Route::get('/summary', [OutcomeAdminController::class, 'summary'])->name('summary');
        Route::get('/summary/export', [OutcomeAdminController::class, 'exportSummary'])->name('summary.export');
    });

    // Assets
    Route::get('/assets/export', [AssetController::class, 'export'])->name('assets.export');
    Route::get('/assets/live', [AssetController::class, 'live'])->name('assets.live');
    Route::get('/assets/{asset}/label', [AssetController::class, 'label'])->name('assets.label');
    Route::patch('/assets/{asset}/status', [AssetController::class, 'updateStatus'])->name('assets.update-status');
    Route::post('/assets/{asset}/agreement/send', [AssetController::class, 'sendAgreement'])->name('assets.agreement.send');
    Route::get('/assets/{asset}/agreement/preview', [AssetAgreementController::class, 'preview'])->name('assets.agreement.preview');
    Route::post('/assets/{asset}/move', [AssetController::class, 'move'])->name('assets.move');
    Route::get('/assets/{asset}/duplicate', [AssetController::class, 'duplicate'])->name('assets.duplicate');
    Route::post('/assets/{asset}/duplicate', [AssetController::class, 'storeDuplicates'])->name('assets.duplicate.store');
    Route::delete('/assets/bulk-delete', [AssetController::class, 'bulkDestroy'])->name('assets.bulk-destroy');
    Route::delete('/assets/delete-all', [AssetController::class, 'destroyAll'])->name('assets.destroy-all');
    Route::post('/assets/cpus', [AssetController::class, 'storeCpu'])->name('assets.cpus.store');
    Route::post('/assets/displays', [AssetController::class, 'storeDisplay'])->name('assets.displays.store');
    Route::resource('assets', AssetController::class);

    // Workstations (desks within a location; fixed assets such as monitors are bound to them)
    Route::get('/workstations/floor-plan', [FloorPlanController::class, 'show'])->name('workstations.floor-plan');
    Route::get('/workstations/floor-plan/print', [FloorPlanController::class, 'print'])->name('workstations.floor-plan.print');
    Route::post('/locations/{location}/floor-plan', [FloorPlanController::class, 'upload'])->name('locations.floor-plan.upload');
    Route::delete('/locations/{location}/floor-plan', [FloorPlanController::class, 'destroy'])->name('locations.floor-plan.destroy');
    Route::put('/locations/{location}/floor-plan/layout', [FloorPlanController::class, 'saveLayout'])->name('locations.floor-plan.layout');
    Route::put('/workstations/{workstation}/occupant', [FloorPlanController::class, 'setOccupant'])->name('workstations.occupant');
    Route::get('/workstations/movements', [WorkstationController::class, 'movements'])->name('workstations.movements');
    Route::get('/workstations/movements/export', [WorkstationController::class, 'exportMovements'])->name('workstations.movements.export');
    Route::get('/workstations/export', [WorkstationController::class, 'export'])->name('workstations.export');
    Route::get('/workstations/labels', [WorkstationController::class, 'labels'])->name('workstations.labels');
    Route::get('/workstations/{workstation}/label', [WorkstationController::class, 'label'])->name('workstations.label');
    Route::get('/workstations/{workstation}/audit', [WorkstationController::class, 'audit'])->name('workstations.audit');
    Route::post('/workstations/{workstation}/audit', [WorkstationController::class, 'storeAudit'])->name('workstations.audit.store');
    Route::post('/workstations/{workstation}/assets', [WorkstationController::class, 'placeAsset'])->name('workstations.place-asset');
    Route::resource('workstations', WorkstationController::class);

    // Digital Products (licenses)
    Route::resource('digital-products', DigitalProductController::class);

    // Employees
    Route::get('/employees/export', [EmployeeController::class, 'export'])->name('employees.export');
    Route::get('/employees/org-chart', [EmployeeController::class, 'orgChart'])->name('employees.org-chart');
    Route::get('/employees/calendar', [PeopleCalendarController::class, 'index'])->name('employees.calendar');
    Route::get('/employees/headcount', [HeadcountController::class, 'index'])->name('employees.headcount');
    Route::get('/employees/{employee}/statement', [EmployeeController::class, 'statement'])->name('employees.statement');
    Route::post('/employees/{employee}/seat', [EmployeeOnboardingController::class, 'seat'])->name('employees.seat');
    Route::post('/employees/{employee}/onboarding/complete', [EmployeeOnboardingController::class, 'complete'])->name('employees.onboarding.complete');
    Route::get('/employees/template', [EmployeeController::class, 'downloadTemplate'])->name('employees.template');
    Route::get('/employees/bulk-edit-birthdays', [EmployeeController::class, 'bulkEditBirthdays'])->name('employees.bulk-edit-birthdays');
    Route::post('/employees/bulk-edit-birthdays', [EmployeeController::class, 'updateBirthdays'])->name('employees.update-birthdays');
    Route::get('/employees/bulk-edit-org', [EmployeeController::class, 'bulkEditOrgStructure'])->name('employees.bulk-edit-org');
    Route::post('/employees/bulk-edit-org', [EmployeeController::class, 'updateOrgStructure'])->name('employees.update-org');
    Route::get('/employees/{employee}/org-chart', [EmployeeController::class, 'individualOrgChart'])->name('employees.individual-org-chart');
    Route::patch('/employees/{employee}/status', [EmployeeController::class, 'updateStatus'])->name('employees.update-status');
    Route::post('/employees/{employee}/reclaim-assets', [EmployeeController::class, 'reclaimAssets'])->name('employees.reclaim-assets');
    Route::post('/employees/{employee}/revoke-digital-products', [EmployeeController::class, 'revokeDigitalProducts'])->name('employees.revoke-digital-products');
    Route::post('/employees/import', [EmployeeController::class, 'import'])->name('employees.import');
    Route::post('/employees/{employee}/documents', [EmployeeController::class, 'uploadDocument'])->name('employees.upload-document');
    Route::delete('/employees/{employee}/documents/{document}', [EmployeeController::class, 'deleteDocument'])->name('employees.delete-document');
    Route::get('/employees/{employee}/documents/{document}/download', [EmployeeController::class, 'downloadDocument'])->name('employees.download-document');
    Route::resource('employees', EmployeeController::class);

    // Gift Cards (birthday gift cards)
    Route::get('/gift-cards/preview/birthday', [GiftCardController::class, 'previewBirthdayTemplate'])->name('gift-cards.preview.birthday');
    Route::get('/gift-cards/settings', [GiftCardController::class, 'settings'])->name('gift-cards.settings');
    Route::put('/gift-cards/settings', [GiftCardController::class, 'updateSettings'])->name('gift-cards.settings.update');
    Route::get('/gift-cards', [GiftCardController::class, 'index'])->name('gift-cards.index');
    Route::put('/gift-cards/{employee}', [GiftCardController::class, 'updateCode'])->name('gift-cards.update');
    Route::post('/gift-cards/{employee}/test-send', [GiftCardController::class, 'testSend'])->name('gift-cards.test-send');

    // Staff/Admin routes
    Route::resource('departments', DepartmentController::class);
    Route::resource('roles', RoleController::class);
    Route::resource('teams', TeamController::class);
    Route::resource('clients', ClientController::class);
    Route::get('/tasks', [TaskController::class, 'index'])->name('tasks.index');
    Route::post('/tasks', [TaskController::class, 'store'])->name('tasks.store');
    Route::patch('/tasks/{task}', [TaskController::class, 'update'])->name('tasks.update');
    Route::patch('/tasks/{task}/toggle', [TaskController::class, 'toggle'])->name('tasks.toggle');
    Route::delete('/tasks/{task}', [TaskController::class, 'destroy'])->name('tasks.destroy');
    Route::resource('brands', BrandController::class);
    Route::delete('/brands/bulk-delete', [BrandController::class, 'bulkDestroy'])->name('brands.bulk-destroy');
    Route::delete('/brands/delete-all', [BrandController::class, 'destroyAll'])->name('brands.destroy-all');
    Route::delete('/categories/bulk-delete', [CategoryController::class, 'bulkDestroy'])->name('categories.bulk-destroy');
    Route::delete('/categories/delete-all', [CategoryController::class, 'destroyAll'])->name('categories.destroy-all');
    Route::resource('categories', CategoryController::class);
    Route::delete('/locations/bulk-delete', [LocationController::class, 'bulkDestroy'])->name('locations.bulk-destroy');
    Route::delete('/locations/delete-all', [LocationController::class, 'destroyAll'])->name('locations.destroy-all');
    Route::resource('locations', LocationController::class);
    Route::resource('users', UserController::class);
});
