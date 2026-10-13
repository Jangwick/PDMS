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
            $id = Http::timeout(10)
                ->get('https://www.googleapis.com/youtube/v3/search', [
                    'key' => $key,
                    'part' => 'snippet',
                    'type' => 'video',
                    'videoEmbeddable' => 'true',
                    'safeSearch' => 'strict',
                    'relevanceLanguage' => 'en',
                    'maxResults' => 1,
                    'q' => $query,
                ])->json('items.0.id.videoId');
        } catch (\Throwable) {
            return null;
        }

        return is_string($id) && $id !== '' ? "https://www.youtube.com/watch?v={$id}" : null;
    }
}
