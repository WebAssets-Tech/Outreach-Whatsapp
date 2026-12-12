<?php

namespace Tests\Feature\WaWeb;

use App\Constants\Status;
use App\Models\GeneralSetting;
use App\Models\User;
use App\Models\WaWeb\WaDevice;
use App\Models\WaWeb\WaWebCustomer;
use App\Models\WaWeb\WaWebGroup;
use App\Models\WaWeb\WaWebQaReply;
use App\Models\WaWeb\WaWebScrapeCampaign;
use App\Models\WaWeb\WaWebTemplate;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PhaseFourModulesTest extends TestCase
{
    use DatabaseTransactions;

    protected User $user;
    protected WaDevice $device;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'broadcasting.default'  => 'null',
            'wa_web.webhook_secret' => 'phase4_secret',
        ]);

        $this->user                       = new User();
        $this->user->firstname            = 'Phase';
        $this->user->lastname             = 'Four';
        $this->user->username             = 'p4_' . uniqid();
        $this->user->email                = uniqid('p4_') . '@example.test';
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
        $this->user->wa_web_contact_limit = 500;
        $this->user->save();

        $this->device = WaDevice::create([
            'user_id'      => $this->user->id,
            'session_id'   => 'p4_dev_' . uniqid(),
            'title'        => 'Scraper Line',
            'phone_number' => '919900000001',
            'status'       => 'authenticated',
        ]);
    }

    public function test_google_places_scraper_exports_and_imports_to_audience_group(): void
    {
        $gs = GeneralSetting::first();
        if ($gs) {
            $gs->google_maps_api = 'test_gmaps_key_123';
            $gs->save();
            Cache::forget('GeneralSetting');
        }

        Http::fake([
            'maps.googleapis.com/maps/api/place/textsearch/*' => Http::response([
                'status'  => 'OK',
                'results' => [
                    ['place_id' => 'plc_1', 'name' => 'Smile Dental', 'formatted_address' => 'Dubai Marina', 'rating' => 4.8],
                    ['place_id' => 'plc_2', 'name' => 'Care Clinic', 'formatted_address' => 'JLT Dubai', 'rating' => 4.5],
                ],
            ], 200),
            'maps.googleapis.com/maps/api/place/details/*' => function ($req) {
                $pid = str_contains($req->url(), 'plc_1') ? 'plc_1' : 'plc_2';
                return Http::response([
                    'status' => 'OK',
                    'result' => [
                        'name'                       => $pid === 'plc_1' ? 'Smile Dental' : 'Care Clinic',
                        'international_phone_number' => $pid === 'plc_1' ? '+971 50 111 2222' : null,
                        'website'                    => 'https://example.test',
                        'formatted_address'          => 'Dubai UAE',
                        'rating'                     => 4.8,
                    ],
                ], 200);
            },
        ]);

        $this->actingAs($this->user)->get(route('user.wa_web.web_scraping.index'))
            ->assertOk()
            ->assertSee('Google Maps Lead Scraper');

        $this->actingAs($this->user)->post(route('user.wa_web.web_scraping.store'), [
            'title'       => 'Dubai Clinics',
            'category'    => 'Dental Clinic',
            'city'        => 'Dubai',
            'country'     => 'UAE',
            'max_results' => 10,
        ])->assertRedirect();

        $scrape = WaWebScrapeCampaign::where('user_id', $this->user->id)->firstOrFail();
        $this->assertSame(2, $scrape->total_found);
        $this->assertSame('971501112222', $scrape->leads()->whereNotNull('phone')->value('phone'));

        $this->actingAs($this->user)->get(route('user.wa_web.web_scraping.show', $scrape->id))
            ->assertOk()
            ->assertSee('Smile Dental')
            ->assertSee('971501112222');

        // CSV & Excel export
        $csvRes = $this->actingAs($this->user)->get(route('user.wa_web.web_scraping.export', ['id' => $scrape->id, 'format' => 'csv']));
        $csvRes->assertOk();
        $this->assertStringContainsString('Smile Dental', $csvRes->getContent());

        $xlsxRes = $this->actingAs($this->user)->get(route('user.wa_web.web_scraping.export', ['id' => $scrape->id, 'format' => 'xlsx']));
        $xlsxRes->assertOk();

        // Import valid phone leads to Audience Group
        $this->actingAs($this->user)->post(route('user.wa_web.web_scraping.import_group', $scrape->id), [
            'new_group_name' => 'Dubai Dentists Group',
        ])->assertRedirect();

        $group = WaWebGroup::where('user_id', $this->user->id)->where('name', 'Dubai Dentists Group')->firstOrFail();
        $this->assertSame(1, $group->customers()->count());
        $this->assertTrue(WaWebCustomer::where('user_id', $this->user->id)->where('phone', '971501112222')->where('source', 'scraper')->exists());
    }

    public function test_qa_dataset_crud_priority_matching_and_overview_charts(): void
    {
        $sent = [];
        Http::fake([
            '*/chats/send*' => function ($req) use (&$sent) {
                $sent[] = $req->data();
                return Http::response(['success' => true, 'data' => ['message' => ['key' => ['id' => 'qa_1']]]], 200);
            },
        ]);

        $tpl = WaWebTemplate::create([
            'user_id' => $this->user->id,
            'title'   => 'Office Hours Card',
            'type'    => 'text',
            'meta'    => ['body' => 'Hi {{name}}, we are open Mon-Sat 9am-6pm.'],
            'status'  => 'active',
        ]);

        $this->actingAs($this->user)->get(route('user.wa_web.qa_replies.index'))
            ->assertOk()
            ->assertSee('Q&amp;A Knowledge Datasets', false);

        // Low priority fallback
        $this->actingAs($this->user)->post(route('user.wa_web.qa_replies.store'), [
            'question'     => 'hours',
            'match_type'   => 'contains',
            'message_type' => 'text',
            'answer_text'  => 'Fallback low priority hours answer',
            'priority'     => 5,
        ])->assertRedirect();

        // High priority template answer matching same phrase
        $this->actingAs($this->user)->post(route('user.wa_web.qa_replies.store'), [
            'wa_device_id' => $this->device->id,
            'question'     => 'working hours',
            'match_type'   => 'contains',
            'message_type' => 'template',
            'template_id'  => $tpl->id,
            'priority'     => 90,
        ])->assertRedirect();

        $this->assertSame(2, WaWebQaReply::where('user_id', $this->user->id)->count());

        $this->postJson(url('api/wa-web/webhook'), [
            'sessionId' => $this->device->session_id,
            'event'     => 'MESSAGES_UPSERT',
            'data'      => [
                'messages' => [[
                    'key'      => ['remoteJid' => '919955555555@s.whatsapp.net', 'fromMe' => false, 'id' => 'q_in_1'],
                    'pushName' => 'Hassan',
                    'message'  => ['conversation' => 'Hello, what are your working hours?'],
                ]],
            ],
        ], ['x-webhook-secret' => 'phase4_secret'])->assertOk();

        $this->assertCount(1, $sent);
        $this->assertSame('Hi Hassan, we are open Mon-Sat 9am-6pm.', $sent[0]['message']['text']);

        // Overview dashboard with 7d/14d/30d chart windows
        $this->actingAs($this->user)->get(route('user.wa_web.overview', ['days' => 14]))
            ->assertOk()
            ->assertSee('waOverviewTrafficChart')
            ->assertSee('WhatsApp Web Traffic', false);
    }
}
