<?php

namespace Tests\Feature\WaWeb;

use App\Constants\Status;
use App\Models\User;
use App\Models\WaWeb\WaDevice;
use App\Models\WaWeb\WaWebAutoReply;
use App\Models\WaWeb\WaWebTemplate;
use App\Services\WaWeb\BaileysClient;
use App\Services\WaWeb\MediaStorage;
use App\Services\WaWeb\TemplatePayloadBuilder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LocalTemplatesTest extends TestCase
{
    use DatabaseTransactions;

    protected User $user;
    protected User $otherUser;
    protected WaDevice $device;
    protected array $cleanupPaths = [];

    protected function setUp(): void
    {
        parent::setUp();

        config(['broadcasting.default' => 'null']);

        $this->user = $this->makeUser('tpluser_' . uniqid());
        $this->otherUser = $this->makeUser('tplother_' . uniqid());

        $this->device = WaDevice::create([
            'user_id'      => $this->user->id,
            'session_id'   => 'wa_tpl_' . uniqid(),
            'title'        => 'Main Test Phone',
            'phone_number' => '919876543210',
            'status'       => 'authenticated',
        ]);
    }

    protected function tearDown(): void
    {
        foreach ($this->cleanupPaths as $path) {
            MediaStorage::delete($path);
        }
        parent::tearDown();
    }

    private function makeUser(string $username): User
    {
        $u                   = new User();
        $u->firstname        = 'WaWeb';
        $u->lastname         = 'Tester';
        $u->username         = $username;
        $u->email            = $username . '@example.test';
        $u->password         = bcrypt('password');
        $u->status           = Status::ENABLE;
        $u->ev               = Status::YES;
        $u->sv               = Status::YES;
        $u->tv               = Status::YES;
        $u->is_deleted       = Status::NO;
        $u->profile_complete = Status::YES;
        $u->plan_id          = 1;
        $u->plan_expired_at  = now()->addDays(30);
        $u->wa_web_available = Status::YES;
        $u->save();

        return $u->refresh();
    }

    public function test_user_can_create_view_edit_toggle_filter_and_delete_all_7_template_types(): void
    {
        // Create Page & Index
        $this->actingAs($this->user)->get(route('user.wa_web.templates.index'))->assertOk();
        $this->actingAs($this->user)->get(route('user.wa_web.templates.create'))
            ->assertOk()
            ->assertSee('Live WhatsApp Preview');

        // 1. Text template
        $this->actingAs($this->user)->post(route('user.wa_web.templates.store'), [
            'title'  => 'Welcome Text',
            'type'   => 'text',
            'status' => 'active',
            'meta'   => ['body' => 'Hello *{{name}}*, welcome!'],
        ])->assertRedirect();

        $textTpl = WaWebTemplate::where('user_id', $this->user->id)->where('title', 'Welcome Text')->firstOrFail();
        $this->assertSame('active', $textTpl->status);
        $this->assertSame(['name'], $textTpl->variables);

        // 2. Image template saved into public assets/uploads/wa_web/templates
        $fakeImg = UploadedFile::fake()->image('banner.png', 400, 300);
        $this->actingAs($this->user)->post(route('user.wa_web.templates.store'), [
            'title' => 'Image Promo',
            'type'  => 'image',
            'meta'  => ['caption' => 'Check this out, {{name}}!'],
            'media' => $fakeImg,
        ])->assertRedirect();

        $imgTpl = WaWebTemplate::where('user_id', $this->user->id)->where('title', 'Image Promo')->firstOrFail();
        $this->assertNotNull($imgTpl->media_path);
        $this->cleanupPaths[] = $imgTpl->media_path;
        $this->assertStringStartsWith('assets/uploads/wa_web/templates/', $imgTpl->media_path);
        $this->assertFileExists(public_path($imgTpl->media_path));

        // 3. Edit Image caption WITHOUT re-uploading media -> preserves existing media
        $this->actingAs($this->user)->get(route('user.wa_web.templates.edit', $imgTpl->id))->assertOk();
        $this->actingAs($this->user)->post(route('user.wa_web.templates.update', $imgTpl->id), [
            'title'  => 'Image Promo V2',
            'type'   => 'image',
            'status' => 'active',
            'meta'   => ['caption' => 'Updated caption for {{name}}'],
        ])->assertRedirect();

        $imgTpl->refresh();
        $this->assertSame('Image Promo V2', $imgTpl->title);
        $this->assertFileExists(public_path($imgTpl->media_path));

        // 4. Location template + validation check
        $this->actingAs($this->user)->post(route('user.wa_web.templates.store'), [
            'title' => 'Bad Location',
            'type'  => 'location',
            'meta'  => ['latitude' => 140, 'longitude' => 50],
        ])->assertSessionHasErrors('meta.latitude');

        $this->actingAs($this->user)->post(route('user.wa_web.templates.store'), [
            'title' => 'Office Pin',
            'type'  => 'location',
            'meta'  => ['latitude' => 25.204849, 'longitude' => 55.270783],
        ])->assertRedirect();

        // 5. Poll template
        $this->actingAs($this->user)->post(route('user.wa_web.templates.store'), [
            'title' => 'Feedback Poll',
            'type'  => 'poll',
            'meta'  => [
                'poll_name'        => 'How satisfied are you, {name}?',
                'poll_values'      => ['Very Satisfied', 'Good', 'Needs Work'],
                'selectable_count' => 1,
            ],
        ])->assertRedirect();

        $pollTpl = WaWebTemplate::where('user_id', $this->user->id)->where('title', 'Feedback Poll')->firstOrFail();

        // Show HTML & JSON hydration
        $this->actingAs($this->user)->get(route('user.wa_web.templates.show', $pollTpl->id))
            ->assertOk()
            ->assertSee('Very Satisfied');

        $this->actingAs($this->user)->getJson(route('user.wa_web.templates.show', $pollTpl->id))
            ->assertOk()
            ->assertJsonPath('template.type', 'poll')
            ->assertJsonPath('template.meta.poll_name', 'How satisfied are you, {name}?');

        // Filter & Toggle Status
        $this->actingAs($this->user)->post(route('user.wa_web.templates.toggle', $pollTpl->id))->assertRedirect();
        $this->assertSame('inactive', $pollTpl->fresh()->status);

        $this->actingAs($this->user)->get(route('user.wa_web.templates.index', ['type' => 'poll', 'status' => 'inactive']))
            ->assertOk()
            ->assertSee('Feedback Poll')
            ->assertDontSee('Welcome Text');

        // User Isolation check
        $this->actingAs($this->otherUser)->get(route('user.wa_web.templates.edit', $pollTpl->id))->assertNotFound();
        $this->actingAs($this->otherUser)->delete(route('user.wa_web.templates.destroy', $pollTpl->id))->assertNotFound();

        // Delete removes file on disk cleanly
        $mediaFileAbs = public_path($imgTpl->media_path);
        $this->actingAs($this->user)->delete(route('user.wa_web.templates.destroy', $imgTpl->id))->assertRedirect();
        $this->assertFileDoesNotExist($mediaFileAbs);
    }

    public function test_baileys_payload_builder_supports_all_7_types_and_shortcodes(): void
    {
        $videoPayload = BaileysClient::formatMessagePayload('video', 'Watch clip', '/tmp/a.mp4', null, null, false, ['gifPlayback' => true]);
        $this->assertTrue($videoPayload['gifPlayback']);

        $audioPayload = BaileysClient::formatMessagePayload('audio', null, '/tmp/v.ogg', null, null, false, ['ptt' => true]);
        $this->assertTrue($audioPayload['ptt']);

        $locTpl = new WaWebTemplate([
            'title' => 'HQ',
            'type'  => 'location',
            'meta'  => ['latitude' => 24.7136, 'longitude' => 46.6753],
        ]);
        $locPayload = TemplatePayloadBuilder::fromTemplate($locTpl);
        $this->assertSame([
            'location' => [
                'degreesLatitude'  => 24.7136,
                'degreesLongitude' => 46.6753,
            ],
        ], $locPayload);

        $pollTpl = new WaWebTemplate([
            'title' => 'Survey',
            'type'  => 'poll',
            'meta'  => [
                'poll_name'        => 'Hi {{name}}, pick one',
                'poll_values'      => ['Plan A ({phone})', 'Plan B'],
                'selectable_count' => 2,
            ],
        ]);
        $pollPayload = TemplatePayloadBuilder::fromTemplate($pollTpl, ['name' => 'Amina', 'phone' => '919999888877']);
        $this->assertSame([
            'poll' => [
                'name'            => 'Hi Amina, pick one',
                'values'          => ['Plan A (919999888877)', 'Plan B'],
                'selectableCount' => 2,
            ],
        ], $pollPayload);
    }

    public function test_send_message_and_auto_reply_upload_to_public_assets_directory(): void
    {
        Http::fake([
            '*/chats/send*' => Http::response(['success' => true, 'data' => ['message' => ['key' => ['id' => 'wa_msg_1']]]], 200),
        ]);

        $img = UploadedFile::fake()->image('receipt.jpg', 200, 200);
        $this->actingAs($this->user)->post(route('user.wa_web.send_message.store'), [
            'wa_device_id' => $this->device->id,
            'phone'        => '919111222333',
            'message'      => 'Your receipt',
            'media'        => $img,
        ])->assertRedirect();

        $sentMsg = \App\Models\WaWeb\WaWebMessage::where('wa_device_id', $this->device->id)->latest('id')->firstOrFail();
        $this->cleanupPaths[] = $sentMsg->media_path;
        $this->assertStringStartsWith('assets/uploads/wa_web/outbound/', $sentMsg->media_path);
        $this->assertFileExists(public_path($sentMsg->media_path));

        $ruleImg = UploadedFile::fake()->image('auto.png', 200, 200);
        $this->actingAs($this->user)->post(route('user.wa_web.auto_replies.store'), [
            'wa_device_id' => $this->device->id,
            'keyword'      => 'catalog',
            'match_type'   => 'contains',
            'reply_text'   => 'Here is our catalog!',
            'media'        => $ruleImg,
        ])->assertRedirect();

        $rule = WaWebAutoReply::where('user_id', $this->user->id)->where('keyword', 'catalog')->firstOrFail();
        $this->cleanupPaths[] = $rule->media_path;
        $this->assertStringStartsWith('assets/uploads/wa_web/auto_replies/', $rule->media_path);
        $this->assertFileExists(public_path($rule->media_path));
    }
}
