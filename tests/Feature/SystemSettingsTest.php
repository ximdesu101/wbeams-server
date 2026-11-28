<?php

use App\Mail\AccessRequestApprovedMail;
use App\Models\Admin\Admin;
use App\Models\Operator\Alert;
use App\Models\Operator\Operator;
use App\Models\Recipient\AccessRequest;
use App\Models\Recipient\Recipient;
use App\Models\UserLog;
use App\Services\SystemSettingsService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;

beforeEach(function () {
    Cache::flush();
});

function adminAccount(string $email = 'settings-admin@example.com'): Admin
{
    return Admin::create([
        'first_name' => 'Settings',
        'last_name' => 'Admin',
        'email' => $email,
        'password' => 'password',
    ]);
}

test('admin can read and update the site settings', function () {
    $admin = adminAccount();

    $this->actingAs($admin, 'admin')->getJson('/api/admin/settings')
        ->assertOk()
        ->assertJsonPath('data.site_name', 'Wbeams-SJC')
        ->assertJsonPath('data.maintenance_mode', false)
        ->assertJsonPath('data.session_timeout', 60)
        ->assertJsonPath('data.max_login_attempts', 5);

    $this->actingAs($admin, 'admin')->putJson('/api/admin/settings/site', [
        'site_name' => 'NwSSU Alerts',
        'site_email' => 'alerts@nwssu.edu.ph',
        'site_contact_number' => '09000111222',
    ])
        ->assertOk()
        ->assertJsonPath('data.site_name', 'NwSSU Alerts')
        ->assertJsonPath('data.site_email', 'alerts@nwssu.edu.ph');

    expect(SystemSettingsService::all()['site_contact_number'])->toBe('09000111222');
});

test('admin can update session settings', function () {
    $admin = adminAccount('session-admin@example.com');

    $this->actingAs($admin, 'admin')->putJson('/api/admin/settings/session', [
        'session_timeout' => 45,
        'max_login_attempts' => 3,
    ])
        ->assertOk()
        ->assertJsonPath('data.session_timeout', 45)
        ->assertJsonPath('data.max_login_attempts', 3);

    expect(SystemSettingsService::sessionTimeoutMinutes())->toBe(45)
        ->and(SystemSettingsService::maxLoginAttempts())->toBe(3);
});

test('session timeout slides forward on authenticated activity', function () {
    SystemSettingsService::update([SystemSettingsService::SESSION_TIMEOUT => 60]);

    $recipient = Recipient::factory()->create();
    $token = $recipient->createToken('recipient-token')->plainTextToken;
    $tokenId = explode('|', $token)[0];

    // Less than half the inactivity window remains, so activity should extend it.
    $nearExpiry = now()->addMinutes(10);
    DB::table('personal_access_tokens')->where('id', $tokenId)->update(['expires_at' => $nearExpiry]);

    $this->withToken($token)->getJson('/api/recipient/me')->assertOk();

    $newExpiry = Carbon::parse(DB::table('personal_access_tokens')->where('id', $tokenId)->value('expires_at'));
    expect($newExpiry->greaterThan($nearExpiry))->toBeTrue();
});

test('session timeout does not rewrite tokens when settings change', function () {
    $recipient = Recipient::factory()->create();
    $token = $recipient->createToken('recipient-token')->plainTextToken;
    $tokenId = explode('|', $token)[0];

    $originalExpiry = DB::table('personal_access_tokens')->where('id', $tokenId)->value('expires_at');

    $admin = adminAccount('inactivity-admin@example.com');
    $this->actingAs($admin, 'admin')->putJson('/api/admin/settings/session', [
        'session_timeout' => 30,
        'max_login_attempts' => 3,
    ])->assertOk();

    expect(DB::table('personal_access_tokens')->where('id', $tokenId)->value('expires_at'))->toBe($originalExpiry);
});

test('maintenance mode blocks operator and recipient access while admin stays available', function () {
    $admin = adminAccount('maintenance-admin@example.com');
    $operator = Operator::factory()->create();

    $this->actingAs($operator, 'operator')->getJson('/api/operator/me')->assertOk();

    $this->actingAs($admin, 'admin')->patchJson('/api/admin/settings/maintenance', [
        'maintenance_mode' => true,
    ])
        ->assertOk()
        ->assertJsonPath('data.maintenance_mode', true);

    $this->actingAs($operator, 'operator')->getJson('/api/operator/me')->assertStatus(503);
    $this->postJson('/api/recipient/login', [])->assertStatus(503);
    $this->actingAs($admin, 'admin')->getJson('/api/admin/settings')->assertOk();

    $this->actingAs($admin, 'admin')->patchJson('/api/admin/settings/maintenance', [
        'maintenance_mode' => false,
    ])->assertOk();

    $this->actingAs($operator, 'operator')->getJson('/api/operator/me')->assertOk();
});

test('maintenance mode blocks recipient feedback routes', function () {
    $recipient = Recipient::factory()->create();
    $token = $recipient->createToken('recipient-token')->plainTextToken;

    $this->withToken($token)->getJson('/api/recipient/feedback/system')->assertOk();

    SystemSettingsService::update([SystemSettingsService::MAINTENANCE_MODE => true]);

    $this->withToken($token)->getJson('/api/recipient/feedback/system')->assertStatus(503);
});

test('signed acknowledgement links remain available during maintenance', function () {
    $alert = Alert::factory()->create();
    $recipient = Recipient::factory()->create();

    SystemSettingsService::update([SystemSettingsService::MAINTENANCE_MODE => true]);

    $url = URL::signedRoute(
        'recipient.alerts.acknowledge-email',
        ['alert' => $alert->id, 'recipient' => $recipient->id],
        now()->addDays(7),
    );

    $this->get($url)->assertOk()->assertViewIs('emails.alert-acknowledged');
});

test('settings endpoints require admin authentication', function () {
    $this->getJson('/api/admin/settings')->assertUnauthorized();
    $this->putJson('/api/admin/settings/site', [])->assertUnauthorized();
    $this->putJson('/api/admin/settings/session', [])->assertUnauthorized();
    $this->patchJson('/api/admin/settings/maintenance', [])->assertUnauthorized();
});

test('operators and recipients cannot access admin settings', function () {
    $operator = Operator::factory()->create();
    $recipient = Recipient::factory()->create();

    $operatorToken = $operator->createToken('operator-token')->plainTextToken;
    $recipientToken = $recipient->createToken('recipient-token')->plainTextToken;

    $this->withToken($operatorToken)->getJson('/api/admin/settings')->assertUnauthorized();
    $this->withToken($recipientToken)->getJson('/api/admin/settings')->assertUnauthorized();
});

test('settings endpoints validate their payloads', function () {
    $admin = adminAccount('validation-admin@example.com');

    $this->actingAs($admin, 'admin')->putJson('/api/admin/settings/site', [
        'site_name' => '',
        'site_email' => 'not-an-email',
        'site_contact_number' => '',
    ])->assertUnprocessable();

    $this->actingAs($admin, 'admin')->putJson('/api/admin/settings/site', [
        'site_name' => 'NwSSU Alerts',
        'site_email' => 'alerts@nwssu.edu.ph',
        'site_contact_number' => '091712345678',
    ])->assertUnprocessable()
        ->assertJsonValidationErrors('site_contact_number');

    $this->actingAs($admin, 'admin')->putJson('/api/admin/settings/session', [
        'session_timeout' => 0,
        'max_login_attempts' => 0,
    ])->assertUnprocessable();

    $this->actingAs($admin, 'admin')->patchJson('/api/admin/settings/maintenance', [
        'maintenance_mode' => 'not-a-boolean',
    ])->assertUnprocessable();
});

test('configured maximum login attempts throttles failed logins', function () {
    adminAccount('throttled-admin@example.com');
    SystemSettingsService::update([SystemSettingsService::MAX_LOGIN_ATTEMPTS => 1]);

    $payload = [
        'email' => 'throttled-admin@example.com',
        'password' => 'wrong-password',
    ];

    $this->postJson('/api/admin/login', $payload)->assertStatus(401);
    $this->postJson('/api/admin/login', $payload)->assertStatus(429);
});

test('admin can configure the login lockout duration', function () {
    $admin = adminAccount('lockout-admin@example.com');

    $this->actingAs($admin, 'admin')->putJson('/api/admin/settings/session', [
        'session_timeout' => 60,
        'max_login_attempts' => 5,
        'login_lockout_seconds' => 300,
    ])
        ->assertOk()
        ->assertJsonPath('data.login_lockout_seconds', 300);

    expect(SystemSettingsService::loginLockoutSeconds())->toBe(300);
});

test('settings changes write an admin audit log with only the changed values', function () {
    $admin = adminAccount('audit-admin@example.com');

    $this->actingAs($admin, 'admin')->putJson('/api/admin/settings/site', [
        'site_name' => 'Renamed Alerts',
        'site_email' => 'Wbeams@gmail.com',
        'site_contact_number' => '09123456789',
    ])->assertOk();

    $log = UserLog::query()->latest('logged_at')->firstOrFail();

    expect($log->actor_role)->toBe('Admin')
        ->and($log->activity)->toContain('Updated site settings')
        ->and($log->activity)->toContain('site_name')
        ->and($log->activity)->toContain('Renamed Alerts')
        ->and($log->activity)->not->toContain('site_email');
});

test('unchanged settings do not create an audit log entry', function () {
    $admin = adminAccount('nochange-admin@example.com');

    $this->actingAs($admin, 'admin')->patchJson('/api/admin/settings/maintenance', [
        'maintenance_mode' => false,
    ])->assertOk();

    expect(UserLog::query()->count())->toBe(0);
});

test('public maintenance status endpoint works during maintenance', function () {
    $this->getJson('/api/public/maintenance-status')
        ->assertOk()
        ->assertJsonPath('data.maintenance_mode', false);

    SystemSettingsService::update([SystemSettingsService::MAINTENANCE_MODE => true]);

    $this->getJson('/api/public/maintenance-status')
        ->assertOk()
        ->assertJsonPath('data.maintenance_mode', true);
});

test('public site settings endpoint exposes only site identity and works during maintenance', function () {
    SystemSettingsService::update([
        SystemSettingsService::SITE_NAME => 'Campus Alerts',
        SystemSettingsService::SITE_EMAIL => 'alerts@campus.edu',
        SystemSettingsService::SITE_CONTACT_NUMBER => '09001112222',
        SystemSettingsService::MAINTENANCE_MODE => true,
    ]);

    $this->getJson('/api/public/settings')
        ->assertOk()
        ->assertJsonPath('data.site_name', 'Campus Alerts')
        ->assertJsonPath('data.site_email', 'alerts@campus.edu')
        ->assertJsonPath('data.site_contact_number', '09001112222')
        ->assertJsonMissingPath('data.maintenance_mode')
        ->assertJsonMissingPath('data.session_timeout')
        ->assertJsonMissingPath('data.max_login_attempts');
});

test('outgoing mail uses the saved site identity', function () {
    SystemSettingsService::update([
        SystemSettingsService::SITE_NAME => 'Campus Alerts',
        SystemSettingsService::SITE_EMAIL => 'alerts@campus.edu',
    ]);

    $accessRequest = AccessRequest::create([
        'id_number' => '2024-0001',
        'first_name' => 'Test',
        'last_name' => 'Recipient',
        'email' => 'recipient@example.com',
    ]);

    Mail::fake();
    Mail::to('recipient@example.com')->send(new AccessRequestApprovedMail($accessRequest));

    Mail::assertSent(AccessRequestApprovedMail::class, function (AccessRequestApprovedMail $mail) {
        $rendered = $mail->render();
        expect($rendered)->toContain('Campus Alerts')
            ->and($mail->hasFrom('alerts@campus.edu', 'Campus Alerts'))->toBeTrue();

        return true;
    });
});
