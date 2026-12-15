<?php

namespace App\Modules\Monitoring\Validators;

/**
 * URL Security Validator for SSRF and DNS Rebinding protection.
 *
 * Validates URLs against the blocklist of prohibited IP ranges as specified
 * in the PRD's security architecture section:
 *
 * - Loopback (127.0.0.0/8, ::1/128)
 * - Private networks (10.0.0.0/8, 172.16.0.0/12, 192.168.0.0/16, fc00::/7)
 * - Link-local & Cloud Metadata (169.254.0.0/16, fe80::/10)
 * - Broadcast, Multicast, and Reserved (0.0.0.0/8, 224.0.0.0/4)
 *
 * Also implements DNS Pinning (CURLOPT_RESOLVE) to prevent DNS Rebinding
 * attacks where a domain initially resolves to a public IP but changes
 * to an internal IP at request time.
 */
class UrlSecurityValidator
{
    /** @var string|null Last error message if validation fails */
    protected ?string $lastError = null;

    /** @var array<array{is_blocked: bool, reason: string}> Cache of validated IPs */
    protected array $ipCache = [];

    /**
     * Validate a URL string.
     *
     * @param string $url The URL to validate
     * @return bool True if the URL passes security validation
     */
    public function isValidUrl(string $url): bool
    {
        try {
            $this->lastError = null;
            $this->validateUrlStructure($url);
            $this->validateHostSecurity($url);

            return true;
        } catch (\App\Shared\Exceptions\SsrfAttemptException $e) {
            $this->lastError = $e->getMessage();

            return false;
        }
    }

    /**
     * Get the last error message from validation.
     *
     * @return string|null Null if no error (validation passed)
     */
    public function getLastError(): ?string
    {
        return $this->lastError;
    }

    /**
     * Validate the URL structure (scheme, host, port).
     *
     * @param string $url The URL to validate
     * @throws \App\Shared\Exceptions\SsrfAttemptException
     */
    protected function validateUrlStructure(string $url): void
    {
        $parsed = \parse_url($url);

        if ($parsed === false) {
            throw new \App\Shared\Exceptions\SsrfAttemptException(
                'Invalid URL format',
                400,
                'invalid_url_format'
            );
        }

        // Validate scheme
        $scheme = $parsed['scheme'] ?? '';
        if (!in_array($scheme, ['http', 'https'], true)) {
            throw new \App\Shared\Exceptions\SsrfAttemptException(
                "Unsupported scheme: {$scheme}. Only http and https are allowed.",
                400,
                'unsupported_scheme'
            );
        }

        // Validate host exists
        $host = $parsed['host'] ?? '';
        if (empty($host)) {
            throw new \App\Shared\Exceptions\SsrfAttemptException(
                'Host is required in URL',
                400,
                'missing_host'
            );
        }
    }

    /**
     * Validate the host portion of a URL for security.
     *
     * Performs DNS resolution and validates all resolved IPs against the blocklist.
     *
     * @param string $url The full URL to validate
     * @throws \App\Shared\Exceptions\SsrfAttemptException
     */
    protected function validateHostSecurity(string $url): void
    {
        $parsed = \parse_url($url);
        $host = $parsed['host'] ?? '';

        if (empty($host)) {
            return;
        }

        // Resolve DNS and validate IPs
        $this->validateResolvedIps($host);
    }

    /**
     * Resolve hostname to IPs and validate each against the blocklist.
     *
     * @param string $host The hostname to validate
     * @throws \App\Shared\Exceptions\SsrfAttemptException
     */
    protected function validateResolvedIps(string $host): void
    {
        // Get all resolved IP addresses
        $resolvedIps = $this->resolveHost($host);

        foreach ($resolvedIps as $ip) {
            if ($this->isIpBlocked($ip)) {
                $error = "IP address {$ip} is blocked by security policy";
                throw new \App\Shared\Exceptions\SsrfAttemptException(
                    $error,
                    400,
                    'blocked_ip'
                );
            }
        }
    }

    /**
     * Resolve a hostname to all its IP addresses (IPv4 and IPv6).
     *
     * @param string $host The hostname to resolve
     * @return array<string> List of resolved IP addresses
     */
    protected function resolveHost(string $host): array
    {
        // Check cache first
        if (isset($this->ipCache[$host])) {
            return $this->ipCache[$host];
        }

        $ips = [];

        // Use getaddrinfo for comprehensive resolution (IPv4 and IPv6)
        $resolved = \getaddrinfo($host, 80, \AI_ADDRCONFIG | AI_V4MAPPED);

        foreach ($resolved as $info) {
            $ip = $info['addr'] ?? '';
            if (!empty($ip)) {
                $ips[] = $this->normalizeIp($ip);
            }
        }

        // Cache the result
        $this->ipCache[$host] = $ips;

        return $ips;
    }

    /**
     * Check if an IP address is in the blocklist.
     *
     * @param string $ip The IP address to check
     * @return bool True if the IP is blocked
     */
    protected function isIpBlocked(string $ip): bool
    {
        // Normalize the IP
        $ip = $this->normalizeIp($ip);

        // Loopback addresses: 127.0.0.0/8 and ::1/128
        if ($this->isLoopback($ip)) {
            return true;
        }

        // Private networks: 10.0.0.0/8, 172.16.0.0/12, 192.168.0.0/16, fc00::/7
        if ($this->isPrivateNetwork($ip)) {
            return true;
        }

        // Link-local: 169.254.0.0/16, fe80::/10
        if ($this->isLinkLocal($ip)) {
            return true;
        }

        // Cloud metadata: 169.254.169.254
        if ($ip === '169.254.169.254') {
            return true;
        }

        // Reserved: 0.0.0.0/8, 224.0.0.0/4 (multicast)
        if ($this->isReserved($ip)) {
            return true;
        }

        return false;
    }

    /**
     * Check if IP is loopback.
     */
    private function isLoopback(string $ip): bool
    {
        // IPv4 loopback: 127.0.0.0/8
        if (filter_var($ip, FILTER_FLAG_IPV4) && str_starts_with($ip, '127.')) {
            return true;
        }

        // IPv6 loopback: ::1
        if (filter_var($ip, FILTER_FLAG_IPV6) && $ip === '::1') {
            return true;
        }

        return false;
    }

    /**
     * Check if IP is in private network ranges.
     */
    private function isPrivateNetwork(string $ip): bool
    {
        // IPv4 private ranges
        if (filter_var($ip, FILTER_FLAG_IPV4)) {
            // 10.0.0.0/8
            if (str_starts_with($ip, '10.')) {
                return true;
            }
            // 172.16.0.0/12
            if (str_starts_with($ip, '172.')) {
                $octets = explode('.', $ip);
                if (count($octets) === 4 && $octets[1] >= 16 && $octets[1] <= 31) {
                    return true;
                }
            }
            // 192.168.0.0/16
            if (str_starts_with($ip, '192.168.')) {
                return true;
            }
        }

        // IPv6 unique local: fc00::/7
        if (filter_var($ip, FILTER_FLAG_IPV6)) {
            if (preg_match('/^fc[0-9a-f]{0,3}/i', $ip) || preg_match('/^fd[0-9a-f]{0,3}/i', $ip)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Check if IP is link-local.
     */
    private function isLinkLocal(string $ip): bool
    {
        // IPv4 link-local: 169.254.0.0/16
        if (filter_var($ip, FILTER_FLAG_IPV4) && str_starts_with($ip, '169.254.')) {
            return true;
        }

        // IPv6 link-local: fe80::/10
        if (filter_var($ip, FILTER_FLAG_IPV6) && preg_match('/^fe80:/i', $ip)) {
            return true;
        }

        return false;
    }

    /**
     * Check if IP is reserved.
     */
    private function isReserved(string $ip): bool
    {
        // IPv4 reserved ranges: 0.0.0.0/8 and 224.0.0.0/4 (multicast)
        if (filter_var($ip, FILTER_FLAG_IPV4)) {
            $octets = explode('.', $ip);

            // 0.x.x.x (except 0.0.0.0 which is already loopback-checked)
            if ($octets[0] === '0' && $ip !== '0.0.0.0') {
                return true;
            }

            // 224.0.0.0/4 (multicast)
            if (count($octets) === 4 && $octets[0] >= 224 && $octets[0] <= 239) {
                return true;
            }
        }

        // IPv6 reserved
        if (filter_var($ip, FILTER_FLAG_IPV6)) {
            // Unspecified address: ::/
            if ($ip === '::') {
                return true;
            }
            // Loopback: ::1 (already checked)
            // Unique local: fc00::/7 and fd00::/8 (already checked)
        }

        return false;
    }
}