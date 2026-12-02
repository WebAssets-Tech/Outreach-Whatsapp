<?php

namespace Tests\Feature\WaWeb;

use App\Constants\Status;
use App\Lib\WhatsApp\WhatsAppLib;
use App\Models\AiAssistant;
use App\Models\AiBot;
use App\Models\AiUserSetting;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Models\WaWeb\WaDevice;
use App\Models\WaWeb\WaWebAiCredential;
use App\Models\WaWeb\WaWebChat;
use App\Models\WaWeb\WaWebMessage;
use App\Models\WhatsappAccount;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WaWebAiBotsTest extends TestCase
{
    use DatabaseTransactions;

    protected User $user;
    protected WaDevice $waDevice;

    protected function setUp(): void
    {
        parent::setUp();

        config(['broadcasting.default' => 'null']);

        // Notice ai_assistance = NO to prove WhatsApp Web AI Bots never require Cloud API plan features
        $this->user                   = new User();
        $this->user->firstname        = 'WaWeb';
        $this->user->lastname         = 'AiUser';
        $this->user->username         = 'wawebai_' . uniqid();
        $this->user->email            = uniqid('wawebai') . '@example.test';
        $this->user->password         = bcrypt('password');
        $this->user->status           = Status::ENABLE;
        $this->user->ev               = Status::YES;
        $this->user->sv               = Status::YES;
        $this->user->tv               = Status::YES;
        $this->user->is_deleted       = Status::NO;
        $this->user->profile_complete = Status::YES;
        $this->user->plan_id          = 1;
        $this->user->plan_expired_at  = now()->addDays(30);
        $this->user->ai_assistance    = Status::NO;
        $this->user->wa_web_available = Status::YES;
        $this->user->save();
        $this->user->refresh();

        $this->waDevice = WaDevice::create([
            'user_id'      => $this->user->id,
            'session_id'   => 'wa_bot_' . uniqid(),
            'title'        => 'Sales QR Line',
            'phone_number' => '916005414942',
            'status'       => 'authenticated',
        ]);
    }

    public function test_user_can_manage_credentials_and_ai_bots_under_wa_web_with_isolation(): void
    {
        $this->actingAs($this->user)->get(route('user.wa_web.ai_bots.index'))
            ->assertOk()
            ->assertSee('Manage AI API Keys')
            ->assertDontSee('Your Saved AI Provider API Keys');
        $this->actingAs($this->user)->get(route('user.wa_web.ai_bots.credentials.index'))
            ->assertOk()
            ->assertSee('Your Saved AI Provider API Keys');
        $this->actingAs($this->user)->get(route('user.wa_web.ai_bots.create'))->assertOk()->assertSee('AI Engine & API Key Configuration', false);

        // Save reusable Groq credential
        $this->actingAs($this->user)->post(route('user.wa_web.ai_bots.credentials.store'), [
            'label'         => 'My Groq Fast Key',
            'provider'      => 'groq',
            'api_key'       => 'gsk_user_secret_1234',
            'default_model' => 'llama-3.3-70b-versatile',
        ])->assertRedirect();

        $cred = WaWebAiCredential::where('user_id', $this->user->id)->firstOrFail();
        $this->assertSame('groq', $cred->provider);

        // Edit existing credential without clearing API key
        $this->actingAs($this->user)->post(route('user.wa_web.ai_bots.credentials.store', $cred->id), [
            'label'         => 'My Groq Updated',
            'provider'      => 'groq',
            'default_model' => 'llama-3.1-8b-instant',
        ])->assertRedirect();
        $this->assertSame('My Groq Updated', $cred->fresh()->label);
        $this->assertSame('gsk_user_secret_1234', $cred->fresh()->api_key);

        // Create default bot linked to saved Groq credential
        $this->actingAs($this->user)->post(route('user.wa_web.ai_bots.store'), [
            'name'                 => 'Groq Closer',
            'role'                 => 'Sales Specialist',
            'tone'                 => 'persuasive',
            'ai_credential_id'     => $cred->id,
            'provider'             => 'groq',
            'temperature'          => 0.65,
            'max_tokens'           => 450,
            'context_memory_limit' => 6,
            'system_prompt'        => 'Close deals politely.',
            'wa_device_id'         => $this->waDevice->id,
            'trigger_mode'         => 'all',
            'is_default'           => 1,
            'status'               => 1,
        ])->assertRedirect(route('user.wa_web.ai_bots.index'));

        $bot = AiBot::where('user_id', $this->user->id)->where('name', 'Groq Closer')->firstOrFail();
        $this->assertSame('gsk_user_secret_1234', $bot->resolveRuntimeConfig()['api_key']);
        $this->assertTrue($bot->is_default);
        $this->assertStringNotContainsString('You are Groq Closer', $bot->buildSystemInstruction());
        $this->assertStringContainsString('Close deals politely.', $bot->buildSystemInstruction());

        // Clone & Edit view render
        $this->actingAs($this->user)->post(route('user.wa_web.ai_bots.duplicate', $bot->id))->assertRedirect();
        $clone = AiBot::where('user_id', $this->user->id)->where('name', 'Groq Closer (Copy)')->firstOrFail();
        $this->assertFalse($clone->is_default);

        $this->actingAs($this->user)->get(route('user.wa_web.ai_bots.edit', $bot->id))->assertOk()->assertSee('Groq Closer');
        $this->actingAs($this->user)->get(route('user.wa_web.ai_bots.playground', $bot->id))->assertOk()->assertSee('Groq Closer');

        // Cross-user isolation
        $other               = $this->user->replicate();
        $other->username     = 'other_' . uniqid();
        $other->email        = uniqid('other') . '@example.test';
        $other->save();

        $this->actingAs($other)->get(route('user.wa_web.ai_bots.edit', $bot->id))->assertNotFound();
        $this->actingAs($other)->delete(route('user.wa_web.ai_bots.credentials.destroy', $cred->id))->assertNotFound();
    }

    public function test_playground_and_connection_tester_support_groq_openrouter_gemini_openai_anthropic_and_custom_api(): void
    {
        $captured = [];
        Http::fake([
            'https://api.groq.com/*' => function (ClientRequest $r) use (&$captured) {
                $captured['groq'] = ['headers' => $r->headers(), 'data' => $r->data()];
                return Http::response(['choices' => [['message' => ['content' => 'Groq reply OK']]]], 200);
            },
            'https://openrouter.ai/*' => function (ClientRequest $r) use (&$captured) {
                $captured['openrouter'] = ['headers' => $r->headers(), 'data' => $r->data()];
                $auth                   = $r->headers()['Authorization'][0] ?? '';
                if (!str_starts_with($auth, 'Bearer sk-or-')) {
                    return Http::response(['error' => ['message' => 'Missing Authentication header', 'code' => 401]], 401);
                }
                return Http::response(['choices' => [['message' => ['content' => 'OpenRouter reply OK']]]], 200);
            },
            'https://generativelanguage.googleapis.com/*' => function (ClientRequest $r) use (&$captured) {
                $captured['gemini'] = ['url' => $r->url(), 'data' => $r->data()];
                return Http::response(['candidates' => [['content' => ['parts' => [['text' => 'Gemini reply OK']]]]]], 200);
            },
            'https://api.openai.com/*' => function (ClientRequest $r) use (&$captured) {
                $captured['openai'] = ['headers' => $r->headers(), 'data' => $r->data()];
                return Http::response(['choices' => [['message' => ['content' => 'OpenAI reply OK']]]], 200);
            },
            'https://api.anthropic.com/*' => function (ClientRequest $r) use (&$captured) {
                $captured['anthropic'] = ['headers' => $r->headers(), 'data' => $r->data()];
                return Http::response(['content' => [['type' => 'text', 'text' => 'Claude reply OK']]], 200);
            },
            'https://custom-llm.example.test/*' => function (ClientRequest $r) use (&$captured) {
                $captured['custom'] = ['url' => $r->url(), 'headers' => $r->headers(), 'data' => $r->data()];
                return Http::response(['choices' => [['message' => ['content' => 'Custom API reply OK']]]], 200);
            },
        ]);

        // Test inline connection endpoint before saving
        $this->actingAs($this->user)->postJson(route('user.wa_web.ai_bots.credentials.test'), [
            'provider'            => 'custom',
            'api_key'             => 'cust-key-99',
            'base_url'            => 'https://custom-llm.example.test/v1',
            'model'               => 'my-finetuned-llama',
            'custom_headers_json' => '{"X-Tenant":"wa-team"}',
        ])->assertOk()->assertJsonPath('status', 'success')->assertJsonPath('data.reply', 'Custom API reply OK');

        $this->assertSame('https://custom-llm.example.test/v1/chat/completions', $captured['custom']['url']);
        $this->assertSame('wa-team', $captured['custom']['headers']['X-Tenant'][0] ?? null);

        $cases = [
            ['provider' => 'groq', 'api_key' => 'gsk-1', 'model' => 'llama-3.3-70b-versatile', 'base_url' => null, 'expected' => 'Groq reply OK'],
            ['provider' => 'openrouter', 'api_key' => 'sk-or-v1-1', 'model' => 'openai/gpt-4o-mini', 'base_url' => null, 'expected' => 'OpenRouter reply OK'],
            ['provider' => 'gemini', 'api_key' => 'gm-1', 'model' => 'gemini-2.5-flash', 'base_url' => null, 'expected' => 'Gemini reply OK'],
            ['provider' => 'openai', 'api_key' => 'sk-1', 'model' => 'gpt-4o-mini', 'base_url' => null, 'expected' => 'OpenAI reply OK'],
            ['provider' => 'anthropic', 'api_key' => 'ant-1', 'model' => 'claude-3-5-haiku-latest', 'base_url' => null, 'expected' => 'Claude reply OK'],
        ];

        // OpenRouter key missing sk-or- prefix surfaces helpful hint
        $badOrRes = $this->actingAs($this->user)->postJson(route('user.wa_web.ai_bots.credentials.test'), [
            'provider' => 'openrouter',
            'api_key'  => 'v1-truncated',
            'model'    => 'openai/gpt-4o-mini',
        ]);
        $badOrRes->assertOk()->assertJsonPath('status', 'error');
        $this->assertStringContainsString('sk-or-v1-', $badOrRes->json('message.0'));

        foreach ($cases as $c) {
            $bot = AiBot::create([
                'user_id'              => $this->user->id,
                'name'                 => strtoupper($c['provider']) . ' Bot',
                'tone'                 => 'friendly',
                'provider'             => $c['provider'],
                'model'                => $c['model'],
                'api_key'              => $c['api_key'],
                'base_url'             => $c['base_url'],
                'temperature'          => 0.45,
                'max_tokens'           => 300,
                'context_memory_limit' => 4,
                'system_prompt'        => 'Helpful WA assistant.',
                'handoff_keywords'     => 'human',
                'fallback_response'    => 'Connecting a human now.',
                'trigger_mode'         => 'manual',
                'status'               => true,
            ]);

            $res = $this->actingAs($this->user)->postJson(route('user.wa_web.ai_bots.playground.reply', $bot->id), [
                'message' => 'What can you do?',
                'history' => [
                    ['role' => 'user', 'content' => 'Hello'],
                    ['role' => 'assistant', 'content' => 'Hi! How can I help?'],
                ],
            ]);

            $res->assertOk()
                ->assertJsonPath('data.reply', $c['expected'])
                ->assertJsonPath('data.handoff', false);
        }

        $this->assertSame('Bearer gsk-1', $captured['groq']['headers']['Authorization'][0]);
        $this->assertSame('Bearer sk-or-v1-1', $captured['openrouter']['headers']['Authorization'][0]);
        $this->assertNotEmpty($captured['openrouter']['headers']['X-Title'] ?? []);
        $this->assertSame('ant-1', $captured['anthropic']['headers']['x-api-key'][0]);
        $this->assertSame('2023-06-01', $captured['anthropic']['headers']['anthropic-version'][0]);
        $this->assertStringContainsString('key=gm-1', $captured['gemini']['url']);
    }

    public function test_wa_web_webhook_uses_user_bot_with_memory_while_cloud_api_remains_untouched(): void
    {
        $groqCalls  = [];
        $cloudCalls = [];

        Http::fake([
            'https://api.groq.com/*' => function (ClientRequest $r) use (&$groqCalls) {
                $groqCalls[] = $r->data();
                return Http::response(['choices' => [['message' => ['content' => 'WA Web Groq Reply!']]]], 200);
            },
            '*/chats/send*' => Http::response([
                'success' => true,
                'data'    => ['message' => ['key' => ['id' => 'WAWEB-OUT-1']]],
            ], 200),
            '*/misc/profile-picture*' => Http::response(['success' => true, 'data' => null], 200),
            'https://api.openai.com/*' => function (ClientRequest $r) use (&$cloudCalls) {
                $cloudCalls[] = $r->data();
                return Http::response(['choices' => [['message' => ['content' => 'Legacy Cloud API Reply']]]], 200);
            },
            'https://graph.facebook.com/*' => Http::response([
                'messaging_product' => 'whatsapp',
                'messages'          => [['id' => 'WAMID-LEGACY-1']],
            ], 200),
        ]);

        // 1. WhatsApp Web Bot powered by user's Groq API key
        $webBot = AiBot::create([
            'user_id'              => $this->user->id,
            'name'                 => 'WA Web Groq Bot',
            'tone'                 => 'concise',
            'provider'             => 'groq',
            'model'                => 'llama-3.3-70b-versatile',
            'api_key'              => 'gsk-live-waweb',
            'temperature'          => 0.50,
            'max_tokens'           => 350,
            'context_memory_limit' => 5,
            'system_prompt'        => 'Answer WhatsApp Web customers clearly.',
            'wa_device_id'         => $this->waDevice->id,
            'trigger_mode'         => 'all',
            'handoff_keywords'     => 'stop ai',
            'fallback_response'    => 'Human agent notified.',
            'status'               => true,
        ]);

        $chat = WaWebChat::create([
            'user_id'      => $this->user->id,
            'wa_device_id' => $this->waDevice->id,
            'jid'          => '919998887776@s.whatsapp.net',
            'phone_number' => '919998887776',
            'name'         => 'WA Lead',
        ]);
        WaWebMessage::create([
            'wa_device_id'   => $this->waDevice->id,
            'wa_web_chat_id' => $chat->id,
            'direction'      => 'in',
            'type'           => 'text',
            'body'           => 'Do you deliver to Delhi?',
            'status'         => 'read',
            'sent_at'        => now()->subMinutes(3),
        ]);
        WaWebMessage::create([
            'wa_device_id'   => $this->waDevice->id,
            'wa_web_chat_id' => $chat->id,
            'direction'      => 'out',
            'type'           => 'text',
            'body'           => 'Yes, within 2 days.',
            'status'         => 'sent',
            'sent_at'        => now()->subMinutes(2),
        ]);

        $this->withHeaders([
            'x-webhook-secret' => (string) config('wa_web.webhook_secret'),
        ])->postJson(route('wa_web.webhook'), [
            'sessionId' => $this->waDevice->session_id,
            'event'     => 'MESSAGES_UPSERT',
            'data'      => [
                'messages' => [
                    [
                        'key' => [
                            'id'        => 'IN-MSG-500',
                            'remoteJid' => '919998887776@s.whatsapp.net',
                            'fromMe'    => false,
                        ],
                        'pushName' => 'WA Lead',
                        'message'  => ['conversation' => 'What is the fee?'],
                    ],
                ],
            ],
        ])->assertOk();

        $this->assertCount(1, $groqCalls);
        $this->assertSame('Do you deliver to Delhi?', $groqCalls[0]['messages'][1]['content']);
        $this->assertSame('What is the fee?', $groqCalls[0]['messages'][3]['content']);
        $this->assertSame($webBot->id, $chat->fresh()->ai_bot_id);
        $this->assertTrue(WaWebMessage::where('wa_web_chat_id', $chat->id)->where('body', 'WA Web Groq Reply!')->exists());

        // Handoff keyword pauses AI on WA Web chat
        $this->withHeaders([
            'x-webhook-secret' => (string) config('wa_web.webhook_secret'),
        ])->postJson(route('wa_web.webhook'), [
            'sessionId' => $this->waDevice->session_id,
            'event'     => 'MESSAGES_UPSERT',
            'data'      => [
                'messages' => [
                    [
                        'key' => [
                            'id'        => 'IN-MSG-501',
                            'remoteJid' => '919998887776@s.whatsapp.net',
                            'fromMe'    => false,
                        ],
                        'message' => ['conversation' => 'stop ai please'],
                    ],
                ],
            ],
        ])->assertOk();

        $this->assertTrue((bool) $chat->fresh()->ai_paused);

        // 2. Verify Meta Cloud API stays 100% untouched (uses legacy AiUserSetting + Admin OpenAI only, never AiBot)
        $cloudUser                   = $this->user->replicate();
        $cloudUser->username         = 'cloudonly_' . uniqid();
        $cloudUser->email            = uniqid('cloud') . '@example.test';
        $cloudUser->ai_assistance    = Status::YES;
        $cloudUser->save();

        // Even if cloudUser creates an active global AiBot, Cloud API MUST ignore it and use legacy AiUserSetting
        AiBot::create([
            'user_id'       => $cloudUser->id,
            'name'          => 'WA Web Only Bot',
            'tone'          => 'friendly',
            'provider'      => 'groq',
            'api_key'       => 'gsk-should-not-run-on-cloud',
            'system_prompt' => 'Should never be called on Cloud API.',
            'trigger_mode'  => 'all',
            'is_default'    => true,
            'status'        => true,
        ]);

        $adminOpenAi           = AiAssistant::firstOrNew(['provider' => 'openai']);
        $adminOpenAi->provider = 'openai';
        $adminOpenAi->name     = 'Open AI';
        $adminOpenAi->config   = ['api_key' => 'sk-admin-legacy', 'model' => 'gpt-4o-mini', 'temperature' => 1];
        $adminOpenAi->status   = Status::ENABLE;
        $adminOpenAi->save();
        AiAssistant::where('provider', '!=', 'openai')->update(['status' => Status::DISABLE]);

        $aiSetting                    = new AiUserSetting();
        $aiSetting->user_id           = $cloudUser->id;
        $aiSetting->system_prompt     = 'Legacy Cloud API Prompt';
        $aiSetting->fallback_response = 'Legacy Fallback';
        $aiSetting->status            = Status::ENABLE;
        $aiSetting->save();

        $cloudAcc                               = new WhatsappAccount();
        $cloudAcc->user_id                      = $cloudUser->id;
        $cloudAcc->business_name                = 'Legacy Cloud Account';
        $cloudAcc->whatsapp_business_account_id = 'WABA-' . uniqid();
        $cloudAcc->phone_number_id              = 'PN-' . uniqid();
        $cloudAcc->phone_number                 = '919900112233';
        $cloudAcc->access_token                 = 'TEST-CLOUD-TOKEN';
        $cloudAcc->is_default                   = Status::YES;
        $cloudAcc->save();

        $contact              = new Contact();
        $contact->user_id     = $cloudUser->id;
        $contact->firstname   = 'Cloud';
        $contact->lastname    = 'Lead';
        $contact->mobile_code = '91';
        $contact->mobile      = '9988776655';
        $contact->save();

        $conversation                      = new Conversation();
        $conversation->user_id             = $cloudUser->id;
        $conversation->contact_id          = $contact->id;
        $conversation->whatsapp_account_id = $cloudAcc->id;
        $conversation->ai_reply            = Status::YES;
        $conversation->save();

        (new WhatsAppLib())->sendAutoReply($cloudUser, $conversation, 'Cloud pricing?');

        $this->assertCount(1, $cloudCalls);
        $this->assertSame('Legacy Cloud API Prompt', $cloudCalls[0]['messages'][0]['content']);
        $this->assertCount(1, $groqCalls); // Groq WaWeb bot was NOT invoked by Cloud API!
        $this->assertTrue(
            Message::where('conversation_id', $conversation->id)
                ->where('message', 'Legacy Cloud API Reply')
                ->exists()
        );
    }
}
