<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class PortegoTicketingService
{
    private const TOKEN_CACHE_KEY = 'portego_api_access_token_v1';

    private const TICKETS_CACHE_KEY = 'portego_api_tickets_v1';

    /**
     * Ambil daftar tiket dari BLiP Ticketing System (Portego) secara READ-ONLY (GET saja).
     * Tidak pernah melakukan create/update/take tiket pada sistem Portego.
     *
     * @return array{
     *     tickets: array<int, array<string, mixed>>,
     *     synced_at: string|null,
     *     error: string|null,
     *     configured: bool
     * }
     */
    public function fetchTickets(bool $forceRefresh = false, int $limit = 100): array
    {
        $baseUrl = rtrim((string) config('services.portego.base_url', 'https://portego.blip.co.id'), '/');
        $email = (string) config('services.portego.email', '');
        $password = (string) config('services.portego.password', '');

        if ($email === '' || $password === '') {
            return [
                'tickets' => [],
                'synced_at' => null,
                'error' => 'Kredensial Portego (PORTEGO_EMAIL / PORTEGO_PASSWORD) belum dikonfigurasi di .env.',
                'configured' => false,
            ];
        }

        if ($forceRefresh) {
            Cache::forget(self::TICKETS_CACHE_KEY);
        }

        $cached = Cache::get(self::TICKETS_CACHE_KEY);
        if (is_array($cached) && isset($cached['tickets'])) {
            return $cached;
        }

        try {
            $token = $this->getAccessToken($baseUrl, $email, $password, false);
            if (! $token) {
                return [
                    'tickets' => [],
                    'synced_at' => null,
                    'error' => 'Gagal autentikasi ke BLiP Ticketing System (Portego). Periksa PORTEGO_EMAIL & PORTEGO_PASSWORD.',
                    'configured' => true,
                ];
            }

            $response = $this->httpClient()
                ->withToken($token)
                ->get("{$baseUrl}/api/tickets", [
                    'limit' => $limit,
                    'page' => 1,
                ]);

            // Jika token expired (401), login ulang sekali lalu GET ulang
            if ($response->status() === 401) {
                Cache::forget(self::TOKEN_CACHE_KEY);
                $token = $this->getAccessToken($baseUrl, $email, $password, true);
                if ($token) {
                    $response = $this->httpClient()
                        ->withToken($token)
                        ->get("{$baseUrl}/api/tickets", [
                            'limit' => $limit,
                            'page' => 1,
                        ]);
                }
            }

            if (! $response->successful()) {
                return [
                    'tickets' => [],
                    'synced_at' => null,
                    'error' => "Gagal mengambil data tiket dari Portego (HTTP {$response->status()}).",
                    'configured' => true,
                ];
            }

            $payload = $response->json();
            $rawList = is_array($payload['data'] ?? null) ? $payload['data'] : [];

            $tickets = array_values(array_map(
                fn (array $item): array => $this->normalizeTicket($item, $baseUrl),
                array_filter($rawList, fn ($item) => is_array($item)),
            ));

            $result = [
                'tickets' => $tickets,
                'synced_at' => now()->format('Y-m-d H:i:s'),
                'error' => null,
                'configured' => true,
            ];

            Cache::put(self::TICKETS_CACHE_KEY, $result, now()->addMinutes(2));

            return $result;
        } catch (Throwable $e) {
            Log::warning('PortegoTicketingService::fetchTickets failed', [
                'message' => $e->getMessage(),
            ]);

            return [
                'tickets' => [],
                'synced_at' => null,
                'error' => 'Tidak dapat terhubung ke BLiP Ticketing System (Portego): '.$e->getMessage(),
                'configured' => true,
            ];
        }
    }

    private function getAccessToken(string $baseUrl, string $email, string $password, bool $forceLogin): ?string
    {
        if (! $forceLogin) {
            $cached = Cache::get(self::TOKEN_CACHE_KEY);
            if (is_string($cached) && $cached !== '') {
                return $cached;
            }
        }

        $res = $this->httpClient()->post("{$baseUrl}/api/auth/login", [
            'email' => $email,
            'password' => $password,
        ]);

        if (! $res->successful()) {
            return null;
        }

        $json = $res->json();
        $token = $json['data']['accessToken']
            ?? $json['accessToken']
            ?? $json['token']
            ?? $json['data']['token']
            ?? null;

        if (is_string($token) && $token !== '') {
            Cache::put(self::TOKEN_CACHE_KEY, $token, now()->addMinutes(45));

            return $token;
        }

        return null;
    }

    private function httpClient(): PendingRequest
    {
        $client = Http::timeout(15)->acceptJson();

        // Pada environment Windows lokal (tanpa CA bundle), izinkan fallback jika PORTEGO_VERIFY_SSL=false atau PHP_OS_FAMILY=Windows
        $verifySsl = filter_var(config('services.portego.verify_ssl', true), FILTER_VALIDATE_BOOLEAN);
        if (! $verifySsl || PHP_OS_FAMILY === 'Windows') {
            $client = $client->withoutVerifying();
        }

        return $client;
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    private function normalizeTicket(array $item, string $baseUrl): array
    {
        $id = (string) ($item['id'] ?? '');
        $type = is_array($item['type'] ?? null) ? $item['type'] : [];
        $status = is_array($item['status'] ?? null) ? $item['status'] : [];
        $priority = is_array($item['priority'] ?? null) ? $item['priority'] : [];
        $assignee = is_array($item['currentAssignee'] ?? null) ? $item['currentAssignee'] : [];
        $division = is_array($item['currentDivision'] ?? null) ? $item['currentDivision'] : [];
        $area = is_array($item['area'] ?? null) ? $item['area'] : [];
        $createdBy = is_array($item['createdBy'] ?? null) ? $item['createdBy'] : [];

        return [
            'portego_ticket_id' => $id,
            'ticket_number' => (string) ($item['ticketNumber'] ?? '-'),
            'subject' => (string) ($item['subject'] ?? '-'),
            'description' => (string) ($item['description'] ?? ''),
            'customer_name' => (string) ($item['customerName'] ?? '-'),
            'customer_phone' => isset($item['customerPhone']) ? (string) $item['customerPhone'] : null,
            'customer_contact' => isset($item['customerContact']) ? (string) $item['customerContact'] : null,
            'sid' => isset($item['sid']) ? (string) $item['sid'] : null,
            'service_type' => isset($item['serviceType']) ? (string) $item['serviceType'] : null,
            'type_prefix' => (string) ($type['prefix'] ?? ''),
            'type_name' => (string) ($type['name'] ?? 'Umum'),
            'type_color' => (string) ($type['color'] ?? '#64748b'),
            'status_name' => (string) ($status['name'] ?? 'Open'),
            'status_color' => (string) ($status['color'] ?? '#3b82f6'),
            'priority_name' => isset($priority['name']) ? (string) $priority['name'] : null,
            'priority_color' => isset($priority['color']) ? (string) $priority['color'] : null,
            'assignee_name' => isset($assignee['fullName']) ? (string) $assignee['fullName'] : null,
            'assignee_email' => isset($assignee['email']) ? strtolower((string) $assignee['email']) : null,
            'division_name' => isset($division['name']) ? (string) $division['name'] : null,
            'division_code' => isset($division['code']) ? (string) $division['code'] : null,
            'area_name' => isset($area['name']) ? (string) $area['name'] : null,
            'created_by_name' => isset($createdBy['fullName']) ? (string) $createdBy['fullName'] : null,
            'created_at' => $item['createdAt'] ?? null,
            'updated_at' => $item['updatedAt'] ?? null,
            'taken_at' => $item['takenAt'] ?? null,
            'resolved_at' => $item['resolvedAt'] ?? null,
            'closed_at' => $item['closedAt'] ?? null,
            'portego_scheduled_date' => $item['scheduledDate'] ?? null,
            'portego_scheduled_time' => $item['scheduledTime'] ?? null,
            'is_pending' => (bool) ($item['isPending'] ?? false),
            'pending_reason' => isset($item['pendingReason']) ? (string) $item['pendingReason'] : null,
            'portego_url' => $id !== '' ? "{$baseUrl}/tickets/{$id}" : "{$baseUrl}/tickets",
        ];
    }
}
