<?php

use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'check.status', 'registration.complete', 'has.subscription', 'wa_web.available'])
    ->prefix('user/wa-web')
    ->name('user.wa_web.')
    ->namespace('User\WaWeb')
    ->group(function () {

        Route::get('overview', 'OverviewController@index')
            ->name('overview')
            ->middleware('agent.permission:view wa web overview');

        // Devices (Multi-Device QR / Pairing Code)
        Route::controller('DeviceController')->prefix('devices')->name('devices.')->group(function () {
            Route::get('/', 'index')->name('index')->middleware('agent.permission:view wa web devices');
            Route::post('health-check', 'healthCheck')->name('health_check')->middleware('agent.permission:view wa web devices');
            Route::post('store', 'store')->name('store')->middleware('agent.permission:manage wa web devices');
            Route::get('{id}/status', 'DeviceController@status')->name('status')->middleware('agent.permission:view wa web devices');
            Route::post('{id}/settings', 'updateSettings')->name('settings')->middleware('agent.permission:manage wa web devices');
            Route::post('{id}/restart', 'restart')->name('restart')->middleware('agent.permission:manage wa web devices');
            Route::post('{id}/logout', 'logout')->name('logout')->middleware('agent.permission:manage wa web devices');
            Route::delete('{id}', 'destroy')->name('destroy')->middleware('agent.permission:manage wa web devices');
        });

        // Live Web Chats
        Route::controller('ChatController')->prefix('chats')->name('chats.')->group(function () {
            Route::get('/', 'index')->name('index')->middleware('agent.permission:view wa web inbox');
            Route::get('poll', 'poll')->name('poll')->middleware('agent.permission:view wa web inbox');
            Route::get('media/{messageId}', 'media')->name('media')->middleware('agent.permission:view wa web inbox');
            Route::post('start-chat', 'startChat')->name('start_chat')->middleware('agent.permission:view wa web inbox');
            Route::post('sync', 'sync')->name('sync')->middleware('agent.permission:view wa web inbox');
            Route::get('{chatId}/messages', 'messages')->name('messages')->middleware('agent.permission:view wa web inbox');
            Route::post('{chatId}/sync-messages', 'syncChatMessages')->name('sync_messages')->middleware('agent.permission:view wa web inbox');
            Route::post('{chatId}/update-contact', 'updateContact')->name('update_contact')->middleware('agent.permission:view wa web inbox');
            Route::post('{chatId}/send', 'send')->name('send')->middleware('agent.permission:send wa web message');
            Route::post('{chatId}/read', 'markRead')->name('read')->middleware('agent.permission:view wa web inbox');
            Route::delete('{chatId}', 'destroy')->name('destroy')->middleware('agent.permission:view wa web inbox');
        });

        // Instant Single Send
        Route::controller('SendMessageController')->prefix('send-message')->name('send_message.')->group(function () {
            Route::get('/', 'create')->name('create')->middleware('agent.permission:send wa web message');
            Route::post('/', 'store')->name('store')->middleware('agent.permission:send wa web message');
        });

        // Instant Bulk Send
        Route::controller('BulkSendController')->prefix('bulk-send')->name('bulk_send.')->group(function () {
            Route::get('/', 'index')->name('index')->middleware('agent.permission:send wa web message');
            Route::get('create', 'create')->name('create')->middleware('agent.permission:send wa web message');
            Route::post('store', 'store')->name('store')->middleware('agent.permission:send wa web message');
            Route::post('prepare', 'prepare')->name('prepare')->middleware('agent.permission:send wa web message');
            Route::post('{id}/send-next', 'sendNext')->name('send_next')->middleware('agent.permission:send wa web message');
            Route::get('{id}', 'show')->name('show')->middleware('agent.permission:send wa web message');
            Route::delete('{id}', 'destroy')->name('destroy')->middleware('agent.permission:send wa web message');
        });

        // Scheduled Campaigns
        Route::controller('CampaignController')->prefix('campaigns')->name('campaigns.')->group(function () {
            Route::get('/', 'index')->name('index')->middleware('agent.permission:view wa web campaign');
            Route::get('create', 'create')->name('create')->middleware('agent.permission:manage wa web campaign');
            Route::post('store', 'store')->name('store')->middleware('agent.permission:manage wa web campaign');
            Route::get('{id}/edit', 'edit')->name('edit')->middleware('agent.permission:manage wa web campaign');
            Route::post('{id}/update', 'update')->name('update')->middleware('agent.permission:manage wa web campaign');
            Route::put('{id}', 'update')->name('put_update')->middleware('agent.permission:manage wa web campaign');
            Route::get('{id}/report', 'report')->name('report')->middleware('agent.permission:view wa web campaign');
            Route::post('{id}/toggle', 'toggle')->name('toggle')->middleware('agent.permission:manage wa web campaign');
            Route::post('{id}/retry-failed', 'retryFailed')->name('retry_failed')->middleware('agent.permission:manage wa web campaign');
            Route::post('{id}/force-unlock', 'forceUnlock')->name('force_unlock')->middleware('agent.permission:manage wa web campaign');
            Route::delete('{id}', 'destroy')->name('destroy')->middleware('agent.permission:manage wa web campaign');
        });

        // Drip Campaigns
        Route::controller('DripCampaignController')->prefix('drip-campaigns')->name('drip.')->group(function () {
            Route::get('/', 'index')->name('index')->middleware('agent.permission:view wa web campaign');
            Route::get('create', 'create')->name('create')->middleware('agent.permission:manage wa web campaign');
            Route::post('store', 'store')->name('store')->middleware('agent.permission:manage wa web campaign');
            Route::get('{id}/live-status', 'liveStatus')->name('live_status')->middleware('agent.permission:view wa web campaign');
            Route::get('{id}/edit', 'edit')->name('edit')->middleware('agent.permission:manage wa web campaign');
            Route::post('{id}/update', 'update')->name('update')->middleware('agent.permission:manage wa web campaign');
            Route::put('{id}', 'update')->name('put_update')->middleware('agent.permission:manage wa web campaign');
            Route::post('{id}/toggle', 'toggleStatus')->name('toggle')->middleware('agent.permission:manage wa web campaign');
            Route::post('{id}/force-run', 'forceRun')->name('force_run')->middleware('agent.permission:manage wa web campaign');
            Route::post('{id}/resend-failed', 'resendFailed')->name('resend_failed')->middleware('agent.permission:manage wa web campaign');
            Route::post('{id}/stop-batch', 'stopBatch')->name('stop_batch')->middleware('agent.permission:manage wa web campaign');
            Route::post('{id}/force-unlock', 'forceUnlock')->name('force_unlock')->middleware('agent.permission:manage wa web campaign');
            Route::get('{id}', 'show')->name('show')->middleware('agent.permission:view wa web campaign');
            Route::delete('{id}', 'destroy')->name('destroy')->middleware('agent.permission:manage wa web campaign');
        });

        // Number Warmer
        Route::controller('WarmerController')->prefix('warmer')->name('warmer.')->group(function () {
            Route::get('/', 'index')->name('index')->middleware('agent.permission:manage wa web automation');
            Route::post('store', 'store')->name('store')->middleware('agent.permission:manage wa web automation');
            Route::get('{id}', 'show')->name('show')->middleware('agent.permission:manage wa web automation');
            Route::post('{id}/update', 'update')->name('update')->middleware('agent.permission:manage wa web automation');
            Route::post('{id}/toggle', 'toggle')->name('toggle')->middleware('agent.permission:manage wa web automation');
            Route::post('{id}/run-now', 'runNow')->name('run_now')->middleware('agent.permission:manage wa web automation');
            Route::post('{id}/run-step', 'runStep')->name('run_step')->middleware('agent.permission:manage wa web automation');
            Route::delete('{id}', 'destroy')->name('destroy')->middleware('agent.permission:manage wa web automation');
        });

        // Local Templates
        Route::controller('TemplateController')->prefix('templates')->name('templates.')->group(function () {
            Route::get('/', 'index')->name('index')->middleware('agent.permission:view wa web campaign');
            Route::get('create', 'create')->name('create')->middleware('agent.permission:manage wa web campaign');
            Route::post('store', 'store')->name('store')->middleware('agent.permission:manage wa web campaign');
            Route::get('{id}/edit', 'edit')->name('edit')->middleware('agent.permission:manage wa web campaign');
            Route::post('{id}/update', 'update')->name('update')->middleware('agent.permission:manage wa web campaign');
            Route::put('{id}', 'update')->name('put_update')->middleware('agent.permission:manage wa web campaign');
            Route::post('{id}/toggle', 'toggleStatus')->name('toggle')->middleware('agent.permission:manage wa web campaign');
            Route::get('{id}', 'show')->name('show')->middleware('agent.permission:view wa web campaign');
            Route::delete('{id}', 'destroy')->name('destroy')->middleware('agent.permission:manage wa web campaign');
        });

        // Quick Replies
        Route::controller('QuickReplyController')->prefix('quick-replies')->name('quick_replies.')->group(function () {
            Route::get('/', 'index')->name('index')->middleware('agent.permission:manage wa web automation');
            Route::get('list', 'jsonList')->name('list')->middleware('agent.permission:view wa web inbox');
            Route::post('store', 'store')->name('store')->middleware('agent.permission:manage wa web automation');
            Route::post('{id}/update', 'update')->name('update')->middleware('agent.permission:manage wa web automation');
            Route::delete('{id}', 'destroy')->name('destroy')->middleware('agent.permission:manage wa web automation');
        });

        // Auto Replies
        Route::controller('AutoReplyController')->prefix('auto-replies')->name('auto_replies.')->group(function () {
            Route::get('/', 'index')->name('index')->middleware('agent.permission:manage wa web automation');
            Route::get('create', 'create')->name('create')->middleware('agent.permission:manage wa web automation');
            Route::post('store', 'store')->name('store')->middleware('agent.permission:manage wa web automation');
            Route::get('{id}/edit', 'edit')->name('edit')->middleware('agent.permission:manage wa web automation');
            Route::post('{id}/update', 'update')->name('update')->middleware('agent.permission:manage wa web automation');
            Route::post('{id}/toggle', 'toggle')->name('toggle')->middleware('agent.permission:manage wa web automation');
            Route::delete('{id}', 'destroy')->name('destroy')->middleware('agent.permission:manage wa web automation');
        });

        // AI Persona Bots (WhatsApp Web only, user-configured providers)
        Route::controller('AiBotsController')->prefix('ai-bots')->name('ai_bots.')->group(function () {
            Route::get('/', 'index')->name('index')->middleware('agent.permission:manage wa web automation');
            Route::get('create', 'create')->name('create')->middleware('agent.permission:manage wa web automation');
            Route::get('edit/{id}', 'edit')->name('edit')->middleware('agent.permission:manage wa web automation');
            Route::get('playground/{id}', 'playground')->name('playground')->middleware('agent.permission:manage wa web automation');
            Route::post('store/{id?}', 'store')->name('store')->middleware('agent.permission:manage wa web automation');
            Route::post('status/{id}', 'toggleStatus')->name('status')->middleware('agent.permission:manage wa web automation');
            Route::post('duplicate/{id}', 'duplicate')->name('duplicate')->middleware('agent.permission:manage wa web automation');
            Route::post('playground/{id}/reply', 'playgroundReply')->name('playground.reply')->middleware('agent.permission:manage wa web automation');
            Route::get('credentials', 'credentialsIndex')->name('credentials.index')->middleware('agent.permission:manage wa web automation');
            Route::post('credentials/store/{id?}', 'storeCredential')->name('credentials.store')->middleware('agent.permission:manage wa web automation');
            Route::post('credentials/test', 'testConnection')->name('credentials.test')->middleware('agent.permission:manage wa web automation');
            Route::delete('credentials/{id}', 'destroyCredential')->name('credentials.destroy')->middleware('agent.permission:manage wa web automation');
            Route::delete('{id}', 'destroy')->name('destroy')->middleware('agent.permission:manage wa web automation');
        });

        // Audience (Web Customers)
        Route::controller('CustomerController')->prefix('customers')->name('customers.')->group(function () {
            Route::get('/', 'index')->name('index')->middleware('agent.permission:view wa web audience');
            Route::get('sample-csv', 'downloadSample')->name('sample_csv')->middleware('agent.permission:view wa web audience');
            Route::post('store', 'store')->name('store')->middleware('agent.permission:manage wa web audience');
            Route::post('import-csv', 'importCsv')->name('import_csv')->middleware('agent.permission:manage wa web audience');
            Route::post('import-device', 'importFromDevice')->name('import_device')->middleware('agent.permission:manage wa web audience');
            Route::post('assign-group', 'assignGroup')->name('assign_group')->middleware('agent.permission:manage wa web audience');
            Route::post('bulk-action', 'bulkAction')->name('bulk_action')->middleware('agent.permission:manage wa web audience');
            Route::post('{id}/update', 'update')->name('update')->middleware('agent.permission:manage wa web audience');
            Route::delete('{id}', 'destroy')->name('destroy')->middleware('agent.permission:manage wa web audience');
        });

        // Groups
        Route::controller('GroupController')->prefix('groups')->name('groups.')->group(function () {
            Route::get('/', 'index')->name('index')->middleware('agent.permission:view wa web audience');
            Route::post('store', 'store')->name('store')->middleware('agent.permission:manage wa web audience');
            Route::post('{id}/update', 'update')->name('update')->middleware('agent.permission:manage wa web audience');
            Route::post('sync-device', 'syncFromDevice')->name('sync_device')->middleware('agent.permission:manage wa web audience');
            Route::get('device-groups', 'deviceGroups')->name('device_groups')->middleware('agent.permission:view wa web audience');
            Route::post('scrape-export', 'scrapeExport')->name('scrape_export')->middleware('agent.permission:view wa web audience');
            Route::get('{id}/participants', 'participants')->name('participants')->middleware('agent.permission:view wa web audience');
            Route::get('{id}/export', 'export')->name('export')->middleware('agent.permission:view wa web audience');
            Route::delete('{id}', 'destroy')->name('destroy')->middleware('agent.permission:manage wa web audience');
        });

        // Number Checker
        Route::controller('NumberCheckerController')->prefix('number-checker')->name('number_checker.')->group(function () {
            Route::get('/', 'index')->name('index')->middleware('agent.permission:view wa web audience');
            Route::get('sample-csv', 'sampleCsv')->name('sample_csv')->middleware('agent.permission:view wa web audience');
            Route::post('quick-check', 'quickCheck')->name('quick_check')->middleware('agent.permission:manage wa web audience');
            Route::post('store', 'store')->name('store')->middleware('agent.permission:manage wa web audience');
            Route::get('{id}', 'show')->name('show')->middleware('agent.permission:view wa web audience');
            Route::post('{id}/process', 'processBatch')->name('process')->middleware('agent.permission:manage wa web audience');
            Route::get('{id}/export', 'export')->name('export')->middleware('agent.permission:view wa web audience');
            Route::post('{id}/save-group', 'saveToGroup')->name('save_group')->middleware('agent.permission:manage wa web audience');
            Route::delete('{id}', 'destroy')->name('destroy')->middleware('agent.permission:manage wa web audience');
        });

        // My Apps (External Web API)
        Route::controller('AppController')->prefix('apps')->name('apps.')->group(function () {
            Route::get('/', 'index')->name('index')->middleware('agent.permission:manage wa web apps');
            Route::post('store', 'store')->name('store')->middleware('agent.permission:manage wa web apps');
            Route::get('{id}/logs', 'logs')->name('logs')->middleware('agent.permission:manage wa web apps');
            Route::post('{id}/update', 'update')->name('update')->middleware('agent.permission:manage wa web apps');
            Route::post('{id}/toggle', 'toggle')->name('toggle')->middleware('agent.permission:manage wa web apps');
            Route::get('{id}', 'show')->name('show')->middleware('agent.permission:manage wa web apps');
            Route::delete('{id}', 'destroy')->name('destroy')->middleware('agent.permission:manage wa web apps');
        });

        // Google Maps / Places Lead Scraper
        Route::controller('WebScrapingController')->prefix('web-scraping')->name('web_scraping.')->group(function () {
            Route::get('/', 'index')->name('index')->middleware('agent.permission:view wa web audience');
            Route::post('store', 'store')->name('store')->middleware('agent.permission:manage wa web audience');
            Route::get('{id}', 'show')->name('show')->middleware('agent.permission:view wa web audience');
            Route::get('{id}/export', 'export')->name('export')->middleware('agent.permission:view wa web audience');
            Route::post('{id}/import-group', 'importToGroup')->name('import_group')->middleware('agent.permission:manage wa web audience');
            Route::delete('{id}', 'destroy')->name('destroy')->middleware('agent.permission:manage wa web audience');
        });

        // Q&A Knowledge Datasets
        Route::controller('QaReplyController')->prefix('qa-replies')->name('qa_replies.')->group(function () {
            Route::get('/', 'index')->name('index')->middleware('agent.permission:manage wa web automation');
            Route::post('store', 'store')->name('store')->middleware('agent.permission:manage wa web automation');
            Route::post('{id}/update', 'update')->name('update')->middleware('agent.permission:manage wa web automation');
            Route::post('{id}/toggle', 'toggle')->name('toggle')->middleware('agent.permission:manage wa web automation');
            Route::delete('{id}', 'destroy')->name('destroy')->middleware('agent.permission:manage wa web automation');
        });
    });
