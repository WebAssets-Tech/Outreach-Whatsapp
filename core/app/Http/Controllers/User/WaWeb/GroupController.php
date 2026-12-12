<?php

namespace App\Http\Controllers\User\WaWeb;

use App\Http\Controllers\Controller;
use App\Models\WaWeb\WaDevice;
use App\Models\WaWeb\WaWebCustomer;
use App\Models\WaWeb\WaWebGroup;
use App\Services\WaWeb\BaileysClient;
use App\Services\WaWeb\ContactFileParser;
use App\Services\WaWeb\MessageParser;
use App\Services\WaWeb\TabularExportService;
use Illuminate\Http\Request;

class GroupController extends Controller
{
    public function index(Request $request)
    {
        $pageTitle = 'WhatsApp Web Groups';
        $user      = getParentUser();
        $search    = trim((string) $request->search);
        $groups    = WaWebGroup::where('user_id', $user->id)
            ->withCount('customers')
            ->when($search !== '', fn ($q) => $q->where('name', 'like', "%{$search}%"))
            ->latest()
            ->paginate(getPaginate())
            ->withQueryString();
        $devices   = WaDevice::where('user_id', $user->id)->where('status', 'authenticated')->get();

        return view('Template::user.wa_web.groups.index', compact('pageTitle', 'groups', 'devices', 'search'));
    }

    public function update(Request $request, $id)
    {
        $request->validate([
            'name'        => 'required|string|max:120',
            'description' => 'nullable|string|max:255',
        ]);

        $user  = getParentUser();
        $group = WaWebGroup::where('user_id', $user->id)->findOrFail($id);
        $group->update([
            'name'        => trim((string) $request->name),
            'description' => $request->description,
        ]);

        $notify[] = ['success', 'Group updated successfully.'];
        return back()->withNotify($notify);
    }

    public function store(Request $request)
    {
        $request->validate([
            'name'        => 'required|string|max:120',
            'description' => 'nullable|string|max:255',
        ]);

        $user = getParentUser();
        WaWebGroup::create([
            'user_id'     => $user->id,
            'name'        => $request->name,
            'description' => $request->description,
        ]);

        $notify[] = ['success', 'Group created successfully.'];
        return back()->withNotify($notify);
    }

    public function syncFromDevice(Request $request)
    {
        $request->validate(['wa_device_id' => 'required|integer']);
        $user   = getParentUser();
        $device = WaDevice::where('user_id', $user->id)->where('status', 'authenticated')->findOrFail($request->wa_device_id);

        try {
            $remoteGroups = (new BaileysClient())->getGroups($device->session_id);
            $imported     = 0;

            foreach ($remoteGroups['groups'] ?? $remoteGroups as $rg) {
                $subject = $rg['subject'] ?? ($rg['name'] ?? null);
                if (!$subject) {
                    continue;
                }
                $group = WaWebGroup::firstOrCreate(
                    ['user_id' => $user->id, 'name' => $subject],
                    ['description' => 'Synced from WhatsApp device ' . ($device->phone_number ?? $device->title)]
                );

                foreach ($this->resolveParticipantEntries($rg, $device->session_id) as $entry) {
                    $customer = WaWebCustomer::firstOrCreate(
                        ['user_id' => $user->id, 'phone' => $entry['phone']],
                        ['wa_device_id' => $device->id, 'name' => $entry['name'], 'source' => 'device']
                    );
                    $group->customers()->syncWithoutDetaching([$customer->id]);
                }
                $imported++;
            }

            $notify[] = ['success', "{$imported} WhatsApp groups synced."];
        } catch (\Throwable $e) {
            $notify[] = ['error', $e->getMessage()];
        }

        return back()->withNotify($notify);
    }

    public function participants($id)
    {
        $user  = getParentUser();
        $group = WaWebGroup::where('user_id', $user->id)->with('customers')->findOrFail($id);

        return apiResponse('group_participants', 'success', ['Participants loaded.'], [
            'group'        => ['id' => $group->id, 'name' => $group->name],
            'participants' => $group->customers->map(fn ($c) => [
                'id'     => $c->id,
                'name'   => $c->name ?: $c->phone,
                'phone'  => $c->phone,
                'source' => strtoupper($c->source ?? 'manual'),
            ])->values()->all(),
        ]);
    }

    public function export(Request $request, $id)
    {
        $user  = getParentUser();
        $group = WaWebGroup::where('user_id', $user->id)->with('customers')->findOrFail($id);

        if ($group->customers->isEmpty()) {
            $notify[] = ['warning', 'This group has no contacts to export.'];
            return back()->withNotify($notify);
        }

        $format = $request->input('format', 'csv');
        $rows   = $group->customers->map(fn ($c) => [
            $c->name ?: $c->phone,
            $c->phone,
            $group->name,
            strtoupper($c->source ?? 'manual'),
            $c->created_at ? $c->created_at->format('Y-m-d H:i:s') : '',
        ])->all();

        return TabularExportService::download(
            "group-{$group->name}-participants",
            ['Name', 'Phone', 'Group', 'Source', 'Added At'],
            $rows,
            $format
        );
    }

    public function deviceGroups(Request $request)
    {
        $request->validate(['wa_device_id' => 'required|integer']);
        $user   = getParentUser();
        $device = WaDevice::where('user_id', $user->id)->where('status', 'authenticated')->findOrFail($request->wa_device_id);

        try {
            $remoteGroups = (new BaileysClient())->getGroups($device->session_id);
            $groups       = [];

            foreach ($remoteGroups['groups'] ?? $remoteGroups as $rg) {
                $jid     = $rg['id'] ?? ($rg['jid'] ?? null);
                $subject = $rg['subject'] ?? ($rg['name'] ?? null);
                if (!$jid || !$subject) {
                    continue;
                }
                $groups[] = [
                    'jid'                => $jid,
                    'subject'            => $subject,
                    'participants_count' => count($rg['participants'] ?? []),
                ];
            }

            return apiResponse('device_groups', 'success', ['Groups loaded.'], ['groups' => $groups]);
        } catch (\Throwable $e) {
            return apiResponse('device_groups_error', 'error', [$e->getMessage()]);
        }
    }

    public function scrapeExport(Request $request)
    {
        $request->validate([
            'wa_device_id' => 'required|integer',
            'group_jid'    => 'required|string|max:150',
            'format'       => 'nullable|in:csv,xlsx',
        ]);

        $user   = getParentUser();
        $device = WaDevice::where('user_id', $user->id)->where('status', 'authenticated')->findOrFail($request->wa_device_id);
        $client = new BaileysClient();

        try {
            $groupData = $client->getGroupMetadata($device->session_id, $request->group_jid);
            if (empty($groupData['participants'])) {
                $remoteGroups = $client->getGroups($device->session_id);
                foreach ($remoteGroups['groups'] ?? $remoteGroups as $rg) {
                    if (($rg['id'] ?? null) === $request->group_jid) {
                        $groupData = $rg;
                        break;
                    }
                }
            }

            $entries = $this->resolveParticipantEntries($groupData, $device->session_id);
            if (empty($entries)) {
                $notify[] = ['warning', 'No exportable phone numbers were found in that WhatsApp group.'];
                return back()->withNotify($notify);
            }

            $groupName = $groupData['subject'] ?? ($groupData['name'] ?? $request->group_jid);
            $rows      = array_map(fn ($e) => [
                $e['name'],
                $e['phone'],
                $e['role'],
                $e['jid'],
                $groupName,
            ], $entries);

            return TabularExportService::download(
                "whatsapp-group-{$groupName}-participants",
                ['Name', 'Phone', 'Role', 'WhatsApp JID', 'Group'],
                $rows,
                $request->input('format', 'csv')
            );
        } catch (\Throwable $e) {
            $notify[] = ['error', $e->getMessage()];
            return back()->withNotify($notify);
        }
    }

    public function destroy($id)
    {
        $user = getParentUser();
        WaWebGroup::where('user_id', $user->id)->findOrFail($id)->delete();

        $notify[] = ['success', 'Group deleted.'];
        return back()->withNotify($notify);
    }

    /**
     * Extract deduplicated participant entries while resolving WhatsApp LIDs to phone numbers.
     *
     * @return array<int, array{phone: string, name: string, role: string, jid: string}>
     */
    private function resolveParticipantEntries(array $remoteGroup, string $sessionId): array
    {
        $entries = [];
        foreach ($remoteGroup['participants'] ?? [] as $p) {
            $rawId = (string) ($p['id'] ?? '');
            $alt   = $p['phoneNumber'] ?? ($p['jid'] ?? null);

            $resolvedJid = MessageParser::normalizeJid($rawId, $sessionId, is_string($alt) ? $alt : null);
            if (!$resolvedJid || str_contains($resolvedJid, '@lid')) {
                // Skip unresolved LID tokens so internal IDs are not stored as phone numbers.
                continue;
            }

            $phone = ContactFileParser::sanitizePhone(explode('@', $resolvedJid)[0]);
            if (!$phone) {
                continue;
            }

            $displayName = trim((string) ($p['name'] ?? ($p['notify'] ?? '')));
            $entries[]   = [
                'phone' => $phone,
                'name'  => $displayName !== '' ? $displayName : $phone,
                'role'  => (string) ($p['admin'] ?? 'member'),
                'jid'   => $resolvedJid,
            ];
        }

        $unique = [];
        foreach ($entries as $entry) {
            if (!isset($unique[$entry['phone']])) {
                $unique[$entry['phone']] = $entry;
            }
        }

        return array_values($unique);
    }
}
