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
        return $this->findVideoMeta($query)['url'] ?? null;
    }

    /**
     * Same vetting as findVideo, plus the real video duration so callers can
     * label the lesson accurately instead of trusting the AI's guess.
     *
     * @return array{url: string, duration_minutes: int}|null
     */
    public function findVideoMeta(string $query): ?array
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
                    // 4–20 minutes only — Shorts (≤3min) and movie-length
                    // uploads can't pass as lesson material.
                    'videoDuration' => 'medium',
                    'safeSearch' => 'strict',
                    'relevanceLanguage' => 'en',
                    'maxResults' => 5,
                    'q' => $query,
                ])->json('items', []))
                ->pluck('id.videoId')->filter()->values();
        } catch (\Throwable) {
            return null;
        }

        $hit = $this->firstPlayable($ids->all(), $key);

        return $hit ? [
            'url' => "https://www.youtube.com/watch?v={$hit['id']}",
            'duration_minutes' => $hit['minutes'],
        ] : null;
    }

    /**
     * Pick the first search hit (relevance order) that actually checks out:
     * flagged embeddable, not region-blocked in PH/US, and at least 4
     * minutes — Shorts (≤3min) and clip spam can't pass as lesson material.
     */
    private function firstPlayable(array $ids, string $key): ?array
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

        foreach ($ids as $id) {
            $v = $videos->get($id);
            if (! $v || ! ($v['status']['embeddable'] ?? false)) {
                continue;
            }

            $blocked = $v['contentDetails']['regionRestriction']['blocked'] ?? [];
            if (array_intersect(['PH', 'US'], $blocked)) {
                continue;
            }

            $seconds = $this->seconds($v['contentDetails']['duration'] ?? 'PT0S');
            if ($seconds >= 240) {
                return ['id' => $id, 'minutes' => max(1, (int) round($seconds / 60))];
            }
        }

        return null;
    }

    private function seconds(string $iso): int
    {
        preg_match('/PT(?:(\d+)H)?(?:(\d+)M)?(?:(\d+)S)?/', $iso, $m);

        return (int) ($m[1] ?? 0) * 3600 + (int) ($m[2] ?? 0) * 60 + (int) ($m[3] ?? 0);
    }
}
