<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class XiboClient
{
    public function request(): PendingRequest
    {
        return Http::baseUrl(rtrim((string) config('services.xibo.base_url'), '/').'/api')
            ->withToken($this->token())
            ->timeout((int) config('services.xibo.timeout', 30))
            ->acceptJson();
    }

    public function forgetToken(): void
    {
        Cache::forget('xibo.api_token');
    }

    public function send(string $method, string $path, array $data = []): array
    {
        $response = $this->request()->withOptions(['http_errors' => false])->{$method}(ltrim($path, '/'), $data);
        if ($response->status() === 401) {
            $this->forgetToken();
            $response = $this->request()->withOptions(['http_errors' => false])->{$method}(ltrim($path, '/'), $data);
        }
        if (! $response->successful()) {
            throw new RuntimeException('Xibo API request failed ('.$response->status().'): '.$response->body());
        }

        return $response->json() ?? [];
    }

    public function upload(string $path, string $filename, string $name): array
    {
        $response = $this->uploadRequest($path, $filename, $name);
        if ($response->status() === 401) {
            $this->forgetToken();
            $response = $this->uploadRequest($path, $filename, $name);
        }
        if (! $response->successful()) {
            throw new RuntimeException('Xibo media upload failed ('.$response->status().'): '.$response->body());
        }

        return $response->json() ?? [];
    }

    private function uploadRequest(string $path, string $filename, string $name): Response
    {
        return Http::baseUrl(rtrim((string) config('services.xibo.base_url'), '/').'/api')
            ->withToken($this->token())
            ->timeout((int) config('services.xibo.timeout', 30))
            ->attach('files', file_get_contents($path), $filename)
            ->post('/library', ['name' => $name]);
    }

    private function token(): string
    {
        return Cache::remember('xibo.api_token', now()->addMinutes(55), function (): string {
            $response = Http::asForm()->timeout((int) config('services.xibo.timeout', 30))
                ->post(rtrim((string) config('services.xibo.base_url'), '/').'/api/authorize/access_token', [
                    'grant_type' => 'client_credentials',
                    'client_id' => config('services.xibo.client_id'),
                    'client_secret' => config('services.xibo.client_secret'),
                ]);
            if (! $response->successful() || ! is_string($response->json('access_token'))) {
                throw new RuntimeException('Xibo OAuth token request failed: '.$response->status());
            }

            return $response->json('access_token');
        });
    }
}
