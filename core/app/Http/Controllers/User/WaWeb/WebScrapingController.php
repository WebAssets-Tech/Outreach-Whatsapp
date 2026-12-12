<?php

namespace App\Http\Controllers\User\WaWeb;

use App\Http\Controllers\Controller;
use App\Models\WaWeb\WaWebCustomer;
use App\Models\WaWeb\WaWebGroup;
use App\Models\WaWeb\WaWebScrapeCampaign;
use App\Models\WaWeb\WaWebScrapedLead;
use App\Services\WaWeb\GooglePlacesScraperService;
use App\Services\WaWeb\TabularExportService;
use Illuminate\Http\Request;

class WebScrapingController extends Controller
{
    public function index()
    {
        $pageTitle = 'Google Maps Lead Scraper';
        $user      = getParentUser();
        $hasApiKey = trim((string) gs('google_maps_api')) !== '';
        $campaigns = WaWebScrapeCampaign::where('user_id', $user->id)
            ->withCount(['leads', 'leads as valid_phones_count' => fn ($q) => $q->whereNotNull('phone')])
            ->latest()
            ->paginate(getPaginate());

        return view('Template::user.wa_web.web_scraping.index', compact('pageTitle', 'campaigns', 'hasApiKey'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'title'       => 'nullable|string|max:150',
            'category'    => 'required|string|max:120',
            'city'        => 'required|string|max:100',
            'state'       => 'nullable|string|max:100',
            'country'     => 'nullable|string|max:100',
            'max_results' => 'nullable|integer|min:1|max:40',
        ]);

        $user = getParentUser();

        try {
            $res = (new GooglePlacesScraperService())->searchLeads(
                $request->category,
                $request->city,
                $request->state,
                $request->country,
                (int) ($request->max_results ?: 20)
            );
        } catch (\Throwable $e) {
            $notify[] = ['error', $e->getMessage()];
            return back()->withNotify($notify)->withInput();
        }

        $campaign = WaWebScrapeCampaign::create([
            'user_id'     => $user->id,
            'title'       => trim((string) $request->title) ?: ($request->category . ' in ' . $request->city),
            'category'    => trim((string) $request->category),
            'query'       => $res['query'],
            'country'     => $request->country,
            'state'       => $request->state,
            'city'        => $request->city,
            'status'      => 'completed',
            'total_found' => count($res['leads']),
        ]);

        $now  = now();
        $rows = [];
        foreach ($res['leads'] as $lead) {
            $rows[] = [
                'wa_web_scrape_campaign_id' => $campaign->id,
                'user_id'                   => $user->id,
                'name'                      => $lead['name'],
                'phone'                     => $lead['phone'],
                'website'                   => $lead['website'],
                'address'                   => $lead['address'],
                'rating'                    => $lead['rating'],
                'place_id'                  => $lead['place_id'],
                'raw_json'                  => json_encode($lead['raw_json']),
                'created_at'                => $now,
                'updated_at'                => $now,
            ];
        }

        foreach (array_chunk($rows, 100) as $chunk) {
            WaWebScrapedLead::insert($chunk);
        }

        $notify[] = ['success', count($rows) . ' leads scraped from Google Places.'];
        return to_route('user.wa_web.web_scraping.show', $campaign->id)->withNotify($notify);
    }

    public function show(Request $request, $id)
    {
        $user      = getParentUser();
        $campaign  = WaWebScrapeCampaign::where('user_id', $user->id)->findOrFail($id);
        $onlyPhone = $request->boolean('has_phone');

        $leads = $campaign->leads()
            ->when($onlyPhone, fn ($q) => $q->whereNotNull('phone'))
            ->orderByDesc('rating')
            ->paginate(getPaginate(25))
            ->withQueryString();

        $groups    = WaWebGroup::where('user_id', $user->id)->orderBy('name')->get();
        $pageTitle = 'Scraped Leads - ' . $campaign->title;

        return view('Template::user.wa_web.web_scraping.show', compact('pageTitle', 'campaign', 'leads', 'groups', 'onlyPhone'));
    }

    public function export(Request $request, $id)
    {
        $user     = getParentUser();
        $campaign = WaWebScrapeCampaign::where('user_id', $user->id)->findOrFail($id);
        $leads    = $campaign->leads()->orderBy('id')->get();
        $format   = $request->input('format', 'csv');

        $headers = ['Name', 'Phone', 'Website', 'Address', 'Rating'];
        $rows    = $leads->map(fn ($l) => [
            $l->name,
            $l->phone ?: '',
            $l->website ?: '',
            $l->address ?: '',
            $l->rating !== null ? (string) $l->rating : '',
        ])->all();

        return TabularExportService::download('leads-' . $campaign->title, $headers, $rows, $format);
    }

    public function importToGroup(Request $request, $id)
    {
        $request->validate([
            'wa_web_group_id' => 'nullable|integer',
            'new_group_name'  => 'nullable|string|max:120',
            'lead_ids'        => 'nullable|array',
            'lead_ids.*'      => 'integer',
        ]);

        $user     = getParentUser();
        $campaign = WaWebScrapeCampaign::where('user_id', $user->id)->findOrFail($id);

        if ($request->filled('new_group_name')) {
            $group = WaWebGroup::firstOrCreate(
                ['user_id' => $user->id, 'name' => trim((string) $request->new_group_name)],
                ['description' => 'Imported from Google Maps scraper: ' . $campaign->title]
            );
        } elseif ($request->filled('wa_web_group_id')) {
            $group = WaWebGroup::where('user_id', $user->id)->findOrFail($request->wa_web_group_id);
        } else {
            $group = WaWebGroup::firstOrCreate(
                ['user_id' => $user->id, 'name' => $campaign->title],
                ['description' => 'Scraped Google Places leads']
            );
        }

        $leadsQuery = $campaign->leads()->whereNotNull('phone');
        if (!empty($request->lead_ids)) {
            $leadsQuery->whereIn('id', $request->lead_ids);
        }

        $imported = 0;
        foreach ($leadsQuery->get() as $lead) {
            if (!featureAccessLimitCheck($user->wa_web_contact_limit)) {
                break;
            }
            $customer = WaWebCustomer::firstOrCreate(
                ['user_id' => $user->id, 'phone' => $lead->phone],
                ['name' => $lead->name ?: $lead->phone, 'source' => 'scraper']
            );
            if ($customer->wasRecentlyCreated) {
                decrementFeature($user, 'wa_web_contact_limit');
            }
            $group->customers()->syncWithoutDetaching([$customer->id]);
            $imported++;
        }

        $notify[] = ['success', "Imported {$imported} leads with phone numbers into group '{$group->name}'."];
        return back()->withNotify($notify);
    }

    public function destroy($id)
    {
        $user     = getParentUser();
        $campaign = WaWebScrapeCampaign::where('user_id', $user->id)->findOrFail($id);
        $campaign->leads()->delete();
        $campaign->delete();

        $notify[] = ['success', 'Scrape job deleted successfully.'];
        return to_route('user.wa_web.web_scraping.index')->withNotify($notify);
    }
}
