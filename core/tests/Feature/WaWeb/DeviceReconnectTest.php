<?php

namespace Tests\Feature\WaWeb;

use App\Constants\Status;
use App\Models\Admin;
use App\Models\User;
use App\Models\WaWeb\WaDevice;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DeviceReconnectTest extends TestCase
{
    use DatabaseTransactions;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();

        config(['broadcasting.default' => 'null']);

        $this->user                       = new User();
        $this->user->firstname            = 'Device';
        $this->user->lastname             = 'Tester';
        $this->user->username             = 'devtester_' . uniqid();
        $this->user->email                = uniqid('dev') . '@example.test';
        $this->user->password             = bcrypt('password');
        $this->user->status               = Status::ENABLE;
        $this->user->ev                   = Status::YES;
        $this->user->sv                   = Status::YES;
        $this->user->tv                   = Status::YES;
        $this->user->is_deleted           = Status::NO;
        $this->user->profile_complete     = Status::YES;
        $this->user->plan_id              = 1;
        $this->user->plan_expired_at      = now()->addDays(30);
        $this->user->wa_web_available     = Status::YES;
        $this->user->wa_web_device_limit  = 5;
        $this->user->wa_web_contact_limit = 50;
        $this->user->save();
        $this->user->refresh();
    }

    public function test_connecting_and_disconnected_devices_show_scan_qr_button_and_support_ajax_restart(): void
    {
        $connecting = WaDevice::create([
            'user_id'      => $this->user->id,
            'session_id'   => 'wa_conn_' . uniqid(),
            'title'        => 'Connecting No QR',
            'phone_number' => '916005414942',
            'status'       => 'connecting',
            'qr_code'      => null,
        ]);

        $disconnected = WaDevice::create([
            'user_id'      => $this->user->id,
            'session_id'   => 'wa_disc_' . uniqid(),
            'title'        => 'Disconnected Line',
            'status'       => 'disconnected',
            'qr_code'      => null,
        ]);

        Http::fake([
            '*/sessions/revive/*'  => Http::response([
                'success' => true,
                'message' => 'Session checked.',
                'data'    => ['exists' => false, 'revived' => false, 'hasCredentials' => false, 'status' => 'disconnected'],
            ], 200),
            '*/sessions/restart/*' => Http::response([
                'success' => true,
                'message' => 'Session restart initiated.',
                'data'    => ['hasCredentials' => false],
            ], 200),
            '*/sessions/status/*'  => Http::response(['success' => false, 'message' => 'Session not found.'], 404),
        ]);

        $res = $this->actingAs($this->user)->get(route('user.wa_web.devices.index'));
        $res->assertOk()
            ->assertSee('Scan QR')
            ->assertSee('reconnectQrBtn')
            ->assertSee(route('user.wa_web.devices.restart', $connecting->id))
            ->assertSee(route('user.wa_web.devices.restart', $disconnected->id));

        // AJAX restart resets device to connecting and returns JSON
        $ajaxRes = $this->actingAs($this->user)->postJson(route('user.wa_web.devices.restart', $disconnected->id));
        $ajaxRes->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.has_credentials', false)
            ->assertJsonPath('data.device.id', $disconnected->id);
        $this->assertSame('connecting', $disconnected->fresh()->status);

        // Non-AJAX restart redirects with poll_device_id flashed
        $formRes = $this->actingAs($this->user)->post(route('user.wa_web.devices.restart', $connecting->id));
        $formRes->assertRedirect()
            ->assertSessionHas('poll_device_id', $connecting->id)
            ->assertSessionHas('poll_has_creds', false);

        // Polling status on a missing unlinked Node session transitions device to disconnected and clears stale QR
        $connecting->update(['qr_code' => 'data:image/png;base64,STALE']);
        $statusRes = $this->actingAs($this->user)->getJson(route('user.wa_web.devices.status', $connecting->id));
        $statusRes->assertOk()->assertJsonPath('status', 'disconnected')->assertJsonPath('qr_code', null);
        $this->assertSame('disconnected', $connecting->fresh()->status);
        $this->assertNull($connecting->fresh()->qr_code);
    }

    public function test_visiting_devices_and_chats_revives_saved_session_and_survives_transient_close(): void
    {
        $savedDevice = WaDevice::create([
            'user_id'           => $this->user->id,
            'session_id'        => 'wa_saved_' . uniqid(),
            'title'             => 'Persistent Line',
            'phone_number'      => '916005414942',
            'status'            => 'disconnected',
            'last_connected_at' => now()->subHour(),
        ]);

        Http::fake([
            '*/sessions/revive/*' => Http::sequence()
                ->push([
                    'success' => true,
                    'message' => 'Session revival initiated.',
                    'data'    => ['exists' => false, 'revived' => true, 'hasCredentials' => true, 'status' => 'connecting'],
                ], 200)
                ->push([
                    'success' => true,
                    'message' => 'Session checked.',
                    'data'    => ['exists' => true, 'revived' => false, 'hasCredentials' => true, 'status' => 'authenticated'],
                ], 200),
        ]);

        // Visiting devices page silently revives dropped device that holds saved creds
        $this->actingAs($this->user)->get(route('user.wa_web.devices.index'))->assertOk();
        $this->assertSame('connecting', $savedDevice->fresh()->status);

        // Transient close with willReconnect=true stays 'connecting' (never falsely logged out)
        $this->withHeaders([
            'x-webhook-secret' => (string) config('wa_web.webhook_secret'),
        ])->postJson(route('wa_web.webhook'), [
            'sessionId' => $savedDevice->session_id,
            'event'     => 'CONNECTION_UPDATE',
            'data'      => [
                'connection'    => 'close',
                'willReconnect' => true,
                'loggedOut'     => false,
            ],
        ])->assertOk();
        $this->assertSame('connecting', $savedDevice->fresh()->status);

        // Visiting Live Chats syncs it straight to 'authenticated' and keeps poll active
        $this->actingAs($this->user)->get(route('user.wa_web.chats.index'))->assertOk()->assertSee('Persistent Line');
        $this->assertSame('authenticated', $savedDevice->fresh()->status);

        $pollRes = $this->actingAs($this->user)->getJson(route('user.wa_web.chats.poll', ['device_id' => $savedDevice->id]));
        $pollRes->assertOk()->assertJsonMissing(['disconnected' => true]);

        // Genuine unlink (loggedOut=true, willReconnect=false) transitions to 'disconnected'
        $this->withHeaders([
            'x-webhook-secret' => (string) config('wa_web.webhook_secret'),
        ])->postJson(route('wa_web.webhook'), [
            'sessionId' => $savedDevice->session_id,
            'event'     => 'CONNECTION_UPDATE',
            'data'      => [
                'connection'    => 'close',
                'willReconnect' => false,
                'loggedOut'     => true,
            ],
        ])->assertOk();
        $this->assertSame('disconnected', $savedDevice->fresh()->status);
    }

    public function test_periodic_health_check_cron_command_and_device_button_sync_and_revive(): void
    {
        $device = WaDevice::create([
            'user_id'           => $this->user->id,
            'session_id'        => 'wa_hc_' . uniqid(),
            'title'             => 'Health Check Line',
            'phone_number'      => '916005414942',
            'status'            => 'disconnected',
            'last_connected_at' => now()->subHours(2),
        ]);

        Http::fake([
            '*/sessions/revive/' . $device->session_id => Http::sequence()
                ->push([
                    'success' => true,
                    'message' => 'Session revival initiated.',
                    'data'    => ['exists' => false, 'revived' => true, 'hasCredentials' => true, 'status' => 'connecting'],
                ], 200)
                ->push([
                    'success' => true,
                    'message' => 'Session checked.',
                    'data'    => ['exists' => true, 'revived' => false, 'hasCredentials' => true, 'status' => 'authenticated'],
                ], 200),
            '*/sessions/revive/*' => Http::response([
                'success' => true,
                'data'    => ['exists' => true, 'revived' => false, 'hasCredentials' => true, 'status' => 'authenticated'],
            ], 200),
        ]);

        $this->artisan('wa-web:check-sessions')->assertExitCode(0);
        $device->refresh();
        $this->assertSame('connecting', $device->status);
        $this->assertNotNull($device->last_health_check_at);

        $this->actingAs($this->user)
            ->post(route('user.wa_web.devices.health_check'))
            ->assertRedirect();
        $this->assertSame('authenticated', $device->fresh()->status);
    }

    public function test_admin_system_info_and_dashboard_show_whatsapp_server_status(): void
    {
        $admin        = Admin::firstOrFail();
        $serverOnline = true;

        Http::fake(function ($request) use (&$serverOnline) {
            if (!$serverOnline) {
                return Http::response([], 503);
            }
            $path = parse_url($request->url(), PHP_URL_PATH) ?: '/';
            if (str_contains($path, '/sessions/list')) {
                return Http::response([
                    'success' => true,
                    'message' => 'Session list',
                    'data'    => ['wa_u2_test'],
                ], 200);
            }
            if (str_contains($path, '/sessions/revive/')) {
                return Http::response([
                    'success' => true,
                    'data'    => ['exists' => true, 'revived' => false, 'hasCredentials' => true, 'status' => 'authenticated'],
                ], 200);
            }
            return Http::response([
                'status'  => true,
                'message' => 'Welcome to the WhatsApp API',
            ], 200);
        });

        $this->actingAs($admin, 'admin')
            ->get(route('admin.system.info'))
            ->assertOk()
            ->assertSee('WhatsApp Server Status')
            ->assertSee('Connected')
            ->assertSee('wa_u2_test');

        $this->actingAs($admin, 'admin')
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('WhatsApp Server Status')
            ->assertSee('Connected');

        $this->actingAs($admin, 'admin')
            ->post(route('admin.system.wa.check'))
            ->assertRedirect();

        // Simulate unreachable server for /admin/system/info
        $serverOnline = false;

        $this->actingAs($admin, 'admin')
            ->get(route('admin.system.info'))
            ->assertOk()
            ->assertSee('WhatsApp Server Status')
            ->assertSee('Disconnected')
            ->assertSee('Offline / Unreachable');
    }
}
