<?php
/**
 * Official Sketchfab Data API v3 & Download API Adapter
 *
 * Implements:
 * - Public metadata & thumbnail search using teacher descriptors (NO private photos uploaded externally)
 * - Strict Creative Commons / Free license filtering (excludes NoDerivs & Editorial)
 * - Variant-aware candidate verification & anti-substitution scoring
 * - Official Sketchfab OAuth 2.0 Authorization Code & Download API (/v3/models/{uid}/download)
 * - Mandatory attribution metadata extraction (author, URL, license, Sketchfab credit)
 */

class Learning3dSketchfabService
{
    private const API_BASE = 'https://api.sketchfab.com/v3';
    private const MAX_ARCHIVE_BYTES = 16777216; // 16 MB safe limit for browser/Turso transfer

    /**
     * Licenses compatible with interactive ClassFlow educational adaptation
     * (overlays, hotspots, obstacle props, retargeted working animations).
     */
    private const COMPATIBLE_LICENSES = [
        'cc0',
        'by',
        'by-sa',
        'by-nc',
        'by-nc-sa',
        'free-st',
        'st',
    ];

    public static function getOAuthConfig(?string $fallbackRedirectUri = null): array
    {
        $clientId = trim((string) (getenv('SKETCHFAB_CLIENT_ID') ?: ''));
        $clientSecret = trim((string) (getenv('SKETCHFAB_CLIENT_SECRET') ?: ''));
        $redirectUri = trim((string) (getenv('SKETCHFAB_REDIRECT_URI') ?: ($fallbackRedirectUri ?? '')));

        return [
            'oauth_app_configured' => ($clientId !== '' && $clientSecret !== ''),
            'client_id' => $clientId,
            'redirect_uri' => $redirectUri,
        ];
    }

    public static function getAuthorizationUrl(string $state, string $redirectUri): ?string
    {
        $cfg = self::getOAuthConfig($redirectUri);
        if (!$cfg['oauth_app_configured']) {
            return null;
        }
        return 'https://sketchfab.com/oauth2/authorize/?' . http_build_query([
            'response_type' => 'code',
            'client_id' => $cfg['client_id'],
            'redirect_uri' => $cfg['redirect_uri'],
            'state' => $state,
        ]);
    }

    public static function exchangeCodeForToken(string $code, string $redirectUri): array
    {
        $clientId = trim((string) (getenv('SKETCHFAB_CLIENT_ID') ?: ''));
        $clientSecret = trim((string) (getenv('SKETCHFAB_CLIENT_SECRET') ?: ''));
        if ($clientId === '' || $clientSecret === '') {
            return ['ok' => false, 'error' => 'SKETCHFAB_CLIENT_ID / SKETCHFAB_CLIENT_SECRET are not configured on the server.'];
        }

        $res = self::httpRequest('https://sketchfab.com/oauth2/token/', 'POST', [
            'Content-Type: application/x-www-form-urlencoded',
        ], http_build_query([
            'grant_type' => 'authorization_code',
            'code' => $code,
            'client_id' => $clientId,
            'client_secret' => $clientSecret,
            'redirect_uri' => $redirectUri,
        ]));

        if ($res['code'] >= 400 || empty($res['json']['access_token'])) {
            $errMsg = $res['json']['error_description'] ?? $res['json']['error'] ?? ('HTTP ' . $res['code']);
            return ['ok' => false, 'error' => 'Sketchfab OAuth token exchange failed: ' . $errMsg];
        }

        $accessToken = (string) $res['json']['access_token'];
        $me = self::verifyAccessToken($accessToken);

        return [
            'ok' => true,
            'access_token' => $accessToken,
            'refresh_token' => $res['json']['refresh_token'] ?? null,
            'expires_at' => !empty($res['json']['expires_in']) ? time() + (int) $res['json']['expires_in'] : null,
            'username' => $me['username'] ?? '',
        ];
    }

    private static function authorizedGet(string $url, string $token): array
    {
        $token = trim($token);
        if (stripos($token, 'Bearer ') === 0 || stripos($token, 'Token ') === 0) {
            return self::httpRequest($url, 'GET', [
                'Authorization: ' . $token,
                'User-Agent: ClassFlow3DLearning/1.0',
            ]);
        }

        // Sketchfab personal API tokens from settings/password are 32-char hex and use "Token <token>";
        // OAuth2 access tokens use "Bearer <token>". Try most-likely first, fall back cleanly on 401.
        $schemes = preg_match('/^[a-f0-9]{32}$/i', $token) ? ['Token', 'Bearer'] : ['Bearer', 'Token'];
        $res = self::httpRequest($url, 'GET', [
            'Authorization: ' . $schemes[0] . ' ' . $token,
            'User-Agent: ClassFlow3DLearning/1.0',
        ]);
        if ($res['code'] === 401) {
            $retry = self::httpRequest($url, 'GET', [
                'Authorization: ' . $schemes[1] . ' ' . $token,
                'User-Agent: ClassFlow3DLearning/1.0',
            ]);
            if ($retry['code'] < 400 || $retry['code'] !== 401) {
                return $retry;
            }
        }
        return $res;
    }

    public static function verifyAccessToken(string $token): array
    {
        $token = trim($token);
        if ($token === '') {
            return ['ok' => false, 'username' => '', 'error' => 'Empty Sketchfab token'];
        }
        $res = self::authorizedGet(self::API_BASE . '/me', $token);
        if ($res['code'] === 200 && !empty($res['json']['username'])) {
            return [
                'ok' => true,
                'username' => (string) ($res['json']['displayName'] ?: $res['json']['username']),
            ];
        }
        return ['ok' => false, 'username' => '', 'error' => 'Sketchfab rejected authorization token (HTTP ' . $res['code'] . '). Check that you copied the API token cleanly without extra spaces.'];
    }

    public static function evaluateLicense(?array $license): array
    {
        if (!$license || empty($license['slug'])) {
            return [
                'compatible' => false,
                'slug' => 'unknown',
                'label' => 'Unspecified License',
                'reason' => 'License terms could not be verified.',
            ];
        }

        $slug = strtolower((string) $license['slug']);
        if (in_array($slug, ['by-nd', 'by-nc-nd'], true)) {
            return [
                'compatible' => false,
                'slug' => $slug,
                'label' => (string) ($license['label'] ?? $slug),
                'reason' => 'NoDerivs license prohibits educational scene adaptations and hotspot/rig integration.',
            ];
        }
        if ($slug === 'ed') {
            return [
                'compatible' => false,
                'slug' => $slug,
                'label' => (string) ($license['label'] ?? 'Editorial'),
                'reason' => 'Editorial license permits news reporting only.',
            ];
        }
        if (!in_array($slug, self::COMPATIBLE_LICENSES, true)) {
            return [
                'compatible' => false,
                'slug' => $slug,
                'label' => (string) ($license['label'] ?? $slug),
                'reason' => 'License is not in the approved educational reuse list.',
            ];
        }

        return [
            'compatible' => true,
            'slug' => $slug,
            'label' => (string) ($license['label'] ?? $slug),
            'reason' => (string) ($license['requirements'] ?? 'Permits educational display with proper attribution.'),
        ];
    }

    /**
     * Publicly search downloadable Sketchfab assets using confirmed object name/variant/descriptors ONLY
     * (never sends private uploaded photos). Inspects detail metadata & licenses for top results.
     */
    public static function searchCandidates(string $objectName, array $context = []): array
    {
        $variantKey = (string) ($context['variant_key'] ?? '');
        $modelNumber = trim((string) ($context['model_number'] ?? ''));
        $manufacturer = trim((string) ($context['manufacturer'] ?? ''));

        $queries = [];
        $primaryQ = trim($objectName . ($modelNumber !== '' ? ' ' . $modelNumber : ''));
        if ($primaryQ !== '') {
            $queries[] = $primaryQ;
        }
        if ($variantKey === 'ir_obstacle_fc51' && stripos($primaryQ, 'arduino') === false) {
            $queries[] = 'IR sensor module Arduino';
        } elseif ($variantKey === 'arduino_uno_r3_smd' && stripos($primaryQ, 'smd') === false) {
            $queries[] = 'Arduino UNO SMD';
        } elseif ($variantKey === 'ultrasonic_hcsr04' && stripos($primaryQ, 'HC-SR04') === false) {
            $queries[] = 'HC-SR04';
        } elseif ($variantKey === 'lidar_sensor' && stripos($primaryQ, 'rplidar') === false) {
            $queries[] = 'RPLidar scanner';
        }

        $rawPool = [];
        foreach (array_slice(array_unique($queries), 0, 2) as $q) {
            $url = self::API_BASE . '/search?' . http_build_query([
                'type' => 'models',
                'downloadable' => 'true',
                'count' => 8,
                'q' => $q,
            ]);
            $res = self::httpRequest($url, 'GET', ['User-Agent: ClassFlow3DLearning/1.0']);
            if ($res['code'] === 200 && !empty($res['json']['results'])) {
                foreach ($res['json']['results'] as $item) {
                    if (!empty($item['uid']) && !isset($rawPool[$item['uid']])) {
                        $rawPool[$item['uid']] = $item;
                    }
                }
            }
        }

        if (empty($rawPool)) {
            return ['ok' => true, 'candidates' => [], 'error' => null];
        }

        // Pre-score summary candidates, then fetch full detail (/v3/models/{uid}) on top 4 for exact license verification
        $preScored = [];
        foreach ($rawPool as $uid => $item) {
            $pre = self::scoreCandidateMetadata($item, $objectName, $variantKey, $modelNumber, $manufacturer);
            $preScored[] = ['item' => $item, 'pre' => $pre];
        }
        usort($preScored, fn($a, $b) => $b['pre']['score'] <=> $a['pre']['score']);

        $verifiedCandidates = [];
        foreach (array_slice($preScored, 0, 4) as $entry) {
            $item = $entry['item'];
            $uid = (string) $item['uid'];
            $detailRes = self::httpRequest(self::API_BASE . '/models/' . rawurlencode($uid), 'GET', ['User-Agent: ClassFlow3DLearning/1.0']);
            $detail = ($detailRes['code'] === 200 && is_array($detailRes['json'])) ? $detailRes['json'] : $item;

            if (empty($detail['isDownloadable'])) {
                continue;
            }

            $licenseInfo = self::evaluateLicense($detail['license'] ?? ($item['license'] ?? null));
            $scored = self::scoreCandidateMetadata($detail, $objectName, $variantKey, $modelNumber, $manufacturer);

            // Exclude models whose license disallows educational adaptations or fails size checks
            $glbSize = (int) ($item['archives']['glb']['size'] ?? $detail['archives']['glb']['size'] ?? 0);
            $gltfSize = (int) ($item['archives']['gltf']['size'] ?? $detail['archives']['gltf']['size'] ?? 0);
            $bestSize = ($glbSize > 0 && $glbSize <= self::MAX_ARCHIVE_BYTES) ? $glbSize : $gltfSize;
            $sizeOk = $bestSize === 0 || $bestSize <= self::MAX_ARCHIVE_BYTES;

            if (!$licenseInfo['compatible'] || !$sizeOk) {
                continue;
            }

            $thumbs = $detail['thumbnails']['images'] ?? $item['thumbnails']['images'] ?? [];
            $thumbUrl = '';
            foreach ($thumbs as $t) {
                if ((int) ($t['width'] ?? 0) >= 400) {
                    $thumbUrl = (string) $t['url'];
                    break;
                }
            }
            if ($thumbUrl === '' && !empty($thumbs[0]['url'])) {
                $thumbUrl = (string) $thumbs[0]['url'];
            }

            $authorName = (string) ($detail['user']['displayName'] ?? $detail['user']['username'] ?? $item['user']['username'] ?? 'Sketchfab Creator');
            $authorUrl = (string) ($detail['user']['profileUrl'] ?? $item['user']['profileUrl'] ?? 'https://sketchfab.com');
            $viewerUrl = (string) ($detail['viewerUrl'] ?? $item['viewerUrl'] ?? "https://sketchfab.com/3d-models/{$uid}");

            $verifiedCandidates[] = [
                'uid' => $uid,
                'provider' => 'sketchfab',
                'title' => (string) ($detail['name'] ?? $item['name']),
                'viewer_url' => $viewerUrl,
                'embed_url' => "https://sketchfab.com/models/{$uid}/embed?autostart=0&ui_theme=dark",
                'thumbnail_url' => $thumbUrl,
                'author_name' => $authorName,
                'author_url' => $authorUrl,
                'license_slug' => $licenseInfo['slug'],
                'license_label' => $licenseInfo['label'],
                'license_url' => (string) ($detail['license']['url'] ?? 'https://creativecommons.org/licenses/'),
                'license_requirements' => (string) ($detail['license']['requirements'] ?? $licenseInfo['reason']),
                'face_count' => (int) ($detail['faceCount'] ?? $item['faceCount'] ?? 0),
                'vertex_count' => (int) ($detail['vertexCount'] ?? $item['vertexCount'] ?? 0),
                'glb_size' => $glbSize,
                'gltf_size' => $gltfSize,
                'match_score' => round($scored['score'], 2),
                'match_reasons' => $scored['reasons'],
                'conflict_warning' => $scored['conflict_warning'],
            ];
        }

        usort($verifiedCandidates, fn($a, $b) => $b['match_score'] <=> $a['match_score']);
        return ['ok' => true, 'candidates' => $verifiedCandidates, 'error' => null];
    }

    private static function scoreCandidateMetadata(
        array $model,
        string $objectName,
        string $variantKey,
        string $modelNumber,
        string $manufacturer
    ): array {
        $title = strtolower((string) ($model['name'] ?? ''));
        $desc = strtolower((string) ($model['description'] ?? ''));
        $tags = '';
        if (!empty($model['tags']) && is_array($model['tags'])) {
            $tags = strtolower(implode(' ', array_map(fn($t) => is_array($t) ? ($t['name'] ?? '') : (string) $t, $model['tags'])));
        }
        $hay = trim("{$title} {$tags} {$desc}");

        $score = 0.28;
        $reasons = [];
        $conflictWarning = '';

        // Token overlap with confirmed object name & variant
        $tokens = preg_split('/[\s,_-]+/', strtolower(trim($objectName . ' ' . $modelNumber . ' ' . $manufacturer)));
        $tokens = array_values(array_unique(array_filter($tokens, fn($w) => strlen($w) >= 2 && !in_array($w, ['the', 'and', 'for', 'with', 'module', 'sensor'], true))));

        $hits = 0;
        foreach ($tokens as $tok) {
            if (strpos($title, $tok) !== false) {
                $hits += 2;
            } elseif (strpos($hay, $tok) !== false) {
                $hits += 1;
            }
        }
        if ($hits > 0 && !empty($tokens)) {
            $bonus = min(0.45, ($hits / (count($tokens) * 1.6)) * 0.45);
            $score += $bonus;
            $reasons[] = "Title/metadata matches requested keywords";
        }

        // Strict variant anti-substitution checks
        if ($variantKey === 'ir_obstacle_fc51') {
            if (preg_match('/\b(pir|hc-sr501|ultrasonic|hc-sr04|lidar|tof)\b/i', $hay)) {
                $score -= 0.65;
                $conflictWarning = 'Mentions a different sensor family (PIR/Ultrasonic/LiDAR).';
            }
            if (strpos($title, 'ir') !== false || strpos($title, 'infrared') !== false) {
                $score += 0.22;
                $reasons[] = 'Confirmed IR sensor label';
            }
        } elseif ($variantKey === 'pir_motion_hcsr501') {
            if (preg_match('/\b(ultrasonic|hc-sr04|lidar|ir obstacle|fc-51)\b/i', $hay)) {
                $score -= 0.65;
                $conflictWarning = 'Mentions incompatible sensor variant.';
            }
            if (strpos($hay, 'pir') !== false || strpos($hay, 'hc-sr501') !== false) {
                $score += 0.22;
                $reasons[] = 'Matches PIR motion family';
            }
        } elseif ($variantKey === 'ultrasonic_hcsr04') {
            if (preg_match('/\b(pir|hc-sr501|fc-51|lidar|ir obstacle)\b/i', $hay)) {
                $score -= 0.65;
                $conflictWarning = 'Mentions non-ultrasonic sensor family.';
            }
            if (strpos($hay, 'hc-sr04') !== false || strpos($hay, 'hcsr04') !== false) {
                $score += 0.26;
                $reasons[] = 'Exact HC-SR04 model match';
            }
            if (strpos($title, 'rusty') !== false) {
                $score -= 0.12;
            }
        } elseif ($variantKey === 'lidar_sensor') {
            if (preg_match('/(iphone|ipad|room scan|photoscan|memorial|finger|dining|rock)/i', $title)) {
                $score -= 0.60;
                $conflictWarning = 'Captured environment scan rather than standalone LiDAR hardware.';
            }
            if (preg_match('/(rplidar|lidar sensor|vl53l0x|laser scanner)/i', $title)) {
                $score += 0.22;
                $reasons[] = 'Hardware optical scanner model';
            }
        } elseif ($variantKey === 'arduino_uno_r3_smd') {
            if (strpos($title, 'smd') !== false) {
                $score += 0.22;
                $reasons[] = 'Matches SMD UNO board variant';
            }
            if (strpos($title, 'case') !== false || strpos($title, 'enclosure') !== false) {
                $score -= 0.30;
            }
        } elseif ($variantKey === 'recycling_sorting_robot') {
            if (preg_match('/(helper|mascot|shirt|cute|toy)/i', $title)) {
                $score -= 0.55;
                $conflictWarning = 'Stylized mascot robot; verify visually against industrial arm photo.';
            }
            if (preg_match('/(industrial|sorting|arm|conveyor)/i', $hay)) {
                $score += 0.20;
                $reasons[] = 'Articulated industrial sorting geometry';
            }
        }

        // Penalize bloated kits or mega-packs
        $faces = (int) ($model['faceCount'] ?? 0);
        if ($faces > 280000) {
            $score -= 0.20;
            $conflictWarning = trim($conflictWarning . ' High polygon count (' . number_format($faces) . ' faces).');
        }
        if (preg_match('/\b(collection|pack|kit|bundle|all components)\b/i', $title)) {
            $score -= 0.22;
            $conflictWarning = trim($conflictWarning . ' Multi-component pack rather than single object.');
        }

        return [
            'score' => max(0.05, min(0.98, $score)),
            'reasons' => array_values(array_unique($reasons)),
            'conflict_warning' => $conflictWarning,
        ];
    }

    /**
     * Download a verified model archive using the teacher's official Sketchfab OAuth access token.
     */
    public static function downloadModelArchive(string $uid, string $accessToken): array
    {
        $uid = trim($uid);
        $accessToken = trim($accessToken);
        if ($uid === '' || $accessToken === '') {
            return ['ok' => false, 'error' => 'Sketchfab OAuth authorization and valid model UID are required.'];
        }

        // 1. Verify license and downloadability strictly before requesting download link
        $detailRes = self::authorizedGet(self::API_BASE . '/models/' . rawurlencode($uid), $accessToken);
        if ($detailRes['code'] >= 400 || empty($detailRes['json']['uid'])) {
            return ['ok' => false, 'error' => 'Could not fetch Sketchfab model metadata (HTTP ' . $detailRes['code'] . ').'];
        }

        $detail = $detailRes['json'];
        if (empty($detail['isDownloadable'])) {
            return ['ok' => false, 'error' => 'This Sketchfab model is marked non-downloadable by its author.'];
        }

        $licCheck = self::evaluateLicense($detail['license'] ?? null);
        if (!$licCheck['compatible']) {
            return ['ok' => false, 'error' => 'Asset license excluded: ' . $licCheck['reason']];
        }

        // 2. Official Download API endpoint (/v3/models/{uid}/download)
        $dlRes = self::authorizedGet(self::API_BASE . '/models/' . rawurlencode($uid) . '/download', $accessToken);
        if ($dlRes['code'] === 401 || $dlRes['code'] === 403) {
            return ['ok' => false, 'error' => 'Sketchfab Download API returned HTTP ' . $dlRes['code'] . ': programmatic /download requests typically require a Sketchfab OAuth access token rather than a personal API key on standard accounts. You can download the .glb directly from Sketchfab and use "Existing Model -> Upload", or configure SKETCHFAB_CLIENT_ID / SKETCHFAB_CLIENT_SECRET.'];
        }
        if ($dlRes['code'] >= 400 || empty($dlRes['json'])) {
            return ['ok' => false, 'error' => 'Sketchfab Download API returned HTTP ' . $dlRes['code'] . '.'];
        }

        $packages = $dlRes['json'];
        $chosenUrl = '';
        $format = '';
        $mime = '';
        $ext = '';

        if (!empty($packages['glb']['url']) && (int) ($packages['glb']['size'] ?? 0) <= self::MAX_ARCHIVE_BYTES) {
            $chosenUrl = (string) $packages['glb']['url'];
            $format = 'sketchfab_glb';
            $mime = 'model/gltf-binary';
            $ext = 'glb';
        } elseif (!empty($packages['gltf']['url']) && (int) ($packages['gltf']['size'] ?? 0) <= self::MAX_ARCHIVE_BYTES) {
            $chosenUrl = (string) $packages['gltf']['url'];
            $format = 'sketchfab_gltf_zip';
            $mime = 'application/zip';
            $ext = 'zip';
        } else {
            return ['ok' => false, 'error' => 'Model archive exceeds ClassFlow’s 16 MB limit or has no glTF/GLB download package.'];
        }

        // 3. Download binary archive directly from signed temporary URL (no Authorization header forwarded)
        $binRes = self::httpRequest($chosenUrl, 'GET', ['User-Agent: ClassFlow3DLearning/1.0'], null, true, 30);
        if ($binRes['code'] >= 400 || empty($binRes['raw'])) {
            return ['ok' => false, 'error' => 'Failed to download signed Sketchfab archive (HTTP ' . $binRes['code'] . ').'];
        }

        $raw = $binRes['raw'];
        if (strlen($raw) > self::MAX_ARCHIVE_BYTES) {
            return ['ok' => false, 'error' => 'Downloaded archive exceeds 16 MB maximum limit.'];
        }

        if ($ext === 'glb' && substr($raw, 0, 4) !== 'glTF') {
            return ['ok' => false, 'error' => 'Downloaded .glb archive failed binary glTF signature verification.'];
        }
        if ($ext === 'zip' && substr($raw, 0, 2) !== 'PK') {
            return ['ok' => false, 'error' => 'Downloaded glTF archive is not a valid ZIP package.'];
        }

        $attribution = [
            'provider' => 'Sketchfab',
            'provider_url' => 'https://sketchfab.com',
            'model_uid' => $uid,
            'model_title' => (string) ($detail['name'] ?? $uid),
            'model_url' => (string) ($detail['viewerUrl'] ?? "https://sketchfab.com/3d-models/{$uid}"),
            'author_name' => (string) ($detail['user']['displayName'] ?? $detail['user']['username'] ?? 'Creator'),
            'author_url' => (string) ($detail['user']['profileUrl'] ?? 'https://sketchfab.com'),
            'license_slug' => $licCheck['slug'],
            'license_label' => $licCheck['label'],
            'license_url' => (string) ($detail['license']['url'] ?? 'https://creativecommons.org/licenses/'),
            'license_requirements' => (string) ($detail['license']['requirements'] ?? $licCheck['reason']),
        ];

        $safeSlug = preg_replace('/[^a-zA-Z0-9._-]/', '_', substr((string) ($detail['name'] ?? $uid), 0, 48));
        return [
            'ok' => true,
            'asset_kind' => $format,
            'mime_type' => $mime,
            'original_name' => "{$safeSlug}.{$ext}",
            'file_size' => strlen($raw),
            'raw_bytes' => $raw,
            'attribution' => $attribution,
        ];
    }

    private static function httpRequest(
        string $url,
        string $method = 'GET',
        array $headers = [],
        ?string $body = null,
        bool $rawOnly = false,
        int $timeoutSec = 10
    ): array {
        $ch = curl_init($url);
        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 4,
            CURLOPT_TIMEOUT => $timeoutSec,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_CUSTOMREQUEST => $method,
        ];
        if ($body !== null) {
            $opts[CURLOPT_POSTFIELDS] = $body;
        }
        curl_setopt_array($ch, $opts);
        $raw = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($raw === false) {
            return ['code' => 0, 'raw' => '', 'json' => null, 'error' => $err];
        }
        return [
            'code' => $code,
            'raw' => $raw,
            'json' => $rawOnly ? null : json_decode($raw, true),
            'error' => null,
        ];
    }
}
