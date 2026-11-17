<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * The clinic's real Google rating and reviews, read through Google's official Places API (not by scraping Google Maps).
 * Needs GOOGLE_PLACES_API_KEY in .env and the listing's Place ID on Website → Content. What Google returns is kept in
 * the settings and refreshed daily; Google asks that it is refreshed at least monthly and shown with its name.
 */
class GooglePlaces
{
    public function configured(): bool
    {
        return filled(config('services.google.places_key'));
    }

    /**
     * Fetch and keep the listing's rating, review count and the (up to five) reviews Google provides.
     *
     * @return array{rating: ?float, count: ?int, url: ?string, name: ?string, reviews: list<array<string, mixed>>, fetched_at: string}
     */
    public function sync(?int $organizationId = null): array
    {
        $placeId = trim((string) Setting::get('site_google_place_id', null, $organizationId));
        if ($placeId === '' || ! $this->configured()) {
            throw new RuntimeException('Add the Google Places API key to .env and the Place ID on Website → Content first.');
        }

        $response = Http::withHeaders([
            'X-Goog-Api-Key' => (string) config('services.google.places_key'),
            'X-Goog-FieldMask' => 'displayName,rating,userRatingCount,googleMapsUri,reviews',
        ])->acceptJson()->get('https://places.googleapis.com/v1/places/'.rawurlencode($placeId));

        if (! $response->successful()) {
            throw new RuntimeException('Google said: '.($response->json('error.message') ?? 'HTTP '.$response->status()));
        }

        $data = [
            'rating' => $response->json('rating') !== null ? (float) $response->json('rating') : null,
            'count' => $response->json('userRatingCount') !== null ? (int) $response->json('userRatingCount') : null,
            'url' => $response->json('googleMapsUri'),
            'name' => $response->json('displayName.text'),
            'reviews' => collect($response->json('reviews', []))->map(fn ($r) => [
                'author' => $r['authorAttribution']['displayName'] ?? 'A patient', 'rating' => (int) ($r['rating'] ?? 5),
                'text' => $r['text']['text'] ?? ($r['originalText']['text'] ?? ''), 'when' => $r['relativePublishTimeDescription'] ?? null,
                'photo' => $r['authorAttribution']['photoUri'] ?? null, 'link' => $r['authorAttribution']['uri'] ?? null,
            ])->filter(fn ($r) => $r['text'] !== '')->values()->all(),
            'fetched_at' => now()->toIso8601String(),
        ];
        Setting::setMany(['site_google_cache' => json_encode($data, JSON_UNESCAPED_UNICODE)], $organizationId);

        return $data;
    }

    /** What was last read from Google, or null. @return array<string, mixed>|null */
    public static function cached(?int $organizationId = null): ?array
    {
        $raw = Setting::get('site_google_cache', null, $organizationId);

        return $raw ? (json_decode((string) $raw, true) ?: null) : null;
    }
}
