<?php
/**
 * Server-side GLB / glTF / ZIP Archive Validator for 3D Learning
 *
 * Security & correctness invariants:
 * - Enforces byte-size caps (<= 16 MB upload, <= 40 MB uncompressed archive, <= 150 entries)
 * - Rejects archive path traversal (..), backslashes, absolute paths, drive prefixes, and symlinks
 * - Rejects executable / HTML / SVG payloads inside archives
 * - Parses GLB binary header + JSON chunk or glTF JSON structure and requires valid geometry meshes
 * - Rejects unsafe external URIs (http://, https://, //, file://, ftp://) and missing local dependencies
 */

class Learning3dModelValidator
{
    public const MAX_UPLOAD_BYTES = 16777216;       // 16 MB
    public const MAX_UNCOMPRESSED_BYTES = 41943040; // 40 MB
    public const MAX_ZIP_ENTRIES = 150;

    private const ALLOWED_ARCHIVE_EXTS = [
        'gltf', 'glb', 'bin', 'png', 'jpg', 'jpeg', 'webp', 'ktx2', 'txt', 'md', 'license',
    ];

    private const BLOCKED_PROTOCOL_RE = '/^(https?:|ftp:|ftps:|file:|javascript:|vbscript:|ws:|wss:|\/\/)/i';
    private const ALLOWED_DATA_URI_RE = '/^data:(model\/gltf-binary|application\/octet-stream|application\/gltf-buffer|image\/png|image\/jpe?g|image\/webp);base64,[A-Za-z0-9+\/=\s]+$/i';

    public static function validateUpload(array $file): array
    {
        if (empty($file['tmp_name']) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'error' => 'Please select a valid .glb, .gltf, or glTF .zip archive to upload.'];
        }

        $bytes = @file_get_contents($file['tmp_name']);
        if ($bytes === false || strlen($bytes) < 16 || strlen($bytes) > self::MAX_UPLOAD_BYTES) {
            return ['ok' => false, 'error' => 'Model file must be non-empty and under 16 MB.'];
        }

        $orig = preg_replace('/[^a-zA-Z0-9._-]/', '_', basename((string) ($file['name'] ?? 'model.glb')));
        $ext = strtolower(pathinfo($orig, PATHINFO_EXTENSION));
        if (!in_array($ext, ['glb', 'gltf', 'zip'], true)) {
            return ['ok' => false, 'error' => 'Only .glb, .gltf, or .zip (glTF + buffers/textures) files are supported.'];
        }

        if ($ext === 'glb') {
            return self::validateGlbBytes($bytes, $orig);
        }

        if ($ext === 'gltf') {
            return self::validateStandaloneGltfBytes($bytes, $orig);
        }

        return self::validateZipArchiveBytes($bytes, $orig);
    }

    public static function validateGlbBytes(string $bytes, string $origName = 'model.glb'): array
    {
        if (strlen($bytes) < 20 || substr($bytes, 0, 4) !== 'glTF') {
            return ['ok' => false, 'error' => 'Invalid binary .glb file signature (expected glTF header).'];
        }

        $header = unpack('Vversion/Vlength', substr($bytes, 4, 8));
        if (!$header || (int) $header['version'] !== 2 || (int) $header['length'] > strlen($bytes)) {
            return ['ok' => false, 'error' => 'Invalid GLB v2 header or truncated binary payload.'];
        }

        $chunkHeader = unpack('VchunkLen/VchunkType', substr($bytes, 12, 8));
        if (!$chunkHeader || (int) $chunkHeader['chunkType'] !== 0x4E4F534A) { // 'JSON'
            return ['ok' => false, 'error' => 'Invalid GLB structure: first chunk must be glTF JSON.'];
        }

        $jsonLen = (int) $chunkHeader['chunkLen'];
        if ($jsonLen <= 0 || 20 + $jsonLen > strlen($bytes)) {
            return ['ok' => false, 'error' => 'Invalid GLB JSON chunk length.'];
        }

        $jsonStr = substr($bytes, 20, $jsonLen);
        $gltf = json_decode($jsonStr, true);
        $check = self::validateParsedGltfJson($gltf, null, true);
        if (!$check['ok']) {
            return $check;
        }

        return [
            'ok' => true,
            'asset_kind' => 'custom_model_glb',
            'mime_type' => 'model/gltf-binary',
            'original_name' => $origName,
            'file_size' => strlen($bytes),
            'raw_bytes' => $bytes,
            'mesh_count' => $check['mesh_count'],
            'node_names' => $check['node_names'],
            'texture_count' => $check['texture_count'],
        ];
    }

    public static function validateStandaloneGltfBytes(string $bytes, string $origName = 'model.gltf'): array
    {
        $gltf = json_decode($bytes, true);
        $check = self::validateParsedGltfJson($gltf, null, true);
        if (!$check['ok']) {
            return $check;
        }

        return [
            'ok' => true,
            'asset_kind' => 'custom_model_glb',
            'mime_type' => 'model/gltf+json',
            'original_name' => $origName,
            'file_size' => strlen($bytes),
            'raw_bytes' => $bytes,
            'mesh_count' => $check['mesh_count'],
            'node_names' => $check['node_names'],
            'texture_count' => $check['texture_count'],
        ];
    }

    public static function validateZipArchiveBytes(string $bytes, string $origName = 'model.zip'): array
    {
        if (strlen($bytes) < 22 || substr($bytes, 0, 2) !== 'PK') {
            return ['ok' => false, 'error' => 'Uploaded archive is not a valid ZIP file.'];
        }

        $entriesRes = self::readZipEntries($bytes);
        if (!$entriesRes['ok']) {
            return $entriesRes;
        }

        $entries = $entriesRes['entries'];
        if (count($entries) > self::MAX_ZIP_ENTRIES) {
            return ['ok' => false, 'error' => 'Archive contains too many entries (maximum ' . self::MAX_ZIP_ENTRIES . ').'];
        }

        $totalUncompressed = 0;
        $safeMap = [];
        $rootEntry = null;

        foreach ($entries as $entry) {
            $rawName = $entry['name'];

            // Skip macOS resource fork directories safely
            if (strpos($rawName, '__MACOSX/') === 0 || basename($rawName) === '.DS_Store') {
                continue;
            }

            // Reject unsafe paths, backslashes, symlinks, drive prefixes, or path traversal
            if ($entry['is_symlink']) {
                return ['ok' => false, 'error' => "Symbolic links inside ZIP archives are not allowed ({$rawName})."];
            }
            if (!self::isSafeArchiveRelativePath($rawName)) {
                return ['ok' => false, 'error' => "Unsafe archive path rejected: {$rawName}"];
            }

            if (substr($rawName, -1) === '/') {
                continue; // directory entry
            }

            $totalUncompressed += $entry['uncompressed_size'];
            if ($totalUncompressed > self::MAX_UNCOMPRESSED_BYTES) {
                return ['ok' => false, 'error' => 'Uncompressed archive contents exceed the 40 MB safety limit.'];
            }

            $normPath = ltrim(preg_replace('#/+#', '/', $rawName), './');
            $ext = strtolower(pathinfo($normPath, PATHINFO_EXTENSION));
            if ($ext !== '' && !in_array($ext, self::ALLOWED_ARCHIVE_EXTS, true)) {
                return ['ok' => false, 'error' => "Disallowed file type inside 3D archive: {$normPath}"];
            }

            $safeMap[$normPath] = $entry;
            if ($rootEntry === null && ($ext === 'gltf' || $ext === 'glb')) {
                $rootEntry = ['path' => $normPath, 'ext' => $ext, 'entry' => $entry];
            }
        }

        if ($rootEntry === null) {
            return ['ok' => false, 'error' => 'Archive must include a .gltf or .glb 3D model file.'];
        }

        $rootBytes = self::extractEntryBytes($bytes, $rootEntry['entry']);
        if ($rootBytes === null) {
            return ['ok' => false, 'error' => "Failed to decompress {$rootEntry['path']} inside archive."];
        }

        if ($rootEntry['ext'] === 'glb') {
            $glbRes = self::validateGlbBytes($rootBytes, $origName);
            if (!$glbRes['ok']) {
                return $glbRes;
            }
            $meshCount = $glbRes['mesh_count'];
            $nodeNames = $glbRes['node_names'];
            $textureCount = $glbRes['texture_count'];
        } else {
            $gltf = json_decode($rootBytes, true);
            $dir = dirname($rootEntry['path']);
            $dirPrefix = ($dir === '.' || $dir === '') ? '' : ($dir . '/');
            $check = self::validateParsedGltfJson($gltf, array_keys($safeMap), false, $dirPrefix);
            if (!$check['ok']) {
                return $check;
            }
            $meshCount = $check['mesh_count'];
            $nodeNames = $check['node_names'];
            $textureCount = $check['texture_count'];
        }

        return [
            'ok' => true,
            'asset_kind' => 'uploaded_model_zip',
            'mime_type' => 'application/zip',
            'original_name' => $origName,
            'file_size' => strlen($bytes),
            'raw_bytes' => $bytes,
            'mesh_count' => $meshCount,
            'node_names' => $nodeNames,
            'texture_count' => $textureCount,
        ];
    }

    private static function validateParsedGltfJson($gltf, ?array $archiveFiles, bool $mustBeSelfContained, string $baseDir = ''): array
    {
        if (!is_array($gltf) || empty($gltf['asset']['version'])) {
            return ['ok' => false, 'error' => 'Invalid glTF structure: missing asset.version field.'];
        }

        $meshes = $gltf['meshes'] ?? [];
        if (!is_array($meshes) || count($meshes) === 0) {
            return ['ok' => false, 'error' => 'Uploaded glTF/GLB contains no 3D mesh geometry.'];
        }

        $hasPrimitives = false;
        foreach ($meshes as $m) {
            if (!empty($m['primitives']) && is_array($m['primitives'])) {
                $hasPrimitives = true;
                break;
            }
        }
        if (!$hasPrimitives) {
            return ['ok' => false, 'error' => 'Uploaded 3D meshes have no renderable geometry primitives.'];
        }

        // Check every referenced buffer and image URI cleanly
        $buffers = is_array($gltf['buffers'] ?? null) ? $gltf['buffers'] : [];
        $images = is_array($gltf['images'] ?? null) ? $gltf['images'] : [];

        foreach (array_merge($buffers, $images) as $ref) {
            if (!is_array($ref) || !isset($ref['uri'])) {
                continue; // embedded bufferView inside GLB
            }
            $uri = trim((string) $ref['uri']);
            if ($uri === '') {
                continue;
            }

            if (preg_match(self::BLOCKED_PROTOCOL_RE, $uri)) {
                return ['ok' => false, 'error' => "Unsafe external URI blocked inside glTF: {$uri}"];
            }

            if (stripos($uri, 'data:') === 0) {
                if (!preg_match(self::ALLOWED_DATA_URI_RE, $uri)) {
                    return ['ok' => false, 'error' => 'Unsupported or unsafe embedded data: URI inside glTF.'];
                }
                continue;
            }

            // Relative local reference
            $decodedUri = rawurldecode($uri);
            if ($mustBeSelfContained) {
                return [
                    'ok' => false,
                    'error' => "Standalone file references external resource \"{$decodedUri}\". Upload a self-contained .glb or a .zip archive containing the .gltf, .bin, and textures.",
                ];
            }

            if (!self::isSafeArchiveRelativePath($decodedUri)) {
                return ['ok' => false, 'error' => "Unsafe relative path referenced by glTF: {$decodedUri}"];
            }

            $resolved = ltrim(preg_replace('#/+#', '/', $baseDir . $decodedUri), './');
            $tail = basename($resolved);
            if ($archiveFiles !== null && !in_array($resolved, $archiveFiles, true) && !in_array($tail, $archiveFiles, true)) {
                return ['ok' => false, 'error' => "Missing buffer/texture referenced by glTF: \"{$decodedUri}\" was not found in the archive."];
            }
        }

        $nodeNames = [];
        foreach (($gltf['nodes'] ?? []) as $n) {
            if (!empty($n['name'])) {
                $nodeNames[] = (string) $n['name'];
            }
        }
        foreach ($meshes as $m) {
            if (!empty($m['name'])) {
                $nodeNames[] = (string) $m['name'];
            }
        }

        return [
            'ok' => true,
            'mesh_count' => count($meshes),
            'node_names' => array_values(array_unique(array_slice($nodeNames, 0, 40))),
            'texture_count' => count($images),
        ];
    }

    private static function isSafeArchiveRelativePath(string $path): bool
    {
        if ($path === '' || strpos($path, "\0") !== false) {
            return false;
        }
        if (strpos($path, '\\') !== false || $path[0] === '/' || strpos($path, ':') !== false) {
            return false;
        }
        foreach (explode('/', $path) as $seg) {
            if ($seg === '..') {
                return false;
            }
        }
        return true;
    }

    /**
     * Pure-PHP ZIP End-of-Central-Directory & Central-Directory reader (no ext-zip dependency).
     */
    private static function readZipEntries(string $bytes): array
    {
        $len = strlen($bytes);
        $eocdOffset = strrpos(substr($bytes, max(0, $len - 65558)), "\x50\x4b\x05\x06");
        if ($eocdOffset === false) {
            return ['ok' => false, 'error' => 'Corrupt ZIP archive (missing End of Central Directory).'];
        }
        $eocdOffset += max(0, $len - 65558);

        $eocd = unpack('vdisk/vcdDisk/vdiskEntries/vtotalEntries/VcdSize/VcdOffset/vcommentLen', substr($bytes, $eocdOffset + 4, 18));
        if (!$eocd) {
            return ['ok' => false, 'error' => 'Unable to parse ZIP archive header.'];
        }

        $cdOffset = (int) $eocd['cdOffset'];
        $total = (int) $eocd['totalEntries'];
        if ($total > self::MAX_ZIP_ENTRIES) {
            return ['ok' => false, 'error' => 'Archive exceeds maximum ' . self::MAX_ZIP_ENTRIES . ' entries.'];
        }

        $entries = [];
        $pos = $cdOffset;
        for ($i = 0; $i < $total; $i++) {
            if ($pos + 46 > $len || substr($bytes, $pos, 4) !== "\x50\x4b\x01\x02") {
                return ['ok' => false, 'error' => 'Malformed ZIP central directory entry.'];
            }
            $hdr = unpack(
                'vverMade/vverNeed/vflag/vmethod/vmtime/vmdate/Vcrc/VcompSize/VuncompSize/vnameLen/vextraLen/vcommLen/vdiskStart/vintAttr/VextAttr/VlocOffset',
                substr($bytes, $pos + 4, 42)
            );
            $name = substr($bytes, $pos + 46, (int) $hdr['nameLen']);
            $pos += 46 + (int) $hdr['nameLen'] + (int) $hdr['extraLen'] + (int) $hdr['commLen'];

            $unixMode = (((int) $hdr['extAttr']) >> 16) & 0xF000;
            $entries[] = [
                'name' => $name,
                'method' => (int) $hdr['method'],
                'compressed_size' => (int) $hdr['compSize'],
                'uncompressed_size' => (int) $hdr['uncompSize'],
                'local_offset' => (int) $hdr['locOffset'],
                'is_symlink' => $unixMode === 0xA000,
            ];
        }

        return ['ok' => true, 'entries' => $entries];
    }

    private static function extractEntryBytes(string $zipBytes, array $entry): ?string
    {
        if ($entry['uncompressed_size'] > self::MAX_UNCOMPRESSED_BYTES) {
            return null;
        }
        $off = (int) $entry['local_offset'];
        $len = strlen($zipBytes);
        if ($off + 30 > $len || substr($zipBytes, $off, 4) !== "\x50\x4b\x03\x04") {
            return null;
        }
        $lh = unpack('vnameLen/vextraLen', substr($zipBytes, $off + 26, 4));
        $dataOffset = $off + 30 + (int) $lh['nameLen'] + (int) $lh['extraLen'];
        $compSize = (int) $entry['compressed_size'];
        if ($dataOffset < 30 || $compSize < 0 || $dataOffset + $compSize > $len) {
            return null;
        }
        $comp = substr($zipBytes, $dataOffset, $compSize);
        if ((int) $entry['method'] === 0) {
            return $comp;
        }
        if ((int) $entry['method'] === 8 && function_exists('gzinflate')) {
            $out = @gzinflate($comp, self::MAX_UNCOMPRESSED_BYTES);
            return $out === false ? null : $out;
        }
        return null;
    }
}
