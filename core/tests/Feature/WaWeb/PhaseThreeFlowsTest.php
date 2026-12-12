<?php

namespace Tests\Feature\WaWeb;

use App\Constants\Status;
use App\Http\Controllers\WaWeb\CronController;
use App\Models\User;
use App\Models\WaWeb\WaDevice;
use App\Models\WaWeb\WaWebApp;
use App\Models\WaWeb\WaWebAutoReply;
use App\Models\WaWeb\WaWebBulkSendLog;
use App\Models\WaWeb\WaWebCampaign;
use App\Models\WaWeb\WaWebCampaignItem;
use App\Models\WaWeb\WaWebChat;
use App\Models\WaWeb\WaWebCustomer;
use App\Models\WaWeb\WaWebGroup;
use App\Models\WaWeb\WaWebQuickReply;
use App\Models\WaWeb\WaWebTemplate;
use App\Models\WaWeb\WaWebWarmer;
use App\Models\WaWeb\WaWebWarmerLog;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PhaseThreeFlowsTest extends TestCase
{
    use DatabaseTransactions;

    protected User $user;
    protected WaDevice $devA;
    protected WaDevice $devB;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'broadcasting.default'    => 'null',
            'wa_web.webhook_secret'   => 'phase3_secret',
        ]);

        $this->user                       = new User();
        $this->user->firstname            = 'Phase';
        $this->user->lastname             = 'Three';
        $this->user->username             = 'p3_' . uniqid();
        $this->user->email                = uniqid('p3_') . '@example.test';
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
        $this->user->wa_web_campaign_limit = 50;
        $this->user->wa_web_contact_limit  = 500;
        $this->user->save();

        $this->devA = WaDevice::create([
            'user_id'      => $this->user->id,
            'session_id'   => 'p3_a_' . uniqid(),
            'title'        => 'Line A',
            'phone_number' => '919800000001',
            'status'       => 'authenticated',
        ]);

        $this->devB = WaDevice::create([
            'user_id'      => $this->user->id,
            'session_id'   => 'p3_b_' . uniqid(),
            'title'        => 'Line B',
            'phone_number' => '919800000002',
            'status'       => 'authenticated',
        ]);
    }

    public function test_single_send_with_location_and_save_as_template_plus_chat_poll(): void
    {
        $sentPayloads = [];
        Http::fake([
            '*/chats/send*' => function ($req) use (&$sentPayloads) {
                $sentPayloads[] = $req->data();
                return Http::response(['success' => true, 'data' => ['message' => ['key' => ['id' => 'm_' . count($sentPayloads)]]]], 200);
            },
        ]);

        $this->actingAs($this->user)->get(route('user.wa_web.send_message.create'))
            ->assertOk()
            ->assertSee('Save this message as a Local Template');

        $this->actingAs($this->user)->post(route('user.wa_web.send_message.store'), [
            'wa_device_id'     => $this->devA->id,
            'phone'            => '919811111111',
            'recipient_name'   => 'Raza',
            'type'             => 'location',
            'meta'             => ['latitude' => 25.2048, 'longitude' => 55.2708],
            'save_as_template' => 1,
            'template_title'   => 'Dubai Office Pin',
        ])->assertRedirect();

        $this->assertTrue(WaWebTemplate::where('user_id', $this->user->id)->where('title', 'Dubai Office Pin')->where('type', 'location')->exists());
        $this->assertSame(25.2048, $sentPayloads[0]['message']['location']['degreesLatitude']);

        // Live chat special Poll dispatch (reuse chat auto-created by SendMessageController)
        $chat = WaWebChat::where('wa_device_id', $this->devA->id)
            ->where('jid', '919811111111@s.whatsapp.net')
            ->firstOrFail();

        $this->actingAs($this->user)->postJson(route('user.wa_web.chats.send', $chat->id), [
            'type'             => 'poll',
            'poll_name'        => 'Best callback time?',
            'poll_values'      => ['Morning', 'Afternoon', ''],
            'selectable_count' => 1,
        ])->assertOk()->assertJsonPath('status', 'success');

        $this->assertSame('Best callback time?', $sentPayloads[1]['message']['poll']['name']);
        $this->assertCount(2, $sentPayloads[1]['message']['poll']['values']);
    }

    public function test_bulk_send_ajax_prepare_rotates_devices_and_ban_halts(): void
    {
        $calls = [];
        Http::fake([
            '*/chats/send*' => function ($req) use (&$calls) {
                $calls[] = $req->url();
                if (count($calls) === 2) {
                    return Http::response(['success' => false, 'message' => 'HTTP 429 too many requests'], 429);
                }
                return Http::response(['success' => true, 'data' => ['message' => ['key' => ['id' => 'blk_' . count($calls)]]]], 200);
            },
        ]);

        $prep = $this->actingAs($this->user)->postJson(route('user.wa_web.bulk_send.prepare'), [
            'title'         => 'AJAX Batch',
            'device_ids'    => [$this->devA->id, $this->devB->id],
            'numbers'       => "Amina, 919822222221\nBilal, 919822222222",
            'type'          => 'text',
            'meta'          => ['body' => 'Hi {{name}}, test!'],
            'delay_min_sec' => 1,
            'delay_max_sec' => 2,
        ])->assertOk()->assertJsonPath('total', 2);

        $logId = $prep->json('log_id');

        $this->actingAs($this->user)->postJson(route('user.wa_web.bulk_send.send_next', $logId), ['index' => 0])
            ->assertOk()
            ->assertJsonPath('item_status', 'sent')
            ->assertJsonPath('ban_detected', false);

        $this->actingAs($this->user)->postJson(route('user.wa_web.bulk_send.send_next', $logId), ['index' => 1])
            ->assertOk()
            ->assertJsonPath('item_status', 'failed')
            ->assertJsonPath('ban_detected', true)
            ->assertJsonPath('log_status', 'paused');

        $log = WaWebBulkSendLog::findOrFail($logId);
        $this->assertSame('paused', $log->status);
        $this->assertCount(2, $log->results_json);
        $this->assertStringContainsString($this->devA->session_id, $calls[0]);
        $this->assertStringContainsString($this->devB->session_id, $calls[1]);

        $this->actingAs($this->user)->get(route('user.wa_web.bulk_send.show', $logId))
            ->assertOk()
            ->assertSee('919822222221');
    }

    public function test_scheduled_campaigns_edit_timezone_template_dispatch_and_retry(): void
    {
        Http::fake([
            '*/sessions/revive/*' => Http::response(['success' => true, 'data' => ['status' => 'authenticated', 'hasCredentials' => true]], 200),
            '*/chats/send*'       => Http::response(['success' => true, 'data' => ['message' => ['key' => ['id' => 'cmp_1']]]], 200),
        ]);

        $tpl = WaWebTemplate::create([
            'user_id' => $this->user->id,
            'title'   => 'Camp Promo',
            'type'    => 'text',
            'meta'    => ['body' => 'Special for {{name}}'],
            'status'  => 'active',
        ]);

        $this->actingAs($this->user)->post(route('user.wa_web.campaigns.store'), [
            'title'         => 'Morning Drop',
            'wa_device_id'  => $this->devA->id,
            'scheduled_at'  => now('UTC')->subMinutes(5)->format('Y-m-d\TH:i'),
            'timezone'      => 'UTC',
            'delay_min_sec' => 1,
            'delay_max_sec' => 2,
            'numbers'       => '919833333331',
            'template_id'   => $tpl->id,
            'type'          => 'text',
            'meta'          => ['body' => 'Special for {{name}}'],
        ])->assertRedirect();

        $camp = WaWebCampaign::where('user_id', $this->user->id)->firstOrFail();

        $this->actingAs($this->user)->get(route('user.wa_web.campaigns.edit', $camp->id))->assertOk();
        $this->actingAs($this->user)->post(route('user.wa_web.campaigns.update', $camp->id), [
            'title'         => 'Morning Drop Edited',
            'wa_device_id'  => $this->devA->id,
            'scheduled_at'  => now('UTC')->subMinutes(5)->format('Y-m-d\TH:i'),
            'timezone'      => 'UTC',
            'delay_min_sec' => 1,
            'delay_max_sec' => 2,
            'template_id'   => $tpl->id,
            'type'          => 'text',
            'meta'          => ['body' => 'Special for {{name}}'],
            'numbers'       => '919833333332',
        ])->assertRedirect();

        $camp->refresh();
        $this->assertSame('Morning Drop Edited', $camp->title);
        $this->assertSame(2, $camp->total_count);

        (new CronController())->dispatchCampaigns();
        $camp->refresh();
        $this->assertSame('completed', $camp->status);
        $this->assertSame(2, $camp->sent_count);
        $this->assertFalse($camp->is_processing);

        // Retry Failed
        $firstItem = $camp->items()->first();
        $firstItem->update(['status' => 'failed', 'error_message' => 'Simulated error']);
        $camp->update(['failed_count' => 1]);
        $this->actingAs($this->user)->post(route('user.wa_web.campaigns.retry_failed', $camp->id))->assertRedirect();
        $this->assertSame('pending', $firstItem->fresh()->status);
        $this->assertSame('queued', $camp->fresh()->status);
    }

    public function test_auto_reply_multikeyword_template_webhook_and_quick_replies(): void
    {
        $sent = [];
        Http::fake([
            '*/chats/send*' => function ($req) use (&$sent) {
                $sent[] = $req->data();
                return Http::response(['success' => true, 'data' => ['message' => ['key' => ['id' => 'ar_1']]]], 200);
            },
        ]);

        $tpl = WaWebTemplate::create([
            'user_id' => $this->user->id,
            'title'   => 'Pricing Sheet Poll',
            'type'    => 'poll',
            'meta'    => ['poll_name' => 'Hi {{name}}, choose tier:', 'poll_values' => ['Basic', 'Pro'], 'selectable_count' => 1],
            'status'  => 'active',
        ]);

        $this->actingAs($this->user)->get(route('user.wa_web.auto_replies.create'))->assertOk();
        $this->actingAs($this->user)->post(route('user.wa_web.auto_replies.store'), [
            'wa_device_id'  => $this->devA->id,
            'keywords_text' => 'price, cost, quote',
            'match_type'    => 'contains',
            'message_type'  => 'template',
            'template_id'   => $tpl->id,
            'is_active'     => 1,
        ])->assertRedirect();

        $rule = WaWebAutoReply::where('user_id', $this->user->id)->firstOrFail();
        $this->assertSame(['price', 'cost', 'quote'], $rule->resolvedKeywords());

        // Simulate incoming WhatsApp message containing second keyword "quote"
        $this->postJson(url('api/wa-web/webhook'), [
            'sessionId' => $this->devA->session_id,
            'event'     => 'MESSAGES_UPSERT',
            'data'      => [
                'messages' => [[
                    'key' => ['remoteJid' => '919844444444@s.whatsapp.net', 'fromMe' => false, 'id' => 'in_1'],
                    'pushName' => 'Zoya',
                    'message' => ['conversation' => 'Please share a quote!'],
                ]],
            ],
        ], ['x-webhook-secret' => 'phase3_secret'])->assertOk();

        $this->assertCount(1, $sent);
        $this->assertSame('Hi Zoya, choose tier:', $sent[0]['message']['poll']['name']);

        // Quick Replies Edit & List
        $this->actingAs($this->user)->post(route('user.wa_web.quick_replies.store'), [
            'wa_device_id' => $this->devA->id,
            'title'        => 'Greeting',
            'type'         => 'text',
            'message'      => 'Hi {{name}}!',
        ])->assertRedirect();

        $qr = WaWebQuickReply::where('user_id', $this->user->id)->firstOrFail();
        $this->actingAs($this->user)->post(route('user.wa_web.quick_replies.update', $qr->id), [
            'title'   => 'Greeting V2',
            'type'    => 'text',
            'message' => 'Welcome {{name}}!',
        ])->assertRedirect();

        $this->assertSame('Greeting V2', $qr->fresh()->title);
        $this->actingAs($this->user)->getJson(route('user.wa_web.quick_replies.list', ['device_id' => $this->devA->id]))
            ->assertOk()
            ->assertJsonCount(1, 'quick_replies');
    }

    public function test_audience_bulk_warmer_studio_and_app_edit_show(): void
    {
        Http::fake([
            '*/chats/send*' => Http::response(['success' => true, 'data' => ['message' => ['key' => ['id' => 'wrm_1']]]], 200),
        ]);

        // Customer Edit + Group Edit + Bulk Assign + Bulk Delete
        $grp = WaWebGroup::create(['user_id' => $this->user->id, 'name' => 'Old Group']);
        $this->actingAs($this->user)->post(route('user.wa_web.groups.update', $grp->id), [
            'name'        => 'Renamed Group',
            'description' => 'Updated desc',
        ])->assertRedirect();
        $this->assertSame('Renamed Group', $grp->fresh()->name);

        $c1 = WaWebCustomer::create(['user_id' => $this->user->id, 'name' => 'C1', 'phone' => '919855555501']);
        $c2 = WaWebCustomer::create(['user_id' => $this->user->id, 'name' => 'C2', 'phone' => '919855555502']);

        $this->actingAs($this->user)->post(route('user.wa_web.customers.update', $c1->id), [
            'name'      => 'C1 Updated',
            'phone'     => '919855555501',
            'group_ids' => [$grp->id],
        ])->assertRedirect();
        $this->assertSame('C1 Updated', $c1->fresh()->name);

        $this->actingAs($this->user)->post(route('user.wa_web.customers.bulk_action'), [
            'action'          => 'bulk_assign_group',
            'customer_ids'    => [$c2->id],
            'wa_web_group_id' => $grp->id,
        ])->assertRedirect();
        $this->assertSame(2, $grp->fresh()->customers()->count());

        $this->actingAs($this->user)->post(route('user.wa_web.customers.bulk_action'), [
            'action'       => 'bulk_delete',
            'customer_ids' => [$c2->id],
        ])->assertRedirect();
        $this->assertNull(WaWebCustomer::find($c2->id));

        // Warmer Create, Edit, Show, Q&A Step + Log
        $this->actingAs($this->user)->post(route('user.wa_web.warmer.store'), [
            'title'            => 'Dual Line Warmer',
            'device_ids'       => [$this->devA->id, $this->devB->id],
            'messages_text'    => "Ping\nPong",
            'dataset_text'     => 'Hey how are you? | Doing well!',
            'interval_minutes' => 15,
            'daily_limit'      => 20,
        ])->assertRedirect();

        $warmer = WaWebWarmer::where('user_id', $this->user->id)->firstOrFail();
        $this->actingAs($this->user)->get(route('user.wa_web.warmer.show', $warmer->id))
            ->assertOk()
            ->assertSee('Interactive Q&A Conversation Runner', false);

        $this->actingAs($this->user)->postJson(route('user.wa_web.warmer.run_step', $warmer->id), [
            'sender_device_id'   => $this->devA->id,
            'receiver_device_id' => $this->devB->id,
            'message'            => 'Hey how are you?',
        ])->assertOk()->assertJsonPath('success', true);
        $this->assertSame(1, WaWebWarmerLog::where('wa_web_warmer_id', $warmer->id)->count());

        // App Create, Edit, Show API Guide
        $this->actingAs($this->user)->post(route('user.wa_web.apps.store'), [
            'name'         => 'CRM Connector',
            'wa_device_id' => $this->devA->id,
        ])->assertRedirect();

        $app = WaWebApp::where('user_id', $this->user->id)->firstOrFail();
        $this->actingAs($this->user)->post(route('user.wa_web.apps.update', $app->id), [
            'name'         => 'CRM Connector V2',
            'wa_device_id' => $this->devB->id,
            'webhook_url'  => 'https://example.com/hook',
        ])->assertRedirect();
        $this->assertSame('CRM Connector V2', $app->fresh()->name);

        $this->actingAs($this->user)->get(route('user.wa_web.apps.show', $app->id))
            ->assertOk()
            ->assertSee($app->app_key);
    }
}
