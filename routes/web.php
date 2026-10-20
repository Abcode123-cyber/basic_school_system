<?php

use App\Http\Controllers\AcademicsController;
use App\Http\Controllers\AccessController;
use App\Http\Controllers\AuditController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\CustomFieldController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExportController;
use App\Http\Controllers\GuardianController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\Platform;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SchoolSupportController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\StaffController;
use App\Http\Controllers\StaffRecordsController;
use App\Http\Controllers\StudentController;
use App\Http\Controllers\StudentGuardianController;
use App\Http\Controllers\StudentPlacementController;
use Illuminate\Support\Facades\Route;

/* ----- Guests ----- */
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->name('login.store');
    Route::get('/forgot-password', [PasswordResetController::class, 'request'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'email'])->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'form'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'update'])->name('password.update');
});

Route::middleware('auth')->group(function () {
    Route::get('/', HomeController::class)->name('home');
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    /* ----- Platform administration console (separate from school routes; every action has its own permission) ----- */
    Route::middleware('platform')->prefix('platform')->name('platform.')->group(function () {
        Route::get('/', fn () => redirect()->route('platform.dashboard'));
        Route::get('/dashboard', Platform\DashboardController::class)->middleware('pcan:dashboard.view')->name('dashboard');

        Route::prefix('schools')->name('schools.')->group(function () {
            Route::get('/', [Platform\SchoolController::class, 'index'])->middleware('pcan:schools.view')->name('index');
            Route::get('/export', [Platform\SchoolController::class, 'export'])->middleware('pcan:reports.export')->name('export');
            Route::get('/create', [Platform\SchoolController::class, 'create'])->middleware('pcan:schools.create')->name('create');
            Route::post('/', [Platform\SchoolController::class, 'store'])->middleware('pcan:schools.create')->name('store');
            Route::get('/{id}', [Platform\SchoolController::class, 'show'])->middleware('pcan:schools.view')->whereNumber('id')->name('show');
            Route::get('/{id}/edit', [Platform\SchoolController::class, 'edit'])->middleware('pcan:schools.edit')->whereNumber('id')->name('edit');
            Route::put('/{id}', [Platform\SchoolController::class, 'update'])->middleware('pcan:schools.edit')->whereNumber('id')->name('update');
            Route::post('/{id}/lifecycle', [Platform\SchoolController::class, 'lifecycle'])->middleware('pcan:schools.view')->whereNumber('id')->name('lifecycle');
            Route::post('/{id}/retry-invitation', [Platform\SchoolController::class, 'retryInvitation'])->middleware('pcan:members.manage')->whereNumber('id')->name('retry-invitation');
            Route::post('/{id}/support-session', [Platform\SupportAccessController::class, 'store'])->middleware('pcan:support.access')->whereNumber('id')->name('support-session');

            Route::middleware('pcan:members.manage')->group(function () {
                Route::post('/{id}/members', [Platform\SchoolMemberController::class, 'invite'])->whereNumber('id')->name('members.invite');
                Route::post('/{id}/members/{mid}/resend', [Platform\SchoolMemberController::class, 'resend'])->whereNumber(['id', 'mid'])->name('members.resend');
                Route::patch('/{id}/members/{mid}/toggle', [Platform\SchoolMemberController::class, 'toggle'])->whereNumber(['id', 'mid'])->name('members.toggle');
                Route::delete('/{id}/members/{mid}', [Platform\SchoolMemberController::class, 'remove'])->whereNumber(['id', 'mid'])->name('members.remove');
                Route::put('/{id}/members/{mid}/roles', [Platform\SchoolMemberController::class, 'roles'])->whereNumber(['id', 'mid'])->name('members.roles');
                Route::post('/{id}/members/{mid}/primary', [Platform\SchoolMemberController::class, 'primary'])->whereNumber(['id', 'mid'])->name('members.primary');
            });
            Route::post('/{id}/members/{mid}/recover', [Platform\SchoolMemberController::class, 'recover'])->middleware('pcan:recovery.perform')->whereNumber(['id', 'mid'])->name('members.recover');
        });
        Route::delete('/support-sessions/{grantId}', [Platform\SupportAccessController::class, 'revoke'])->middleware('pcan:support.access')->whereNumber('grantId')->name('support-session.revoke');

        Route::get('/usage', [Platform\UsageController::class, 'index'])->middleware('pcan:reports.view')->name('usage');
        Route::get('/usage/export', [Platform\UsageController::class, 'export'])->middleware('pcan:reports.export')->name('usage.export');

        Route::get('/audit', [Platform\AuditController::class, 'index'])->middleware('pcan:audit.view')->name('audit');
        Route::get('/audit/export', [Platform\AuditController::class, 'export'])->middleware('pcan:reports.export')->name('audit.export');

        Route::get('/settings', [Platform\SettingsController::class, 'edit'])->middleware('pcan:settings.manage')->name('settings');
        Route::put('/settings', [Platform\SettingsController::class, 'update'])->middleware('pcan:settings.manage')->name('settings.update');

        Route::middleware('pcan:announcements.manage')->prefix('announcements')->name('announcements.')->group(function () {
            Route::get('/', [Platform\AnnouncementController::class, 'index'])->name('index');
            Route::get('/create', [Platform\AnnouncementController::class, 'create'])->name('create');
            Route::post('/', [Platform\AnnouncementController::class, 'store'])->name('store');
            Route::get('/{id}/edit', [Platform\AnnouncementController::class, 'edit'])->whereNumber('id')->name('edit');
            Route::put('/{id}', [Platform\AnnouncementController::class, 'update'])->whereNumber('id')->name('update');
            Route::post('/{id}/publish', [Platform\AnnouncementController::class, 'publish'])->whereNumber('id')->name('publish');
            Route::post('/{id}/archive', [Platform\AnnouncementController::class, 'archive'])->whereNumber('id')->name('archive');
        });

        Route::middleware('pcan:support.manage')->prefix('support')->name('support.')->group(function () {
            Route::get('/', [Platform\SupportController::class, 'index'])->name('index');
            Route::get('/{id}', [Platform\SupportController::class, 'show'])->whereNumber('id')->name('show');
            Route::post('/{id}/reply', [Platform\SupportController::class, 'reply'])->whereNumber('id')->name('reply');
            Route::put('/{id}', [Platform\SupportController::class, 'update'])->whereNumber('id')->name('update');
        });

        Route::middleware('pcan:platform_users.manage')->prefix('users')->name('users.')->group(function () {
            Route::get('/', [Platform\PlatformUserController::class, 'index'])->name('index');
            Route::post('/', [Platform\PlatformUserController::class, 'store'])->name('store');
            Route::put('/{id}', [Platform\PlatformUserController::class, 'update'])->whereNumber('id')->name('update');
            Route::delete('/{id}', [Platform\PlatformUserController::class, 'revoke'])->whereNumber('id')->name('revoke');
            Route::post('/{id}/access-link', [Platform\PlatformUserController::class, 'sendLink'])->whereNumber('id')->name('link');
        });

        Route::get('/health', [Platform\HealthController::class, 'index'])->middleware('pcan:health.view')->name('health');
        Route::post('/health/backups', [Platform\HealthController::class, 'recordBackup'])->middleware('pcan:backups.record')->name('health.backups');
    });

    /* ----- School workspace: every route here resolves the tenant and checks active membership ----- */
    Route::middleware('school')->prefix('schools/{school}')->group(function () {
        Route::get('/', DashboardController::class)->name('dashboard');
        Route::get('/logo', [SettingsController::class, 'logo'])->name('settings.logo');

        Route::middleware('can:school.settings')->group(function () {
            Route::get('/settings', [SettingsController::class, 'edit'])->name('settings.edit');
            Route::put('/settings', [SettingsController::class, 'update'])->name('settings.update');
        });

        Route::middleware('can:audit.view')->get('/audit', [AuditController::class, 'index'])->name('audit.index');

        Route::middleware('can:access.manage')->prefix('access')->name('access.')->group(function () {
            Route::get('/', [AccessController::class, 'index'])->name('index');
            Route::post('/members', [AccessController::class, 'storeMember'])->name('members.store');
            Route::put('/members/{membership}', [AccessController::class, 'updateMember'])->name('members.update');
            Route::patch('/members/{membership}/toggle', [AccessController::class, 'toggleMember'])->name('members.toggle');
            Route::post('/roles', [AccessController::class, 'storeRole'])->name('roles.store');
            Route::put('/roles/{role}', [AccessController::class, 'updateRole'])->name('roles.update');
        });

        /* Academic structure */
        Route::get('/academics', [AcademicsController::class, 'index'])->middleware('can:academics.view')->name('academics.index');
        Route::middleware('can:academics.manage')->prefix('academics')->name('academics.')->group(function () {
            Route::post('/sessions', [AcademicsController::class, 'storeSession'])->name('sessions.store');
            Route::put('/sessions/{id}', [AcademicsController::class, 'updateSession'])->name('sessions.update');
            Route::post('/sessions/{id}/current', [AcademicsController::class, 'makeSessionCurrent'])->name('sessions.current');
            Route::post('/sessions/{id}/terms', [AcademicsController::class, 'storeTerm'])->name('terms.store');
            Route::put('/terms/{id}', [AcademicsController::class, 'updateTerm'])->name('terms.update');
            Route::post('/terms/{id}/current', [AcademicsController::class, 'makeTermCurrent'])->name('terms.current');
            Route::post('/levels', [AcademicsController::class, 'storeLevel'])->name('levels.store');
            Route::put('/levels/{id}', [AcademicsController::class, 'updateLevel'])->name('levels.update');
            Route::post('/classes', [AcademicsController::class, 'storeClass'])->name('classes.store');
            Route::put('/classes/{id}', [AcademicsController::class, 'updateClass'])->name('classes.update');
            Route::post('/classes/{id}/arms', [AcademicsController::class, 'storeArm'])->name('arms.store');
            Route::put('/arms/{id}', [AcademicsController::class, 'updateArm'])->name('arms.update');
            Route::post('/lists/{kind}', [AcademicsController::class, 'storeSimple'])->whereIn('kind', ['subject', 'department', 'staff-category'])->name('simple.store');
            Route::put('/lists/{kind}/{id}', [AcademicsController::class, 'updateSimple'])->whereIn('kind', ['subject', 'department', 'staff-category'])->name('simple.update');
        });

        /* Students */
        Route::prefix('students')->name('students.')->group(function () {
            Route::get('/', [StudentController::class, 'index'])->middleware('can:students.view')->name('index');
            Route::get('/create', [StudentController::class, 'create'])->middleware('can:students.create')->name('create');
            Route::post('/', [StudentController::class, 'store'])->middleware('can:students.create')->name('store');
            Route::get('/promote', [StudentPlacementController::class, 'promoteForm'])->middleware('can:students.status')->name('promote');
            Route::post('/promote', [StudentPlacementController::class, 'promote'])->middleware('can:students.status')->name('promote.store');
            Route::get('/{id}', [StudentController::class, 'show'])->middleware('can:students.view')->whereNumber('id')->name('show');
            Route::get('/{id}/edit', [StudentController::class, 'edit'])->middleware('can:students.update')->whereNumber('id')->name('edit');
            Route::put('/{id}', [StudentController::class, 'update'])->middleware('can:students.update')->whereNumber('id')->name('update');
            Route::patch('/{id}/status', [StudentController::class, 'status'])->middleware('can:students.status')->whereNumber('id')->name('status');
            Route::post('/{id}/transfer', [StudentPlacementController::class, 'transfer'])->middleware('can:students.status')->whereNumber('id')->name('transfer');
            Route::get('/{id}/files/{field}', [StudentController::class, 'file'])->middleware('can:students.view')->whereNumber('id')->whereNumber('field')->name('files');
            Route::post('/{id}/guardians', [StudentGuardianController::class, 'store'])->middleware('can:guardians.manage')->whereNumber('id')->name('guardians.store');
        });
        Route::middleware('can:guardians.manage')->group(function () {
            Route::put('/student-guardians/{link}', [StudentGuardianController::class, 'update'])->name('links.update');
            Route::patch('/student-guardians/{link}/deactivate', [StudentGuardianController::class, 'deactivate'])->name('links.deactivate');
        });

        /* Guardians */
        Route::prefix('guardians')->name('guardians.')->group(function () {
            Route::get('/', [GuardianController::class, 'index'])->middleware('can:guardians.view')->name('index');
            Route::get('/create', [GuardianController::class, 'create'])->middleware('can:guardians.manage')->name('create');
            Route::post('/', [GuardianController::class, 'store'])->middleware('can:guardians.manage')->name('store');
            Route::get('/search', [GuardianController::class, 'search'])->middleware('can:guardians.manage')->name('search');
            Route::post('/{id}/link', [GuardianController::class, 'link'])->middleware('can:guardians.manage')->whereNumber('id')->name('link');
            Route::get('/{id}', [GuardianController::class, 'show'])->middleware('can:guardians.view')->whereNumber('id')->name('show');
            Route::get('/{id}/edit', [GuardianController::class, 'edit'])->middleware('can:guardians.manage')->whereNumber('id')->name('edit');
            Route::put('/{id}', [GuardianController::class, 'update'])->middleware('can:guardians.manage')->whereNumber('id')->name('update');
        });

        /* Staff */
        Route::prefix('staff')->name('staff.')->group(function () {
            Route::get('/', [StaffController::class, 'index'])->middleware('can:staff.view')->name('index');
            Route::get('/create', [StaffController::class, 'create'])->middleware('can:staff.manage')->name('create');
            Route::post('/', [StaffController::class, 'store'])->middleware('can:staff.manage')->name('store');
            Route::get('/{id}', [StaffController::class, 'show'])->middleware('can:staff.view')->whereNumber('id')->name('show');
            Route::get('/{id}/edit', [StaffController::class, 'edit'])->middleware('can:staff.manage')->whereNumber('id')->name('edit');
            Route::put('/{id}', [StaffController::class, 'update'])->middleware('can:staff.manage')->whereNumber('id')->name('update');
            Route::get('/{id}/files/{field}', [StaffController::class, 'file'])->middleware('can:staff.view')->whereNumber('id')->whereNumber('field')->name('files');

            Route::middleware('can:staff.manage')->group(function () {
                Route::post('/{id}/employment', [StaffRecordsController::class, 'changeEmployment'])->whereNumber('id')->name('employment.store');
                Route::post('/{id}/qualifications', [StaffRecordsController::class, 'storeQualification'])->whereNumber('id')->name('qualifications.store');
                Route::delete('/{id}/qualifications/{qid}', [StaffRecordsController::class, 'destroyQualification'])->whereNumber(['id', 'qid'])->name('qualifications.destroy');
                Route::post('/{id}/class-assignments', [StaffRecordsController::class, 'storeClassAssignment'])->whereNumber('id')->name('class-assignments.store');
                Route::delete('/{id}/class-assignments/{aid}', [StaffRecordsController::class, 'destroyClassAssignment'])->whereNumber(['id', 'aid'])->name('class-assignments.destroy');
                Route::post('/{id}/subject-assignments', [StaffRecordsController::class, 'storeSubjectAssignment'])->whereNumber('id')->name('subject-assignments.store');
                Route::delete('/{id}/subject-assignments/{aid}', [StaffRecordsController::class, 'destroySubjectAssignment'])->whereNumber(['id', 'aid'])->name('subject-assignments.destroy');
            });
            Route::middleware('can:staff.documents')->group(function () {
                Route::post('/{id}/documents', [StaffRecordsController::class, 'storeDocument'])->whereNumber('id')->name('documents.store');
                Route::get('/{id}/documents/{did}', [StaffRecordsController::class, 'downloadDocument'])->whereNumber(['id', 'did'])->name('documents.download');
                Route::delete('/{id}/documents/{did}', [StaffRecordsController::class, 'destroyDocument'])->whereNumber(['id', 'did'])->name('documents.destroy');
            });
        });

        /* Custom fields */
        Route::middleware('can:custom_fields.manage')->prefix('custom-fields')->name('custom-fields.')->group(function () {
            Route::get('/', [CustomFieldController::class, 'index'])->name('index');
            Route::post('/sections', [CustomFieldController::class, 'storeSection'])->name('sections.store');
            Route::put('/sections/{id}', [CustomFieldController::class, 'updateSection'])->name('sections.update');
            Route::post('/fields', [CustomFieldController::class, 'storeField'])->name('fields.store');
            Route::put('/fields/{id}', [CustomFieldController::class, 'updateField'])->name('fields.update');
        });

        /* Imports */
        Route::middleware('can:students.import')->prefix('imports')->name('imports.')->group(function () {
            Route::get('/', [ImportController::class, 'index'])->name('index');
            Route::get('/new', [ImportController::class, 'create'])->name('create');
            Route::get('/template', [ImportController::class, 'template'])->name('template');
            Route::post('/', [ImportController::class, 'store'])->name('store');
            Route::get('/{id}', [ImportController::class, 'show'])->whereNumber('id')->name('show');
            Route::post('/{id}/confirm', [ImportController::class, 'confirm'])->whereNumber('id')->name('confirm');
            Route::get('/{id}/errors', [ImportController::class, 'errors'])->whereNumber('id')->name('errors');
            Route::delete('/{id}', [ImportController::class, 'cancel'])->whereNumber('id')->name('cancel');
        });

        /* Help / support requests: any active member can ask; no extra permission needed */
        Route::get('/help', [SchoolSupportController::class, 'index'])->name('help.index');
        Route::get('/help/new', [SchoolSupportController::class, 'create'])->name('help.create');
        Route::post('/help', [SchoolSupportController::class, 'store'])->name('help.store');
        Route::get('/help/{id}', [SchoolSupportController::class, 'show'])->whereNumber('id')->name('help.show');
        Route::post('/help/{id}/reply', [SchoolSupportController::class, 'reply'])->whereNumber('id')->name('help.reply');

        /* Exports & reports */
        Route::get('/export/students', [ExportController::class, 'students'])->middleware('can:students.export')->name('export.students');
        Route::get('/export/guardians', [ExportController::class, 'guardians'])->middleware('can:students.export')->name('export.guardians');
        Route::get('/export/staff', [ExportController::class, 'staff'])->middleware('can:staff.export')->name('export.staff');
        Route::get('/reports', [ReportController::class, 'index'])->middleware('can:reports.view')->name('reports.index');
    });
});
