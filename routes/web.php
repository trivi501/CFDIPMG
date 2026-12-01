<?php

use App\Http\Controllers\ApiClientController;
use App\Http\Controllers\ApoyoController;
use App\Http\Controllers\AreaController;
use App\Http\Controllers\AuditoriaController;
use App\Http\Controllers\Auth\CambiarPasswordController;
use App\Http\Controllers\BeneficiarioController;
use App\Http\Controllers\ClaveSatController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\FacturaCompraController;
use App\Http\Controllers\GlobalInvoiceController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\PaqueteController;
use App\Http\Controllers\PersonaApoyaController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ReceiptController;
use App\Http\Controllers\ReceiptLookupController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

Route::middleware('auth')->group(function () {
    Route::get('cambiar-password', [CambiarPasswordController::class, 'edit'])->name('password.cambiar');
    Route::put('cambiar-password', [CambiarPasswordController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('password.cambiar.update');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    // El cierre por inactividad la llama mientras hay actividad, para renovar la sesión.
    Route::get('sesion/mantener', fn () => response()->noContent())->name('sesion.mantener');

    Route::middleware('permission:receipts.view')->group(function () {
        Route::get('receipts', [ReceiptController::class, 'index'])->name('receipts.index');
        Route::get('receipts/pagos-generales', [ReceiptLookupController::class, 'index'])
            ->middleware('permission:receipts.import')
            ->name('receipts.pagos-generales.index');
        Route::get('receipts/lookup', [ReceiptLookupController::class, 'create'])
            ->middleware('permission:receipts.import')
            ->name('receipts.lookup.create');
        Route::post('receipts/lookup', [ReceiptLookupController::class, 'store'])
            ->middleware('permission:receipts.import')
            ->name('receipts.lookup.store');
        Route::get('receipts/{receipt}/invoice', [ReceiptController::class, 'create'])
            ->middleware('permission:invoices.create')
            ->name('receipts.invoice.create');
        Route::post('receipts/{receipt}/invoice', [ReceiptController::class, 'store'])
            ->middleware('permission:invoices.create')
            ->name('receipts.invoice.store');
    });

    Route::middleware('permission:invoices.view')->group(function () {
        Route::get('invoices', [InvoiceController::class, 'index'])->name('invoices.index');
        Route::get('invoices/create', [InvoiceController::class, 'create'])
            ->middleware('permission:invoices.create')
            ->name('invoices.create');
        Route::post('invoices', [InvoiceController::class, 'store'])
            ->middleware('permission:invoices.create')
            ->name('invoices.store');
        Route::get('invoices/xmls', [InvoiceController::class, 'xmls'])
            ->middleware('permission:invoices.download')
            ->name('invoices.xmls');
        Route::get('invoices/global', [GlobalInvoiceController::class, 'create'])
            ->middleware('permission:invoices.create')
            ->name('invoices.global.create');
        Route::post('invoices/global', [GlobalInvoiceController::class, 'store'])
            ->middleware('permission:invoices.create')
            ->name('invoices.global.store');
        Route::get('invoices/{invoice}', [InvoiceController::class, 'show'])->name('invoices.show');
        Route::get('invoices/{invoice}/pdf', [InvoiceController::class, 'pdf'])
            ->middleware('permission:invoices.download')
            ->name('invoices.pdf');
        Route::get('invoices/{invoice}/xml', [InvoiceController::class, 'xml'])
            ->middleware('permission:invoices.download')
            ->name('invoices.xml');
        Route::post('invoices/{invoice}/email', [InvoiceController::class, 'email'])
            ->middleware(['permission:invoices.download', 'throttle:10,1'])
            ->name('invoices.email');
        Route::post('invoices/{invoice}/cancel', [InvoiceController::class, 'cancel'])
            ->middleware('permission:invoices.cancel')
            ->name('invoices.cancel');
    });

    Route::middleware('permission:customers.view')->group(function () {
        Route::resource('customers', CustomerController::class)
            ->except(['show'])
            ->middlewareFor(['create', 'store', 'edit', 'update', 'destroy'], 'permission:customers.manage');
    });

    Route::middleware('permission:products.view')->group(function () {
        Route::resource('claves-sat', ClaveSatController::class)
            ->parameters(['claves-sat' => 'claveSat'])
            ->except(['show'])
            ->middlewareFor(['create', 'store', 'edit', 'update', 'destroy'], 'permission:products.manage');
        Route::resource('products', ProductController::class)
            ->except(['show'])
            ->middlewareFor(['create', 'store', 'edit', 'update', 'destroy'], 'permission:products.manage');
    });

    Route::middleware('permission:apoyos.view')->group(function () {
        Route::get('facturas-compra', [FacturaCompraController::class, 'index'])->name('facturas-compra.index');
        Route::get('facturas-compra/{factura}/xml', [FacturaCompraController::class, 'xml'])->name('facturas-compra.xml');
        Route::get('apoyos/{apoyo}/documentos/{tipo}', [ApoyoController::class, 'documento'])->name('apoyos.documento');
        Route::get('apoyos/{apoyo}/factura/{formato}', [ApoyoController::class, 'factura'])
            ->whereIn('formato', ['pdf', 'xml'])
            ->name('apoyos.factura');
        Route::post('facturas-compra', [FacturaCompraController::class, 'store'])
            ->middleware('permission:apoyos.manage')
            ->name('facturas-compra.store');
        Route::patch('facturas-compra/{factura}/area', [FacturaCompraController::class, 'asignarArea'])
            ->middleware('permission:apoyos.view-all')
            ->name('facturas-compra.area');
        Route::patch('facturas-compra/{factura}/usuario', [FacturaCompraController::class, 'asignarUsuario'])
            ->middleware('permission:apoyos.view-all')
            ->name('facturas-compra.usuario');
        Route::patch('apoyos/{apoyo}/reabrir', [ApoyoController::class, 'reabrir'])
            ->middleware('permission:apoyos.manage')
            ->name('apoyos.reabrir');
        Route::post('apoyos/aprobar-todo', [ApoyoController::class, 'aprobarTodo'])
            ->middleware('permission:apoyos.approve')
            ->name('apoyos.aprobar-todo');
        Route::post('apoyos/facturar-todo', [ApoyoController::class, 'facturarTodo'])
            ->middleware('permission:apoyos.facturar')
            ->name('apoyos.facturar-todo');
        Route::get('apoyos/facturas-xml', [ApoyoController::class, 'facturasXml'])
            ->name('apoyos.facturas-xml');
        Route::get('apoyos/descargar-xmls', [ApoyoController::class, 'descargarXmls'])
            ->middleware('permission:apoyos.download-all')
            ->name('apoyos.descargar-xmls');
        Route::resource('apoyos', ApoyoController::class)
            ->middlewareFor(['create', 'store', 'edit', 'update', 'destroy'], 'permission:apoyos.manage');
        Route::patch('apoyos/{apoyo}/aprobar', [ApoyoController::class, 'aprobar'])
            ->middleware('permission:apoyos.approve')
            ->name('apoyos.aprobar');
        Route::patch('apoyos/{apoyo}/rechazar', [ApoyoController::class, 'rechazar'])
            ->middleware('permission:apoyos.approve')
            ->name('apoyos.rechazar');
        Route::patch('apoyos/{apoyo}/facturar', [ApoyoController::class, 'facturar'])
            ->middleware('permission:apoyos.facturar')
            ->name('apoyos.facturar');
        Route::resource('paquetes', PaqueteController::class)
            ->except(['show'])
            ->middlewareFor(['create', 'store', 'edit', 'update', 'destroy'], 'permission:apoyos.manage');
        Route::resource('beneficiarios', BeneficiarioController::class)
            ->except(['show'])
            ->middlewareFor(['create', 'store', 'edit', 'update', 'destroy'], 'permission:apoyos.manage');
        // El parámetro tiene que llamarse como la variable del controller ($personaApoya); con el
        // nombre por defecto ({personas_apoya}) no se encuentra el registro y editar/eliminar no hacen nada.
        Route::resource('personas-apoya', PersonaApoyaController::class)
            ->parameters(['personas-apoya' => 'personaApoya'])
            ->except(['show'])
            ->middlewareFor(['create', 'store', 'edit', 'update', 'destroy'], 'permission:apoyos.manage');
    });

    Route::middleware('permission:users.manage')->group(function () {
        Route::resource('users', UserController::class)->except(['show']);
        Route::resource('areas', AreaController::class)->except(['show']);
    });

    Route::middleware('permission:roles.manage')->group(function () {
        Route::resource('roles', RoleController::class)->except(['show']);
    });

    // Por rol y no por permiso: la bitácora no se puede otorgar a otros roles.
    Route::get('auditoria', [AuditoriaController::class, 'index'])
        ->middleware('role:Admin')
        ->name('auditoria.index');

    Route::middleware('permission:api-clients.manage')->group(function () {
        Route::resource('api-clients', ApiClientController::class)->except(['show', 'edit']);
    });
});

require __DIR__.'/settings.php';
