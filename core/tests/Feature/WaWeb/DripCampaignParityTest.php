<?php

namespace Tests\Feature\WaWeb;

use App\Constants\Status;
use App\Http\Controllers\WaWeb\CronController;
use App\Models\User;
use App\Models\WaWeb\WaDevice;
use App\Models\WaWeb\WaWebDripCampaign;
use App\Models\WaWeb\WaWebDripItem;
use App\Models\WaWeb\WaWebGroup;
use App\Models\WaWeb\WaWebCustomer;
use App\Models\WaWeb\WaWebTemplate;
use App\Services\WaWeb\WaWebDripService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DripCampaignParityTest extends TestCase
{
    use DatabaseTransactions;

    protected User $user;
    protected User $otherUser;
    protected WaDevice $devA;
    protected WaDevice $devB;

    protected function setUp(): void
    {
        parent::setUp();

        config(['broadcasting.default' => 'null']);
        WaWebDripService::$skipDelayForTests = true;

        $this->user      = $this->makeUser('dripu_' . uniqid());
        $this->otherUser = $this->makeUser('dripo_' . uniqid());

        $this->devA = WaDevice::create([
            'user_id'      => $this->user->id,
            'session_id'   => 'wa_drip_a_' . uniqid(),
            'title'        => 'Device Alpha',
            'phone_number' => '919000000001',
            'status'       => 'authenticated',
        ]);

        $this->devB = WaDevice::create([
            'user_id'      => $this->user->id,
            'session_id'   => 'wa_drip_b_' . uniqid(),
            'title'        => 'Device Beta',
            'phone_number' => '919000000002',
            'status'       => 'authenticated',
        ]);
    }

    protected function tearDown(): void
    {
        WaWebDripService::$skipDelayForTests = false;
        parent::tearDown();
    }

    private function makeUser(string $username): User
    {
        $u                       = new User();
        $u->firstname            = 'Drip';
        $u->lastname             = 'Tester';
        $u->username             = $username;
        $u->email                = $username . '@example.test';
        $u->password             = bcrypt('password');
        $u->status               = Status::ENABLE;
        $u->ev                   = Status::YES;
        $u->sv                   = Status::YES;
        $u->tv                   = Status::YES;
        $u->is_deleted           = Status::NO;
        $u->profile_complete     = Status::YES;
        $u->plan_id              = 1;
        $u->plan_expired_at      = now()->addDays(30);
        $u->wa_web_available     = Status::YES;
        $u->wa_web_campaign_limit = 50;
        $u->save();

        return $u->refresh();
    }

    public function test_drip_ui_crud_edit_append_live_status_and_isolation(): void
    {
        $group = WaWebGroup::create(['user_id' => $this->user->id, 'name' => 'VIP Buyers']);
        $c1    = WaWebCustomer::create(['user_id' => $this->user->id, 'name' => 'Ali', 'phone' => '919111111111']);
        $c2    = WaWebCustomer::create(['user_id' => $this->user->id, 'name' => 'Sara', 'phone' => '919222222222']);
        $group->customers()->attach([$c1->id, $c2->id]);

        $tpl = WaWebTemplate::create([
            'user_id' => $this->user->id,
            'title'   => 'Drip Offer',
            'type'    => 'text',
            'body'    => 'Hello {{name}}',
            'meta'    => ['body' => 'Hello {{name}}'],
            'status'  => 'active',
        ]);

        $this->actingAs($this->user)->get(route('user.wa_web.drip.index'))->assertOk();
        $this->actingAs($this->user)->get(route('user.wa_web.drip.create'))
            ->assertOk()
            ->assertSee('Daily Batch (whatsml Anti-Ban)');

        $this->actingAs($this->user)->post(route('user.wa_web.drip.store'), [
            'title'              => 'Spring Launch Drip',
            'drip_mode'          => 'daily_batch',
            'wa_web_group_id'    => $group->id,
            'numbers'            => "Zain, 919333333333",
            'is_device_rotation' => 1,
            'device_ids'         => [$this->devA->id, $this->devB->id],
            'message_type'       => 'template',
            'template_id'        => $tpl->id,
            'has_second_message' => 1,
            'second_message_type'=> 'text',
            'second_meta'        => ['body' => 'Just checking in, {name}!'],
            'messages_per_day'   => 25,
            'delay_min'          => 3,
            'delay_max'          => 7,
        ])->assertRedirect();

        $drip = WaWebDripCampaign::where('user_id', $this->user->id)->firstOrFail();
        $this->assertTrue($drip->is_device_rotation);
        $this->assertSame([$this->devA->id, $this->devB->id], $drip->device_ids);
        $this->assertSame(3, $drip->items()->count());
        $this->assertTrue($drip->has_second_message);

        // Show & Live Status JSON
        $this->actingAs($this->user)->get(route('user.wa_web.drip.show', $drip->id))
            ->assertOk()
            ->assertSee('Spring Launch Drip')
            ->assertSee('25/day');

        $this->actingAs($this->user)->getJson(route('user.wa_web.drip.live_status', $drip->id))
            ->assertOk()
            ->assertJsonPath('status', 'active')
            ->assertJsonPath('progress.total', 3)
            ->assertJsonPath('progress.pending', 3);

        // Edit & Append new recipient without losing existing items
        $this->actingAs($this->user)->get(route('user.wa_web.drip.edit', $drip->id))->assertOk();
        $this->actingAs($this->user)->post(route('user.wa_web.drip.update', $drip->id), [
            'title'              => 'Spring Launch V2',
            'drip_mode'          => 'daily_batch',
            'numbers'            => '919444444444',
            'is_device_rotation' => 1,
            'device_ids'         => [$this->devA->id, $this->devB->id],
            'message_type'       => 'template',
            'template_id'        => $tpl->id,
            'has_second_message' => 0,
            'messages_per_day'   => 40,
            'delay_min'          => 4,
            'delay_max'          => 9,
        ])->assertRedirect();

        $drip->refresh();
        $this->assertSame('Spring Launch V2', $drip->title);
        $this->assertSame(40, (int) $drip->messages_per_day);
        $this->assertSame(4, $drip->items()->count());

        // User isolation
        $this->actingAs($this->otherUser)->get(route('user.wa_web.drip.show', $drip->id))->assertNotFound();
        $this->actingAs($this->otherUser)->getJson(route('user.wa_web.drip.live_status', $drip->id))->assertNotFound();
    }

    public function test_daily_quota_device_rotation_and_template_rotation_via_cron(): void
    {
        $sentRequests = [];
        Http::fake([
            '*/sessions/revive/*' => Http::response(['success' => true, 'data' => ['status' => 'authenticated', 'hasCredentials' => true]], 200),
            '*/chats/send*' => function ($req) use (&$sentRequests) {
                $sentRequests[] = ['url' => $req->url(), 'body' => $req->data()];
                return Http::response(['success' => true, 'data' => ['message' => ['key' => ['id' => 'm_' . count($sentRequests)]]]], 200);
            },
        ]);

        $tpl1 = WaWebTemplate::create([
            'user_id' => $this->user->id,
            'title'   => 'Tpl One',
            'type'    => 'text',
            'meta'    => ['body' => 'Offer 1 for {{name}}'],
            'status'  => 'active',
        ]);
        $tpl2 = WaWebTemplate::create([
            'user_id' => $this->user->id,
            'title'   => 'Tpl Two (Poll)',
            'type'    => 'poll',
            'meta'    => ['poll_name' => 'Poll for {{name}}', 'poll_values' => ['Yes', 'No'], 'selectable_count' => 1],
            'status'  => 'active',
        ]);

        $drip = WaWebDripCampaign::create([
            'user_id'            => $this->user->id,
            'wa_device_id'       => $this->devA->id,
            'title'              => 'Quota & Rotation Test',
            'drip_mode'          => 'daily_batch',
            'is_device_rotation' => true,
            'device_ids'         => [$this->devA->id, $this->devB->id],
            'message_type'       => 'template_rotation',
            'template_ids'       => [$tpl1->id, $tpl2->id],
            'messages_per_day'   => 2,
            'delay_min'          => 1,
            'delay_max'          => 2,
            'next_run_at'        => now()->subMinute(),
            'status'             => 'active',
        ]);

        foreach (['919100000001', '919100000002', '919100000003'] as $i => $phone) {
            WaWebDripItem::create([
                'wa_web_drip_campaign_id' => $drip->id,
                'recipient_phone'         => $phone,
                'recipient_name'          => 'Lead ' . ($i + 1),
                'current_step'            => 0,
                'next_send_at'            => now()->subMinute(),
                'status'                  => 'pending',
            ]);
        }

        (new CronController())->dispatchDripCampaigns();

        $drip->refresh();
        $this->assertCount(2, $sentRequests);
        // Rotated across Device A and Device B
        $this->assertStringContainsString($this->devA->session_id, $sentRequests[0]['url']);
        $this->assertStringContainsString($this->devB->session_id, $sentRequests[1]['url']);
        // Rotated across Tpl1 (text) and Tpl2 (poll)
        $this->assertSame('Offer 1 for Lead 1', $sentRequests[0]['body']['message']['text']);
        $this->assertSame('Poll for Lead 2', $sentRequests[1]['body']['message']['poll']['name']);

        // Only 2 sent today, 1 left pending, next_run_at pushed ~24h forward, lock released
        $this->assertSame(2, $drip->items()->where('status', 'sent')->count());
        $this->assertSame(1, $drip->items()->where('status', 'pending')->count());
        $this->assertFalse($drip->is_processing);
        $this->assertTrue($drip->next_run_at->isFuture());
    }

    public function test_second_message_partial_retry_skips_msg1_and_ban_detection_auto_pauses(): void
    {
        $calls = 0;
        Http::fake([
            '*/sessions/revive/*' => Http::response(['success' => true, 'data' => ['status' => 'authenticated', 'hasCredentials' => true]], 200),
            '*/chats/send*' => function () use (&$calls) {
                $calls++;
                // Call 1 (Msg1 to Contact 1) succeeds; Call 2 (Msg2 to Contact 1) fails non-ban
                if ($calls === 2) {
                    return Http::response(['success' => false, 'message' => 'Temporary media timeout'], 500);
                }
                return Http::response(['success' => true, 'data' => ['message' => ['key' => ['id' => 'k_' . $calls]]]], 200);
            },
        ]);

        $drip = WaWebDripCampaign::create([
            'user_id'             => $this->user->id,
            'wa_device_id'        => $this->devA->id,
            'title'               => 'Followup Partial Retry',
            'drip_mode'           => 'daily_batch',
            'message_type'        => 'text',
            'meta'                => ['body' => 'First message to {{name}}'],
            'has_second_message'  => true,
            'second_message_type' => 'text',
            'second_meta'         => ['body' => 'Second follow-up to {{name}}'],
            'messages_per_day'    => 10,
            'delay_min'           => 1,
            'delay_max'           => 2,
            'next_run_at'         => now()->subMinute(),
            'status'              => 'active',
        ]);

        $item = WaWebDripItem::create([
            'wa_web_drip_campaign_id' => $drip->id,
            'recipient_phone'         => '919555555555',
            'recipient_name'          => 'Kiran',
            'status'                  => 'pending',
            'next_send_at'            => now()->subMinute(),
        ]);

        $this->artisan('wa-web:process-drip', ['id' => $drip->id])->assertExitCode(0);

        $item->refresh();
        $this->assertSame('sent_partial', $item->status);
        $this->assertSame('sent', $item->response_meta['msg1_status']);
        $this->assertSame('failed', $item->response_meta['msg2_status']);
        $this->assertSame(2, $calls);

        // Retry failed/partial -> must send ONLY Msg #2 (1 call total, not 2!)
        $calls = 0;
        $this->actingAs($this->user)->post(route('user.wa_web.drip.resend_failed', $drip->id))->assertRedirect();
        $this->artisan('wa-web:process-drips', ['--force' => true])->assertExitCode(0);

        $item->refresh();
        $drip->refresh();
        $this->assertSame(1, $calls);
        $this->assertSame('sent', $item->status);
        $this->assertSame('sent', $item->response_meta['msg2_status']);
        $this->assertSame('completed', $drip->status);
    }

    public function test_ban_detection_auto_pauses_campaign_and_frees_lock(): void
    {
        $banDrip = WaWebDripCampaign::create([
            'user_id'          => $this->user->id,
            'wa_device_id'     => $this->devA->id,
            'title'            => 'Ban Safety Guard Test',
            'drip_mode'        => 'daily_batch',
            'message_type'     => 'text',
            'meta'             => ['body' => 'Hi'],
            'messages_per_day' => 10,
            'delay_min'        => 1,
            'delay_max'        => 2,
            'next_run_at'      => now()->subMinute(),
            'status'           => 'active',
        ]);
        WaWebDripItem::create([
            'wa_web_drip_campaign_id' => $banDrip->id,
            'recipient_phone'         => '919666666666',
            'recipient_name'          => 'Lead',
            'status'                  => 'pending',
            'next_send_at'            => now()->subMinute(),
        ]);

        Http::fake([
            '*/sessions/revive/*' => Http::response(['success' => true, 'data' => ['status' => 'authenticated', 'hasCredentials' => true]], 200),
            '*/chats/send*'       => Http::response(['success' => false, 'message' => 'HTTP 429 rate-limit triggered'], 429),
        ]);

        (new WaWebDripService())->processCampaign($banDrip, true);
        $banDrip->refresh();
        $this->assertSame('paused', $banDrip->status);
        $this->assertStringContainsString('rate-limit', (string) $banDrip->pause_reason);
        $this->assertFalse($banDrip->is_processing);
    }

    public function test_overlap_lock_stale_recovery_and_stop_batch(): void
    {
        Http::fake([
            '*/sessions/revive/*' => Http::response(['success' => true, 'data' => ['status' => 'authenticated', 'hasCredentials' => true]], 200),
            '*/chats/send*'       => Http::response(['success' => true, 'data' => ['message' => ['key' => ['id' => 'ok1']]]], 200),
        ]);

        $drip = WaWebDripCampaign::create([
            'user_id'          => $this->user->id,
            'wa_device_id'     => $this->devA->id,
            'title'            => 'Lock Recovery Test',
            'drip_mode'        => 'daily_batch',
            'message_type'     => 'text',
            'meta'             => ['body' => 'Test lock'],
            'messages_per_day' => 10,
            'delay_min'        => 1,
            'delay_max'        => 2,
            'next_run_at'      => now()->subMinute(),
            'is_processing'    => true,
            'last_run_at'      => now()->subMinutes(5), // fresh lock -> must skip
            'status'           => 'active',
        ]);
        WaWebDripItem::create([
            'wa_web_drip_campaign_id' => $drip->id,
            'recipient_phone'         => '919777777777',
            'recipient_name'          => 'LockedLead',
            'status'                  => 'pending',
            'next_send_at'            => now()->subMinute(),
        ]);

        $skipped = (new WaWebDripService())->processCampaign($drip);
        $this->assertFalse($skipped['ran']);

        // Make lock stale (> 30 mins) -> must recover and run!
        $drip->update(['last_run_at' => now()->subMinutes(35)]);
        $recovered = (new WaWebDripService())->processCampaign($drip);
        $this->assertTrue($recovered['ran']);
        $this->assertSame(1, $recovered['sent']);
        $this->assertFalse($drip->fresh()->is_processing);
    }

    public function test_drip_form_and_theme_scripts_preserve_element_ids(): void
    {
        $response = $this->actingAs($this->user)->get(route('user.wa_web.drip.create'));
        $response->assertOk()
            ->assertSee('data-wa-el="dev-rot-switch"', false)
            ->assertDontSee("getElementById('waDripDeviceRotSwitch')", false);

        $html = $response->getContent();
        $this->assertMatchesRegularExpression('/main\.js\?v=\d{8,}/', $html);
        $this->assertMatchesRegularExpression('/global\.js\?v=\d{8,}/', $html);

        $root = dirname(base_path());
        $globalJs = file_get_contents($root . '/assets/global/js/global.js');
        $mainJs   = file_get_contents($root . '/assets/templates/basic/js/main.js');

        $this->assertNotFalse($globalJs);
        $this->assertNotFalse($mainJs);
        $this->assertStringContainsString("!element.attr('id')", $globalJs);
        $this->assertStringContainsString("!element.attr('id')", $mainJs);
    }
}
