<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

/**
 * Finds the best-matching YouTube video for a lesson topic via the Data API.
 * Only embeddable, strict-safe results qualify; a missing key or any API
 * failure returns null so the caller falls back (or skips the video).
 */
class YouTubeSearchService
{
    public function findVideo(string $query): ?string
    {
        $key = config('services.youtube.key');
        if (! $key) {
            return null;
        }

        try {
            $ids = collect(Http::timeout(10)
                ->get('https://www.googleapis.com/youtube/v3/search', [
                    'key' => $key,
                    'part' => 'snippet',
                    'type' => 'video',
                    'videoEmbeddable' => 'true',
                    'videoSyndicated' => 'true',
                    'safeSearch' => 'strict',
                    'relevanceLanguage' => 'en',
                    'maxResults' => 5,
                    'q' => $query,
                ])->json('items', []))
                ->pluck('id.videoId')->filter()->values();
        } catch (\Throwable) {
            return null;
        }

        $id = $this->firstPlayable($ids->all(), $key);

        return $id ? "https://www.youtube.com/watch?v={$id}" : null;
    }

    /**
     * Pick the first search hit (relevance order) that actually checks out:
     * flagged embeddable, not region-blocked in PH/US, and not a seconds-long
     * clip — 45s+ keeps Shorts and spam results out of lessons.
     */
    private function firstPlayable(array $ids, string $key): ?string
    {
        if ($ids === []) {
            return null;
        }

        try {
            $videos = collect(Http::timeout(10)
                ->get('https://www.googleapis.com/youtube/v3/videos', [
                    'key' => $key,
                    'part' => 'status,contentDetails',
                    'id' => implode(',', $ids),
                ])->json('items', []))->keyBy('id');
        } catch (\Throwable) {
            return null;
        }

        return collect($ids)->first(function ($id) use ($videos) {
            $v = $videos->get($id);
            if (! $v || ! ($v['status']['embeddable'] ?? false)) {
                return false;
            }

            $blocked = $v['contentDetails']['regionRestriction']['blocked'] ?? [];
            if (array_intersect(['PH', 'US'], $blocked)) {
                return false;
            }

            return $this->seconds($v['contentDetails']['duration'] ?? 'PT0S') >= 45;
        });
    }

    private function seconds(string $iso): int
    {
        preg_match('/PT(?:(\d+)H)?(?:(\d+)M)?(?:(\d+)S)?/', $iso, $m);

        return (int) ($m[1] ?? 0) * 3600 + (int) ($m[2] ?? 0) * 60 + (int) ($m[3] ?? 0);
    }
}
