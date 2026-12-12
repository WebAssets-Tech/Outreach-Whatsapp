<?php

namespace App\Http\Controllers\User\WaWeb;

use App\Http\Controllers\Controller;
use App\Models\WaWeb\WaDevice;
use App\Models\WaWeb\WaWebChat;
use App\Models\WaWeb\WaWebCustomer;
use App\Models\WaWeb\WaWebGroup;
use Illuminate\Http\Request;
use PhpOffice\PhpSpreadsheet\IOFactory;

class CustomerController extends Controller
{
    public function index(Request $request)
    {
        $pageTitle = 'WhatsApp Web Audience';
        $user      = getParentUser();
        $search    = trim((string) $request->search);
        $groupId   = $request->input('group_id');

        $customers = WaWebCustomer::where('user_id', $user->id)
            ->with('groups')
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('name', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%");
                });
            })
            ->when($groupId, function ($q) use ($groupId) {
                $q->whereHas('groups', fn ($g) => $g->where('wa-web-groups.id', $groupId));
            })
            ->latest()
            ->paginate(getPaginate())
            ->withQueryString();

        $groups  = WaWebGroup::where('user_id', $user->id)->get();
        $devices = WaDevice::where('user_id', $user->id)->where('status', 'authenticated')->get();

        return view('Template::user.wa_web.customers.index', compact(
            'pageTitle',
            'customers',
            'groups',
            'devices',
            'user',
            'search',
            'groupId'
        ));
    }

    public function store(Request $request)
    {
        $request->validate([
            'name'     => 'nullable|string|max:150',
            'phone'    => 'required|string|max:40',
            'group_id' => 'nullable|integer',
        ]);

        $user = getParentUser();
        if (!featureAccessLimitCheck($user->wa_web_contact_limit)) {
            $notify[] = ['error', 'You have reached your WhatsApp Web contact limit.'];
            return back()->withNotify($notify);
        }

        $phone    = preg_replace('/\D+/', '', $request->phone);
        $customer = WaWebCustomer::firstOrCreate(
            ['user_id' => $user->id, 'phone' => $phone],
            ['name' => $request->name ?: $phone, 'source' => 'manual']
        );

        if ($customer->wasRecentlyCreated) {
            decrementFeature($user, 'wa_web_contact_limit');
        }

        if ($request->group_id) {
            $group = WaWebGroup::where('user_id', $user->id)->find($request->group_id);
            if ($group) {
                $customer->groups()->syncWithoutDetaching([$group->id]);
            }
        }

        $notify[] = ['success', 'Contact saved to Web Audience.'];
        return back()->withNotify($notify);
    }

    public function downloadSample()
    {
        $csv = implode("\r\n", [
            'name,phone',
            'Zahid Nazir,919876543210',
            'Maruf Ahmed,923001234567',
        ]) . "\r\n";

        return response($csv, 200, [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="wa-web-contacts-sample.csv"',
        ]);
    }

    public function importCsv(Request $request)
    {
        $request->validate([
            'file'     => 'required|file|mimes:csv,txt,xlsx,xls|max:5120',
            'group_id' => 'nullable|integer',
        ]);

        $user  = getParentUser();
        $group = $request->group_id ? WaWebGroup::where('user_id', $user->id)->find($request->group_id) : null;
        $file  = $request->file('file');
        $ext   = strtolower($file->getClientOriginalExtension());
        $rows  = [];

        if (in_array($ext, ['xlsx', 'xls'], true)) {
            $spreadsheet = IOFactory::load($file->getRealPath());
            $rows        = $spreadsheet->getActiveSheet()->toArray(null, true, true, false);
        } else {
            if (($handle = fopen($file->getRealPath(), 'rb')) !== false) {
                while (($cols = fgetcsv($handle)) !== false) {
                    $rows[] = $cols;
                }
                fclose($handle);
            }
        }

        if (empty($rows)) {
            $notify[] = ['error', 'The uploaded file is empty.'];
            return back()->withNotify($notify);
        }

        // Strip UTF-8 BOM from first cell if present
        if (isset($rows[0][0])) {
            $rows[0][0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $rows[0][0]);
        }

        $nameIdx  = null;
        $phoneIdx = null;
        $startRow = 0;

        // Detect header row (supports name,phone OR phone,name or aliases)
        $firstRow = array_map(fn ($v) => strtolower(trim((string) $v)), $rows[0]);
        foreach ($firstRow as $idx => $hdr) {
            if (in_array($hdr, ['name', 'full_name', 'fullname', 'customer', 'customer_name', 'contact_name'], true)) {
                $nameIdx = $idx;
            } elseif (in_array($hdr, ['phone', 'mobile', 'number', 'whatsapp', 'phone_number', 'mobile_number', 'contact'], true)) {
                $phoneIdx = $idx;
            }
        }

        if ($nameIdx !== null || $phoneIdx !== null) {
            $startRow = 1;
            $nameIdx  = $nameIdx ?? ($phoneIdx === 0 ? 1 : 0);
            $phoneIdx = $phoneIdx ?? ($nameIdx === 0 ? 1 : 0);
        }

        $added = 0;
        foreach (array_slice($rows, $startRow) as $cols) {
            if (!is_array($cols) || count(array_filter($cols, fn ($v) => trim((string) $v) !== '')) === 0) {
                continue;
            }

            if ($phoneIdx !== null) {
                $rawPhone = (string) ($cols[$phoneIdx] ?? '');
                $rawName  = (string) ($cols[$nameIdx] ?? '');
            } else {
                // Headerless row: default WhatsML order (col 0 = name, col 1 = phone), or auto-swap if col 0 is numeric phone
                $c0 = trim((string) ($cols[0] ?? ''));
                $c1 = trim((string) ($cols[1] ?? ''));
                $d0 = preg_replace('/\D+/', '', $c0);
                $d1 = preg_replace('/\D+/', '', $c1);

                if (strlen($d1) >= 6 && (strlen($d0) < 6 || !preg_match('/^\+?\d[\d\s\-]{5,}$/', $c0))) {
                    $rawName  = $c0;
                    $rawPhone = $c1;
                } elseif (strlen($d0) >= 6) {
                    $rawPhone = $c0;
                    $rawName  = $c1;
                } else {
                    continue;
                }
            }

            $phone = preg_replace('/\D+/', '', $rawPhone);
            if (strlen($phone) < 6 || strlen($phone) > 16) {
                continue;
            }
            $name = trim($rawName) ?: $phone;

            $existing = WaWebCustomer::where('user_id', $user->id)->where('phone', $phone)->first();
            if ($existing) {
                if ($name !== $phone && (empty($existing->name) || $existing->name === $phone)) {
                    $existing->update(['name' => $name]);
                }
                $customer = $existing;
            } else {
                if (!featureAccessLimitCheck($user->wa_web_contact_limit)) {
                    break;
                }
                $customer = WaWebCustomer::create([
                    'user_id' => $user->id,
                    'phone'   => $phone,
                    'name'    => $name,
                    'source'  => 'csv',
                ]);
                decrementFeature($user, 'wa_web_contact_limit');
                $added++;
            }

            if ($group) {
                $customer->groups()->syncWithoutDetaching([$group->id]);
            }
        }

        $notify[] = ['success', "{$added} contacts imported successfully."];
        return back()->withNotify($notify);
    }

    public function importFromDevice(Request $request)
    {
        $request->validate(['wa_device_id' => 'required|integer']);
        $user   = getParentUser();
        $device = WaDevice::where('user_id', $user->id)->findOrFail($request->wa_device_id);
        $chats  = WaWebChat::where('user_id', $user->id)->where('wa_device_id', $device->id)->where('is_group', false)->get();
        $added  = 0;

        foreach ($chats as $chat) {
            $phone = preg_replace('/\D+/', '', (string) $chat->phone_number);
            if (!$phone || !featureAccessLimitCheck($user->wa_web_contact_limit)) {
                continue;
            }
            $customer = WaWebCustomer::firstOrCreate(
                ['user_id' => $user->id, 'phone' => $phone],
                ['wa_device_id' => $device->id, 'name' => $chat->name ?: $phone, 'source' => 'device']
            );
            if ($customer->wasRecentlyCreated) {
                decrementFeature($user, 'wa_web_contact_limit');
                $added++;
            }
        }

        $notify[] = ['success', "{$added} contacts imported from device chats."];
        return back()->withNotify($notify);
    }

    public function assignGroup(Request $request)
    {
        $request->validate([
            'customer_ids'   => 'required|array',
            'wa_web_group_id'=> 'required|integer',
        ]);

        $user  = getParentUser();
        $group = WaWebGroup::where('user_id', $user->id)->findOrFail($request->wa_web_group_id);
        $ids   = WaWebCustomer::where('user_id', $user->id)->whereIn('id', $request->customer_ids)->pluck('id')->all();

        $group->customers()->syncWithoutDetaching($ids);

        $notify[] = ['success', 'Selected contacts assigned to group.'];
        return back()->withNotify($notify);
    }

    public function update(Request $request, $id)
    {
        $request->validate([
            'name'      => 'nullable|string|max:150',
            'phone'     => 'required|string|max:40',
            'group_ids' => 'nullable|array',
            'group_ids.*' => 'integer',
        ]);

        $user     = getParentUser();
        $customer = WaWebCustomer::where('user_id', $user->id)->findOrFail($id);
        $phone    = preg_replace('/\D+/', '', (string) $request->phone);

        if (strlen($phone) < 7) {
            $notify[] = ['error', 'Enter a valid phone number with country code.'];
            return back()->withNotify($notify);
        }

        $customer->update([
            'name'  => trim((string) $request->name) ?: $phone,
            'phone' => $phone,
        ]);

        if ($request->has('group_ids')) {
            $validGroupIds = WaWebGroup::where('user_id', $user->id)
                ->whereIn('id', (array) $request->group_ids)
                ->pluck('id')
                ->all();
            $customer->groups()->sync($validGroupIds);
        }

        $notify[] = ['success', 'Contact updated successfully.'];
        return back()->withNotify($notify);
    }

    public function bulkAction(Request $request)
    {
        $request->validate([
            'action'          => 'required|in:bulk_delete,bulk_assign_group,delete_all',
            'customer_ids'    => 'nullable|array',
            'customer_ids.*'  => 'integer',
            'wa_web_group_id' => 'nullable|integer',
        ]);

        $user   = getParentUser();
        $action = $request->action;

        if ($action === 'delete_all') {
            $count = WaWebCustomer::where('user_id', $user->id)->count();
            WaWebCustomer::where('user_id', $user->id)->delete();
            $notify[] = ['success', "Deleted {$count} contacts from Web Audience."];
            return back()->withNotify($notify);
        }

        $ids = WaWebCustomer::where('user_id', $user->id)
            ->whereIn('id', (array) $request->customer_ids)
            ->pluck('id')
            ->all();

        if ($ids === []) {
            $notify[] = ['error', 'Select at least one contact first.'];
            return back()->withNotify($notify);
        }

        if ($action === 'bulk_delete') {
            WaWebCustomer::where('user_id', $user->id)->whereIn('id', $ids)->delete();
            $notify[] = ['success', count($ids) . ' contacts deleted.'];
            return back()->withNotify($notify);
        }

        $group = WaWebGroup::where('user_id', $user->id)->findOrFail($request->wa_web_group_id);
        $group->customers()->syncWithoutDetaching($ids);
        $notify[] = ['success', count($ids) . " contacts assigned to {$group->name}."];
        return back()->withNotify($notify);
    }

    public function destroy($id)
    {
        $user = getParentUser();
        WaWebCustomer::where('user_id', $user->id)->findOrFail($id)->delete();

        $notify[] = ['success', 'Contact removed.'];
        return back()->withNotify($notify);
    }
}
