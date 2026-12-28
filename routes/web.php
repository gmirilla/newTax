<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\BankAccountController;
use App\Http\Controllers\TenantPaymentGatewayController;
use App\Http\Controllers\GatewayPayoutController;
use App\Http\Controllers\PaymentWebhookController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\PaystackWebhookController;
use App\Http\Controllers\CompanySettingsController;
use App\Http\Controllers\PublicInvoiceController;
use App\Http\Controllers\PublicQuoteController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\FirsOnboardingController;
use App\Http\Controllers\FirmClientInviteController;
use App\Http\Controllers\FirmClientLinkController;
use App\Http\Controllers\InviteController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\StaffController;
use App\Http\Controllers\NotificationReadController;
use App\Http\Controllers\HelpController;
use App\Http\Controllers\ReferralController;
use App\Http\Controllers\SuperAdmin\EnterpriseAgreementController;
use App\Http\Controllers\SuperAdmin\EnterpriseController;
use App\Http\Controllers\SuperAdmin\PlanController;
use App\Http\Controllers\SuperAdmin\PaymentGatewayController;
use App\Http\Controllers\SuperAdmin\NotificationLogController;
use App\Http\Controllers\SuperAdmin\QueueMonitorController;
use App\Http\Controllers\SuperAdmin\PlatformInvoiceController;
use App\Http\Controllers\SuperAdmin\BackupController;
use App\Http\Controllers\SuperAdmin\DatabaseExportController;
use App\Http\Controllers\SuperAdmin\SuperAdminController;
use App\Http\Controllers\SuperAdmin\ReferralReportController;
use App\Http\Controllers\SuperAdmin\SystemNotificationController;
use App\Http\Controllers\TeamController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\QuoteController;
use App\Http\Controllers\PayrollController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\TaxController;
use App\Http\Controllers\TransactionController;
use App\Http\Controllers\VendorController;
use App\Http\Controllers\Inventory\InventoryAlertController;
use App\Http\Controllers\Inventory\InventoryCategoryController;
use App\Http\Controllers\Inventory\InventoryImportController;
use App\Http\Controllers\Inventory\InventoryUnitController;
use App\Http\Controllers\Inventory\InventoryItemController;
use App\Http\Controllers\Inventory\InventoryReportController;
use App\Http\Controllers\Inventory\LocationController;
use App\Http\Controllers\Inventory\RestockRequestController;
use App\Http\Controllers\Inventory\SalesOrderController;
use App\Http\Controllers\Inventory\StockTransferController;
use App\Http\Controllers\Inventory\SupplierBillController;
use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\Manufacturing\BomController;
use App\Http\Controllers\Manufacturing\ProductionOrderController;
use App\Http\Controllers\Maintenance\MaintenanceDashboardController;
use App\Http\Controllers\Maintenance\MaintenanceAssetController;
use App\Http\Controllers\Maintenance\MaintenanceScheduleController;
use App\Http\Controllers\Maintenance\MaintenanceWorkOrderController;
use App\Http\Controllers\Maintenance\MaintenanceBreakdownController;
use App\Http\Controllers\MarketingController;
use App\Http\Controllers\StorefrontCategoryController;
use App\Http\Controllers\StorefrontController;
use App\Http\Controllers\StorefrontOrderController;
use App\Http\Controllers\StorefrontProductController;
use App\Http\Controllers\StorefrontServiceController;
use App\Http\Controllers\StorefrontSettingsController;
use Illuminate\Support\Facades\Route;

// ─── Marketing / Public site ─────────────────────────────────────────────────
Route::get('/robots.txt',  [\App\Http\Controllers\SeoController::class, 'robots'])->name('robots');
Route::get('/sitemap.xml', [\App\Http\Controllers\SeoController::class, 'sitemap'])->name('sitemap');
Route::get('/storage/{path}', [\App\Http\Controllers\PublicFileController::class, 'show'])->where('path', '.*')->name('storage.file');
Route::get('/',          [MarketingController::class, 'home'])->name('home');
Route::get('/features',  [MarketingController::class, 'features'])->name('marketing.features');
Route::get('/pricing',   [MarketingController::class, 'pricing'])->name('marketing.pricing');
Route::get('/sell-online',     [MarketingController::class, 'sellOnline'])->name('marketing.sell-online');
Route::get('/for-accountants', [MarketingController::class, 'accountants'])->name('marketing.accountants');
Route::get('/about',     [MarketingController::class, 'about'])->name('marketing.about');
Route::get('/faq',       [MarketingController::class, 'faq'])->name('marketing.faq');
Route::get('/tax-rules', [MarketingController::class, 'taxRules'])->name('marketing.tax-rules');
Route::get('/contact',   [MarketingController::class, 'contact'])->name('marketing.contact');
Route::get('/guides',                  [MarketingController::class, 'guides'])->name('marketing.guides');
Route::get('/guides/paye-calculator',  [MarketingController::class, 'guidePaye'])->name('marketing.guide.paye');
Route::get('/guides/vat-in-nigeria',   [MarketingController::class, 'guideVat'])->name('marketing.guide.vat');
Route::get('/guides/withholding-tax-nigeria', [MarketingController::class, 'guideWht'])->name('marketing.guide.wht');
Route::post('/contact',  [MarketingController::class, 'contactSubmit'])->middleware('throttle:5,1')->name('marketing.contact.submit');
Route::get('/privacy',   [MarketingController::class, 'privacy'])->name('marketing.privacy');
Route::get('/terms',     [MarketingController::class, 'terms'])->name('marketing.terms');
Route::get('/directory', [\App\Http\Controllers\DirectoryController::class, 'index'])->middleware('throttle:60,1')->name('directory.index');
Route::get('/directory/state/{slug}', [\App\Http\Controllers\DirectoryController::class, 'state'])->where('slug', '[a-z0-9-]+')->middleware('throttle:60,1')->name('directory.state');
Route::get('/directory/category/{key}', [\App\Http\Controllers\DirectoryController::class, 'category'])->where('key', '[a-z0-9_-]+')->middleware('throttle:60,1')->name('directory.category');
Route::get('/directory/state/{slug}/{key}', [\App\Http\Controllers\DirectoryController::class, 'place'])->where(['slug' => '[a-z0-9-]+', 'key' => '[a-z0-9_-]+'])->middleware('throttle:60,1')->name('directory.place');
Route::get('/directory/saved', [\App\Http\Controllers\DirectoryController::class, 'saved'])->middleware('throttle:60,1')->name('directory.saved');
Route::post('/directory/hit', [\App\Http\Controllers\DirectoryController::class, 'hit'])->middleware('throttle:60,1,directory-hit')->name('directory.hit');
Route::get('/directory/{storefront}/reviews', [\App\Http\Controllers\DirectoryController::class, 'reviews'])->where('storefront', '[0-9]{1,10}')->middleware('throttle:60,1')->name('directory.reviews');
Route::get('/directory/{storefront}', [\App\Http\Controllers\DirectoryController::class, 'show'])->where('storefront', '[0-9]{1,10}')->middleware('throttle:60,1')->name('directory.show');
Route::get('/directory/{storefront}/report',  [\App\Http\Controllers\DirectoryReportController::class, 'create'])->whereNumber('storefront')->name('directory.report');
Route::post('/directory/{storefront}/report', [\App\Http\Controllers\DirectoryReportController::class, 'store'])->whereNumber('storefront')->middleware('throttle:5,1')->name('directory.report.store');

// Browser-sent CSP violation reports (no session, no CSRF; throttled and sanitised in the controller).
Route::post('/csp-report', \App\Http\Controllers\CspReportController::class)->middleware('throttle:30,1')->name('csp.report');

// ─── Paystack Webhook (no auth, CSRF excluded — see bootstrap/app.php) ───────
Route::post('/webhooks/paystack', [PaystackWebhookController::class, 'handle'])
    ->name('webhooks.paystack');

// ─── Team invite acceptance (no auth required) ───────────────────────────────
Route::prefix('invite')->name('invite.')->middleware('throttle:20,1')->group(function () {
    Route::get('/{token}',  [InviteController::class, 'show'])->name('show');
    Route::post('/{token}', [InviteController::class, 'accept'])->name('accept');
});

// ─── Firm-to-client partner invite acceptance (no auth required to view; accept requires login) ──
Route::prefix('partner-invite')->name('partner-invite.')->middleware('throttle:20,1')->group(function () {
    Route::get('/{token}',  [FirmClientInviteController::class, 'show'])->name('show');
    Route::post('/{token}', [FirmClientInviteController::class, 'accept'])->name('accept');
});

// ─── Public invoice view (no auth required) ──────────────────────────────────
Route::prefix('inv')->name('invoice.public.')->group(function () {
    Route::get('/{token}',     [PublicInvoiceController::class, 'show'])->name('show')->whereUuid('token');
    Route::get('/{token}/pdf', [PublicInvoiceController::class, 'downloadPdf'])->name('pdf')->whereUuid('token');
    Route::post('/{token}/pay', [PublicInvoiceController::class, 'pay'])->name('pay')->whereUuid('token')->middleware('throttle:10,1');
    Route::get('/{token}/pay/callback', [PublicInvoiceController::class, 'payCallback'])->name('pay.callback')->whereUuid('token')->middleware('throttle:30,1');
});

// Payments made to a company's own gateway account. Authenticated by signature.
Route::post('/webhooks/payments/{token}', [PaymentWebhookController::class, 'handle'])->name('webhooks.tenant-payments');

// ─── Public quote view (no auth required) ─────────────────────────────────────
Route::prefix('q')->name('quote.public.')->group(function () {
    Route::get('/{token}',     [PublicQuoteController::class, 'show'])->name('show')->whereUuid('token');
    Route::get('/{token}/pdf', [PublicQuoteController::class, 'downloadPdf'])->name('pdf')->whereUuid('token');
});

// ─── Public storefront (no auth required, gated by plan + tenant toggle) ─────
Route::prefix('{tenant:slug}/shop')->name('storefront.')->middleware('storefront.enabled')->group(function () {
    Route::get('/',                    [StorefrontController::class, 'index'])->name('index');
    Route::get('/product/{storefrontProduct}', [StorefrontController::class, 'show'])->name('product');
    Route::get('/service/{storefrontService}', [StorefrontController::class, 'showService'])->name('service');
    Route::get('/cart',                [StorefrontController::class, 'cart'])->name('cart');
    Route::post('/cart/add',           [StorefrontController::class, 'addToCart'])->name('cart.add')->middleware('throttle:60,1');
    Route::post('/cart/remove',        [StorefrontController::class, 'removeFromCart'])->name('cart.remove');
    Route::get('/checkout',            [StorefrontController::class, 'checkout'])->name('checkout');
    Route::post('/checkout',           [StorefrontController::class, 'placeOrder'])->name('checkout.submit')->middleware('throttle:10,1');
    Route::post('/checkout/whatsapp',  [StorefrontController::class, 'placeOrderViaWhatsapp'])->name('checkout.whatsapp')->middleware('throttle:10,1');
    Route::get('/order/{token}',       [StorefrontController::class, 'orderStatus'])->name('order.status');
    Route::post('/order/{token}/review',   [\App\Http\Controllers\OrderReviewController::class, 'store'])->name('order.review')->middleware('throttle:10,1,order-review');
    Route::delete('/order/{token}/review', [\App\Http\Controllers\OrderReviewController::class, 'destroy'])->name('order.review.delete')->middleware('throttle:10,1,order-review');
});

// ─── Authenticated + Tenant-scoped routes ───────────────────────────────────
Route::middleware(['auth', 'tenant', 'audit'])->group(function () {

    // Dashboard (all roles — DashboardController redirects staff to staff.dashboard)
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // ── Profile (all roles) ───────────────────────────────────────────────────
    Route::prefix('profile')->name('profile.')->middleware('throttle:30,1')->group(function () {
        Route::get('/',         [ProfileController::class, 'edit'])->name('edit');
        Route::patch('/',       [ProfileController::class, 'update'])->name('update');
        Route::put('/password', [ProfileController::class, 'updatePassword'])->name('password');
    });

    // ── Staff portal (staff role) ─────────────────────────────────────────────
    Route::prefix('staff')->name('staff.')->group(function () {
        Route::get('/dashboard', [StaffController::class, 'dashboard'])->name('dashboard');
    });

    // ── Help center (all roles) ───────────────────────────────────────────────
    Route::prefix('help')->name('help.')->group(function () {
        Route::get('/',         [HelpController::class, 'index'])->name('index');
        Route::get('/{topic}',  [HelpController::class, 'show'])->name('show');
    });

    // ── Upsell banner dismiss (all roles) ─────────────────────────────────────
    Route::post('/upsell/dismiss', function () {
        session(['upsell_dismissed_at' => today()->toDateString()]);
        return response()->noContent();
    })->name('upsell.dismiss');

    // ── Verify-email banner dismiss (all roles) ───────────────────────────────
    Route::post('/verify-email-banner/dismiss', function () {
        session(['verify_banner_dismissed_at' => today()->toDateString()]);
        return response()->noContent();
    })->name('verification.banner.dismiss');

    // ── Admin-only ────────────────────────────────────────────────────────────
    Route::middleware('role:admin')->group(function () {

        // Billing
        Route::get('/billing',                   [BillingController::class, 'index'])->name('billing');
        Route::get('/billing/checkout/{plan}',   [BillingController::class, 'checkout'])->name('billing.checkout');
        Route::get('/billing/callback',          [BillingController::class, 'callback'])->name('billing.callback');
        Route::post('/billing/downgrade/{plan}', [BillingController::class, 'downgrade'])->name('billing.downgrade');
        Route::post('/billing/cancel',           [BillingController::class, 'cancel'])->name('billing.cancel');

        // System notification dismissal
        Route::post('/notifications/{notification}/read', [NotificationReadController::class, 'store'])->name('notifications.read');

        // Referral dashboard
        Route::get('/referrals', [ReferralController::class, 'index'])->name('referrals.index');

        // Company settings
        Route::prefix('settings')->name('settings.')->group(function () {
            Route::get('/company',        [CompanySettingsController::class, 'edit'])->name('company');
            Route::patch('/company',      [CompanySettingsController::class, 'update'])->name('company.update');
            Route::post('/company/logo',  [CompanySettingsController::class, 'uploadLogo'])->name('company.logo.upload');
            Route::delete('/company/logo',[CompanySettingsController::class, 'deleteLogo'])->name('company.logo.delete');
            Route::patch('/company/show-name-with-logo', [CompanySettingsController::class, 'toggleShowNameWithLogo'])->name('company.show-name-with-logo');

            Route::get('/firs',             [FirsOnboardingController::class, 'showForm'])->name('firs')->middleware('plan:firs');
            Route::post('/firs',            [FirsOnboardingController::class, 'store'])->name('firs.store')->middleware('plan:firs');
            Route::post('/firs/deactivate', [FirsOnboardingController::class, 'deactivate'])->name('firs.deactivate')->middleware('plan:firs');

            // Not plan-gated: a company that downgrades can still clear these.
            Route::post('/online-payments/{payment}/resolve', [TenantPaymentGatewayController::class, 'resolve'])->name('online-payments.resolve');

            // Online payment gateway keys
            Route::middleware('plan:online_payments')->prefix('payments')->name('payments.')->group(function () {
                Route::get('/', [TenantPaymentGatewayController::class, 'index'])->name('index');

                Route::middleware('throttle:10,1')->group(function () {
                    Route::post('/', [TenantPaymentGatewayController::class, 'store'])->name('store');
                    Route::post('/{gateway}/test', [TenantPaymentGatewayController::class, 'test'])->name('test');
                    Route::post('/{gateway}/activate', [TenantPaymentGatewayController::class, 'activate'])->name('activate');
                    Route::post('/{gateway}/deactivate', [TenantPaymentGatewayController::class, 'deactivate'])->name('deactivate');
                    Route::delete('/{gateway}', [TenantPaymentGatewayController::class, 'destroy'])->name('destroy');
                });
            });

            // Bank accounts
            Route::get('/bank-accounts',              [BankAccountController::class, 'index'])->name('bank-accounts.index');
            Route::post('/bank-accounts',             [BankAccountController::class, 'store'])->name('bank-accounts.store');
            Route::put('/bank-accounts/{bankAccount}',    [BankAccountController::class, 'update'])->name('bank-accounts.update');
            Route::delete('/bank-accounts/{bankAccount}', [BankAccountController::class, 'destroy'])->name('bank-accounts.destroy');
            Route::post('/bank-accounts/{bankAccount}/default', [BankAccountController::class, 'setDefault'])->name('bank-accounts.default');

            // Chart of Accounts
            Route::get('/chart-of-accounts',            [AccountController::class, 'index'])->name('chart-of-accounts.index');
            Route::post('/chart-of-accounts',           [AccountController::class, 'store'])->name('chart-of-accounts.store');
            Route::patch('/chart-of-accounts/{account}', [AccountController::class, 'update'])->name('chart-of-accounts.update');
            Route::delete('/chart-of-accounts/{account}', [AccountController::class, 'destroy'])->name('chart-of-accounts.destroy');
        });

        // Team management
        Route::prefix('team')->name('team.')->middleware('throttle:30,1')->group(function () {
            Route::get('/',                      [TeamController::class, 'index'])->name('index');
            Route::post('/invite',               [TeamController::class, 'invite'])->name('invite');
            Route::patch('/{user}/role',         [TeamController::class, 'updateRole'])->name('role');
            Route::post('/{user}/toggle',        [TeamController::class, 'toggleActive'])->name('toggle');
            Route::delete('/{user}',             [TeamController::class, 'destroy'])->name('destroy');
            Route::delete('/invites/{invite}',      [TeamController::class, 'cancelInvite'])->name('invite.cancel');
            Route::post('/invites/{invite}/resend', [TeamController::class, 'resendInvite'])->name('invite.resend');
            Route::post('/{user}/modules',          [TeamController::class, 'updateModuleAccess'])->name('modules');
        });

        // Manage Accounting Partners (client side)
        Route::prefix('partners')->name('partners.')->middleware('throttle:20,1')->group(function () {
            Route::get('/manage',                 [FirmClientLinkController::class, 'indexAsClient'])->name('manage.index');
            Route::post('/manage/request',        [FirmClientLinkController::class, 'requestByClient'])->name('manage.request');
            Route::post('/manage/{link}/approve', [FirmClientLinkController::class, 'approve'])->name('manage.approve');
            Route::post('/manage/{link}/revoke',  [FirmClientLinkController::class, 'revoke'])->name('manage.revoke');
        });
    });

    // ── Accounting Partner (firm side: viewing/entering is admin+accountant, mutating is admin only) ──
    Route::middleware('role:admin,accountant')->prefix('partners')->name('partners.')->group(function () {
        Route::get('/clients',               [FirmClientLinkController::class, 'indexAsFirm'])->name('clients.index');
        Route::post('/clients/{link}/enter', [FirmClientLinkController::class, 'enter'])->name('clients.enter');
    });
    Route::post('/partners/exit', [FirmClientLinkController::class, 'exit'])->name('partners.exit'); // mirrors superadmin.exit-impersonate — no role gate

    Route::middleware(['role:admin', 'throttle:20,1'])->prefix('partners')->name('partners.')->group(function () {
        Route::post('/clients/request',        [FirmClientLinkController::class, 'requestByFirm'])->name('clients.request');
        Route::post('/clients/{link}/approve', [FirmClientLinkController::class, 'approve'])->name('clients.approve');
        Route::post('/clients/{link}/revoke',  [FirmClientLinkController::class, 'revoke'])->name('clients.revoke');
        Route::get('/clients/new',             [FirmClientLinkController::class, 'createClientForm'])->name('clients.create');
        Route::post('/clients/new',            [FirmClientLinkController::class, 'createClient'])->name('clients.store');
    });

    // ── Admin + Accountant ────────────────────────────────────────────────────
    Route::middleware('role:admin,accountant')->group(function () {

        // Online payment payouts. The plan is checked in the controller.
        Route::prefix('payouts')->name('payouts.')->group(function () {
            Route::get('/', [GatewayPayoutController::class, 'index'])->name('index');
            Route::post('/', [GatewayPayoutController::class, 'store'])->name('store');
            Route::delete('/{payout}', [GatewayPayoutController::class, 'destroy'])->name('destroy');
        });

        // Customers & Vendors quick-create
        Route::post('/customers/quick', [CustomerController::class, 'quickStore'])->name('customers.quick-store');
        Route::post('/vendors/quick',   [VendorController::class,  'quickStore'])->name('vendors.quick-store');

        // Vendors
        Route::get('/vendors',               [VendorController::class, 'index'])->name('vendors.index');
        Route::get('/vendors/{vendor}/edit',  [VendorController::class, 'edit'])->name('vendors.edit');
        Route::put('/vendors/{vendor}',       [VendorController::class, 'update'])->name('vendors.update');
        Route::delete('/vendors/{vendor}',    [VendorController::class, 'destroy'])->name('vendors.destroy');

        // Quotes / Proforma Invoices
        Route::prefix('quotes')->name('quotes.')->middleware('module:invoices')->group(function () {
            Route::get('/',                [QuoteController::class, 'index'])->name('index');
            Route::get('/create',          [QuoteController::class, 'create'])->name('create');
            Route::post('/preview',        [QuoteController::class, 'preview'])->name('preview');
            Route::post('/',               [QuoteController::class, 'store'])->name('store');
            Route::get('/{quote}',         [QuoteController::class, 'show'])->name('show');
            Route::get('/{quote}/edit',    [QuoteController::class, 'edit'])->name('edit');
            Route::put('/{quote}',         [QuoteController::class, 'update'])->name('update');
            Route::delete('/{quote}',      [QuoteController::class, 'destroy'])->name('destroy');
            Route::post('/{quote}/send',   [QuoteController::class, 'send'])->name('send');
            Route::post('/{quote}/accept', [QuoteController::class, 'accept'])->name('accept');
            Route::post('/{quote}/decline',[QuoteController::class, 'decline'])->name('decline');
            Route::get('/{quote}/pdf',     [QuoteController::class, 'downloadPdf'])->name('pdf');
        });

        // Invoices
        Route::prefix('invoices')->name('invoices.')->middleware('module:invoices')->group(function () {
            Route::get('/',               [InvoiceController::class, 'index'])->name('index');
            Route::get('/create',         [InvoiceController::class, 'create'])->name('create');
            Route::post('/preview',       [InvoiceController::class, 'preview'])->name('preview');
            Route::post('/',              [InvoiceController::class, 'store'])->name('store');
            Route::get('/import',         [InvoiceController::class, 'importForm'])->name('import');
            Route::post('/import',        [InvoiceController::class, 'import'])->name('import.process');
            Route::get('/sample',         [InvoiceController::class, 'downloadSample'])->name('sample');
            Route::get('/{invoice}',      [InvoiceController::class, 'show'])->name('show');
            Route::get('/{invoice}/edit', [InvoiceController::class, 'edit'])->name('edit');
            Route::put('/{invoice}',      [InvoiceController::class, 'update'])->name('update');
            Route::delete('/{invoice}',   [InvoiceController::class, 'destroy'])->name('destroy');
            Route::post('/{invoice}/payment',    [InvoiceController::class, 'recordPayment'])->name('payment');
            Route::get('/{invoice}/pdf',         [InvoiceController::class, 'downloadPdf'])->name('pdf');
            Route::get('/{invoice}/payments/{payment}/receipt', [InvoiceController::class, 'printThermalReceipt'])->name('payment.receipt');
            Route::post('/{invoice}/send',       [InvoiceController::class, 'sendEmail'])->name('send');
            Route::post('/{invoice}/void',       [InvoiceController::class, 'void'])->name('void');
            Route::post('/{invoice}/submit-firs',[InvoiceController::class, 'submitToFirs'])->name('submit-firs')->middleware('plan:firs');
        });

        // Transactions & Expenses
        Route::prefix('transactions')->name('transactions.')->group(function () {
            Route::get('/',             [TransactionController::class, 'index'])->name('index');
            Route::get('/export/excel', [TransactionController::class, 'exportExcel'])->name('export.excel');
            Route::get('/export/pdf',   [TransactionController::class, 'exportPdf'])->name('export.pdf');
            Route::get('/create',       [TransactionController::class, 'create'])->name('create');
            Route::post('/',            [TransactionController::class, 'store'])->name('store');
            Route::middleware('module:expenses')->group(function () {
                Route::get('/expenses',                    [TransactionController::class, 'expenses'])->name('expenses');
                Route::post('/expenses',                   [TransactionController::class, 'storeExpense'])->name('expenses.store');
                Route::get('/expenses/{expense}/edit',     [TransactionController::class, 'editExpense'])->name('expenses.edit');
                Route::put('/expenses/{expense}',          [TransactionController::class, 'updateExpense'])->name('expenses.update');
                Route::delete('/expenses/{expense}',       [TransactionController::class, 'destroyExpense'])->name('expenses.destroy');
                Route::post('/expenses/{expense}/approve', [TransactionController::class, 'approveExpense'])->name('expenses.approve');
                Route::post('/expenses/{expense}/unapprove', [TransactionController::class, 'unapproveExpense'])->name('expenses.unapprove');
                Route::post('/expenses/{expense}/reject',  [TransactionController::class, 'rejectExpense'])->name('expenses.reject');
                Route::post('/expenses/{expense}/pay',     [TransactionController::class, 'payExpense'])->name('expenses.pay');
                Route::post('/expenses/{expense}/unpay',   [TransactionController::class, 'unpayExpense'])->name('expenses.unpay');
                Route::get('/expenses/{expense}/receipt',  [TransactionController::class, 'receipt'])->name('expenses.receipt');
            });
            Route::get('/{id}',         [TransactionController::class, 'show'])->name('show')->whereNumber('id');
        });

        // Tax Compliance
        Route::prefix('tax')->name('tax.')->group(function () {
            Route::get('/', [TaxController::class, 'dashboard'])->name('dashboard');
            Route::prefix('vat')->name('vat.')->group(function () {
                Route::get('/',                    [TaxController::class, 'vatIndex'])->name('index');
                Route::get('/compute',             [TaxController::class, 'vatCompute'])->name('compute');
                Route::post('/{vatReturn}/filed',     [TaxController::class, 'vatFiled'])->name('filed');
                Route::post('/{vatReturn}/paid',      [TaxController::class, 'vatPaid'])->name('paid');
                Route::post('/{vatReturn}/amend',     [TaxController::class, 'vatAmend'])->name('amend');
            });
            Route::prefix('wht')->name('wht.')->group(function () {
                Route::get('/',                    [TaxController::class, 'whtIndex'])->name('index');
                Route::post('/{whtRecord}/remit',  [TaxController::class, 'whtRemit'])->name('remit');
            });
            Route::prefix('cit')->name('cit.')->group(function () {
                Route::get('/',                    [TaxController::class, 'citIndex'])->name('index');
                Route::get('/compute',             [TaxController::class, 'citCompute'])->name('compute');
                Route::post('/{citRecord}/filed',  [TaxController::class, 'citFiled'])->name('filed');
            });
        });

        // Payroll (also requires plan:payroll)
        Route::prefix('payroll')->name('payroll.')->middleware('plan:payroll')->group(function () {
            Route::get('/',               [PayrollController::class, 'index'])->name('index');
            Route::get('/create',         [PayrollController::class, 'create'])->name('create');
            Route::post('/',              [PayrollController::class, 'store'])->name('store');
            Route::get('/employees',                 [PayrollController::class, 'employees'])->name('employees');
            Route::get('/employees/import',          [PayrollController::class, 'importEmployeesForm'])->name('employees.import');
            Route::post('/employees/import',         [PayrollController::class, 'importEmployees'])->name('employees.import.process');
            Route::get('/employees/sample',          [PayrollController::class, 'downloadEmployeeSample'])->name('employees.sample');
            Route::get('/employees/create',          [PayrollController::class, 'createEmployee'])->name('employees.create');
            Route::post('/employees',                [PayrollController::class, 'storeEmployee'])->name('employees.store');
            Route::get('/employees/{employee}/edit', [PayrollController::class, 'editEmployee'])->name('employees.edit');
            Route::put('/employees/{employee}',      [PayrollController::class, 'updateEmployee'])->name('employees.update');
            Route::get('/item/{item}/payslip',       [PayrollController::class, 'payslip'])->name('payslip');
            Route::get('/{payroll}',                 [PayrollController::class, 'show'])->name('show')->whereNumber('payroll');
            Route::post('/{payroll}/approve',        [PayrollController::class, 'approve'])->name('approve')->whereNumber('payroll');
            Route::post('/{payroll}/recompute',      [PayrollController::class, 'recompute'])->name('recompute')->whereNumber('payroll');
            Route::get('/{payroll}/export/pdf',      [PayrollController::class, 'downloadPdf'])->name('export.pdf')->whereNumber('payroll');
            Route::get('/{payroll}/export/excel',    [PayrollController::class, 'downloadExcel'])->name('export.excel')->whereNumber('payroll');
        });

        // ── Inventory ─────────────────────────────────────────────────────────────
        Route::prefix('inventory')->name('inventory.')->middleware('plan:inventory')->group(function () {

            // Categories (inline CRUD — no edit/show pages)
            Route::prefix('categories')->name('categories.')->group(function () {
                Route::get('/',          [InventoryCategoryController::class, 'index'])->name('index');
                Route::post('/',         [InventoryCategoryController::class, 'store'])->name('store');
                Route::put('/{category}',[InventoryCategoryController::class, 'update'])->name('update');
                Route::delete('/{category}',[InventoryCategoryController::class, 'destroy'])->name('destroy');
            });

            // Units of Measure (inline CRUD — no edit/show pages)
            Route::prefix('units')->name('units.')->group(function () {
                Route::get('/',       [InventoryUnitController::class, 'index'])->name('index');
                Route::post('/',      [InventoryUnitController::class, 'store'])->name('store');
                Route::put('/{unit}', [InventoryUnitController::class, 'update'])->name('update');
                Route::delete('/{unit}', [InventoryUnitController::class, 'destroy'])->name('destroy');
            });

            // Alerts
            Route::post('/alerts/{alert}/dismiss',  [InventoryAlertController::class, 'dismiss'])->name('alerts.dismiss');
            Route::post('/alerts/dismiss-all',      [InventoryAlertController::class, 'dismissAll'])->name('alerts.dismiss-all');

            // Bulk Import
            Route::prefix('import')->name('import.')->group(function () {
                Route::get('/',         [InventoryImportController::class, 'index'])->name('index');
                Route::get('/sample',   [InventoryImportController::class, 'sample'])->name('sample');
                Route::get('/preview',  [InventoryImportController::class, 'showPreview'])->name('preview');
                Route::post('/preview', [InventoryImportController::class, 'preview'])->name('preview.store');
                Route::post('/commit',  [InventoryImportController::class, 'commit'])->name('commit');
                Route::post('/cancel',  [InventoryImportController::class, 'cancel'])->name('cancel');
            });

            // Items
            Route::prefix('items')->name('items.')->group(function () {
                Route::get('/',                           [InventoryItemController::class, 'index'])->name('index');
                Route::get('/create',                     [InventoryItemController::class, 'create'])->name('create');
                Route::post('/',                          [InventoryItemController::class, 'store'])->name('store');
                Route::get('/{inventoryItem}',            [InventoryItemController::class, 'show'])->name('show');
                Route::get('/{inventoryItem}/edit',       [InventoryItemController::class, 'edit'])->name('edit');
                Route::put('/{inventoryItem}',            [InventoryItemController::class, 'update'])->name('update');
                Route::delete('/{inventoryItem}',         [InventoryItemController::class, 'destroy'])->name('destroy');
                Route::post('/{inventoryItem}/adjust',    [InventoryItemController::class, 'adjustStock'])->name('adjust');
            });

            // Restock Requests
            Route::prefix('restock')->name('restock.')->group(function () {
                Route::get('/',                              [RestockRequestController::class, 'index'])->name('index');
                Route::get('/create',                        [RestockRequestController::class, 'create'])->name('create');
                Route::post('/',                             [RestockRequestController::class, 'store'])->name('store');
                Route::get('/{restockRequest}',              [RestockRequestController::class, 'show'])->name('show');
                Route::post('/{restockRequest}/approve',     [RestockRequestController::class, 'approve'])->name('approve');
                Route::post('/{restockRequest}/reject',      [RestockRequestController::class, 'reject'])->name('reject');
                Route::post('/{restockRequest}/receive',     [RestockRequestController::class, 'receive'])->name('receive');
                Route::post('/{restockRequest}/pay',         [RestockRequestController::class, 'pay'])->name('pay');
                Route::post('/{restockRequest}/cancel',      [RestockRequestController::class, 'cancel'])->name('cancel');
            });

            // Locations (CRUD + session switcher)
            Route::prefix('locations')->name('locations.')->group(function () {
                Route::get('/',                          [LocationController::class, 'index'])->name('index');
                Route::post('/',                         [LocationController::class, 'store'])->name('store');
                Route::put('/{location}',                [LocationController::class, 'update'])->name('update');
                Route::delete('/{location}',             [LocationController::class, 'destroy'])->name('destroy');
                Route::post('/switch',                   [LocationController::class, 'switchLocation'])->name('switch');
            });

            // Stock Transfers
            Route::prefix('transfers')->name('transfers.')->group(function () {
                Route::get('/',       [StockTransferController::class, 'index'])->name('index');
                Route::get('/create', [StockTransferController::class, 'create'])->name('create');
                Route::post('/',      [StockTransferController::class, 'store'])->name('store');
            });

            // Supplier Bills
            Route::get('/bills', [SupplierBillController::class, 'index'])->name('bills.index');

            // Sales Orders
            Route::prefix('sales')->name('sales.')->group(function () {
                Route::get('/',                             [SalesOrderController::class, 'index'])->name('index');
                Route::get('/create',                       [SalesOrderController::class, 'create'])->name('create');
                Route::post('/',                            [SalesOrderController::class, 'store'])->name('store');
                Route::get('/{salesOrder}',                 [SalesOrderController::class, 'show'])->name('show');
                Route::get('/{salesOrder}/edit',            [SalesOrderController::class, 'edit'])->name('edit');
                Route::put('/{salesOrder}',                 [SalesOrderController::class, 'update'])->name('update');
                Route::post('/{salesOrder}/confirm',        [SalesOrderController::class, 'confirm'])->name('confirm');
                Route::post('/{salesOrder}/cancel',         [SalesOrderController::class, 'cancel'])->name('cancel');
                Route::get('/{salesOrder}/invoice/pdf',     [SalesOrderController::class, 'invoicePdf'])->name('invoice.pdf');
            });

            // Inventory Reports
            Route::prefix('reports')->name('reports.')->middleware('plan:inventory_reports')->group(function () {
                Route::get('/stock-valuation',        [InventoryReportController::class, 'stockValuation'])->name('stock-valuation');
                Route::get('/stock-valuation/pdf',    [InventoryReportController::class, 'stockValuationPdf'])->name('stock-valuation.pdf');
                Route::get('/stock-valuation/excel',  [InventoryReportController::class, 'stockValuationExcel'])->name('stock-valuation.excel');
                Route::get('/low-stock',              [InventoryReportController::class, 'lowStock'])->name('low-stock');
                Route::get('/low-stock/pdf',          [InventoryReportController::class, 'lowStockPdf'])->name('low-stock.pdf');
                Route::get('/low-stock/excel',        [InventoryReportController::class, 'lowStockExcel'])->name('low-stock.excel');
                Route::get('/movements',              [InventoryReportController::class, 'movements'])->name('movements');
                Route::get('/movements/pdf',          [InventoryReportController::class, 'movementsPdf'])->name('movements.pdf');
                Route::get('/movements/excel',        [InventoryReportController::class, 'movementsExcel'])->name('movements.excel');
                Route::get('/sales-by-item',          [InventoryReportController::class, 'salesByItem'])->name('sales-by-item');
                Route::get('/sales-by-item/pdf',      [InventoryReportController::class, 'salesByItemPdf'])->name('sales-by-item.pdf');
                Route::get('/sales-by-item/excel',    [InventoryReportController::class, 'salesByItemExcel'])->name('sales-by-item.excel');
                Route::get('/sales-by-period',        [InventoryReportController::class, 'salesByPeriod'])->name('sales-by-period');
                Route::get('/sales-by-period/pdf',    [InventoryReportController::class, 'salesByPeriodPdf'])->name('sales-by-period.pdf');
                Route::get('/sales-by-period/excel',  [InventoryReportController::class, 'salesByPeriodExcel'])->name('sales-by-period.excel');
                Route::get('/restock-history',        [InventoryReportController::class, 'restockHistory'])->name('restock-history');
                Route::get('/restock-history/pdf',    [InventoryReportController::class, 'restockHistoryPdf'])->name('restock-history.pdf');
                Route::get('/restock-history/excel',  [InventoryReportController::class, 'restockHistoryExcel'])->name('restock-history.excel');
                // Advanced reports
                Route::get('/slow-moving',            [InventoryReportController::class, 'slowMoving'])->name('slow-moving');
                Route::get('/slow-moving/pdf',        [InventoryReportController::class, 'slowMovingPdf'])->name('slow-moving.pdf');
                Route::get('/slow-moving/excel',      [InventoryReportController::class, 'slowMovingExcel'])->name('slow-moving.excel');
                Route::get('/fast-moving',            [InventoryReportController::class, 'fastMoving'])->name('fast-moving');
                Route::get('/fast-moving/pdf',        [InventoryReportController::class, 'fastMovingPdf'])->name('fast-moving.pdf');
                Route::get('/fast-moving/excel',      [InventoryReportController::class, 'fastMovingExcel'])->name('fast-moving.excel');
                Route::get('/reorder-analysis',       [InventoryReportController::class, 'reorderAnalysis'])->name('reorder-analysis');
                Route::get('/reorder-analysis/pdf',   [InventoryReportController::class, 'reorderAnalysisPdf'])->name('reorder-analysis.pdf');
                Route::get('/reorder-analysis/excel', [InventoryReportController::class, 'reorderAnalysisExcel'])->name('reorder-analysis.excel');
            });
        });

        // ── Maintenance & Asset Management ────────────────────────────────────────
        Route::prefix('maintenance')->name('maintenance.')->middleware('plan:maintenance')->group(function () {
            Route::get('/', MaintenanceDashboardController::class)->name('dashboard');

            // Assets
            Route::resource('assets', MaintenanceAssetController::class);

            // PM Schedules
            Route::resource('schedules', MaintenanceScheduleController::class)->except(['show', 'edit', 'update']);
            Route::post('schedules/{schedule}/toggle', [MaintenanceScheduleController::class, 'toggleActive'])->name('schedules.toggle');

            // Work Orders
            Route::resource('work-orders', MaintenanceWorkOrderController::class)->except(['edit', 'update', 'destroy']);
            Route::post('work-orders/{workOrder}/start',    [MaintenanceWorkOrderController::class, 'start'])->name('work-orders.start');
            Route::post('work-orders/{workOrder}/complete', [MaintenanceWorkOrderController::class, 'complete'])->name('work-orders.complete');
            Route::post('work-orders/{workOrder}/close',    [MaintenanceWorkOrderController::class, 'close'])->name('work-orders.close');
            Route::post('work-orders/{workOrder}/parts',    [MaintenanceWorkOrderController::class, 'addPart'])->name('work-orders.parts.add');
            Route::delete('work-orders/{workOrder}/parts/{part}', [MaintenanceWorkOrderController::class, 'removePart'])->name('work-orders.parts.remove');
            Route::post('work-orders/{workOrder}/labor',    [MaintenanceWorkOrderController::class, 'logLabor'])->name('work-orders.labor');

            // Breakdowns
            Route::resource('breakdowns', MaintenanceBreakdownController::class)->except(['edit', 'update']);
            Route::post('breakdowns/{breakdown}/resolve', [MaintenanceBreakdownController::class, 'resolve'])->name('breakdowns.resolve');
            Route::post('breakdowns/{breakdown}/close',   [MaintenanceBreakdownController::class, 'close'])->name('breakdowns.close');
        });

        // ── Manufacturing ──────────────────────────────────────────────────────────
        Route::prefix('manufacturing')->name('manufacturing.')->middleware('plan:manufacturing')->group(function () {

            // Bills of Materials
            Route::prefix('boms')->name('boms.')->group(function () {
                Route::get('/',          [BomController::class, 'index'])->name('index');
                Route::post('/',         [BomController::class, 'store'])->name('store');
                Route::put('/{bom}',     [BomController::class, 'update'])->name('update');
                Route::delete('/{bom}',  [BomController::class, 'destroy'])->name('destroy');
            });

            // Production Orders
            Route::prefix('production')->name('production.')->group(function () {
                Route::get('/',                              [ProductionOrderController::class, 'index'])->name('index');
                Route::get('/create',                        [ProductionOrderController::class, 'create'])->name('create');
                Route::post('/',                             [ProductionOrderController::class, 'store'])->name('store');
                Route::get('/{productionOrder}',             [ProductionOrderController::class, 'show'])->name('show');
                Route::post('/{productionOrder}/start',            [ProductionOrderController::class, 'start'])->name('start');
                Route::post('/{productionOrder}/complete',         [ProductionOrderController::class, 'complete'])->name('complete');
                Route::post('/{productionOrder}/cancel',           [ProductionOrderController::class, 'cancel'])->name('cancel');
                Route::post('/{productionOrder}/restock-shortfalls', [ProductionOrderController::class, 'requestRestock'])->name('restock-shortfalls');
            });
        });

        // ── Online Storefront ─────────────────────────────────────────────────────
        Route::prefix('storefront')->name('storefront.')->middleware('plan:storefront')->group(function () {
            Route::get('/settings',         [StorefrontSettingsController::class, 'edit'])->name('settings');
            Route::post('/settings',        [StorefrontSettingsController::class, 'update'])->name('settings.update');
            Route::post('/settings/banner', [StorefrontSettingsController::class, 'uploadBanner'])->name('settings.banner.upload');
            Route::delete('/settings/banner', [StorefrontSettingsController::class, 'deleteBanner'])->name('settings.banner.delete');
            Route::post('/directory',       [\App\Http\Controllers\DirectoryListingController::class, 'update'])->name('directory.update');
            Route::get('/directory/preview', [\App\Http\Controllers\DirectoryListingController::class, 'preview'])->name('directory.preview');
            Route::get('/directory',         [\App\Http\Controllers\DirectoryResultsController::class, 'index'])->name('directory.results');
            Route::put('/directory/reviews/{review}/reply', [\App\Http\Controllers\DirectoryResultsController::class, 'reply'])->whereNumber('review')->name('directory.reviews.reply');
            Route::post('/directory/feature', [\App\Http\Controllers\DirectoryResultsController::class, 'feature'])->middleware('throttle:6,1,directory-feature')->name('directory.feature');
            Route::get('/directory/feature/callback', [\App\Http\Controllers\DirectoryResultsController::class, 'featureCallback'])->name('directory.feature.callback');

            Route::get('/categories',                     [StorefrontCategoryController::class, 'index'])->name('categories.index');
            Route::post('/categories',                    [StorefrontCategoryController::class, 'store'])->name('categories.store');
            Route::put('/categories/{storefrontCategory}', [StorefrontCategoryController::class, 'update'])->name('categories.update');
            Route::delete('/categories/{storefrontCategory}', [StorefrontCategoryController::class, 'destroy'])->name('categories.destroy');

            Route::get('/products',                            [StorefrontProductController::class, 'index'])->name('products.index');
            Route::post('/products/{inventoryItem}/publish',   [StorefrontProductController::class, 'publish'])->name('products.publish');
            Route::post('/products/{inventoryItem}/unpublish', [StorefrontProductController::class, 'unpublish'])->name('products.unpublish');
            Route::patch('/products/{storefrontProduct}',      [StorefrontProductController::class, 'updateDescription'])->name('products.update');
            Route::post('/products/{storefrontProduct}/images', [StorefrontProductController::class, 'uploadImage'])->name('products.images.upload');
            Route::delete('/products/images/{image}',          [StorefrontProductController::class, 'deleteImage'])->name('products.images.delete');

            Route::get('/services',                            [StorefrontServiceController::class, 'index'])->name('services.index');
            Route::post('/services',                           [StorefrontServiceController::class, 'store'])->name('services.store');
            Route::put('/services/{storefrontService}',        [StorefrontServiceController::class, 'update'])->name('services.update');
            Route::delete('/services/{storefrontService}',     [StorefrontServiceController::class, 'destroy'])->name('services.destroy');
            Route::post('/services/{storefrontService}/publish',   [StorefrontServiceController::class, 'publish'])->name('services.publish');
            Route::post('/services/{storefrontService}/unpublish', [StorefrontServiceController::class, 'unpublish'])->name('services.unpublish');
            Route::post('/services/{storefrontService}/images', [StorefrontServiceController::class, 'uploadImage'])->name('services.images.upload');
            Route::delete('/services/images/{image}',          [StorefrontServiceController::class, 'deleteImage'])->name('services.images.delete');

            Route::get('/orders',                    [StorefrontOrderController::class, 'index'])->name('orders.index');
            Route::get('/orders/{storefrontOrder}',  [StorefrontOrderController::class, 'show'])->name('orders.show');
            Route::post('/orders/{storefrontOrder}/accept', [StorefrontOrderController::class, 'accept'])->name('orders.accept');
            Route::post('/orders/{storefrontOrder}/reject', [StorefrontOrderController::class, 'reject'])->name('orders.reject');
        });

        // Reports
        Route::prefix('reports')->name('reports.')->middleware('module:reports')->group(function () {
            Route::get('/',                   [ReportController::class, 'index'])->name('index');
            Route::get('/profit-loss',        [ReportController::class, 'profitAndLoss'])->name('pl');
            Route::get('/profit-loss/pdf',    [ReportController::class, 'profitAndLossPdf'])->name('pl.pdf');
            Route::get('/profit-loss/excel',  [ReportController::class, 'profitAndLossExcel'])->name('pl.excel');
            Route::middleware('plan:advanced_reports')->group(function () {
                Route::get('/balance-sheet',      [ReportController::class, 'balanceSheet'])->name('bs');
                Route::get('/balance-sheet/pdf',  [ReportController::class, 'balanceSheetPdf'])->name('bs.pdf');
                Route::get('/balance-sheet/excel',[ReportController::class, 'balanceSheetExcel'])->name('bs.excel');
                Route::get('/trial-balance',      [ReportController::class, 'trialBalance'])->name('tb');
                Route::get('/ledger',             [ReportController::class, 'ledger'])->name('ledger');
                Route::get('/ledger/pdf',         [ReportController::class, 'ledgerPdf'])->name('ledger.pdf');
                Route::get('/ledger/excel',       [ReportController::class, 'ledgerExcel'])->name('ledger.excel');
            });
            Route::get('/vat',                [ReportController::class, 'vatReport'])->name('vat');
            Route::get('/cit',                [ReportController::class, 'citReport'])->name('cit');
            Route::get('/tax-summary',        [ReportController::class, 'taxSummary'])->name('tax-summary');
        });

        // Activity Log
        Route::get('/activity', [ActivityLogController::class, 'index'])->name('activity.index');
    });

});

// ─── Super Admin (platform owner) routes ────────────────────────────────────
Route::middleware(['auth', 'superadmin'])
    ->prefix('superadmin')
    ->name('superadmin.')
    ->group(function () {

        Route::get('/',           [SuperAdminController::class, 'dashboard'])->name('dashboard');
        Route::get('/companies',  [SuperAdminController::class, 'companies'])->name('companies');

        // Subscription transactions
        Route::get('/transactions',              [SuperAdminController::class, 'transactions'])->name('transactions');
        Route::get('/transactions/export/excel', [SuperAdminController::class, 'transactionsExportExcel'])->name('transactions.export.excel');
        Route::get('/transactions/export/pdf',   [SuperAdminController::class, 'transactionsExportPdf'])->name('transactions.export.pdf');

        // Plans CRUD
        Route::prefix('plans')->name('plans.')->group(function () {
            Route::get('/',            [PlanController::class, 'index'])->name('index');
            Route::get('/create',      [PlanController::class, 'create'])->name('create');
            Route::post('/',           [PlanController::class, 'store'])->name('store');
            Route::get('/{plan}/edit', [PlanController::class, 'edit'])->name('edit');
            Route::put('/{plan}',      [PlanController::class, 'update'])->name('update');
            Route::delete('/{plan}',   [PlanController::class, 'destroy'])->name('destroy');
        });

        // Payment gateway credentials
        Route::prefix('payment-gateway')->name('payment-gateway.')->group(function () {
            Route::get('/',  [PaymentGatewayController::class, 'index'])->name('index');
            Route::post('/', [PaymentGatewayController::class, 'store'])->name('store');
        });

        // Notification delivery log
        Route::prefix('notification-logs')->name('notification-logs.')->group(function () {
            Route::get('/', [NotificationLogController::class, 'index'])->name('index');
            Route::post('/{notificationLog}/resend', [NotificationLogController::class, 'resend'])->name('resend');
        });

        // Queue health / failed job management
        Route::prefix('queue')->name('queue.')->group(function () {
            Route::get('/',                 [QueueMonitorController::class, 'index'])->name('index');
            Route::post('/retry-all',       [QueueMonitorController::class, 'retryAll'])->name('retry-all');
            Route::post('/{uuid}/retry',    [QueueMonitorController::class, 'retry'])->name('retry');
            Route::delete('/{uuid}',        [QueueMonitorController::class, 'destroy'])->name('destroy');
            Route::post('/restart-workers', [QueueMonitorController::class, 'restartWorkers'])->name('restart-workers');
        });

        Route::prefix('companies/{tenant}')->name('companies.')->group(function () {
            Route::get('/',                   [SuperAdminController::class, 'showCompany'])->name('show');
            Route::post('/toggle',            [SuperAdminController::class, 'toggleActive'])->name('toggle');
            Route::patch('/subscription',     [SuperAdminController::class, 'updateSubscription'])->name('subscription');
            Route::post('/extend-trial',      [SuperAdminController::class, 'extendTrial'])->name('extend-trial');
            Route::post('/remind',            [SuperAdminController::class, 'sendReminder'])->name('remind');
            Route::post('/impersonate',       [SuperAdminController::class, 'impersonate'])->name('impersonate');
        });

        // System notifications
        Route::resource('notifications', SystemNotificationController::class)
            ->except(['edit', 'update']);

        // Referral report
        Route::get('/referrals', [ReferralReportController::class, 'index'])->name('referrals.index');

        // Enterprise billing overview
        Route::get('/enterprise', [EnterpriseController::class, 'index'])->name('enterprise.index');

        // Enterprise billing per tenant
        Route::prefix('enterprises/{tenant}')->name('enterprises.')->group(function () {
            // Agreements
            Route::prefix('agreements')->name('agreements.')->group(function () {
                Route::get('/',               [EnterpriseAgreementController::class, 'index'])->name('index');
                Route::get('/create',         [EnterpriseAgreementController::class, 'create'])->name('create');
                Route::post('/',              [EnterpriseAgreementController::class, 'store'])->name('store');
                Route::get('/{agreement}/edit',[EnterpriseAgreementController::class, 'edit'])->name('edit');
                Route::put('/{agreement}',    [EnterpriseAgreementController::class, 'update'])->name('update');
            });
            // Platform invoices
            Route::prefix('invoices')->name('invoices.')->group(function () {
                Route::get('/',              [PlatformInvoiceController::class, 'index'])->name('index');
                Route::get('/create',        [PlatformInvoiceController::class, 'create'])->name('create');
                Route::post('/',             [PlatformInvoiceController::class, 'store'])->name('store');
                Route::get('/{invoice}',     [PlatformInvoiceController::class, 'show'])->name('show');
                Route::post('/{invoice}/send',     [PlatformInvoiceController::class, 'send'])->name('send');
                Route::post('/{invoice}/mark-paid',[PlatformInvoiceController::class, 'markPaid'])->name('mark-paid');
                Route::post('/{invoice}/void',     [PlatformInvoiceController::class, 'void'])->name('void');
                Route::get('/{invoice}/pdf',       [PlatformInvoiceController::class, 'pdf'])->name('pdf');
            });
        });

        // Shop directory moderation
        Route::prefix('directory')->name('directory.')->group(function () {
            Route::get('/',                      [\App\Http\Controllers\SuperAdmin\DirectoryModerationController::class, 'index'])->name('index');
            Route::get('/{storefront}/review',     [\App\Http\Controllers\SuperAdmin\DirectoryModerationController::class, 'review'])->whereNumber('storefront')->name('review');
            Route::get('/{storefront}/preview',    [\App\Http\Controllers\SuperAdmin\DirectoryModerationController::class, 'preview'])->whereNumber('storefront')->name('preview');
            Route::post('/{storefront}/approve',   [\App\Http\Controllers\SuperAdmin\DirectoryModerationController::class, 'approve'])->name('approve');
            Route::post('/{storefront}/reject',    [\App\Http\Controllers\SuperAdmin\DirectoryModerationController::class, 'reject'])->name('reject');
            Route::post('/{storefront}/suspend',   [\App\Http\Controllers\SuperAdmin\DirectoryModerationController::class, 'suspend'])->name('suspend');
            Route::post('/{storefront}/reinstate', [\App\Http\Controllers\SuperAdmin\DirectoryModerationController::class, 'reinstate'])->name('reinstate');
            Route::post('/{storefront}/checked', [\App\Http\Controllers\SuperAdmin\DirectoryModerationController::class, 'checked'])->whereNumber('storefront')->name('checked');
            Route::post('/{storefront}/feature', [\App\Http\Controllers\SuperAdmin\DirectoryModerationController::class, 'feature'])->whereNumber('storefront')->name('feature');
            Route::delete('/{storefront}/feature', [\App\Http\Controllers\SuperAdmin\DirectoryModerationController::class, 'endFeature'])->whereNumber('storefront')->name('feature.end');
            Route::post('/reviews/{review}/publish', [\App\Http\Controllers\SuperAdmin\DirectoryModerationController::class, 'publishReview'])->whereNumber('review')->name('reviews.publish');
            Route::post('/reviews/{review}/hide', [\App\Http\Controllers\SuperAdmin\DirectoryModerationController::class, 'hideReview'])->whereNumber('review')->name('reviews.hide');
            Route::delete('/reviews/{review}/reply', [\App\Http\Controllers\SuperAdmin\DirectoryModerationController::class, 'removeReply'])->whereNumber('review')->name('reviews.reply');
            Route::post('/items/{type}/{id}/clear', [\App\Http\Controllers\SuperAdmin\DirectoryModerationController::class, 'clearItem'])->whereIn('type', ['product', 'service'])->whereNumber('id')->name('items.clear');
            Route::post('/items/{type}/{id}/hide',  [\App\Http\Controllers\SuperAdmin\DirectoryModerationController::class, 'hideItem'])->whereIn('type', ['product', 'service'])->whereNumber('id')->name('items.hide');
        });

        Route::post('/bulk-reminder',        [SuperAdminController::class, 'sendBulkReminder'])->name('bulk-reminder');
        Route::get('/audit-logs',            [SuperAdminController::class, 'auditLogs'])->name('audit-logs');

        // Database export / migration tool
        Route::get('/database/export',  [DatabaseExportController::class, 'index'])->name('database.export');
        Route::post('/database/export', [DatabaseExportController::class, 'export'])->name('database.export.download');

        // Backup dashboard
        Route::get('/backups',      [BackupController::class, 'index'])->name('backups.index');
        Route::post('/backups/run', [BackupController::class, 'runNow'])->name('backups.run');
    });

// Exit impersonation (accessible while impersonating, outside superadmin middleware)
Route::middleware(['auth'])
    ->post('/superadmin/exit-impersonate', [SuperAdminController::class, 'exitImpersonate'])
    ->name('superadmin.exit-impersonate');

// Auth routes (provided by Laravel Breeze/built-in)
require __DIR__ . '/auth.php';
