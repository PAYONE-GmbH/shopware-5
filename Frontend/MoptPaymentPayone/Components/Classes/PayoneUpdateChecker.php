<?php

/**
 * Checks whether a newer release of the PAYONE plugin is available on GitHub.
 *
 * The result of the remote lookup is cached in the Shopware cache, so the backend
 * only contacts GitHub once per day (or once every few hours if the lookup failed).
 */
class Mopt_PayoneUpdateChecker
{
    const GITHUB_REPOSITORY = 'PAYONE-GmbH/shopware-5';
    const CACHE_ID = 'MoptPaymentPayone_latest_release';
    const CACHE_LIFETIME = 86400;
    const CACHE_LIFETIME_ON_ERROR = 21600;
    const HTTP_TIMEOUT = 3;

    /**
     * @var Zend_Cache_Core|null
     */
    private $cache;

    /**
     * @param Zend_Cache_Core|null $cache
     */
    public function __construct($cache = null)
    {
        $this->cache = $cache;
    }

    /**
     * Returns information about an available update or null if the installed
     * version is up to date (or the check could not be performed).
     *
     * @param string $installedVersion
     * @return array|null ['installed' => string, 'latest' => string, 'url' => string]
     */
    public function getAvailableUpdate($installedVersion)
    {
        $installed = self::normalizeVersion($installedVersion);
        if ($installed === null) {
            // development checkout (e.g. "%%VERSION%%") or unknown version format
            return null;
        }

        $latestRelease = $this->getLatestRelease();
        if ($latestRelease === null) {
            return null;
        }

        $latest = self::normalizeVersion($latestRelease['version']);
        if ($latest === null || version_compare($latest, $installed, '<=')) {
            return null;
        }

        return [
            'installed' => $installed,
            'latest' => $latest,
            'url' => $latestRelease['url'],
        ];
    }

    /**
     * Extracts a comparable version ("4.10.0", "3.4.6-patch1") from strings like
     * "v4.10.0" or "v4.10.0-3-g1a2b3c4" (git describe output used by the build).
     *
     * @param string $version
     * @return string|null
     */
    public static function normalizeVersion($version)
    {
        if (!is_string($version)
            || !preg_match('/^\s*v?(\d+\.\d+(?:\.\d+)?(?:-patch\d+)?)/i', $version, $matches)
        ) {
            return null;
        }

        return strtolower($matches[1]);
    }

    /**
     * @return array|null ['version' => string, 'url' => string]
     */
    private function getLatestRelease()
    {
        if ($this->cache) {
            $cached = $this->cache->load(self::CACHE_ID);
            if ($cached !== false) {
                $cached = json_decode($cached, true);
                return is_array($cached) && !empty($cached['version']) ? $cached : null;
            }
        }

        $release = $this->fetchLatestRelease();

        if ($this->cache) {
            $this->cache->save(
                json_encode($release ?: []),
                self::CACHE_ID,
                ['Shopware_Plugin'],
                $release ? self::CACHE_LIFETIME : self::CACHE_LIFETIME_ON_ERROR
            );
        }

        return $release;
    }

    /**
     * Asks GitHub for the latest published release. Falls back to the highest
     * version tag if the repository publishes no GitHub releases.
     *
     * @return array|null
     */
    private function fetchLatestRelease()
    {
        $apiBase = 'https://api.github.com/repos/' . self::GITHUB_REPOSITORY;
        $releasesUrl = 'https://github.com/' . self::GITHUB_REPOSITORY . '/releases';

        $release = $this->requestJson($apiBase . '/releases/latest');
        if (is_array($release) && !empty($release['tag_name']) && empty($release['prerelease'])) {
            return [
                'version' => (string) $release['tag_name'],
                'url' => !empty($release['html_url']) ? (string) $release['html_url'] : $releasesUrl,
            ];
        }

        $tags = $this->requestJson($apiBase . '/tags?per_page=100');
        if (!is_array($tags)) {
            return null;
        }

        $best = null;
        $bestTag = null;
        foreach ($tags as $tag) {
            if (empty($tag['name'])) {
                continue;
            }
            $version = self::normalizeVersion($tag['name']);
            if ($version !== null && ($best === null || version_compare($version, $best, '>'))) {
                $best = $version;
                $bestTag = (string) $tag['name'];
            }
        }

        if ($bestTag === null) {
            return null;
        }

        return [
            'version' => $bestTag,
            'url' => $releasesUrl . '/tag/' . rawurlencode($bestTag),
        ];
    }

    /**
     * @param string $url
     * @return mixed|null decoded JSON or null on any error
     */
    private function requestJson($url)
    {
        $headers = [
            'Accept: application/vnd.github+json',
            'User-Agent: PAYONE-Shopware5-Plugin-UpdateCheck',
        ];

        $body = null;
        try {
            if (function_exists('curl_init')) {
                $ch = curl_init($url);
                curl_setopt_array($ch, [
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_FOLLOWLOCATION => true,
                    CURLOPT_MAXREDIRS => 3,
                    CURLOPT_CONNECTTIMEOUT => self::HTTP_TIMEOUT,
                    CURLOPT_TIMEOUT => self::HTTP_TIMEOUT,
                    CURLOPT_HTTPHEADER => $headers,
                ]);
                $response = curl_exec($ch);
                $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_close($ch);
                if ($response !== false && $status === 200) {
                    $body = $response;
                }
            } elseif (ini_get('allow_url_fopen')) {
                $context = stream_context_create(['http' => [
                    'method' => 'GET',
                    'header' => implode("\r\n", $headers),
                    'timeout' => self::HTTP_TIMEOUT,
                    'ignore_errors' => false,
                ]]);
                $response = @file_get_contents($url, false, $context);
                if ($response !== false) {
                    $body = $response;
                }
            }
        } catch (\Throwable $e) {
            return null;
        }

        if ($body === null) {
            return null;
        }

        $data = json_decode($body, true);
        return json_last_error() === JSON_ERROR_NONE ? $data : null;
    }
}
