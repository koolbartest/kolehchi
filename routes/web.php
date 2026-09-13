<?php

use App\Http\Controllers\Auth\ConfirmablePasswordController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\PendingRegistrationVerificationController;
use App\Http\Controllers\CommercialAdvertisementClickController;
use App\Http\Controllers\TravelerVerificationDocumentController;
use App\Http\Livewire\Admin\AdvertisementModeration;
use App\Http\Livewire\Admin\AdvertisementReview;
use App\Http\Livewire\Admin\AdminAccessManagement;
use App\Http\Livewire\Admin\AuditLogViewer;
use App\Http\Livewire\Admin\BroadcastMessageManager;
use App\Http\Livewire\Admin\CommercialAdvertisementCreate;
use App\Http\Livewire\Admin\CommercialAdvertisementEdit;
use App\Http\Livewire\Admin\CommercialAdvertisementManagement;
use App\Http\Livewire\Admin\Dashboard as AdminDashboard;
use App\Http\Livewire\Admin\EventCreate;
use App\Http\Livewire\Admin\EventManage;
use App\Http\Livewire\Admin\EventManagement;
use App\Http\Livewire\Admin\InteractionDisputeModeration;
use App\Http\Livewire\Admin\InteractionDisputeReview;
use App\Http\Livewire\Admin\ReportModeration;
use App\Http\Livewire\Admin\ReportReview;
use App\Http\Livewire\Admin\ReviewModeration;
use App\Http\Livewire\Admin\ReviewReview;
use App\Http\Livewire\Admin\SettingsManager;
use App\Http\Livewire\Admin\ShoppingRequestManagement;
use App\Http\Livewire\Admin\TravelerVerificationModeration;
use App\Http\Livewire\Admin\TravelerVerificationReview;
use App\Http\Livewire\Admin\UserManagement;
use App\Http\Livewire\Advertisements\Browse as AdvertisementBrowse;
use App\Http\Livewire\Advertisements\Create as AdvertisementCreate;
use App\Http\Livewire\Advertisements\Edit as AdvertisementEdit;
use App\Http\Livewire\Advertisements\MyAdvertisements;
use App\Http\Livewire\Advertisements\Show as AdvertisementShow;
use App\Http\Livewire\Auth\ForgotPassword;
use App\Http\Livewire\Auth\Login;
use App\Http\Livewire\Auth\Register;
use App\Http\Livewire\Auth\ResetPassword;
use App\Http\Livewire\ContactRequests\ReceivedRequests;
use App\Http\Livewire\ContactRequests\SentRequests;
use App\Http\Livewire\Events\Category as EventCategoryPage;
use App\Http\Livewire\Events\Index as EventIndex;
use App\Http\Livewire\Events\Show as EventShow;
use App\Http\Livewire\Interactions\MyInteractions;
use App\Http\Livewire\Interactions\ShowInteraction;
use App\Http\Livewire\Landing;
use App\Http\Livewire\Profile\ActivateTelegram;
use App\Http\Livewire\Profile\ChangePassword;
use App\Http\Livewire\Profile\CompleteProfile;
use App\Http\Livewire\Profile\EditProfile;
use App\Http\Livewire\Profile\LinkTelegram;
use App\Http\Livewire\Shopping\Create as ShoppingCreate;
use App\Http\Livewire\Shopping\MyRequests as ShoppingMyRequests;
use App\Http\Livewire\Shopping\Show as ShoppingShow;
use App\Http\Livewire\TravelerVerifications\Create as TravelerVerificationCreate;
use App\Http\Livewire\TravelerVerifications\Directory as TravelerVerificationDirectory;
use App\Http\Livewire\TravelerVerifications\MyVerifications as TravelerVerificationMyVerifications;
use App\Http\Livewire\TravelerVerifications\Show as TravelerVerificationShow;
use App\Http\Livewire\Users\PublicProfile;
use Illuminate\Support\Facades\Auth as AuthFacade;
use Illuminate\Support\Facades\Route;

Route::get('/', Landing::class)->name('home');
Route::redirect('/about', '/#about')->name('about');
Route::redirect('/faq', '/#faq')->name('faq');
Route::redirect('/contact', '/#contact')->name('contact');
Route::view('/privacy', 'privacy')->name('privacy');
Route::view('/terms', 'terms')->name('terms');
Route::get('/events', EventIndex::class)->name('events.index');
Route::get('/events/category/{category:slug}', EventCategoryPage::class)->name('events.category');
Route::get('/events/{event:slug}', EventShow::class)->name('events.show');
Route::get('/advertisements', AdvertisementBrowse::class)->name('advertisements.index');

Route::get('/commercial-advertisements/{commercialAdvertisement}/click', CommercialAdvertisementClickController::class)
    ->middleware('throttle:120,1')
    ->name('commercial-advertisements.click');

Route::middleware(['auth', 'verified', 'account.active'])->group(function () {
    Route::get('/advertisements/create', AdvertisementCreate::class)->name('advertisements.create');
    Route::get('/advertisements/{advertisement}/edit', AdvertisementEdit::class)->name('advertisements.edit');
});

Route::get('/advertisements/{advertisement}', AdvertisementShow::class)->name('advertisements.show');
Route::get('/traveler-verifications', TravelerVerificationDirectory::class)->name('traveler-verifications.index');
Route::get('/users/{user:username}', PublicProfile::class)->name('users.show');

Route::middleware('guest')->group(function () {
    Route::get('/register', Register::class)->name('register');
    Route::view('/register/check-email', 'auth.pending-registration-check-email')->name('register.check-email');
    Route::get('/login', Login::class)->name('login');
    Route::get('/forgot-password', ForgotPassword::class)->name('password.request');
    Route::get('/reset-password/{token}', ResetPassword::class)->name('password.reset');
});

Route::get('/register/verify/{id}/{token}', [PendingRegistrationVerificationController::class, 'verify'])->name('pending-registration.verify');

Route::post('/logout', function () {
    AuthFacade::logout();
    request()->session()->invalidate();
    request()->session()->regenerateToken();
    return redirect()->route('home');
})->middleware('auth')->name('logout');

Route::middleware('auth')->group(function () {
    Route::get('/verify-email', [EmailVerificationController::class, 'notice'])->name('verification.notice');
    Route::get('/verify-email/{id}/{hash}', [EmailVerificationController::class, 'verify'])->middleware(['signed', 'throttle:6,1'])->name('verification.verify');
    Route::post('/email/verification-notification', [EmailVerificationController::class, 'resend'])->middleware('throttle:6,1')->name('verification.send');
});

Route::middleware('auth')->group(function () {
    Route::get('/confirm-password', [ConfirmablePasswordController::class, 'show'])->name('password.confirm');
    Route::post('/confirm-password', [ConfirmablePasswordController::class, 'store'])->middleware('throttle:6,1')->name('password.confirm.store');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/profile/complete', CompleteProfile::class)->name('profile.complete');
});

Route::middleware(['auth', 'verified', 'account.active'])->group(function () {
    Route::view('/dashboard', 'dashboard')->name('dashboard');
    Route::get('/profile', EditProfile::class)->name('profile.edit');
    Route::get('/profile/password', ChangePassword::class)->name('profile.password');
    Route::get('/profile/telegram', LinkTelegram::class)->name('profile.telegram');
    Route::get('/profile/telegram/activate', ActivateTelegram::class)->name('profile.telegram.activate');
    Route::get('/my-advertisements', MyAdvertisements::class)->name('advertisements.mine');
    Route::get('/my-traveler-verifications', TravelerVerificationMyVerifications::class)->name('traveler-verifications.mine');
    Route::get('/contact-requests/received', ReceivedRequests::class)->name('contact-requests.received');
    Route::get('/contact-requests/sent', SentRequests::class)->name('contact-requests.sent');
    Route::get('/my-interactions', MyInteractions::class)->name('interactions.mine');
    Route::get('/my-interactions/{interaction}', ShowInteraction::class)->name('interactions.show');
    Route::get('/traveler-verifications/create', TravelerVerificationCreate::class)->name('traveler-verifications.create');
    Route::get('/traveler-verifications/{travelerVerification}', TravelerVerificationShow::class)->name('traveler-verifications.show');

    // Kolehchi traveler-review — the single authenticated route serving a
    // traveler document's actual bytes, for both its owner and staff. See
    // App\Http\Controllers\TravelerVerificationDocumentController's own
    // docblock for why this is the ONLY read path.
    Route::get('/traveler-verifications/{travelerVerification}/documents/{documentType}', [TravelerVerificationDocumentController::class, 'show'])
        ->name('traveler-verifications.documents.show');

    Route::get('/shopping', ShoppingCreate::class)->name('shopping.create');
    Route::get('/shopping/requests', ShoppingMyRequests::class)->name('shopping.mine');
    Route::get('/shopping/requests/{shoppingRequest}', ShoppingShow::class)->name('shopping.show');
});

Route::middleware(['auth', 'verified', 'admin.staff', 'account.active'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get('/', AdminDashboard::class)->name('dashboard');
        Route::get('/users', UserManagement::class)->name('users');
        Route::get('/users/admin-access', AdminAccessManagement::class)->name('admin-access');
        Route::get('/broadcasts', BroadcastMessageManager::class)->name('broadcasts');
        Route::get('/settings', SettingsManager::class)->name('settings');
        Route::get('/audit-log', AuditLogViewer::class)->name('audit-log');
        Route::get('/advertisements', AdvertisementModeration::class)->name('advertisements');

        // Kolehchi traveler-review — full advertisement detail page, added
        // so an admin clicking a pending traveler advertisement can review
        // it (including the new "Traveler document review" section) on its
        // own page.
        Route::get('/advertisements/{advertisement}', AdvertisementReview::class)->name('advertisements.show');

        Route::get('/traveler-verifications', TravelerVerificationModeration::class)->name('traveler-verifications');
        Route::get('/traveler-verifications/{travelerVerification}', TravelerVerificationReview::class)->name('traveler-verifications.show');
        Route::get('/interaction-disputes', InteractionDisputeModeration::class)->name('interaction-disputes');
        Route::get('/interaction-disputes/{interaction}', InteractionDisputeReview::class)->name('interaction-disputes.show');
        Route::get('/reports', ReportModeration::class)->name('reports');
        Route::get('/reports/{report}', ReportReview::class)->name('reports.show');
        Route::get('/reviews', ReviewModeration::class)->name('reviews');
        Route::get('/reviews/{review}', ReviewReview::class)->name('reviews.show');
        Route::get('/commercial-advertisements', CommercialAdvertisementManagement::class)->name('commercial-advertisements');
        Route::get('/commercial-advertisements/create', CommercialAdvertisementCreate::class)->name('commercial-advertisements.create');
        Route::get('/commercial-advertisements/{commercialAdvertisement}/edit', CommercialAdvertisementEdit::class)->name('commercial-advertisements.edit');
        Route::get('/events', EventManagement::class)->name('events');
        Route::get('/events/create', EventCreate::class)->name('events.create');
        Route::get('/events/{event}', EventManage::class)->name('events.show');
        Route::get('/shopping-requests', ShoppingRequestManagement::class)->name('shopping-requests');
    });

Route::view('/offline', 'offline')->name('offline');
