<?php

namespace App\Services\Trello;

use Illuminate\Support\Facades\Http;
use Throwable;

class TrelloAttachmentFetcher
{
    /**
     * Download a Trello attachment when credentials exist.
     * The returned error never includes the API token.
     *
     * @return array{status: string, source_url: string, tmp?: string, mime?: string, size?: int, error?: string}
     */
    public function fetch(string $url): array
    {
        $safe = $this->withoutQuery($url);
        $key = (string) config('tracker.trello.key');
        $token = (string) config('tracker.trello.token');

        if ($key === '' || $token === '') {
            return [
                'status' => 'unavailable',
                'source_url' => $safe,
                'error' => 'Trello attachment URLs are not public. Set TRELLO_API_KEY and TRELLO_TOKEN to download this file. The source URL was kept.',
            ];
        }

        $path = parse_url($url, PHP_URL_PATH);
        if (! is_string($path) || $path === '' || $path === '/') {
            return [
                'status' => 'failed',
                'source_url' => $safe,
                'error' => 'Attachment URL has no download path.',
            ];
        }

        // The /download route ignores key and token query parameters.
        // It accepts them only in an OAuth Authorization header, then redirects to storage.
        $tmp = tempnam(sys_get_temp_dir(), 'trello');

        try {
            $response = Http::timeout(45)
                ->withOptions(['sink' => $tmp, 'http_errors' => false])
                ->withHeaders([
                    'Authorization' => 'OAuth oauth_consumer_key="'.$key.'", oauth_token="'.$token.'"',
                ])
                ->get('https://api.trello.com'.$path);
        } catch (Throwable $e) {
            @unlink($tmp);

            return [
                'status' => 'failed',
                'source_url' => $safe,
                'error' => 'Download failed: '.$this->redact($e->getMessage(), $key, $token),
            ];
        }

        if (! $response->successful()) {
            @unlink($tmp);
            $status = in_array($response->status(), [401, 403], true) ? 'unavailable' : 'failed';

            return [
                'status' => $status,
                'source_url' => $safe,
                'error' => 'Trello returned HTTP '.$response->status().' for this attachment. The source URL was kept.',
            ];
        }

        return [
            'status' => 'downloaded',
            'source_url' => $safe,
            'tmp' => $tmp,
            'mime' => mime_content_type($tmp) ?: 'application/octet-stream',
            'size' => filesize($tmp) ?: 0,
        ];
    }

    public function withoutQuery(string $url): string
    {
        $parts = parse_url($url);
        if (! is_array($parts) || empty($parts['host'])) {
            return $url;
        }

        $scheme = $parts['scheme'] ?? 'https';
        $path = $parts['path'] ?? '';

        return $scheme.'://'.$parts['host'].$path;
    }

    private function redact(string $message, string $key, string $token): string
    {
        if ($token !== '') {
            $message = str_replace($token, '[redacted]', $message);
        }
        if ($key !== '') {
            $message = str_replace($key, '[redacted]', $message);
        }

        return $message;
    }
}
