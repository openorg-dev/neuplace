<?php

namespace App\Support;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * SSRF protection for outbound fetches of user-influenced URLs.
 *
 * Prefer {@see safeGet()} at any call site that performs the request: it
 * validates every hop, pins the connection to the validated IP (defeating DNS
 * rebinding) and never follows a redirect without re-validating it. Calling
 * {@see validateUrl()} and then fetching the same URL with a normal HTTP client
 * is unsafe — a second DNS lookup can resolve to an internal address, and a
 * redirect can point at one.
 */
class SsrfGuard
{
    /** Ranges filter_var's NO_PRIV_RANGE|NO_RES_RANGE does not reliably cover (IPv4). */
    private static array $extraBlockedV4 = [
        '100.64.0.0/10', // CGNAT / shared address space (RFC 6598)
    ];

    private static array $allowedSchemes = ['http', 'https'];

    private static array $allowedPorts = [80, 443];

    /**
     * Backwards-compatible boolean check. Only tells you the URL's current
     * resolution is safe; it does NOT make a later fetch safe. New call sites
     * should use {@see safeGet()} instead.
     */
    public static function validateUrl(string $url): bool
    {
        return self::validateAndResolve($url) !== null;
    }

    /**
     * Validate a URL against SSRF and return the connection target to pin.
     *
     * @return array{scheme:string,host:string,port:int,ip:string}|null
     */
    public static function validateAndResolve(string $url): ?array
    {
        $parsed = parse_url($url);
        if ($parsed === false || ! isset($parsed['host'])) {
            return null;
        }

        $scheme = strtolower($parsed['scheme'] ?? '');
        if (! in_array($scheme, self::$allowedSchemes, true)) {
            Log::warning('[SECURITY][SSRF] blocked scheme', ['url' => $url, 'scheme' => $scheme]);

            return null;
        }

        $host = $parsed['host'];
        $port = (int) ($parsed['port'] ?? ($scheme === 'https' ? 443 : 80));
        if (! in_array($port, self::$allowedPorts, true)) {
            Log::warning('[SECURITY][SSRF] blocked port', ['url' => $url, 'port' => $port]);

            return null;
        }

        // Host given as an IP literal (incl. bracketed IPv6): validate directly.
        $literal = trim($host, '[]');
        if (filter_var($literal, FILTER_VALIDATE_IP) !== false) {
            if (! self::isPublicIp($literal)) {
                Log::warning('[SECURITY][SSRF] blocked IP literal', ['url' => $url, 'ip' => $literal]);

                return null;
            }

            return ['scheme' => $scheme, 'host' => $host, 'port' => $port, 'ip' => $literal];
        }

        // Resolve A and AAAA. Every resolved address must be public; if any is
        // internal we refuse (defends dual-stack and multi-record tricks).
        $records = @dns_get_record($host, DNS_A | DNS_AAAA);
        $ips = [];
        if ($records === false || empty($records)) {
            $v4 = gethostbyname($host);
            if ($v4 === $host) {
                Log::warning('[SECURITY][SSRF] unresolvable host', ['url' => $url]);

                return null;
            }
            $ips[] = $v4;
        } else {
            foreach ($records as $record) {
                $ip = $record['ip'] ?? $record['ipv6'] ?? null;
                if ($ip) {
                    $ips[] = $ip;
                }
            }
        }

        if (empty($ips)) {
            Log::warning('[SECURITY][SSRF] no usable IP', ['url' => $url]);

            return null;
        }

        foreach ($ips as $ip) {
            if (! self::isPublicIp($ip)) {
                Log::warning('[SECURITY][SSRF] blocked private/reserved IP', ['url' => $url, 'ip' => $ip]);

                return null;
            }
        }

        // Prefer an IPv4 address to pin; fall back to IPv6.
        $pinIp = $ips[0];
        foreach ($ips as $ip) {
            if (! str_contains($ip, ':')) {
                $pinIp = $ip;
                break;
            }
        }

        return ['scheme' => $scheme, 'host' => $host, 'port' => $port, 'ip' => $pinIp];
    }

    /**
     * Fetch a user-influenced URL safely: validate + IP-pin every hop, and
     * re-validate each redirect target instead of letting the HTTP client
     * follow it blindly. Returns null if the URL (or any hop) is blocked or the
     * redirect limit is exceeded.
     */
    public static function safeGet(
        string $url,
        int $timeout = 15,
        array $headers = [],
        int $maxRedirects = 3,
    ): ?Response {
        $current = $url;

        for ($hop = 0; $hop <= $maxRedirects; $hop++) {
            $target = self::validateAndResolve($current);
            if ($target === null) {
                return null;
            }

            $resolveIp = str_contains($target['ip'], ':') ? "[{$target['ip']}]" : $target['ip'];

            $response = Http::timeout($timeout)
                ->withoutRedirecting()
                ->withOptions([
                    'curl' => [
                        CURLOPT_RESOLVE => ["{$target['host']}:{$target['port']}:{$resolveIp}"],
                    ],
                ])
                ->withHeaders($headers)
                ->get($current);

            if (! $response->redirect()) {
                return $response;
            }

            $location = $response->header('Location');
            if (! $location) {
                return $response;
            }
            $current = self::resolveLocation($location, $current);
        }

        Log::warning('[SECURITY][SSRF] too many redirects', ['url' => $url]);

        return null;
    }

    private static function isPublicIp(string $ip): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return false;
        }
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
            foreach (self::$extraBlockedV4 as $range) {
                if (self::ipv4InRange($ip, $range)) {
                    return false;
                }
            }
        }

        return true;
    }

    private static function ipv4InRange(string $ip, string $range): bool
    {
        [$subnet, $bits] = explode('/', $range, 2);
        $ipLong = ip2long($ip);
        $subnetLong = ip2long($subnet);
        if ($ipLong === false || $subnetLong === false) {
            return false;
        }
        $mask = -1 << (32 - (int) $bits);

        return ($ipLong & $mask) === ($subnetLong & $mask);
    }

    /** Resolve a possibly-relative redirect Location against the current URL. */
    private static function resolveLocation(string $location, string $base): string
    {
        if (parse_url($location, PHP_URL_HOST)) {
            return $location;
        }
        $b = parse_url($base);
        $scheme = $b['scheme'] ?? 'https';
        $host = $b['host'] ?? '';
        $port = isset($b['port']) ? ":{$b['port']}" : '';
        if (str_starts_with($location, '/')) {
            return "{$scheme}://{$host}{$port}{$location}";
        }
        $path = $b['path'] ?? '/';
        $dir = substr($path, 0, strrpos($path, '/') + 1);

        return "{$scheme}://{$host}{$port}{$dir}{$location}";
    }
}
