<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Mengambil rating & ulasan semua cabang Mrs. Shoe & Bag dari Google Maps
 * lewat Places API (New), Text Search. Google memberi maksimal 5 ulasan per cabang.
 */
class GoogleReviews
{
    // Ringkasan + 3 ulasan acak. Diacak ulang setiap halaman dibuka.
    public static function forHomepage(int $count = 3): ?array
    {
        $data = self::all();
        if (! $data || empty($data['reviews'])) {
            return null;
        }

        $data['reviews'] = collect($data['reviews'])->shuffle()->take($count)->values()->all();

        return $data;
    }

    // Semua data, disimpan sementara (cache) supaya tidak memanggil Google di setiap kunjungan.
    public static function all(): ?array
    {
        if (! config('laundry.google_places_key')) {
            return null;
        }

        $key = 'google-reviews:' . md5(config('laundry.google_reviews_query'));
        $cached = Cache::get($key);
        if ($cached) {
            return $cached;
        }

        $data = self::fetch();
        if ($data) {
            Cache::put($key, $data, now()->addMinutes(config('laundry.google_reviews_cache_minutes')));
        }

        return $data;
    }

    private static function fetch(): ?array
    {
        try {
            $response = Http::timeout(8)
                ->withHeaders([
                    'X-Goog-Api-Key' => config('laundry.google_places_key'),
                    'X-Goog-FieldMask' => 'places.id,places.displayName,places.rating,places.userRatingCount,places.reviews,places.googleMapsUri',
                ])
                ->post('https://places.googleapis.com/v1/places:searchText', [
                    'textQuery' => config('laundry.google_reviews_query'),
                    'languageCode' => 'id',
                    'regionCode' => 'ID',
                ]);

            if (! $response->successful()) {
                Log::warning('Google Places gagal: ' . $response->status() . ' ' . Str::limit($response->body(), 300));

                return null;
            }

            // Hanya cabang yang namanya memang Mrs. Shoe & Bag.
            $places = collect($response->json('places', []))->filter(function ($p) {
                $name = Str::lower($p['displayName']['text'] ?? '');

                return Str::contains($name, 'shoe') && Str::contains($name, 'bag');
            })->values();

            if ($places->isEmpty()) {
                return null;
            }

            $totalCount = $places->sum(fn ($p) => $p['userRatingCount'] ?? 0);
            $average = $totalCount
                ? $places->sum(fn ($p) => ($p['rating'] ?? 0) * ($p['userRatingCount'] ?? 0)) / $totalCount
                : null;

            $reviews = $places->flatMap(function ($p) {
                return collect($p['reviews'] ?? [])->map(fn ($r) => [
                    'rating' => (int) ($r['rating'] ?? 0),
                    'text' => $r['text']['text'] ?? ($r['originalText']['text'] ?? ''),
                    'author' => $r['authorAttribution']['displayName'] ?? 'Pengguna Google',
                    'author_url' => $r['authorAttribution']['uri'] ?? null,
                    'when' => $r['relativePublishTimeDescription'] ?? null,
                    'branch' => $p['displayName']['text'] ?? '',
                    'maps_url' => $p['googleMapsUri'] ?? null,
                ]);
            })
                ->filter(fn ($r) => trim($r['text']) !== '' && $r['rating'] >= config('laundry.google_reviews_min_rating'))
                ->values()
                ->all();

            return [
                'average' => $average ? round($average, 1) : null,
                'count' => $totalCount,
                'branches' => $places->count(),
                'reviews' => $reviews,
            ];
        } catch (\Throwable $e) {
            Log::warning('Google Places error: ' . $e->getMessage());

            return null;
        }
    }
}
