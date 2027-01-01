<?php

use App\Http\Controllers\Admin\MailController;
use App\Http\Controllers\Admin\MapNotesController;
use App\Http\Controllers\Admin\ModerationController;
use App\Http\Controllers\Admin\PasswordLinkController;
use App\Http\Controllers\Admin\RecordsController;
use App\Http\Controllers\Admin\SessionController;
use App\Http\Controllers\Admin\SystemController;
use App\Http\Controllers\WebsiteController;
use App\Http\Middleware\AdminAccess;
use Illuminate\Support\Facades\Route;

Route::post('/auth/apple/callback', [App\Http\Controllers\SocialAuthController::class, 'appleCallback'])->middleware('throttle:20,1');

Route::get('/health', App\Http\Controllers\HealthController::class)->middleware('throttle:60,1');

// Public share links (https://<domain>/p/<id>, /n/<id>) and the deep-link verification files.
Route::get('/app-ads.txt', function () {
    $publisher = trim((string) config('website.admob_publisher_id'));
    abort_unless(preg_match('/^pub-\d{16}$/', $publisher) === 1, 404);

    return response("google.com, {$publisher}, DIRECT, f08c47fec0942fa0
", 200, ['Content-Type' => 'text/plain; charset=utf-8']);
});
Route::get('/p/{publicId}/image', [App\Http\Controllers\PublicShareController::class, 'postImage'])->where('publicId', '[a-z0-9]{12}')->middleware('throttle:240,1')->name('share.post.image');
Route::get('/p/{publicId}', [App\Http\Controllers\PublicShareController::class, 'post'])->where('publicId', '[a-z0-9]{12}')->middleware('throttle:120,1')->name('share.post');
Route::get('/n/{publicId}', [App\Http\Controllers\PublicShareController::class, 'note'])->where('publicId', '[a-z0-9]{12}')->middleware('throttle:120,1')->name('share.note');
Route::get('/.well-known/assetlinks.json', [App\Http\Controllers\PublicShareController::class, 'assetLinks']);
Route::get('/.well-known/apple-app-site-association', [App\Http\Controllers\PublicShareController::class, 'appleAssociation']);
Route::get('/apple-app-site-association', [App\Http\Controllers\PublicShareController::class, 'appleAssociation']);

// The "copy code" button of the password reset e-mail. The code follows "#", so it is never sent to the server.
foreach (['kod' => 'tr', 'en/code' => 'en'] as $path => $language) {
    Route::get($path, fn () => response()->view('website.reset_code', ['locale' => request()->is('en/*') ? 'en' : 'tr'])
        ->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex, nofollow'))
        ->middleware('throttle:60,1')->name('reset-code.'.$language);
}

Route::get('/', [WebsiteController::class, 'page'])->name('website.home');
Route::get('/{slug}', [WebsiteController::class, 'page'])->whereIn('slug', [
    'nasil-calisir', 'ozellikler', 'guvenlik', 'gizlilik', 'kvkk', 'kullanim-kosullari',
    'topluluk-kurallari', 'iletisim', 'hesap-silme',
])->name('website.page');
Route::post('/{slug}', [WebsiteController::class, 'submit'])->whereIn('slug', ['iletisim', 'hesap-silme'])->middleware('throttle:website-form');
Route::prefix('en')->group(function (): void {
    Route::get('/', [WebsiteController::class, 'pageEn'])->defaults('path', '')->name('website.home.en');
    Route::get('/{path}', [WebsiteController::class, 'pageEn'])->whereIn('path', array_values(array_filter(\App\Website\Site::EN_PATHS)))->name('website.page.en');
    Route::post('/{path}', [WebsiteController::class, 'submitEn'])->whereIn('path', ['contact', 'delete-account'])->middleware('throttle:website-form');
});
Route::get('/sitemap.xml', [WebsiteController::class, 'sitemap']);
Route::get('/robots.txt', [WebsiteController::class, 'robots']);

Route::prefix('admin')->name('admin.')->group(function (): void {
    Route::get('login', [SessionController::class, 'create'])->name('login');
    Route::post('login', [SessionController::class, 'store'])->middleware('throttle:admin-login')->name('login.store');
    // One-time link printed by `admin:owner --link` on the server; nothing on the site hands it out.
    Route::middleware(['signed:relative', 'throttle:10,1'])->group(function (): void {
        Route::get('set-password/{admin}/{state}', [PasswordLinkController::class, 'show'])->whereNumber('admin')->name('password.show');
        Route::post('set-password/{admin}/{state}', [PasswordLinkController::class, 'store'])->whereNumber('admin')->name('password.store');
    });
    Route::middleware(AdminAccess::class)->group(function (): void {
        Route::get('/', [RecordsController::class, 'dashboard'])->name('dashboard');
        Route::post('logout', [SessionController::class, 'destroy'])->name('logout');
        Route::get('media/{media}', [RecordsController::class, 'media'])->whereNumber('media')->name('media');
        Route::get('reports/{report}/image', [RecordsController::class, 'reportImage'])->whereNumber('report')->name('report.image');
        Route::get('memories', [\App\Http\Controllers\Admin\MemoriesController::class, 'index'])->name('memories.index');
        Route::get('memories/{id}', [\App\Http\Controllers\Admin\MemoriesController::class, 'detail'])->whereNumber('id')->name('memories.detail');
        Route::post('memories/{id}/moderate', [\App\Http\Controllers\Admin\MemoriesController::class, 'moderate'])->whereNumber('id')->name('memories.moderate');
        Route::get('memory-media/{media}', [\App\Http\Controllers\Admin\MemoriesController::class, 'media'])->whereNumber('media')->name('memories.media');
        Route::get('map-notes', [MapNotesController::class, 'index'])->name('map-notes.index');
        Route::get('map-notes/{id}', [MapNotesController::class, 'detail'])->whereNumber('id')->name('map-notes.detail');
        Route::post('map-notes/{id}/moderate', [MapNotesController::class, 'moderate'])->whereNumber('id')->name('map-notes.moderate');
        Route::post('map-note-replies/{id}/moderate', [MapNotesController::class, 'moderateReply'])->whereNumber('id')->name('map-note-replies.moderate');
        Route::get('mail', [MailController::class, 'index'])->middleware(AdminAccess::class.':system')->name('mail.index');
        Route::get('{section}', [RecordsController::class, 'index'])->name('index');
        Route::get('{section}/{id}', [RecordsController::class, 'detail'])->whereNumber('id')->name('detail');
        Route::post('users/{id}', [ModerationController::class, 'user'])->whereNumber('id')->name('user.action');
        Route::post('{section}/{id}/moderate', [ModerationController::class, 'content'])
            ->whereNumber('id')->whereIn('section', ['posts', 'comments', 'encounters'])->name('content.action');
        Route::post('reports/{id}', [ModerationController::class, 'report'])->whereNumber('id')->name('report.action');
    });
    Route::middleware(AdminAccess::class.':system')->group(function (): void {
        Route::post('featured/{id}', [ModerationController::class, 'featured'])->whereNumber('id')->name('featured.update');
        Route::post('settings', [SystemController::class, 'settings'])->name('settings.update');
        Route::post('mail', [MailController::class, 'update'])->name('mail.update');
        Route::post('mail/test', [MailController::class, 'test'])->middleware('throttle:6,1')->name('mail.test');
        Route::post('interests/{id?}', [SystemController::class, 'interest'])->whereNumber('id')->name('interests.save');
        Route::post('cities/{id}', [SystemController::class, 'city'])->whereNumber('id')->name('cities.update');
        Route::post('legal/{slug}', [SystemController::class, 'legal'])->name('legal.update');
        Route::post('announcements', [SystemController::class, 'announcement'])->name('announcements.create');
        Route::post('announcements/{id}', [SystemController::class, 'updateAnnouncement'])->whereNumber('id')->name('announcements.update');
        Route::post('requests/{id}', [SystemController::class, 'support'])->whereNumber('id')->name('requests.handle');
    });
});
