<?php

namespace Tests\Feature\WaWeb;

use App\Constants\Status;
use App\Http\Controllers\WaWeb\CronController;
use App\Models\User;
use App\Models\WaWeb\WaDevice;
use App\Models\WaWeb\WaWebCustomer;
use App\Models\WaWeb\WaWebGroup;
use App\Models\WaWeb\WaWebNumberCheck;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class NumberCheckerAndGroupExportTest extends TestCase
{
    use DatabaseTransactions;

    protected User $user;
    protected WaDevice $device;

    protected function setUp(): void
    {
        parent::setUp();

        config(['broadcasting.default' => 'null']);

        $this->user                       = new User();
        $this->user->firstname            = 'WaWeb';
        $this->user->lastname             = 'Tester';
        $this->user->username             = 'wawebtester_' . uniqid();
        $this->user->email                = uniqid('waweb') . '@example.test';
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

        $this->device = WaDevice::create([
            'user_id'      => $this->user->id,
            'session_id'   => 'wa_test_' . uniqid(),
            'title'        => 'Test Device',
            'phone_number' => '923001112233',
            'status'       => 'authenticated',
        ]);
    }

    public function test_quick_number_check_validates_single_number(): void
    {
        Http::fake([
            '*/misc/check-on-whatsapp*' => function (ClientRequest $request) {
                $phone = $request->data()['phone'] ?? '';
                return Http::response([
                    'success' => true,
                    'data'    => [
                        'phone'  => $phone,
                        'exists' => $phone === '923001234567',
                        'jid'    => $phone === '923001234567' ? '923001234567@s.whatsapp.net' : null,
                    ],
                ], 200);
            },
        ]);

        $activeRes = $this->actingAs($this->user)
            ->postJson(route('user.wa_web.number_checker.quick_check'), [
                'wa_device_id' => $this->device->id,
                'phone'        => '+92 300 1234567',
            ]);

        $activeRes->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.exists', true)
            ->assertJsonPath('data.phone', '923001234567');

        $inactiveRes = $this->actingAs($this->user)
            ->postJson(route('user.wa_web.number_checker.quick_check'), [
                'wa_device_id' => $this->device->id,
                'phone'        => '923009998887',
            ]);

        $inactiveRes->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.exists', false);
    }

    public function test_bulk_number_scan_csv_batch_export_and_save_to_group(): void
    {
        Http::fake([
            '*/misc/check-on-whatsapp*' => function (ClientRequest $request) {
                $phones  = $request->data()['phones'] ?? [];
                $results = array_map(fn ($p) => [
                    'phone'  => $p,
                    'exists' => str_ends_with($p, '1') || str_ends_with($p, '2'),
                    'jid'    => (str_ends_with($p, '1') || str_ends_with($p, '2')) ? "{$p}@s.whatsapp.net" : null,
                ], $phones);

                return Http::response([
                    'success' => true,
                    'data'    => ['results' => $results],
                ], 200);
            },
        ]);

        $csvContent = "name,phone\nAlice,923000000001\nBob,923000000003\n";
        $csvFile    = UploadedFile::fake()->createWithContent('leads.csv', $csvContent);

        // Mix CSV upload + manual textarea (with a duplicate to test deduplication)
        $response = $this->actingAs($this->user)->post(route('user.wa_web.number_checker.store'), [
            'title'        => 'Lead Cleanup Batch',
            'wa_device_id' => $this->device->id,
            'file'         => $csvFile,
            'numbers'      => "923000000002\n923000000001",
            'run_mode'     => 'now',
        ]);

        $check = WaWebNumberCheck::where('user_id', $this->user->id)->latest('id')->firstOrFail();
        $response->assertRedirect(route('user.wa_web.number_checker.show', $check->id));

        $this->assertSame('completed', $check->status);
        $this->assertSame(3, $check->total_count);
        $this->assertSame(3, $check->checked_count);
        $this->assertSame(2, $check->valid_count);
        $this->assertSame(1, $check->invalid_count);

        // Verify valid numbers can be saved to a new WaWebGroup
        $saveRes = $this->actingAs($this->user)->post(route('user.wa_web.number_checker.save_group', $check->id), [
            'new_group_name' => 'Verified Leads Group',
        ]);
        $saveRes->assertRedirect();

        $group = WaWebGroup::where('user_id', $this->user->id)->where('name', 'Verified Leads Group')->firstOrFail();
        $this->assertSame(2, $group->customers()->count());
        $this->assertTrue($group->customers()->where('phone', '923000000001')->exists());
        $this->assertTrue($group->customers()->where('phone', '923000000002')->exists());
        $this->assertFalse($group->customers()->where('phone', '923000000003')->exists());

        // Verify CSV export of valid numbers
        $csvExport = $this->actingAs($this->user)->get(route('user.wa_web.number_checker.export', [
            'id'     => $check->id,
            'filter' => 'valid',
            'format' => 'csv',
        ]));
        $csvExport->assertOk();
        $this->assertStringContainsString('923000000001', $csvExport->getContent());
        $this->assertStringContainsString('923000000002', $csvExport->getContent());
        $this->assertStringNotContainsString('923000000003', $csvExport->getContent());

        // Verify Excel export works cleanly
        $xlsxExport = $this->actingAs($this->user)->get(route('user.wa_web.number_checker.export', [
            'id'     => $check->id,
            'filter' => 'all',
            'format' => 'xlsx',
        ]));
        $xlsxExport->assertOk();
        $xlsxPath    = $xlsxExport->getFile()->getPathname();
        $spreadsheet = IOFactory::load($xlsxPath);
        $rows        = $spreadsheet->getActiveSheet()->toArray();
        $this->assertCount(4, $rows); // 1 header + 3 numbers
        $this->assertSame('Phone', $rows[0][1]);
    }

    public function test_bulk_number_scan_supports_xlsx_upload_and_ajax_batch_runner(): void
    {
        Http::fake([
            '*/misc/check-on-whatsapp*' => function (ClientRequest $request) {
                $phones  = $request->data()['phones'] ?? [];
                $results = array_map(fn ($p) => [
                    'phone'  => $p,
                    'exists' => true,
                    'jid'    => "{$p}@s.whatsapp.net",
                ], $phones);

                return Http::response([
                    'success' => true,
                    'data'    => ['results' => $results],
                ], 200);
            },
        ]);

        // Build an XLSX sheet in temp path
        $spreadsheet = new Spreadsheet();
        $sheet       = $spreadsheet->getActiveSheet();
        $sheet->fromArray([
            ['name', 'phone'],
            ['Sheet Contact', '923111222333'],
        ]);
        $tmpXlsx = tempnam(sys_get_temp_dir(), 'numchk_') . '.xlsx';
        (new Xlsx($spreadsheet))->save($tmpXlsx);

        $uploaded = new UploadedFile($tmpXlsx, 'numbers.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

        // Force queued mode with database driver so items remain pending, then run via AJAX processBatch & CronController
        config(['queue.default' => 'sync']); // store() checks != 'sync' for dispatch, so test processBatch directly on a pending scan
        $this->actingAs($this->user)->post(route('user.wa_web.number_checker.store'), [
            'title'        => 'XLSX Scan',
            'wa_device_id' => $this->device->id,
            'file'         => $uploaded,
            'run_mode'     => 'now',
        ])->assertRedirect();

        @unlink($tmpXlsx);

        $check = WaWebNumberCheck::where('user_id', $this->user->id)->where('title', 'XLSX Scan')->firstOrFail();
        $this->assertSame(1, $check->valid_count);

        // Reset item to pending and verify processBatch endpoint + CronController::runNumberChecks()
        $check->items()->update(['status' => 'pending', 'is_registered' => null]);
        $check->update(['status' => 'pending', 'checked_count' => 0, 'valid_count' => 0]);

        $batchRes = $this->actingAs($this->user)->postJson(route('user.wa_web.number_checker.process', $check->id));
        $batchRes->assertOk()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.valid_count', 1);

        // Reset again and verify CronController::runNumberChecks()
        $check->items()->update(['status' => 'pending', 'is_registered' => null]);
        $check->update(['status' => 'pending', 'checked_count' => 0, 'valid_count' => 0]);
        (new CronController())->runNumberChecks();

        $check->refresh();
        $this->assertSame('completed', $check->status);
        $this->assertSame(1, $check->valid_count);
    }

    public function test_group_sync_resolves_lid_and_exports_participants_to_csv_and_excel(): void
    {
        Http::fake([
            '*/groups*' => Http::response([
                'success' => true,
                'data'    => [
                    [
                        'id'           => '120363000001@g.us',
                        'subject'      => 'VIP Buyers Group',
                        'participants' => [
                            ['id' => '923001234567@s.whatsapp.net', 'admin' => 'superadmin'],
                            ['id' => '184290011223344@lid', 'phoneNumber' => '923007654321@s.whatsapp.net', 'notify' => 'Bilal Khan', 'admin' => 'admin'],
                            ['id' => '999888777666555@lid'], // Unresolved LID without phoneNumber should be skipped
                        ],
                    ],
                ],
            ], 200),
        ]);

        // 1. Sync groups from device
        $syncRes = $this->actingAs($this->user)->post(route('user.wa_web.groups.sync_device'), [
            'wa_device_id' => $this->device->id,
        ]);
        $syncRes->assertRedirect();

        $group = WaWebGroup::where('user_id', $this->user->id)->where('name', 'VIP Buyers Group')->firstOrFail();
        $this->assertSame(2, $group->customers()->count());
        $this->assertTrue($group->customers()->where('phone', '923001234567')->exists());
        $this->assertTrue($group->customers()->where('phone', '923007654321')->exists());
        $this->assertFalse($group->customers()->where('phone', '999888777666555')->exists());

        // 2. Preview participants JSON
        $partRes = $this->actingAs($this->user)->getJson(route('user.wa_web.groups.participants', $group->id));
        $partRes->assertOk()
            ->assertJsonCount(2, 'data.participants');

        // 3. One-click CSV export from group row
        $csvRes = $this->actingAs($this->user)->get(route('user.wa_web.groups.export', ['id' => $group->id, 'format' => 'csv']));
        $csvRes->assertOk();
        $this->assertStringContainsString('923001234567', $csvRes->getContent());
        $this->assertStringContainsString('923007654321', $csvRes->getContent());
        $this->assertStringContainsString('Bilal Khan', $csvRes->getContent());

        // 4. One-click Excel export from group row
        $xlsxRes = $this->actingAs($this->user)->get(route('user.wa_web.groups.export', ['id' => $group->id, 'format' => 'xlsx']));
        $xlsxRes->assertOk();
        $spreadsheet = IOFactory::load($xlsxRes->getFile()->getPathname());
        $sheetRows   = $spreadsheet->getActiveSheet()->toArray();
        $this->assertCount(3, $sheetRows); // header + 2 participants

        // 5. Live device group listing & direct scrape-export
        $devGroupsRes = $this->actingAs($this->user)->getJson(route('user.wa_web.groups.device_groups', [
            'wa_device_id' => $this->device->id,
        ]));
        $devGroupsRes->assertOk()
            ->assertJsonPath('data.groups.0.subject', 'VIP Buyers Group');

        $scrapeRes = $this->actingAs($this->user)->post(route('user.wa_web.groups.scrape_export'), [
            'wa_device_id' => $this->device->id,
            'group_jid'    => '120363000001@g.us',
            'format'       => 'csv',
        ]);
        $scrapeRes->assertOk();
        $this->assertStringContainsString('superadmin', $scrapeRes->getContent());
        $this->assertStringContainsString('923007654321', $scrapeRes->getContent());
    }

    public function test_views_sample_csv_isolation_and_delete(): void
    {
        $indexRes = $this->actingAs($this->user)->get(route('user.wa_web.number_checker.index'));
        $indexRes->assertOk()->assertSee('Quick Single Number Check');

        $groupsRes = $this->actingAs($this->user)->get(route('user.wa_web.groups.index'));
        $groupsRes->assertOk()->assertSee('Scrape & Export from Device', false);

        $sampleRes = $this->actingAs($this->user)->get(route('user.wa_web.number_checker.sample_csv'));
        $sampleRes->assertOk();
        $this->assertStringContainsString('name,phone', $sampleRes->getContent());

        $check = WaWebNumberCheck::create([
            'user_id'      => $this->user->id,
            'wa_device_id' => $this->device->id,
            'title'        => 'Owner Scan',
            'source'       => 'manual',
            'status'       => 'completed',
            'total_count'  => 1,
        ]);

        $showRes = $this->actingAs($this->user)->get(route('user.wa_web.number_checker.show', $check->id));
        $showRes->assertOk()->assertSee('Owner Scan');

        // Another user must not access or delete this scan
        $otherUser                   = new User();
        $otherUser->firstname        = 'Other';
        $otherUser->lastname         = 'User';
        $otherUser->username         = 'other_' . uniqid();
        $otherUser->email            = uniqid('other') . '@example.test';
        $otherUser->password         = bcrypt('password');
        $otherUser->status           = Status::ENABLE;
        $otherUser->ev               = Status::YES;
        $otherUser->sv               = Status::YES;
        $otherUser->tv               = Status::YES;
        $otherUser->is_deleted       = Status::NO;
        $otherUser->profile_complete = Status::YES;
        $otherUser->plan_id          = 1;
        $otherUser->plan_expired_at  = now()->addDays(30);
        $otherUser->wa_web_available = Status::YES;
        $otherUser->save();

        $this->actingAs($otherUser)->get(route('user.wa_web.number_checker.show', $check->id))->assertNotFound();

        $this->actingAs($this->user)->delete(route('user.wa_web.number_checker.destroy', $check->id))->assertRedirect();
        $this->assertNull(WaWebNumberCheck::find($check->id));
    }
}
