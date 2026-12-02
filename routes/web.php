<?php

use App\Http\Controllers\Admin;
use App\Http\Controllers\Auth\CommitteeLoginController;
use App\Http\Controllers\Auth\MemberLoginController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\OtpLoginController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\Member;
use App\Http\Controllers\PushSubscriptionController;
use App\Http\Controllers\Site;
use App\Http\Controllers\Webhooks;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Language
|--------------------------------------------------------------------------
*/

Route::get('/lang/{locale}', LocaleController::class)
    ->whereIn('locale', ['en', 'bn'])
    ->name('locale.switch');

/*
|--------------------------------------------------------------------------
| Website
|--------------------------------------------------------------------------
*/

Route::get('/', Site\HomeController::class)->name('home');

Route::get('/events', [Site\EventController::class, 'index'])->name('events.index');
Route::get('/events/{event:slug}', [Site\EventController::class, 'show'])->name('events.show');
Route::get('/news', [Site\NewsController::class, 'index'])->name('news.index');
Route::get('/news/{post:slug}', [Site\NewsController::class, 'show'])->name('news.show');
Route::get('/notices', [Site\NoticeController::class, 'index'])->name('notices.index');
Route::get('/notices/{notice:slug}', [Site\NoticeController::class, 'show'])->name('notices.show');

Route::controller(Site\PageController::class)->group(function () {
    Route::get('/catering', 'catering')->name('catering');
    Route::get('/nursery', 'nursery')->name('nursery');
    Route::get('/gallery', 'gallery')->name('gallery');
    Route::get('/chanda', 'chanda')->name('chanda');
    Route::get('/about', 'committee')->name('committee');
    Route::get('/contact', 'contact')->name('contact');
    Route::get('/join', 'join')->name('join');
    Route::get('/volunteer', 'volunteer')->name('volunteer');
    Route::get('/panjika', 'panjika')->name('panjika');
    Route::get('/privacy', 'privacy')->name('privacy');
    Route::get('/terms', 'terms')->name('terms');
});

// Website forms: saved as enquiries, rate limited, with a honeypot field.
Route::controller(Site\EnquiryController::class)->middleware('throttle:forms')->name('forms.')->group(function () {
    Route::post('/contact', 'contact')->name('contact');
    Route::post('/join', 'join')->name('join');
    Route::post('/catering', 'catering')->name('catering');
    Route::post('/volunteer', 'volunteer')->name('volunteer');
    Route::post('/gallery/photos', 'photos')->name('photos');
    Route::post('/news', 'news')->name('news');
    Route::post('/chanda/pledge', 'chanda')->name('chanda');
});

Route::get('/sitemap.xml', [Site\SitemapController::class, 'sitemap'])->name('sitemap');
Route::get('/robots.txt', [Site\SitemapController::class, 'robots'])->name('robots');

/*
|--------------------------------------------------------------------------
| Sign-in: members at /app/login, committee at /admin/login
|--------------------------------------------------------------------------
*/

// Committee sign-in is also open to someone signed in to the member app, so they can switch to a
// committee account (CommitteeLoginController sends committee members straight to the console).
Route::get('/admin/login', [CommitteeLoginController::class, 'create'])->name('admin.login');
Route::post('/admin/login', [CommitteeLoginController::class, 'store'])->middleware('throttle:20,1')->name('admin.login.store');

Route::middleware('guest')->group(function () {
    Route::get('/app/login', [MemberLoginController::class, 'create'])->name('member.login');
    Route::post('/app/login', [MemberLoginController::class, 'store'])->name('member.login.store');

    Route::post('/app/login/code', [OtpLoginController::class, 'send'])->middleware('throttle:10,1')->name('member.otp.send');
    Route::get('/app/login/code', [OtpLoginController::class, 'show'])->name('member.otp.show');
    Route::post('/app/login/code/verify', [OtpLoginController::class, 'verify'])->middleware('throttle:10,1')->name('member.otp.verify');

    Route::get('/forgot-password', [PasswordResetLinkController::class, 'create'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetLinkController::class, 'store'])->middleware('throttle:6,1')->name('password.email');
    Route::get('/reset-password/{token}', [NewPasswordController::class, 'create'])->name('password.reset');
    Route::post('/reset-password', [NewPasswordController::class, 'store'])->middleware('throttle:6,1')->name('password.store');
});

/*
|--------------------------------------------------------------------------
| Member app
|--------------------------------------------------------------------------
*/

// An ID card photo: the family in the member app, or the committee members who manage members (checked in the controller).
Route::get('/app/members/{member}/photo', [Member\MemberPhotoController::class, 'show'])->middleware('auth')->name('member.photos.show');

// Change password (member app and console).
Route::put('/account/password', [PasswordController::class, 'update'])->middleware(['auth', 'throttle:6,1'])->name('password.change');

// Web push: a signed-in browser turns notifications on or off (member app and console).
Route::middleware(['auth', 'throttle:20,1'])->controller(PushSubscriptionController::class)->group(function () {
    Route::post('/push/subscription', 'store')->name('push.subscribe');
    Route::delete('/push/subscription', 'destroy')->name('push.unsubscribe');
});

Route::prefix('app')->name('member.')->middleware(['auth', 'member'])->group(function () {
    Route::get('/', Member\HomeController::class)->name('home');
    Route::post('/logout', [MemberLoginController::class, 'destroy'])->name('logout');

    // Paying dues: Razorpay Standard Checkout, or UPI to the club with a UTR (see PaymentGateway).
    Route::controller(Member\PayController::class)->prefix('pay')->name('pay')->group(function () {
        Route::get('/', 'index');
        Route::post('/', 'store')->middleware('throttle:20,1')->name('.store');
        Route::get('/{payment}', 'show')->name('.show');
        Route::post('/{payment}/razorpay', 'razorpay')->middleware('throttle:20,1')->name('.razorpay');
        Route::post('/{payment}/utr', 'utr')->middleware('throttle:10,1')->name('.utr');
        Route::get('/{payment}/done', 'done')->name('.done');
    });

    Route::controller(Member\AccountController::class)->group(function () {
        Route::get('/dues', 'dues')->name('dues');
        Route::get('/receipts', 'receipts')->name('receipts.index');
        Route::get('/receipts/{payment}', 'receipt')->name('receipts.show');
        Route::get('/card', 'card')->name('card');
        Route::get('/profile', 'profile')->name('profile');
    });

    Route::controller(Member\ClubController::class)->group(function () {
        Route::get('/events', 'events')->name('events.index');
        Route::get('/events/passes', 'passes')->name('events.passes');
        Route::get('/events/past', 'past')->name('events.past');
        Route::get('/events/passes/{pass}', 'pass')->whereNumber('pass')->name('passes.show');
        Route::get('/events/{event}', 'event')->name('events.show');
        Route::get('/notices', 'notices')->name('notices.index');
        Route::get('/notices/{notice}', 'notice')->name('notices.show');
    });

    // Meetings open to members: agenda, then published minutes.
    Route::get('/meetings', [Member\MeetingController::class, 'index'])->name('meetings.index');
    Route::get('/meetings/{meeting}', [Member\MeetingController::class, 'show'])->name('meetings.show');

    // AGM voting: one secret vote per family (App\Polls\BallotBox).
    Route::controller(Member\PollController::class)->prefix('voting')->name('polls.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{poll}', 'show')->name('show');
        Route::post('/{poll}', 'vote')->middleware('throttle:10,1')->name('vote');
    });

    // ID card photos of the family (private: served only to the family and the committee)
    Route::controller(Member\MemberPhotoController::class)->prefix('members/{member}/photo')->name('photos.')->group(function () {
        Route::post('/', 'store')->middleware('throttle:20,1')->name('store');
        Route::delete('/', 'destroy')->name('destroy');
    });

    // Registering the family for an event (limits, seats and cut-off in App\Passes\Registrations).
    Route::controller(Member\RegistrationController::class)->middleware('throttle:20,1')->group(function () {
        Route::post('/events/{event}/registration', 'store')->name('events.register');
        Route::delete('/events/{event}/registration', 'destroy')->name('events.unregister');
    });
});

/*
|--------------------------------------------------------------------------
| Committee console
|--------------------------------------------------------------------------
*/

Route::prefix('admin')->name('admin.')->middleware(['auth', 'committee'])->group(function () {
    Route::get('/', Admin\DashboardController::class)->name('dashboard');
    Route::post('/logout', [CommitteeLoginController::class, 'destroy'])->name('logout');

    // Families: the membership register by hand (FamilyPolicy: members.manage)
    Route::controller(Admin\FamilyController::class)->prefix('families')->name('families.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/new', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('/{family}', 'show')->name('show');
        Route::get('/{family}/edit', 'edit')->name('edit');
        Route::put('/{family}', 'update')->name('update');
        Route::post('/{family}/members', 'storeMember')->name('members.store');
        Route::put('/{family}/members/{member}', 'updateMember')->scopeBindings()->name('members.update');
        Route::delete('/{family}/members/{member}', 'destroyMember')->scopeBindings()->name('members.destroy');
        Route::post('/{family}/accounts', 'storeAccount')->middleware('throttle:10,1')->name('accounts.store');
        // The account is checked against the family in FamilyRegister::resetPassword.
        Route::post('/{family}/accounts/{account}/password', 'resetPassword')->middleware('throttle:10,1')->name('accounts.reset');
    });

    // Data import: existing registers from spreadsheets, and opening balances (data.import)
    Route::controller(Admin\DataImportController::class)->prefix('import')->name('import.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/template/{kind}.csv', 'template')->name('template');
        Route::post('/', 'upload')->middleware('throttle:20,1')->name('upload');
        Route::get('/accounts', 'accounts')->name('accounts');
        Route::post('/opening', 'opening')->name('opening');
        Route::get('/{token}', 'preview')->name('preview');
        Route::post('/{token}', 'confirm')->name('confirm');
    });

    // Email setup check and a test email (the Admin)
    Route::get('/email', [Admin\MailCheckController::class, 'show'])->name('mail.show');
    Route::post('/email', [Admin\MailCheckController::class, 'send'])->middleware('throttle:5,1')->name('mail.send');

    // A notification to all members' phones (notifications.send)
    Route::get('/notify', [Admin\NotifyController::class, 'create'])->name('notify.create');
    Route::post('/notify', [Admin\NotifyController::class, 'store'])->middleware('throttle:10,1')->name('notify.store');

    // Meetings and minutes (everyone on the committee reads; meetings.manage writes)
    Route::controller(Admin\MeetingController::class)->prefix('meetings')->name('meetings.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/new', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('/{meeting}', 'show')->name('show');
        Route::get('/{meeting}/edit', 'edit')->name('edit');
        Route::put('/{meeting}', 'update')->name('update');
        Route::get('/{meeting}/minutes', 'minutes')->name('minutes');
        Route::put('/{meeting}/minutes', 'saveMinutes')->name('minutes.save');
        Route::post('/{meeting}/publish', 'publish')->name('publish');
        Route::post('/{meeting}/reopen', 'reopen')->name('reopen');
        Route::post('/{meeting}/cancel', 'cancel')->name('cancel');
    });

    // AGM voting (everyone on the committee sees; polls.manage opens and closes)
    Route::controller(Admin\PollController::class)->prefix('voting')->name('polls.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/new', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('/{poll}', 'show')->name('show');
        Route::post('/{poll}/close', 'close')->name('close');
        Route::delete('/{poll}', 'destroy')->name('destroy');
    });

    // Website CMS (policies: everyone on the committee may look; Admin and Website editor may edit)
    Route::get('/website', Admin\WebsiteController::class)->name('website');

    $cms = [
        'events' => [Admin\EventController::class, 'event'],
        'notices' => [Admin\NoticeController::class, 'notice'],
        'plants' => [Admin\PlantController::class, 'plant'],
        'packages' => [Admin\CateringPackageController::class, 'package'],
        'committee' => [Admin\CommitteeMemberController::class, 'committee'],
        'news' => [Admin\NewsPostController::class, 'post'],
        'reviews' => [Admin\ReviewController::class, 'review'],
    ];

    foreach ($cms as $name => [$controller, $parameter]) {
        Route::resource($name, $controller)->except('show')->parameters([$name => $parameter]);
        Route::post("/{$name}/{{$parameter}}/publish", [$controller, 'publish'])->name("{$name}.publish");
        Route::delete("/{$name}/{{$parameter}}/publish", [$controller, 'unpublish'])->name("{$name}.unpublish");
    }

    // Events: who is coming, attendance, cancelling (Puja in-charge and Admin; EventPolicy)
    Route::controller(Admin\EventRegistrationController::class)->prefix('events/{event}/registrations')->name('events.registrations')->scopeBindings()->group(function () {
        Route::get('/', 'index');
        Route::get('/export', 'export')->name('.export');
        Route::post('/', 'store')->name('.store');
        Route::post('/{registration}/cancel', 'cancel')->name('.cancel');
    });
    Route::get('/events/{event}/cancel', [Admin\EventCancelController::class, 'create'])->name('events.cancel');
    Route::post('/events/{event}/cancel', [Admin\EventCancelController::class, 'store'])->name('events.cancel.store');

    // Puja chanda book (Puja in-charge, Treasurer, Admin; volunteers in their own area)
    Route::prefix('chanda')->name('chanda.')->group(function () {
        Route::get('/', [Admin\ChandaController::class, 'index'])->name('index');
        Route::get('/cash', [Admin\CashHandoverController::class, 'index'])->name('cash');
        Route::post('/cash', [Admin\CashHandoverController::class, 'store'])->name('cash.store');
        Route::get('/receipts/{receipt}', [Admin\ChandaController::class, 'receipt'])->whereNumber('receipt')->name('receipt');
        Route::post('/receipts/{receipt}/cancel', [Admin\ChandaController::class, 'cancel'])->whereNumber('receipt')->name('receipt.cancel');
        Route::put('/areas/{area}', [Admin\ChandaSetupController::class, 'updateArea'])->name('areas.update');
        Route::delete('/areas/{area}', [Admin\ChandaSetupController::class, 'destroyArea'])->name('areas.destroy');
        Route::post('/sponsors/{sponsor}/receive', [Admin\ChandaSetupController::class, 'receiveSponsor'])->name('sponsors.receive');
        Route::delete('/sponsors/{sponsor}', [Admin\ChandaSetupController::class, 'destroySponsor'])->name('sponsors.destroy');

        Route::get('/{event}', [Admin\ChandaController::class, 'show'])->name('show');
        Route::get('/{event}/receipts', [Admin\ChandaController::class, 'receipts'])->name('receipts');
        Route::get('/{event}/receipts/export', [Admin\ChandaController::class, 'export'])->name('export');
        Route::get('/{event}/receipts/create', [Admin\ChandaController::class, 'create'])->name('create');
        Route::post('/{event}/receipts', [Admin\ChandaController::class, 'store'])->middleware('throttle:60,1')->name('store');
        Route::get('/{event}/budget', [Admin\ChandaSetupController::class, 'editBudget'])->name('budget');
        Route::put('/{event}/budget', [Admin\ChandaSetupController::class, 'updateBudget'])->name('budget.update');
        Route::post('/{event}/areas', [Admin\ChandaSetupController::class, 'storeArea'])->name('areas.store');
        Route::post('/{event}/sponsors', [Admin\ChandaSetupController::class, 'storeSponsor'])->name('sponsors.store');
    });

    // Gate scanner (Volunteer, Puja in-charge, Admin): JSON for the scanner module, CSRF from the page
    Route::prefix('scan')->name('scan')->middleware('can:passes.scan')->controller(Admin\ScanController::class)->group(function () {
        Route::get('/', 'page');
        Route::middleware('throttle:scanner')->group(function () {
            Route::get('/{event}/passes', 'passes')->name('.passes');
            Route::post('/{event}/scans', 'store')->name('.store');
            Route::patch('/scans/{scan}', 'update')->name('.update');
            Route::delete('/scans/{scan}', 'destroy')->name('.destroy');
            Route::post('/{event}/sync', 'sync')->name('.sync');
            Route::get('/{event}/shift', 'shift')->name('.shift');
        });
    });

    // Catering: orders from enquiry to settled, CT receipts, serving team, expenses (Catering in-charge, Admin)
    Route::controller(Admin\CateringOrderController::class)->prefix('catering')->name('catering.')->middleware('can:catering.manage')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('/receipts/{payment}', 'receipt')->name('receipt');
        Route::put('/{order}/quote', 'quote')->name('quote');
        Route::post('/{order}/payments', 'receive')->middleware('throttle:60,1')->name('receive');
        Route::post('/{order}/served', 'served')->name('served');
        Route::post('/{order}/lost', 'lost')->name('lost');
        Route::post('/{order}/cancel', 'cancel')->name('cancel');
        Route::post('/{order}/expenses', 'expense')->name('expense');
        Route::post('/{order}/wages', 'wages')->name('wages');
        Route::post('/{order}/team', 'addServer')->name('team.store');
        Route::post('/{order}/team/{server}/confirm', 'confirmServer')->name('team.confirm');
        Route::delete('/{order}/team/{server}', 'removeServer')->name('team.destroy');
    });

    // Nursery: counter sales in the NS series, stock in and losses (Nursery in-charge, Admin)
    Route::controller(Admin\NurseryController::class)->prefix('nursery')->name('nursery.')->middleware('can:nursery.manage')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/sales', 'store')->middleware('throttle:60,1')->name('store');
        Route::get('/sales/{sale}', 'sale')->name('sale');
        Route::post('/sales/{sale}/cancel', 'cancel')->name('cancel');
        Route::get('/stock', 'stock')->name('stock');
        Route::post('/stock/{plant}/in', 'stockIn')->name('stock.in');
        Route::post('/stock/{plant}/loss', 'loss')->name('stock.loss');
    });

    // Panjika: puja days, parbon and wedding days from the club's panjika (Puja in-charge, Website editor, Admin)
    Route::controller(Admin\PanjikaController::class)->prefix('panjika')->name('panjika.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::put('/source', 'source')->name('source');
        Route::post('/fill', 'fill')->name('fill');
        Route::put('/{day}/checked', 'checked')->whereNumber('day')->name('checked');
        Route::delete('/{day}', 'destroy')->whereNumber('day')->name('destroy');
    });

    Route::resource('news-categories', Admin\NewsCategoryController::class)->only(['index', 'store', 'update', 'destroy'])->parameters(['news-categories' => 'category']);

    Route::get('/pages', [Admin\PageController::class, 'index'])->name('pages.index');
    Route::get('/pages/{key}', [Admin\PageController::class, 'edit'])->whereIn('key', array_keys(config('pages')))->name('pages.edit');
    Route::put('/pages/{key}', [Admin\PageController::class, 'update'])->whereIn('key', array_keys(config('pages')))->name('pages.update');

    Route::get('/settings', [Admin\SettingsController::class, 'edit'])->name('settings.edit');
    Route::put('/settings', [Admin\SettingsController::class, 'update'])->name('settings.update');
    Route::get('/settings/areas', [Admin\AreaController::class, 'edit'])->name('areas.edit');
    Route::put('/settings/areas', [Admin\AreaController::class, 'update'])->name('areas.update');
    Route::get('/settings/plant-lists', [Admin\PlantListController::class, 'edit'])->name('plant-lists.edit');
    Route::put('/settings/plant-lists', [Admin\PlantListController::class, 'update'])->name('plant-lists.update');

    Route::resource('enquiries', Admin\EnquiryController::class)->only(['index', 'show', 'update']);
    Route::get('/activity', Admin\ActivityController::class)->name('activity');

    // Fees: cash entry, online and UPI payments, dues (policies: Treasurer and Admin)
    Route::get('/collect', [Admin\CollectController::class, 'create'])->name('collect');
    Route::post('/collect', [Admin\CollectController::class, 'store'])->name('collect.store');

    Route::controller(Admin\BankImportController::class)->prefix('payments/import')->name('payments.import')->group(function () {
        Route::get('/', 'create');
        Route::post('/', 'store')->name('.store');
        Route::get('/{token}', 'show')->whereUuid('token')->name('.show');
        Route::post('/{token}', 'confirm')->whereUuid('token')->name('.confirm');
    });

    Route::controller(Admin\PaymentController::class)->prefix('payments')->name('payments.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/{payment}/confirm', 'confirm')->name('confirm');
        Route::post('/{payment}/reject', 'reject')->name('reject');
        Route::post('/{payment}/cancel', 'cancel')->name('cancel');
    });

    Route::controller(Admin\DueController::class)->prefix('dues')->name('dues.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/generate', 'generate')->name('generate');
        Route::post('/remind', 'remind')->name('remind');
        Route::get('/{family}', 'family')->name('family');
        Route::post('/{family}/waive', 'waive')->name('waive');
    });

    // Books (khata), receipts register, cash and bank, reports
    Route::controller(Admin\ReceiptController::class)->prefix('receipts')->name('receipts.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/export', 'export')->name('export');
        Route::get('/{payment}', 'show')->name('show');
    });

    Route::controller(Admin\KhataController::class)->prefix('khata')->name('khata.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::post('/{entry}/reverse', 'reverse')->name('reverse');
        Route::get('/{entry}/bill', 'bill')->name('bill');
    });

    Route::get('/cash', Admin\CashController::class)->name('cash');

    Route::controller(Admin\ReportController::class)->prefix('reports')->name('reports.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/collections.csv', 'collections')->name('collections');
        Route::get('/income-expenditure.csv', 'incomeExpenditure')->name('income-expenditure');
    });
});

/*
|--------------------------------------------------------------------------
| Webhooks (no session sign-in, no CSRF token: checked by signature)
|--------------------------------------------------------------------------
*/

Route::post('/webhooks/razorpay', Webhooks\RazorpayWebhookController::class)
    ->middleware('throttle:webhooks')
    ->name('webhooks.razorpay');
