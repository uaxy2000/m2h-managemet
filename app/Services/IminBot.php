<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * IMIN's B2B chat bot (an n8n chat webhook behind basic auth). Each call is a fresh chat session
 * with one question. The bot is an LLM agent: ask it for JSON and validate what comes back.
 * Only consultant names, program names and dates are ever sent — never anything about a lead.
 */
class IminBot
{
    public function configured(): bool
    {
        $c = (array) config('services.imin_bot');

        return !empty($c['url']) && !empty($c['user']) && !empty($c['password']);
    }

    /**
     * Asks one question and returns the reply text.
     * Throws IminBotException (a RuntimeException) with a short, address-free message on any failure.
     */
    public function ask(string $question, int $timeoutSeconds = 14): string
    {
        if (!$this->configured()) {
            throw new IminBotException('IMIN bot is not configured', IminBotException::NOT_CONFIGURED);
        }
        $c = (array) config('services.imin_bot');

        try {
            // A fresh, closed-after connection per question, and the host resolved here and handed to cURL:
            // on Windows cURL's own resolver thread could stall a later call past every timeout when an
            // antivirus sat on its loopback wake-up socket (seen 2026-11-30). OS lookups are cached and fast.
            $curl = [CURLOPT_FORBID_REUSE => true, CURLOPT_FRESH_CONNECT => true];
            $host = parse_url($c['url'], PHP_URL_HOST);
            $port = parse_url($c['url'], PHP_URL_PORT) ?: (str_starts_with($c['url'], 'http://') ? 80 : 443);
            $ips  = $host ? @gethostbynamel($host) : false;
            if ($ips) {
                $curl[CURLOPT_RESOLVE] = [$host . ':' . $port . ':' . implode(',', array_slice($ips, 0, 4))];
            }

            $response = Http::withBasicAuth($c['user'], $c['password'])
                ->withHeaders(array_filter(['X-Instance-Id' => $c['instance_id'] ?? null, 'Connection' => 'close']))
                ->withOptions([
                    'verify' => ($c['ca_bundle'] ?? null) ?: true,
                    'curl'   => $curl,
                ])
                ->acceptJson()
                ->connectTimeout(5)
                ->timeout($timeoutSeconds)
                ->post($c['url'], [
                    'action'    => 'sendMessage',
                    'sessionId' => (string) Str::uuid(),
                    'chatInput' => $question,
                ]);
        } catch (\Throwable $e) {
            $msg = $e->getMessage();
            throw match (true) {
                str_contains($msg, 'cURL error 28') => new IminBotException('Bot did not answer in time', IminBotException::TIMEOUT),
                str_contains($msg, 'cURL error 60'),
                str_contains($msg, 'SSL certificate') => new IminBotException('Bot certificate could not be verified', IminBotException::UNREACHABLE),
                default => new IminBotException('Bot could not be reached', IminBotException::UNREACHABLE),
            };
        }

        if ($response->status() === 401 || $response->status() === 403) {
            throw new IminBotException('Bot refused the login (HTTP ' . $response->status() . ')', IminBotException::REFUSED);
        }
        if (!$response->successful()) {
            throw new IminBotException('Bot answered HTTP ' . $response->status(), IminBotException::BOT_ERROR);
        }

        $output = $response->json('output');
        if (!is_string($output) || trim($output) === '') {
            throw new IminBotException('Bot gave an empty answer', IminBotException::BOT_ERROR);
        }

        return $output;
    }

    /** The JSON object in a reply — bare, in ``` fences, or wrapped in a sentence. Null when there is none. */
    public static function extractJson(string $text): ?array
    {
        $text = trim($text);

        $candidates = [$text];
        if (preg_match('/```(?:json)?\s*(\{.*\})\s*```/s', $text, $m)) {
            $candidates[] = $m[1];
        }
        $start = strpos($text, '{');
        $end   = strrpos($text, '}');
        if ($start !== false && $end !== false && $end > $start) {
            $candidates[] = substr($text, $start, $end - $start + 1);
        }

        foreach ($candidates as $candidate) {
            $decoded = json_decode($candidate, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }

        return null;
    }
}
