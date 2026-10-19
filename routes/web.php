<?php

use App\Http\Controllers\AcademicsController;
use App\Http\Controllers\AccessController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\AuditController;
use App\Http\Controllers\CustomFieldController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExportController;
use App\Http\Controllers\GuardianController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\PlatformController;
use App\Http\Controllers\ReportController;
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

    /* ----- Platform administration (separate from school routes) ----- */
    Route::middleware('platform')->prefix('platform')->name('platform.')->group(function () {
        Route::get('/schools', [PlatformController::class, 'index'])->name('schools.index');
        Route::get('/schools/create', [PlatformController::class, 'create'])->name('schools.create');
        Route::post('/schools', [PlatformController::class, 'store'])->name('schools.store');
        Route::patch('/schools/{school}/status', [PlatformController::class, 'status'])->name('schools.status');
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

        /* Exports & reports */
        Route::get('/export/students', [ExportController::class, 'students'])->middleware('can:students.export')->name('export.students');
        Route::get('/export/guardians', [ExportController::class, 'guardians'])->middleware('can:students.export')->name('export.guardians');
        Route::get('/export/staff', [ExportController::class, 'staff'])->middleware('can:staff.export')->name('export.staff');
        Route::get('/reports', [ReportController::class, 'index'])->middleware('can:reports.view')->name('reports.index');
    });
});
