<?php

use App\Http\Controllers\Admin\AccessRequestController;
use App\Http\Controllers\Admin\AlertController;
use App\Http\Controllers\Admin\AlertTypeController;
use App\Http\Controllers\Admin\AnalyticsController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\EmergencyCategoryController;
use App\Http\Controllers\Admin\FeedbackController as AdminFeedbackController;
use App\Http\Controllers\Admin\MasterlistController;
use App\Http\Controllers\Admin\OperatorController;
use App\Http\Controllers\Admin\RecipientController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\SseController;
use App\Http\Controllers\Admin\SystemSettingController;
use App\Http\Controllers\Admin\UserLogController;
use App\Http\Controllers\Auth\AdminAuthController;
use App\Http\Controllers\Auth\OperatorAuthController;
use App\Http\Controllers\Auth\RecipientAuthController;
use App\Http\Controllers\LandingStatsController;
use App\Http\Controllers\MediaController;
use App\Http\Controllers\Operator\AlertController as OperatorAlertController;
use App\Http\Controllers\Operator\EmergencyCategoryController as OperatorEmergencyCategoryController;
use App\Http\Controllers\Operator\ReportController as OperatorReportController;
use App\Http\Controllers\Recipient\AlertController as RecipientAlertController;
use App\Http\Controllers\Recipient\FeedbackController as RecipientFeedbackController;
use App\Http\Controllers\Recipient\ReportController as RecipientReportController;
use Illuminate\Support\Facades\Route;

/* ------------------------- Public Routes ------------------------- */
// Site identity for the public landing page (no auth, available during maintenance).
Route::get('/public/settings', [SystemSettingController::class, 'publicIndex']);
Route::get('/public/maintenance-status', [SystemSettingController::class, 'maintenanceStatus']);
Route::get('/public/stats', [LandingStatsController::class, 'index']);
Route::get('/public/testimonials', [LandingStatsController::class, 'testimonials']);
Route::get('/media', [MediaController::class, 'show'])->name('media.show');

/* ------------------------- Admin Routes ------------------------- */
// Admin Auth
Route::prefix('admin')->group(function () {
    Route::post('/login', [AdminAuthController::class, 'login'])->middleware('throttle:10,1');

    Route::middleware(['auth:admin', 'session.refresh'])->group(function () {
        Route::get('/me', [AdminAuthController::class, 'me']);
        Route::post('/logout', [AdminAuthController::class, 'logout']);
    });
    Route::get('/sse', [SseController::class, 'adminStream'])->middleware('auth:admin');
    // Admin-facing alerts & reports (list views for admin UI)
    Route::middleware(['auth:admin', 'session.refresh'])->group(function () {
        Route::get('/dashboard/summary', [DashboardController::class, 'summary']);
        Route::get('/alerts', [AlertController::class, 'index']);
        Route::get('/alerts/stats', [AlertController::class, 'stats']);
        Route::get('/alerts/dispatch-stats', [AlertController::class, 'dispatchStats']);
        Route::delete('/alerts/{alert}', [AlertController::class, 'destroy']);
        Route::get('/reports', [ReportController::class, 'index']);
        Route::get('/reports/stats', [ReportController::class, 'stats']);
        Route::get('/reports/analytics', [ReportController::class, 'analytics']);
        Route::get('/settings', [SystemSettingController::class, 'index']);
        Route::put('/settings/site', [SystemSettingController::class, 'updateSite']);
        Route::put('/settings/session', [SystemSettingController::class, 'updateSession']);
        Route::patch('/settings/maintenance', [SystemSettingController::class, 'toggleMaintenance']);
        Route::get('/user-logs', [UserLogController::class, 'index']);
        Route::get('/feedback', [AdminFeedbackController::class, 'index']);
        Route::get('/feedback/stats', [AdminFeedbackController::class, 'stats']);
        Route::patch('/feedback/{type}/{id}/feature', [AdminFeedbackController::class, 'toggleFeatured']);
        Route::get('/feedback/{type}/{id}', [AdminFeedbackController::class, 'show']);

        // Analytics
        Route::prefix('analytics')->group(function () {
            Route::get('/alerts-summary', [AnalyticsController::class, 'alertsSummary']);
            Route::get('/alert-channel', [AnalyticsController::class, 'alertChannel']);
            Route::get('/acknowledge-via', [AnalyticsController::class, 'acknowledgeVia']);
            Route::get('/email-metrics', [AnalyticsController::class, 'emailMetrics']);
            Route::get('/email-delivery-performance', [AnalyticsController::class, 'emailDeliveryPerformance']);
            Route::get('/sms-metrics', [AnalyticsController::class, 'smsMetrics']);
            Route::get('/sms-delivery-performance', [AnalyticsController::class, 'smsDeliveryPerformance']);
            Route::get('/emergency-category', [AnalyticsController::class, 'emergencyCategory']);
            Route::get('/response-metrics', [AnalyticsController::class, 'responseMetrics']);
            Route::get('/geographic-summary', [AnalyticsController::class, 'geographicSummary']);
            Route::get('/operator-performance', [AnalyticsController::class, 'operatorPerformance']);
            Route::get('/recipient-performance', [AnalyticsController::class, 'recipientPerformance']);
        });
    });
});

// Admin-managed emergency categories
Route::prefix('admin/emergency-categories')->middleware(['auth:admin', 'session.refresh'])->group(function () {
    Route::get('/', [EmergencyCategoryController::class, 'index']);
    Route::post('/', [EmergencyCategoryController::class, 'store']);
    Route::get('/{emergencyCategory}', [EmergencyCategoryController::class, 'show']);
    Route::put('/{emergencyCategory}', [EmergencyCategoryController::class, 'update']);
    Route::delete('/{emergencyCategory}', [EmergencyCategoryController::class, 'destroy']);
    Route::patch('/{emergencyCategory}/toggle-status', [EmergencyCategoryController::class, 'toggleStatus']);
});

// Admin-managed alert types
Route::prefix('admin/alert-types')->middleware(['auth:admin', 'session.refresh'])->group(function () {
    Route::get('/', [AlertTypeController::class, 'index']);
    Route::post('/', [AlertTypeController::class, 'store']);
    Route::get('/{alertType}', [AlertTypeController::class, 'show']);
    Route::put('/{alertType}', [AlertTypeController::class, 'update']);
    Route::delete('/{alertType}', [AlertTypeController::class, 'destroy']);
    Route::patch('/{alertType}/toggle-status', [AlertTypeController::class, 'toggleStatus']);
});

// Admin-manage Access Request
Route::prefix('admin/access-requests')->middleware(['auth:admin', 'session.refresh'])->group(function () {
    Route::get('/', [AccessRequestController::class, 'index']);
    Route::get('/pending-count', [AccessRequestController::class, 'pendingCount']);
    Route::patch('/{accessRequest}/approve', [AccessRequestController::class, 'approve']);
    Route::patch('/{accessRequest}/reject', [AccessRequestController::class, 'reject']);
});

// Admin-managed recipient records
Route::prefix('admin/recipients')->middleware(['auth:admin', 'session.refresh'])->group(function () {
    Route::get('/', [RecipientController::class, 'index']);
    Route::get('/{recipient}', [RecipientController::class, 'show']);
    Route::patch('/{recipient}/status', [RecipientController::class, 'updateStatus']);
    Route::delete('/{recipient}', [RecipientController::class, 'destroy']);
});

// Admin-managed masterlist records
Route::prefix('admin/masterlists')->middleware(['auth:admin', 'session.refresh'])->group(function () {
    Route::get('/', [MasterlistController::class, 'index']);
    Route::get('/{masterlist}', [MasterlistController::class, 'show']);
    Route::post('/', [MasterlistController::class, 'store']);
    Route::put('/{masterlist}', [MasterlistController::class, 'update']);
    Route::delete('/{masterlist}', [MasterlistController::class, 'destroy']);
    Route::post('/import', [MasterlistController::class, 'import']);
});

// Admin-managed operator records
Route::prefix('admin/operators')->middleware(['auth:admin', 'session.refresh'])->group(function () {
    Route::get('/', [OperatorController::class, 'index']);
    Route::post('/', [OperatorController::class, 'store']);
    Route::get('/{operator}/activity', [OperatorController::class, 'activity']);
    Route::get('/{operator}/daily-activity', [OperatorController::class, 'dailyActivity']);
    Route::patch('/{operator}/status', [OperatorController::class, 'updateStatus']);
    Route::delete('/{operator}', [OperatorController::class, 'destroy']);
    Route::get('/{operator}', [OperatorController::class, 'show']);
    Route::post('/{operator}/resend-invitation', [OperatorController::class, 'resendInvitation']);

});

/* ------------------------- Operator Routes ------------------------- */
// Operator Auth
Route::prefix('operator')->middleware('maintenance')->group(function () {
    Route::get('/validate-token', [OperatorAuthController::class, 'validateToken'])->middleware('throttle:20,1');
    Route::post('/activate', [OperatorAuthController::class, 'activate'])->middleware('throttle:10,1');
    Route::post('/login', [OperatorAuthController::class, 'login'])->middleware('throttle:10,1');
    Route::post('/forgot-password', [OperatorAuthController::class, 'forgotPassword'])->middleware('throttle:5,1');
    Route::get('/validate-reset-token', [OperatorAuthController::class, 'validateResetToken'])->middleware('throttle:20,1');
    Route::post('/reset-password', [OperatorAuthController::class, 'resetPassword'])->middleware('throttle:10,1');

    Route::middleware(['auth:operator', 'session.refresh'])->group(function () {
        Route::get('/me', [OperatorAuthController::class, 'me']);
        Route::patch('/profile', [OperatorAuthController::class, 'updateProfile']);
        Route::post('/logout', [OperatorAuthController::class, 'logout']);
    });
    Route::get('/sse', [SseController::class, 'operatorStream'])->middleware('auth:operator');
});

// Operator-facing emergency categories + alert types (read-only)
Route::prefix('operator/emergency-categories')->middleware(['maintenance', 'auth:operator', 'session.refresh'])->group(function () {
    Route::get('/', [OperatorEmergencyCategoryController::class, 'index']);
});

// Operator-managed alerts
Route::prefix('operator/alerts')->middleware(['maintenance', 'auth:operator', 'session.refresh'])->group(function () {
    Route::get('/', [OperatorAlertController::class, 'index']);
    Route::post('/', [OperatorAlertController::class, 'store']);
    Route::patch('/{alert}/resolve', [OperatorAlertController::class, 'resolve']);
});

Route::prefix('operator/reports')->middleware(['maintenance', 'auth:operator', 'session.refresh'])->group(function () {
    Route::get('/', [OperatorReportController::class, 'index']);
    Route::get('/{report}', [OperatorReportController::class, 'show']);
    Route::patch('/{report}/status', [OperatorReportController::class, 'updateStatus']);
});

/* ------------------------- Recipient Routes ------------------------- */
// Recipient Auth
Route::prefix('recipient')->middleware('maintenance')->group(function () {
    Route::post('/verify', [RecipientAuthController::class, 'verify'])->middleware('throttle:10,1');
    Route::post('/register', [RecipientAuthController::class, 'register'])->middleware('throttle:10,1');
    Route::post('/request-access', [RecipientAuthController::class, 'requestAccess'])->middleware('throttle:5,1');
    Route::post('/login', [RecipientAuthController::class, 'login'])->middleware('throttle:10,1');
    Route::post('/registration/send-code', [RecipientAuthController::class, 'sendRegistrationCode'])->middleware('throttle:5,1');
    Route::post('/registration/verify-code', [RecipientAuthController::class, 'verifyRegistrationCode'])->middleware('throttle:10,1');
    Route::post('/password/send-reset-code', [RecipientAuthController::class, 'sendPasswordResetCode'])->middleware('throttle:5,1');
    Route::post('/password/reset', [RecipientAuthController::class, 'resetPassword'])->middleware('throttle:10,1');

    Route::middleware(['auth:recipient', 'session.refresh'])->group(function () {
        Route::get('/me', [RecipientAuthController::class, 'me']);
        Route::patch('/profile', [RecipientAuthController::class, 'updateProfile']);
        Route::post('/phone/send-code', [RecipientAuthController::class, 'sendPhoneVerificationCode']);
        Route::post('/phone/verify-code', [RecipientAuthController::class, 'verifyPhoneCode']);
        Route::post('/logout', [RecipientAuthController::class, 'logout']);
    });
    Route::get('/sse', [SseController::class, 'recipientStream'])->middleware('auth:recipient');
});

// Recipient-receving alerts
Route::prefix('recipient/alerts')->middleware(['maintenance', 'auth:recipient', 'session.refresh'])->group(function () {
    Route::get('/', [RecipientAlertController::class, 'index']);
    Route::get('/unread-count', [RecipientAlertController::class, 'unreadCount']);
    Route::get('/pending', [RecipientAlertController::class, 'pending']);
    Route::patch('/read-all', [RecipientAlertController::class, 'markAllRead']);
    Route::patch('/{alert}/read', [RecipientAlertController::class, 'markRead']);
});

// Recipient-submitted reports
Route::prefix('recipient/reports')->middleware(['maintenance', 'auth:recipient', 'session.refresh'])->group(function () {
    Route::get('/', [RecipientReportController::class, 'index']);
    Route::post('/', [RecipientReportController::class, 'store']);
    Route::delete('/{report}', [RecipientReportController::class, 'destroy']);
});

// Recipient-submitted feedback
Route::prefix('recipient')->middleware(['maintenance', 'auth:recipient', 'session.refresh'])->group(function () {
    Route::get('/alerts/{alert}/feedback', [RecipientFeedbackController::class, 'showAlertFeedback']);
    Route::post('/alerts/{alert}/feedback', [RecipientFeedbackController::class, 'storeAlertFeedback']);
    Route::get('/feedback/operator', [RecipientFeedbackController::class, 'showOperatorFeedback']);
    Route::post('/feedback/operator', [RecipientFeedbackController::class, 'storeOperatorFeedback']);
    Route::get('/feedback/system', [RecipientFeedbackController::class, 'showSystemFeedback']);
    Route::post('/feedback/system', [RecipientFeedbackController::class, 'storeSystemFeedback']);
});

// Recipient-acknowledge alerts
Route::get('/recipient/alerts/{alert}/acknowledge-email/{recipient}', [RecipientAlertController::class, 'acknowledgeViaEmail'])
    ->name('recipient.alerts.acknowledge-email')
    ->middleware('signed');

Route::get('/recipient/alerts/{alert}/acknowledge-sms/{recipient}', [RecipientAlertController::class, 'acknowledgeViaSms'])
    ->name('recipient.alerts.acknowledge-sms')
    ->middleware('signed');
