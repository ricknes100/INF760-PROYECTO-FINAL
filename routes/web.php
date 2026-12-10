<?php

use App\Http\Controllers\AssignmentController;
use App\Http\Controllers\ChargeController;
use App\Http\Controllers\PaymentTransactionController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\MinuteController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ReceiptController;
use App\Http\Controllers\AccountStatementController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\MemberPhotoController;
use App\Http\Controllers\LineController;
use App\Http\Controllers\LineReportController;
use App\Http\Controllers\MemberController;
use App\Http\Controllers\MemberPortalController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SegmentController;
use App\Http\Controllers\StopController;
use Illuminate\Support\Facades\Route;

// La raíz lleva al login; con sesión iniciada, el middleware guest redirige al panel.
Route::redirect('/', '/login');

Route::middleware('auth')->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
});

// Cada ruta se protege con el permiso de su acción (view/create/edit/delete).

// --- Afiliado: solo sus propios datos ---
Route::middleware(['auth', 'permission:account.view'])->get('/my-account', [MemberPortalController::class, 'account'])->name('portal.account');
Route::middleware(['auth', 'permission:account.view'])->get('/my-account/statement', [AccountStatementController::class, 'mine'])->name('portal.statement');

// Recibo: solo con sesión; PaymentTransaction::receiptViewableBy decide (payments.view (secretario y admin) o dueño del movimiento).
Route::middleware('auth')->get('/payment-transactions/{transaction}/receipt', [ReceiptController::class, 'show'])->name('payment-transactions.receipt');
Route::middleware(['auth', 'permission:assignment.view'])->get('/my-line', [MemberPortalController::class, 'line'])->name('portal.line');

// --- Archivos del afiliado (foto y documentos) ---
// Solo con sesión; Member::filesViewableBy decide: members.view o ser el dueño del registro.
Route::middleware('auth')->group(function () {
    Route::get('/members/{member}/photo', [MemberPhotoController::class, 'show'])->name('members.photo');
    Route::get('/documents/{document}', [DocumentController::class, 'show'])->name('documents.show');
    Route::get('/documents/{document}/download', [DocumentController::class, 'download'])->name('documents.download');
});

// --- Afiliados y vehículos ---
Route::middleware(['auth', 'permission:members.view'])->group(function () {
    Route::get('/members', [MemberController::class, 'index'])->name('members.index');
});
Route::middleware(['auth', 'permission:members.create'])->group(function () {
    Route::post('/members', [MemberController::class, 'store'])->name('members.store');
    // Importación del padrón desde Excel (secretario y admin).
    Route::get('/members/import/template', [ImportController::class, 'template'])->name('members.import.template');
    Route::post('/members/import', [ImportController::class, 'store'])->name('members.import');
});
Route::middleware(['auth', 'permission:members.edit'])->group(function () {
    Route::put('/members/{member}', [MemberController::class, 'update'])->name('members.update');
    Route::patch('/members/{member}/deactivate', [MemberController::class, 'deactivate'])->name('members.deactivate');
    Route::patch('/members/{member}/activate', [MemberController::class, 'activate'])->name('members.activate');
    // Documentos del afiliado: subir y eliminar
    Route::post('/members/{member}/documents', [DocumentController::class, 'store'])->name('documents.store');
    Route::delete('/documents/{document}', [DocumentController::class, 'destroy'])->name('documents.destroy');
});
Route::middleware(['auth', 'permission:members.delete'])->group(function () {
    Route::delete('/members/{member}', [MemberController::class, 'destroy'])->name('members.destroy');
});
Route::middleware(['auth', 'permission:vehicles.create'])->group(function () {
    Route::post('/members/{member}/vehicles', [MemberController::class, 'addVehicle'])->name('members.vehicles.store');
});

// --- Líneas ---
Route::middleware(['auth', 'permission:lines.view'])->group(function () {
    Route::get('/lines', [LineController::class, 'index'])->name('lines.index');
    Route::get('/lines/{line}/report', [LineReportController::class, 'show'])->name('lines.report');
});
Route::middleware(['auth', 'permission:lines.create'])->group(function () {
    Route::post('/lines', [LineController::class, 'store'])->name('lines.store');
});
Route::middleware(['auth', 'permission:lines.edit'])->group(function () {
    Route::post('/lines/pair', [LineController::class, 'pair'])->name('lines.pair');
    Route::put('/lines/{line}', [LineController::class, 'update'])->name('lines.update');
});
Route::middleware(['auth', 'permission:lines.delete'])->group(function () {
    Route::delete('/lines/{line}', [LineController::class, 'destroy'])->name('lines.destroy');
});

// --- Asignación cíclica de líneas ---
Route::middleware(['auth', 'permission:assignments.view'])->group(function () {
    Route::get('/assignments', [AssignmentController::class, 'index'])->name('assignments.index');
});
Route::middleware(['auth', 'permission:assignments.edit'])->group(function () {
    Route::post('/assignments/regenerate', [AssignmentController::class, 'regenerate'])->name('assignments.regenerate');
});

// --- Cobros y pagos ---
Route::middleware(['auth', 'permission:charges.view'])->group(function () {
    Route::get('/charges', [ChargeController::class, 'index'])->name('charges.index');
});
Route::middleware(['auth', 'permission:charges.create'])->group(function () {
    Route::post('/charges', [ChargeController::class, 'store'])->name('charges.store');
});
Route::middleware(['auth', 'permission:charges.edit'])->group(function () {
    Route::put('/charges/{charge}', [ChargeController::class, 'update'])->name('charges.update');
});
Route::middleware(['auth', 'permission:payments.view'])->group(function () {
    Route::get('/charges/{charge}/payments', [ChargeController::class, 'getPayments'])->name('charges.payments');
    Route::get('/payments/{payment}/transactions', [PaymentTransactionController::class, 'index'])->name('payments.transactions.index');
    Route::get('/members/{member}/statement', [AccountStatementController::class, 'member'])->name('members.statement');
});
Route::middleware(['auth', 'permission:payments.create'])->group(function () {
    Route::post('/payments/{payment}/transactions', [PaymentTransactionController::class, 'store'])->name('payments.transactions.store');
});

// --- Actas (minutes.*: solo Directiva/gerente y admin; los archivos están en el disco PRIVADO) ---
Route::middleware(['auth', 'permission:minutes.view'])->group(function () {
    Route::get('/minutes', [MinuteController::class, 'index'])->name('minutes.index');
    Route::get('/minutes/{minute}', [MinuteController::class, 'show'])->name('minutes.show');
    Route::get('/minutes/{minute}/download', [MinuteController::class, 'download'])->name('minutes.download');
});
Route::middleware(['auth', 'permission:minutes.create'])->group(function () {
    Route::post('/minutes', [MinuteController::class, 'store'])->name('minutes.store');
});
Route::middleware(['auth', 'permission:minutes.edit'])->group(function () {
    Route::put('/minutes/{minute}', [MinuteController::class, 'update'])->name('minutes.update');
});
Route::middleware(['auth', 'permission:minutes.delete'])->group(function () {
    Route::delete('/minutes/{minute}', [MinuteController::class, 'destroy'])->name('minutes.destroy');
});

// --- Usuarios (solo admin: users.*) ---
Route::middleware(['auth', 'permission:users.view'])->group(function () {
    Route::get('/users', [UserController::class, 'index'])->name('users.index');
    Route::get('/users/{user}', [UserController::class, 'show'])->name('users.show');
});
Route::middleware(['auth', 'permission:users.create'])->group(function () {
    Route::post('/users', [UserController::class, 'store'])->name('users.store');
});
Route::middleware(['auth', 'permission:users.edit'])->group(function () {
    Route::put('/users/{user}', [UserController::class, 'update'])->name('users.update');
    Route::post('/users/{user}/reset-password', [UserController::class, 'resetPassword'])->name('users.reset-password');
    Route::patch('/users/{user}/toggle-active', [UserController::class, 'toggleActive'])->name('users.toggle-active');
});
Route::middleware(['auth', 'permission:users.delete'])->group(function () {
    Route::delete('/users/{user}', [UserController::class, 'destroy'])->name('users.destroy');
});

// --- Informes (reports.view: SOLO la Directiva/gerente; el admin no lo tiene) y exportación a Excel ---
Route::middleware(['auth', 'permission:reports.view'])->group(function () {
    Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
    Route::get('/reports/payments/export', [ReportController::class, 'exportPayments'])->name('reports.payments.export');
    Route::get('/reports/members/export', [ReportController::class, 'exportMembers'])->name('reports.members.export');
    Route::get('/reports/assignments/export', [ReportController::class, 'exportAssignments'])->name('reports.assignments.export');
});

// --- Paradas ---
Route::middleware(['auth', 'permission:stops.view'])->group(function () {
    Route::get('/stops', [StopController::class, 'index'])->name('stops.index');
});
Route::middleware(['auth', 'permission:stops.create'])->group(function () {
    Route::post('/stops', [StopController::class, 'store'])->name('stops.store');
});
Route::middleware(['auth', 'permission:stops.edit'])->group(function () {
    Route::put('/stops/{stop}', [StopController::class, 'update'])->name('stops.update');
});

Route::middleware(['auth', 'permission:stops.delete'])->group(function () {
    Route::delete('/stops/{stop}', [StopController::class, 'destroy'])->name('stops.destroy');
});

// --- Tramos (caminos reutilizables entre dos paradas) ---
// La consulta del editor de líneas va antes de /segments/{segment}.
Route::middleware(['auth', 'permission:lines.create|lines.edit|segments.view'])
    ->get('/segments/lookup', [SegmentController::class, 'lookup'])->name('segments.lookup');
Route::middleware(['auth', 'permission:lines.create|lines.edit|segments.view'])
    ->get('/segments/next', [SegmentController::class, 'next'])->name('segments.next');
Route::middleware(['auth', 'permission:segments.view'])->group(function () {
    Route::get('/segments', [SegmentController::class, 'index'])->name('segments.index');
    Route::get('/segments/{segment}', [SegmentController::class, 'show'])->whereNumber('segment')->name('segments.show');
});
Route::middleware(['auth', 'permission:segments.create'])->group(function () {
    Route::post('/segments', [SegmentController::class, 'store'])->name('segments.store');
});
Route::middleware(['auth', 'permission:segments.edit'])->group(function () {
    Route::put('/segments/{segment}', [SegmentController::class, 'update'])->name('segments.update');
});
Route::middleware(['auth', 'permission:segments.delete'])->group(function () {
    Route::delete('/segments/{segment}', [SegmentController::class, 'destroy'])->name('segments.destroy');
});

require __DIR__.'/auth.php';
