<?php

namespace Database\Seeders;

use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class OutReachBrandSeeder extends Seeder
{
    /**
     * Rebrand public landing pages, SEO metadata, and frontend CMS sections to OutReach (by WebAssets).
     * Mirrors the exact schema managed manually in /admin/frontend/index so sections remain editable.
     */
    public function run(): void
    {
        $now = Carbon::now();

        DB::transaction(function () use ($now) {
            DB::table('general_settings')->where('id', 1)->update([
                'site_name'  => 'OutReach',
                'base_color' => 'f7921e',
                'cur_text'   => 'INR',
                'cur_sym'    => '₹',
                'email_from' => 'webassets.tech@gmail.com',
                'updated_at' => $now,
            ]);

            DB::table('gateway_currencies')
                ->where('currency', 'INR')
                ->update([
                    'symbol'     => '₹',
                    'rate'       => '1.00000000',
                    'updated_at' => $now,
                ]);

            $this->seedPricingPlans($now);

            $this->upsertContent('seo.data', [
                'seo_image'          => '1',
                'social_title'       => 'OutReach – AI Automation for WhatsApp Marketing | WebAssets',
                'keywords'           => [
                    'outreach',
                    'webassets',
                    'whatsapp marketing',
                    'ai automation',
                    'whatsapp chatbot',
                    'whatsapp web api',
                    'bulk whatsapp campaigns',
                    'lead generation',
                    'crm automation',
                    'saas',
                ],
                'description'        => 'Scale your business with OutReach. Automated WhatsApp marketing, AI chatbots, and lead generation systems designed by WebAssets to turn conversations into revenue.',
                'social_description' => 'Scale your business with OutReach. Automated WhatsApp marketing, AI chatbots, and lead generation systems designed by WebAssets to turn conversations into revenue.',
                'image'              => 'outreach_seo.png',
            ], null, $now);

            $this->upsertContent('banner.content', [
                'has_image'   => '1',
                'heading'     => 'AI Automation for WhatsApp Marketing.',
                'subheading'  => 'Launch smart campaigns, automate chats, and manage audiences—faster, smarter, and at scale with OutReach.',
                'button_text' => 'Try It Now',
                'button_url'  => 'user/register',
                'image'       => 'outreach_banner.png',
            ], 'basic', $now);

            $this->upsertContent('how_it_work.content', [
                'heading'     => 'How OutReach Works',
                'subheading'  => 'Go from setup to 24/7 AI-powered WhatsApp automation in four simple steps',
                'button_text' => 'Try It Now',
                'button_url'  => 'user/register',
            ], 'basic', $now);

            $this->replaceElements('how_it_work.element', [
                [
                    'step_icon' => '<i class="fas fa-user-plus"></i>',
                    'title'     => 'Create Your Account',
                    'subtitle'  => 'Sign up in seconds with no credit card required and unlock your OutReach workspace.',
                ],
                [
                    'step_icon' => '<i class="fas fa-qrcode"></i>',
                    'title'     => 'Connect WhatsApp API or Web',
                    'subtitle'  => 'Pair devices via WhatsApp Web QR or Official Cloud API with automated 24/7 health monitoring.',
                ],
                [
                    'step_icon' => '<i class="las la-robot"></i>',
                    'title'     => 'Train AI Bots & Verify Leads',
                    'subtitle'  => 'Verify WhatsApp numbers in bulk, segment contacts, and configure 24/7 AI Persona chatbots.',
                ],
                [
                    'step_icon' => '<i class="far fa-paper-plane"></i>',
                    'title'     => 'Launch Campaigns at Scale',
                    'subtitle'  => 'Run personalized bulk, drip, and automated campaigns while tracking real-time responses.',
                ],
            ], 'basic', false, $now);

            $this->upsertContent('feature.content', [
                'heading'    => 'OutReach — Revolutionize WhatsApp Marketing with AI',
                'subheading' => 'Help, sell, and support with intelligent AI chatbots, smart campaigns, and automated WhatsApp workflows engineered by WebAssets',
            ], 'basic', $now);

            $this->replaceElements('feature.element', [
                [
                    'title'        => 'AI Persona & NLP Chatbots',
                    'feature_icon' => '<i class="las la-robot"></i>',
                    'description'  => 'Convert leads and automate support 24/7 using trainable AI chatbots powered by OpenRouter, Groq, Gemini, OpenAI, Anthropic, or custom APIs.',
                ],
                [
                    'title'        => 'WhatsApp Web API & 24/7 Watchdog',
                    'feature_icon' => '<i class="las la-qrcode"></i>',
                    'description'  => 'Connect multiple WhatsApp Web numbers instantly with automatic session recovery and 24/7 health checks to prevent unexpected disconnects.',
                ],
                [
                    'title'        => 'Campaign & Drip Management',
                    'feature_icon' => '<i class="las la-bullhorn"></i>',
                    'description'  => 'Create and launch personalized bulk, scheduled, or drip follow-up campaigns using dynamic templates, media, and AI-assisted messaging.',
                ],
                [
                    'title'        => 'Verified Number Checker',
                    'feature_icon' => '<i class="fas fa-check-double"></i>',
                    'description'  => 'Validate WhatsApp numbers in bulk and export clean audience lists directly from WhatsApp groups before launching your outreach.',
                ],
                [
                    'title'        => 'Button & Interactive Messages',
                    'feature_icon' => '<i class="far fa-hand-pointer"></i>',
                    'description'  => 'Send interactive messages with clickable reply buttons, CTA URLs, and interactive lists so prospects respond and convert faster.',
                ],
                [
                    'title'        => 'Unified Multi-Agent Live Inbox',
                    'feature_icon' => '<i class="fas fa-inbox"></i>',
                    'description'  => 'Manage every WhatsApp Cloud and Web conversation in one real-time inbox with agent assignment, internal notes, and live handoff.',
                ],
                [
                    'title'        => 'Smart Contact & Audience CRM',
                    'feature_icon' => '<i class="far fa-address-book"></i>',
                    'description'  => 'Organize, segment, and import leads with tags, lists, and custom fields so every campaign hits the right audience.',
                ],
                [
                    'title'        => 'Short Links & Floating Widgets',
                    'feature_icon' => '<i class="fas fa-external-link-alt"></i>',
                    'description'  => 'Capture website visitors effortlessly with branded pre-filled WhatsApp short links and customizable floating chat widgets.',
                ],
                [
                    'title'        => 'REST API & Workflow Integrations',
                    'feature_icon' => '<i class="las la-code"></i>',
                    'description'  => 'Use the OutReach REST API and webhooks to connect campaigns, notifications, and chatbots directly into your external systems.',
                ],
            ], 'basic', false, $now);

            $this->upsertContent('feature_page.content', [
                'heading'    => 'Scalable WhatsApp Automation & AI Systems',
                'subheading' => 'Built by WebAssets to help marketers, D2C brands, and agencies automate conversations and grow predictable revenue.',
            ], 'basic', $now);

            $this->replaceElements('feature_page.element', [
                [
                    'has_image'   => ['1'],
                    'title'       => 'AI AutoPilot & Chatbots',
                    'heading'     => 'Help, Sell, and Support with Driven AI Chatbots',
                    'description' => 'Convert leads and automate customer support 24/7 using OutReach’s trainable AI Persona bots, custom prompt instructions, and keyword flows.',
                    'benefits'    => $this->buildBenefitList([
                        'Connect OpenRouter, Groq, Gemini, OpenAI, Anthropic, or custom endpoints',
                        'Reuse saved AI API keys cleanly across multiple WhatsApp Web devices',
                        '24/7 automated replies triggered without keeping browser tabs open',
                        'Seamless human takeover anytime inside the live inbox',
                    ]),
                    'image'       => 'outreach_fp_ai.png',
                ],
                [
                    'has_image'   => ['1'],
                    'title'       => 'Lead Validation & Campaigns',
                    'heading'     => 'Verify Audiences & Launch Campaigns with Ease',
                    'description' => 'Run personalized bulk or scheduled messages using dynamic fields, templates, drip sequences, and verified contact lists.',
                    'benefits'    => $this->buildBenefitList([
                        'Bulk WhatsApp number checker to verify active accounts before sending',
                        'Group member exporter to build segmented outreach lists in seconds',
                        'Scheduled broadcasts, drip campaigns, and warmers built in',
                        'Interactive CTA buttons and rich media attachments supported',
                    ]),
                    'image'       => 'outreach_fp_camp.png',
                ],
                [
                    'has_image'   => ['1'],
                    'title'       => 'Unified Live Inbox',
                    'heading'     => 'All Your WhatsApp Conversations in One Place',
                    'description' => 'Manage both Official WhatsApp Business API and WhatsApp Web accounts side-by-side inside one real-time team workspace.',
                    'benefits'    => $this->buildBenefitList([
                        'Instant switching across multiple linked WhatsApp numbers',
                        'Multi-agent collaboration with conversation status and internal notes',
                        'Quick replies and AI writing assistance right inside every chat',
                        '24/7 session watchdog and hourly health checks to keep devices online',
                    ]),
                    'image'       => '684eb7859db891749989253.png',
                ],
                [
                    'has_image'   => ['1'],
                    'title'       => 'REST API & Integrations',
                    'heading'     => 'Effortless Integration, Endless Possibilities',
                    'description' => 'Use our developer-friendly REST API to connect campaigns, alerts, OTPs, chatbots, and audience workflows with your own software stack.',
                    'benefits'    => $this->buildBenefitList([
                        'Ready-to-use External REST API endpoints and interactive docs',
                        'IP allowlisting and scoped API credentials per user workspace',
                        'Automated webhook events for incoming messages and status updates',
                        'Branded short links and floating website widgets for instant lead capture',
                    ]),
                    'image'       => 'outreach_fp_dash.png',
                ],
            ], 'basic', false, $now);

            $this->upsertContent('pricing.content', [
                'heading'    => 'Scalable Growth Systems Built for Your Business Stage.',
                'subheading' => 'Choose the plan that fits your team — transparent pricing engineered by WebAssets for startups, growing teams, and agencies.',
            ], 'basic', $now);

            $this->upsertContent('testimonial.content', [
                'heading'    => '1.2k+ Clients Trust OutReach',
                'subheading' => 'See how founders, product teams, and agencies across industries automate WhatsApp sales and support with OutReach.',
            ], 'basic', $now);

            $this->replaceElements('testimonial.element', [
                [
                    'has_image'          => ['1'],
                    'author_name'        => 'Ankit Sharma',
                    'author_designation' => 'Founder, StyleHub India',
                    'review'             => "OutReach has completely automated our customer support. We used to struggle with manual WhatsApp replies, but now our order tracking and FAQs are handled instantly. It's a game-changer for D2C brands in India.",
                    'ratings'            => '5',
                    'image'              => '681f3fca8de7b1746878410.png',
                ],
                [
                    'has_image'          => ['1'],
                    'author_name'        => 'Priya Deshmukh',
                    'author_designation' => 'Product Manager',
                    'review'             => 'The bulk messaging and lead capture features are incredible. We saw a 40% increase in site visits just by using OutReach to send personalized property brochures to our leads. Highly recommended for high-ticket sales.',
                    'ratings'            => '5',
                    'image'              => '67a4c29d4a0161738850973.png',
                ],
                [
                    'has_image'          => ['1'],
                    'author_name'        => 'Vikram Singh',
                    'author_designation' => 'EStore Owner',
                    'review'             => 'I was looking for a simple way to stay in touch with my regular customers. OutReach made it easy to send festive offers and updates without getting my number blocked. Very reliable service.',
                    'ratings'            => '5',
                    'image'              => '67a4a958bf81f1738844504.png',
                ],
                [
                    'has_image'          => ['1'],
                    'author_name'        => 'Rohan Mehta',
                    'author_designation' => 'Agency Owner',
                    'review'             => 'We deploy OutReach for all our clients now. The API integration is seamless, and the ability to build custom chatbots has saved our team hundreds of hours in manual prospecting.',
                    'ratings'            => '5',
                    'image'              => 'outreach_rohan.png',
                ],
            ], 'basic', false, $now);

            $this->upsertContent('mobile_app.content', [
                'has_image'         => '1',
                'heading'           => 'Effortless Integration, Endless Possibilities.',
                'subheading'        => 'Manage Cloud API, multi-device WhatsApp Web, and AI automation from one unified platform built by WebAssets',
                'benefit_title'     => 'Built for Always-On Growth',
                'bottom_text'       => 'Join 1,200+ businesses automating customer conversations with OutReach.',
                'download_title'    => 'Start on Web',
                'apple_store_link'  => 'user/register',
                'google_store_link' => 'user/login',
                'image'             => 'outreach_workspace.png',
            ], 'basic', $now);

            $this->upsertContent('faq.content', [
                'heading'    => 'Questions & Answers',
                'subheading' => 'Find quick answers about OutReach AI automation, WhatsApp API & Web connections, campaigns, and WebAssets support.',
            ], 'basic', $now);

            $this->replaceElements('faq.element', [
                [
                    'category' => 'general',
                    'question' => 'What is OutReach and how does it help my business?',
                    'answer'   => 'OutReach, built by WebAssets, is an AI-driven WhatsApp marketing and automation platform. It helps you engage your audience at scale, automate repetitive support and sales tasks, and turn WhatsApp into a high-converting revenue channel.',
                ],
                [
                    'category' => 'general',
                    'question' => 'Who are WebAssets and what is our vision?',
                    'answer'   => 'Providing quality digital systems since 2021 from Srinagar, Kashmir, WebAssets builds automated communication infrastructure powered by AI — enabling scalable growth, seamless customer journeys, and predictable revenue.',
                ],
                [
                    'category' => 'general',
                    'question' => 'Do I need a special WhatsApp account to use OutReach?',
                    'answer'   => 'OutReach supports both the official WhatsApp Business API (for verified high-volume messaging) and instant WhatsApp Web QR/pairing connections — complete with automated health checks and reconnect protection.',
                ],
                [
                    'category' => 'general',
                    'question' => 'Can I use AI for replies and automation 24/7?',
                    'answer'   => 'Yes. OutReach supports intelligent 24/7 automation using AI Persona chatbots (OpenRouter, Groq, Gemini, OpenAI, Anthropic, or custom APIs) fine-tuned on your prompt instructions and guardrails, alongside keyword-based flows.',
                ],
                [
                    'category' => 'general',
                    'question' => 'What kind of campaigns can I run with OutReach?',
                    'answer'   => 'You can send text, rich media, button, and template messages in bulk, on a schedule, or as automated drip sequences — ideal for promotions, reminders, onboarding, and follow-ups.',
                ],
                [
                    'category' => 'service',
                    'question' => 'How does OutReach keep WhatsApp Web sessions active 24 hours a day?',
                    'answer'   => 'Our background Node watchdog verifies connected sessions every 60 seconds, backed by an hourly server health-check cron that silently revives dropped sockets from saved credentials without requiring re-login.',
                ],
                [
                    'category' => 'service',
                    'question' => 'Can I connect multiple WhatsApp numbers and team agents?',
                    'answer'   => 'Yes. You can link multiple WhatsApp Web and Cloud API numbers in one workspace and invite team agents with role-based permissions, shared live inbox access, and internal chat notes.',
                ],
                [
                    'category' => 'service',
                    'question' => 'Can I verify numbers before sending a campaign?',
                    'answer'   => 'Yes. OutReach includes a built-in Bulk Number Checker and Group Contact Extractor so you can validate active WhatsApp numbers and target verified audiences safely.',
                ],
                [
                    'category' => 'service',
                    'question' => 'Do you provide REST API and technical support?',
                    'answer'   => 'Yes. Every workspace includes external REST API credentials and documentation for triggering messages from external systems, backed by our support team at webassets.tech@gmail.com and +917889804942.',
                ],
                [
                    'category' => 'subscription',
                    'question' => 'What growth plans does OutReach offer?',
                    'answer'   => 'OutReach offers tiered growth plans from Starter and Velocity for growing businesses up to Omni-Scale Enterprise for high-volume agencies requiring multi-device, campaign, and AI automation capacity.',
                ],
                [
                    'category' => 'subscription',
                    'question' => 'Can I upgrade my plan or bring my own AI API keys?',
                    'answer'   => 'Yes. You can upgrade plans anytime from your dashboard, and you can connect your own saved AI provider API keys (OpenRouter, Groq, Gemini, OpenAI, Anthropic) directly per bot.',
                ],
                [
                    'category' => 'subscription',
                    'question' => 'Are invoices and billing history available in my dashboard?',
                    'answer'   => 'Yes. All subscription purchases, transaction logs, and billing records are accessible anytime inside your OutReach account dashboard.',
                ],
            ], 'basic', false, $now);

            $this->upsertContent('cta.content', [
                'has_image'        => '1',
                'heading'          => 'Get started with your OutReach Free Trial now!',
                'subheading'       => 'Try it risk free — we don’t charge cancellation fees.',
                'button_text'      => 'Let’s Get Started',
                'button_url'       => 'user/register',
                'background_image' => '67a4c478dfc961738851448.png',
                'shape_image'      => '67a4c479208b51738851449.png',
                'wrapper_image'    => 'outreach_cta.png',
            ], 'basic', $now);

            $this->upsertContent('blog.content', [
                'heading'    => 'Exploring AI & Automation Insights',
                'subheading' => 'Guides and playbooks from WebAssets on WhatsApp marketing, AI chatbots, and high-converting outreach.',
            ], 'basic', $now);

            // Rebrand existing blog elements cleanly so /blogs shows zero OvoWpp references
            $blogs = DB::table('frontends')
                ->where('tempname', 'basic')
                ->where('data_keys', 'blog.element')
                ->get();
            foreach ($blogs as $blog) {
                $dv = json_decode($blog->data_values, true);
                if (!is_array($dv)) {
                    continue;
                }
                foreach (['title', 'description'] as $field) {
                    if (!empty($dv[$field]) && is_string($dv[$field])) {
                        $dv[$field] = str_ireplace(['OvoWpp', 'OvoSolution'], ['OutReach', 'WebAssets'], $dv[$field]);
                    }
                }
                $newSlug = slug($dv['title'] ?? $blog->slug);
                DB::table('frontends')->where('id', $blog->id)->update([
                    'data_values' => json_encode($dv, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                    'slug'        => $newSlug ?: $blog->slug,
                    'updated_at'  => $now,
                ]);
            }

            $this->upsertContent('contact.content', [
                'heading'                  => 'Want to Chat? Feel free to Contact our Team.',
                'subheading'               => 'Ready to automate your business? Reach out to WebAssets in Srinagar for consulting on OutReach, WhatsApp API, and AI Systems.',
                'other_contact_title'      => 'We’re Always Happy to Help',
                'other_contact_subtitle'   => 'Get expert guidance on your OutReach & digital automation setup.',
                'business_address_title'   => 'Visit WebAssets',
                'business_address_subtitle'=> 'Digital Growth Architects & System Builders since 2021.',
                'working_hours_title'      => 'Hotline & Support Hours',
                'working_hours_subtitle'   => 'Automated 24/7 monitoring backed by dedicated human support.',
                'contact_email'            => 'webassets.tech@gmail.com',
                'contact_number'           => '+917889804942',
                'contact_address'          => 'Shalteng, Srinagar, Kashmir 190017',
                'working_days'             => 'Monday - Saturday',
                'working_hours'            => '10 AM to 6 PM IST',
            ], 'basic', $now);

            $this->upsertContent('footer.content', [
                'description'        => 'OutReach, built by WebAssets, turns WhatsApp into an intelligent AI marketing, lead capture, and customer automation system — engineered to turn conversations into revenue.',
                'subscribe_title'    => 'Subscribe to our newsletter.',
                'subscribe_subtitle' => 'Get the latest OutReach updates, AI automation workflows, and growth playbooks from WebAssets.',
            ], 'basic', $now);

            $this->replaceElements('social_icon.element', [
                [
                    'title'       => 'Facebook',
                    'social_icon' => '<i class="fab fa-facebook-square"></i>',
                    'url'         => 'https://www.facebook.com/profile.php?id=61582410452278',
                ],
                [
                    'title'       => 'Instagram',
                    'social_icon' => '<i class="fab fa-instagram"></i>',
                    'url'         => 'https://instagram.com/webassets.tech',
                ],
                [
                    'title'       => 'X',
                    'social_icon' => '<i class="fa-brands fa-x-twitter"></i>',
                    'url'         => 'https://x.com/webassets_tech',
                ],
                [
                    'title'       => 'LinkedIn',
                    'social_icon' => '<i class="fab fa-linkedin"></i>',
                    'url'         => 'https://linkedin.com/in/mrzahid',
                ],
                [
                    'title'       => 'YouTube',
                    'social_icon' => '<i class="fab fa-youtube"></i>',
                    'url'         => 'https://www.youtube.com/@WebAssetsTech',
                ],
            ], 'basic', false, $now);

            $this->upsertContent('auth.content', [
                'login_title'       => 'Access Your OutReach Workspace',
                'login_subtitle'    => 'Sign in to manage your WhatsApp AI bots, campaigns, and live inbox.',
                'register_title'    => 'Get Started with OutReach',
                'register_subtitle' => 'Create your free account — launch smart WhatsApp campaigns and 24/7 AI replies in minutes.',
                'has_image'         => '1',
                'login_image'       => '683efc81a09f91748958337.png',
                'register_image'    => '683efc81d6a781748958337.png',
            ], 'basic', $now);

            // Clean up any brand name mentions in policy pages
            $policies = DB::table('frontends')
                ->where('tempname', 'basic')
                ->where('data_keys', 'policy_pages.element')
                ->get();
            foreach ($policies as $policy) {
                $dv = json_decode($policy->data_values, true);
                if (is_array($dv) && !empty($dv['details']) && is_string($dv['details'])) {
                    $dv['details'] = str_ireplace(['OvoWpp', 'OvoSolution'], ['OutReach', 'Web Assets'], $dv['details']);
                    DB::table('frontends')->where('id', $policy->id)->update([
                        'data_values' => json_encode($dv, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                        'updated_at'  => $now,
                    ]);
                }
            }

            // Home page sections: exclude placeholder mobile_app badges; showcase core OutReach conversion flow cleanly
            DB::table('pages')
                ->where('tempname', 'templates.basic.')
                ->where('slug', '/')
                ->update([
                    'secs'        => json_encode(['how_it_work', 'feature', 'pricing', 'testimonial', 'faq', 'cta']),
                    'seo_content' => json_encode([
                        'image'              => 'outreach_seo.png',
                        'social_title'       => 'OutReach – AI Automation for WhatsApp Marketing',
                        'description'        => 'Scale your business with OutReach. Automated WhatsApp marketing, AI chatbots, and lead generation systems designed by WebAssets to turn conversations into revenue.',
                        'social_description' => 'Launch smart campaigns, automate chats, and manage audiences—faster, smarter, and at scale with OutReach.',
                        'keywords'           => ['OutReach', 'WebAssets', 'WhatsApp Marketing', 'AI Automation'],
                    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                    'updated_at'  => $now,
                ]);
        });
    }

    private function upsertContent(string $dataKeys, array $dataValues, ?string $tempname, Carbon $now): void
    {
        $query = DB::table('frontends')->where('data_keys', $dataKeys);
        if ($tempname !== null) {
            $query->where('tempname', $tempname);
        } else {
            $query->whereNull('tempname');
        }

        $existing = $query->orderByDesc('id')->get();
        $payload  = json_encode($dataValues, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        if ($existing->isEmpty()) {
            DB::table('frontends')->insert([
                'data_keys'   => $dataKeys,
                'data_values' => $payload,
                'seo_content' => null,
                'tempname'    => $tempname,
                'slug'        => '',
                'created_at'  => $now,
                'updated_at'  => $now,
            ]);
            return;
        }

        $primaryId = $existing->first()->id;
        DB::table('frontends')->where('id', $primaryId)->update([
            'data_values' => $payload,
            'updated_at'  => $now,
        ]);

        // Keep only one clean row for singleton *.content / *.data keys
        $duplicateIds = $existing->skip(1)->pluck('id')->all();
        if (!empty($duplicateIds)) {
            DB::table('frontends')->whereIn('id', $duplicateIds)->delete();
        }
    }

    private function replaceElements(string $dataKeys, array $items, string $tempname, bool $withSeo, Carbon $now): void
    {
        DB::table('frontends')
            ->where('data_keys', $dataKeys)
            ->where('tempname', $tempname)
            ->delete();

        foreach ($items as $item) {
            DB::table('frontends')->insert([
                'data_keys'   => $dataKeys,
                'data_values' => json_encode($item, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                'seo_content' => $withSeo ? json_encode(['image' => null, 'description' => null, 'social_title' => null, 'social_description' => null, 'keywords' => null]) : null,
                'tempname'    => $tempname,
                'slug'        => isset($item['title']) ? slug($item['title']) : '',
                'created_at'  => $now,
                'updated_at'  => $now,
            ]);
        }
    }

    private function buildBenefitList(array $lines): string
    {
        $items = array_map(function (string $text): string {
            $escaped = htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
            return "    <li class=\"text-list__item\">\n"
                . "        <span class=\"text-list__icon\"> <i class=\"las la-check\"></i> </span>\n"
                . "        {$escaped}\n"
                . "    </li>";
        }, $lines);

        return "<ul class=\"text-list\">\n" . implode("\n", $items) . "\n</ul>";
    }

    private function seedPricingPlans(Carbon $now): void
    {
        $plans = [
            [
                'id'                    => 1,
                'name'                  => 'Starter',
                'description'           => 'For those starting their WhatsApp outreach & automation journey',
                'monthly_price'         => 280.00,
                'yearly_price'          => 2520.00,
                'account_limit'         => 4,
                'contact_limit'         => -1,
                'template_limit'        => 10,
                'welcome_message'       => 1,
                'ai_assistance'         => 1,
                'interactive_message'   => 1,
                'ecommerce_available'   => 0,
                'chatbot_limit'         => 2,
                'campaign_limit'        => -1,
                'flow_limit'            => 10,
                'short_link_limit'      => 10,
                'floater_limit'         => 2,
                'agent_limit'           => 2,
                'status'                => 1,
                'is_popular'            => 0,
                'api_available'         => 0,
                'wa_web_available'      => 1,
                'wa_web_device_limit'   => 4,
                'wa_web_campaign_limit' => -1,
                'wa_web_contact_limit'  => -1,
            ],
            [
                'id'                    => 2,
                'name'                  => 'Velocity',
                'description'           => 'Best Value plan for growing businesses automating their sales funnel',
                'monthly_price'         => 420.00,
                'yearly_price'          => 3780.00,
                'account_limit'         => 5,
                'contact_limit'         => -1,
                'template_limit'        => 50,
                'welcome_message'       => 1,
                'ai_assistance'         => 1,
                'interactive_message'   => 1,
                'ecommerce_available'   => 1,
                'chatbot_limit'         => 10,
                'campaign_limit'        => -1,
                'flow_limit'            => 20,
                'short_link_limit'      => 50,
                'floater_limit'         => 10,
                'agent_limit'           => 4,
                'status'                => 1,
                'is_popular'            => 1,
                'api_available'         => 1,
                'wa_web_available'      => 1,
                'wa_web_device_limit'   => 5,
                'wa_web_campaign_limit' => -1,
                'wa_web_contact_limit'  => -1,
            ],
            [
                'id'                    => 3,
                'name'                  => 'Omni-Scale Plan',
                'description'           => 'The ultimate power-user suite with unlimited automation & full API',
                'monthly_price'         => 840.00,
                'yearly_price'          => 7560.00,
                'account_limit'         => 10,
                'contact_limit'         => -1,
                'template_limit'        => -1,
                'welcome_message'       => 1,
                'ai_assistance'         => 1,
                'interactive_message'   => 1,
                'ecommerce_available'   => 1,
                'chatbot_limit'         => 20,
                'campaign_limit'        => -1,
                'flow_limit'            => 20,
                'short_link_limit'      => -1,
                'floater_limit'         => -1,
                'agent_limit'           => 20,
                'status'                => 1,
                'is_popular'            => 0,
                'api_available'         => 1,
                'wa_web_available'      => 1,
                'wa_web_device_limit'   => 10,
                'wa_web_campaign_limit' => -1,
                'wa_web_contact_limit'  => -1,
            ],
        ];

        foreach ($plans as $plan) {
            $exists = DB::table('pricing_plans')->where('id', $plan['id'])->exists();
            $row    = $plan + ['updated_at' => $now];
            if ($exists) {
                DB::table('pricing_plans')->where('id', $plan['id'])->update($row);
            } else {
                DB::table('pricing_plans')->insert($row + ['created_at' => $now]);
            }
        }
    }
}
