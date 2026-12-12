<?php

namespace App\Services\WaWeb;

use Exception;
use Illuminate\Support\Facades\Http;

class GooglePlacesScraperService
{
    public const TEXT_SEARCH_URL   = 'https://maps.googleapis.com/maps/api/place/textsearch/json';
    public const PLACE_DETAILS_URL = 'https://maps.googleapis.com/maps/api/place/details/json';

    /**
     * Scrape business leads using Admin-configured Google Maps Places API key.
     *
     * @return array{query: string, leads: array<int, array<string, mixed>>}
     */
    public function searchLeads(string $category, ?string $city = null, ?string $state = null, ?string $country = null, int $maxResults = 20): array
    {
        $apiKey = trim((string) gs('google_maps_api'));
        if ($apiKey === '') {
            throw new Exception('Google Maps API key is not configured in Admin General Settings.');
        }

        $queryParts = array_filter([trim($category), trim((string) $city), trim((string) $state), trim((string) $country)], fn ($v) => $v !== '');
        $query      = implode(' ', $queryParts);

        $searchRes = Http::timeout(20)->get(self::TEXT_SEARCH_URL, [
            'query' => $query,
            'key'   => $apiKey,
        ]);

        if ($searchRes->failed()) {
            throw new Exception('Google Places API HTTP ' . $searchRes->status());
        }

        $json   = $searchRes->json() ?? [];
        $status = $json['status'] ?? 'UNKNOWN';
        if (!in_array($status, ['OK', 'ZERO_RESULTS'], true)) {
            throw new Exception($json['error_message'] ?? ("Google Places API status: {$status}"));
        }

        $results = array_slice((array) ($json['results'] ?? []), 0, max(1, min(40, $maxResults)));
        $leads   = [];
        $seenIds = [];

        foreach ($results as $place) {
            $placeId = (string) ($place['place_id'] ?? '');
            if ($placeId === '' || isset($seenIds[$placeId])) {
                continue;
            }
            $seenIds[$placeId] = true;

            $details = [];
            try {
                $detRes = Http::timeout(12)->get(self::PLACE_DETAILS_URL, [
                    'place_id' => $placeId,
                    'fields'   => 'name,formatted_phone_number,international_phone_number,website,formatted_address,rating',
                    'key'      => $apiKey,
                ]);
                if ($detRes->successful()) {
                    $details = (array) ($detRes->json('result') ?? []);
                }
            } catch (\Throwable $e) {
            }

            $rawPhone = $details['international_phone_number'] ?? $details['formatted_phone_number'] ?? null;
            $phone    = $rawPhone ? ContactFileParser::sanitizePhone((string) $rawPhone) : null;

            $leads[] = [
                'name'     => mb_substr((string) ($details['name'] ?? $place['name'] ?? 'Business'), 0, 180),
                'phone'    => $phone,
                'website'  => !empty($details['website']) ? mb_substr((string) $details['website'], 0, 255) : null,
                'address'  => mb_substr((string) ($details['formatted_address'] ?? $place['formatted_address'] ?? ''), 0, 255) ?: null,
                'rating'   => isset($details['rating']) ? (float) $details['rating'] : (isset($place['rating']) ? (float) $place['rating'] : null),
                'place_id' => $placeId,
                'raw_json' => array_merge($place, $details),
            ];
        }

        return [
            'query' => $query,
            'leads' => $leads,
        ];
    }
}
