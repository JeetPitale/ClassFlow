<?php
/**
 * Pure-PHP PDF Text Extractor
 *
 * Extracts readable text from text-based PDFs without external binaries or
 * Composer dependencies, compatible with both local PHP and Vercel PHP.
 * Supports FlateDecode, ASCIIHexDecode, ASCII85Decode, ToUnicode CMaps,
 * literal strings, hex strings, UTF-16BE, and TJ/Tj text operators.
 */

class PdfExtractor
{
    public const MAX_FILE_SIZE = 10485760; // 10 MB
    public const MIN_ALNUM_CHARS = 25;

    /**
     * Extract text from raw PDF binary bytes.
     *
     * @return array{ok: bool, text: string, error: ?string}
     */
    public static function extractText(string $pdfBytes): array
    {
        if (strlen($pdfBytes) === 0) {
            return ['ok' => false, 'text' => '', 'error' => 'The uploaded PDF file is empty.'];
        }

        if (strlen($pdfBytes) > self::MAX_FILE_SIZE) {
            return ['ok' => false, 'text' => '', 'error' => 'PDF exceeds the maximum allowed size of 10 MB.'];
        }

        // Verify PDF magic header within first 1024 bytes (per PDF spec)
        $headerWindow = substr($pdfBytes, 0, 1024);
        if (strpos($headerWindow, '%PDF-') === false) {
            return ['ok' => false, 'text' => '', 'error' => 'Invalid PDF file. Please upload a valid .pdf document.'];
        }

        // Reject encrypted PDFs cleanly
        if (preg_match('/\/Encrypt\s+\d+\s+\d+\s+R|\/Encrypt\s*<</', $pdfBytes)) {
            return [
                'ok' => false,
                'text' => '',
                'error' => 'This PDF appears to be encrypted or password-protected. Please upload an unlocked, text-based PDF.'
            ];
        }

        // Step 1: Parse all indirect objects and decode streams
        $objects = [];
        $cmaps = [];
        $fontToCmapRef = [];

        if (preg_match_all('/(\d+)\s+(\d+)\s+obj\b(.*?)endobj/s', $pdfBytes, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $m) {
                $objId = $m[1] . ' ' . $m[2];
                $body = $m[3];
                $streamData = null;
                $dict = $body;

                $streamPos = strpos($body, 'stream');
                if ($streamPos !== false) {
                    $dict = substr($body, 0, $streamPos);
                    $dataStart = $streamPos + 6;
                    if (isset($body[$dataStart]) && $body[$dataStart] === "\r") {
                        $dataStart++;
                    }
                    if (isset($body[$dataStart]) && $body[$dataStart] === "\n") {
                        $dataStart++;
                    }
                    $endStreamPos = strrpos($body, 'endstream');
                    if ($endStreamPos !== false && $endStreamPos >= $dataStart) {
                        $rawStream = substr($body, $dataStart, $endStreamPos - $dataStart);
                        // Strip single trailing EOL before endstream
                        $rawStream = rtrim($rawStream, "\r\n");
                        $streamData = self::decodeStream($rawStream, $dict);
                    }
                }

                $objects[$objId] = ['dict' => $dict, 'stream' => $streamData];

                if ($streamData !== null && (strpos($streamData, 'beginbfchar') !== false || strpos($streamData, 'beginbfrange') !== false)) {
                    $cmaps[$objId] = self::parseCMap($streamData);
                }

                if (preg_match('/\/ToUnicode\s+(\d+)\s+(\d+)\s+R/', $dict, $tuMatch)) {
                    $fontToCmapRef[$objId] = $tuMatch[1] . ' ' . $tuMatch[2];
                }
            }
        }

        // Map font resource aliases (e.g., /F1 -> objId) where present
        $aliasToCmap = [];
        foreach ($objects as $obj) {
            if (preg_match('/\/Font\s*<<(.*?)>>/s', $obj['dict'], $fontDictMatch)) {
                if (preg_match_all('/\/([A-Za-z0-9._-]+)\s+(\d+)\s+(\d+)\s+R/', $fontDictMatch[1], $fontRefs, PREG_SET_ORDER)) {
                    foreach ($fontRefs as $fr) {
                        $alias = $fr[1];
                        $refId = $fr[2] . ' ' . $fr[3];
                        if (isset($fontToCmapRef[$refId]) && isset($cmaps[$fontToCmapRef[$refId]])) {
                            $aliasToCmap[$alias] = $cmaps[$fontToCmapRef[$refId]];
                        }
                    }
                }
            }
        }

        // Step 2: Extract text from all content streams containing BT ... ET blocks
        $extractedParts = [];
        foreach ($objects as $obj) {
            $stream = $obj['stream'];
            if ($stream === null || $stream === '') {
                continue;
            }
            // Skip ToUnicode CMaps and pure font/metadata streams
            if (strpos($stream, 'beginbfchar') !== false || strpos($stream, 'beginbfrange') !== false) {
                continue;
            }
            if (strpos($stream, 'BT') === false || strpos($stream, 'ET') === false) {
                continue;
            }

            $chunk = self::extractTextFromContentStream($stream, $aliasToCmap);
            if ($chunk !== '') {
                $extractedParts[] = $chunk;
            }
        }

        // Fallback: scan top-level streams if indirect object regex missed compressed xref layouts
        if (empty($extractedParts)) {
            if (preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdfBytes, $rawStreams)) {
                foreach ($rawStreams[1] as $raw) {
                    $decoded = @gzuncompress($raw);
                    if ($decoded === false) {
                        $decoded = @gzinflate($raw);
                    }
                    if ($decoded === false) {
                        $decoded = $raw;
                    }
                    if (strpos($decoded, 'BT') !== false && strpos($decoded, 'ET') !== false) {
                        $chunk = self::extractTextFromContentStream($decoded, []);
                        if ($chunk !== '') {
                            $extractedParts[] = $chunk;
                        }
                    }
                }
            }
        }

        $text = implode("\n\n", $extractedParts);
        $text = self::normalizeText($text);

        $alnumCount = preg_match_all('/[A-Za-z0-9]/', $text);
        if ($alnumCount < self::MIN_ALNUM_CHARS) {
            return [
                'ok' => false,
                'text' => '',
                'error' => 'Could not extract readable text from this PDF. It may be a scanned/image-only PDF (OCR is not supported) or use an unsupported font encoding. Please upload a text-based PDF.'
            ];
        }

        return ['ok' => true, 'text' => $text, 'error' => null];
    }

    /**
     * Decode PDF stream filters (supports single or chained filters).
     */
    private static function decodeStream(string $data, string $dict): ?string
    {
        $filters = [];
        if (preg_match('/\/Filter\s*\[(.*?)\]/s', $dict, $fm)) {
            if (preg_match_all('/\/([A-Za-z0-9]+)/', $fm[1], $fn)) {
                $filters = $fn[1];
            }
        } elseif (preg_match('/\/Filter\s*\/([A-Za-z0-9]+)/', $dict, $fm)) {
            $filters = [$fm[1]];
        }

        $out = $data;
        foreach ($filters as $filter) {
            if ($filter === 'FlateDecode' || $filter === 'Fl') {
                $inflated = @gzuncompress($out);
                if ($inflated === false) {
                    $inflated = @gzinflate($out);
                }
                if ($inflated === false) {
                    $inflated = @gzuncompress(ltrim($out, "\r\n"));
                }
                if ($inflated === false) {
                    return null;
                }
                $out = $inflated;
            } elseif ($filter === 'ASCIIHexDecode' || $filter === 'AHx') {
                $out = self::decodeAsciiHex($out);
            } elseif ($filter === 'ASCII85Decode' || $filter === 'A85') {
                $out = self::decodeAscii85($out);
            } elseif (in_array($filter, ['DCTDecode', 'JPXDecode', 'CCITTFaxDecode', 'JBIG2Decode'], true)) {
                // Image streams contain no text
                return null;
            }
        }

        return $out;
    }

    private static function decodeAsciiHex(string $data): string
    {
        $hex = preg_replace('/[^0-9A-Fa-f]/', '', $data);
        if (strlen($hex) % 2 === 1) {
            $hex .= '0';
        }
        return hex2bin($hex) ?: '';
    }

    private static function decodeAscii85(string $data): string
    {
        $data = preg_replace('/\s+/', '', $data);
        $end = strpos($data, '~>');
        if ($end !== false) {
            $data = substr($data, 0, $end);
        }
        $data = str_replace('z', '!!!!!', $data);
        $out = '';
        $len = strlen($data);
        for ($i = 0; $i < $len; $i += 5) {
            $chunk = substr($data, $i, 5);
            $pad = 5 - strlen($chunk);
            if ($pad > 0) {
                $chunk .= str_repeat('u', $pad);
            }
            $val = 0;
            for ($j = 0; $j < 5; $j++) {
                $val = $val * 85 + (ord($chunk[$j]) - 33);
            }
            $bytes = pack('N', $val);
            $out .= ($pad > 0) ? substr($bytes, 0, 4 - $pad) : $bytes;
        }
        return $out;
    }

    /**
     * Parse PDF ToUnicode CMap mappings.
     */
    private static function parseCMap(string $cmapText): array
    {
        $map = [];

        if (preg_match_all('/beginbfchar(.*?)endbfchar/s', $cmapText, $blocks)) {
            foreach ($blocks[1] as $block) {
                if (preg_match_all('/<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]+)>/', $block, $pairs, PREG_SET_ORDER)) {
                    foreach ($pairs as $p) {
                        $src = strtoupper($p[1]);
                        $dst = self::utf16HexToUtf8($p[2]);
                        $map[$src] = $dst;
                    }
                }
            }
        }

        if (preg_match_all('/beginbfrange(.*?)endbfrange/s', $cmapText, $blocks)) {
            foreach ($blocks[1] as $block) {
                if (preg_match_all('/<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]+)>/', $block, $ranges, PREG_SET_ORDER)) {
                    foreach ($ranges as $r) {
                        $start = hexdec($r[1]);
                        $end = hexdec($r[2]);
                        $dstStart = hexdec($r[3]);
                        $hexLen = strlen($r[1]);
                        $count = min(max(0, $end - $start), 512);
                        for ($i = 0; $i <= $count; $i++) {
                            $srcKey = strtoupper(str_pad(dechex($start + $i), $hexLen, '0', STR_PAD_LEFT));
                            $map[$srcKey] = self::codePointToUtf8($dstStart + $i);
                        }
                    }
                }
            }
        }

        return $map;
    }

    /**
     * Extract text strings from BT ... ET sections in a content stream.
     */
    private static function extractTextFromContentStream(string $stream, array $aliasToCmap): string
    {
        $output = '';

        if (!preg_match_all('/\bBT\b(.*?)\bET\b/s', $stream, $blocks)) {
            return '';
        }

        foreach ($blocks[1] as $block) {
            $activeCmap = [];
            $lines = self::parseTextBlock($block, $aliasToCmap, $activeCmap);
            if ($lines !== '') {
                $output .= $lines . "\n";
            }
        }

        return trim($output);
    }

    private static function parseTextBlock(string $block, array $aliasToCmap, array &$activeCmap): string
    {
        $text = '';
        $len = strlen($block);
        $i = 0;
        $lastOperand = '';
        $lastArray = null;
        $wordBuf = '';

        while ($i < $len) {
            $ch = $block[$i];

            if (ctype_space($ch)) {
                $i++;
                continue;
            }

            // Comment
            if ($ch === '%') {
                while ($i < $len && $block[$i] !== "\n" && $block[$i] !== "\r") {
                    $i++;
                }
                continue;
            }

            // Literal string (...)
            if ($ch === '(') {
                $str = self::readLiteralString($block, $i);
                $lastOperand = $str;
                $lastArray = null;
                continue;
            }

            // Hex string <...> (skip dictionary <<...>>)
            if ($ch === '<') {
                if ($i + 1 < $len && $block[$i + 1] === '<') {
                    $i += 2;
                    continue;
                }
                $hex = self::readHexString($block, $i);
                $lastOperand = self::decodeHexOperand($hex, $activeCmap);
                $lastArray = null;
                continue;
            }

            // Array [...] for TJ operator
            if ($ch === '[') {
                $i++;
                $parts = [];
                while ($i < $len && $block[$i] !== ']') {
                    if (ctype_space($block[$i])) {
                        $i++;
                        continue;
                    }
                    if ($block[$i] === '(') {
                        $parts[] = ['t' => 's', 'v' => self::readLiteralString($block, $i)];
                    } elseif ($block[$i] === '<') {
                        $hex = self::readHexString($block, $i);
                        $parts[] = ['t' => 's', 'v' => self::decodeHexOperand($hex, $activeCmap)];
                    } elseif ($block[$i] === '-' || $block[$i] === '+' || $block[$i] === '.' || ctype_digit($block[$i])) {
                        $numStart = $i;
                        $i++;
                        while ($i < $len && (ctype_digit($block[$i]) || $block[$i] === '.')) {
                            $i++;
                        }
                        $parts[] = ['t' => 'n', 'v' => (float) substr($block, $numStart, $i - $numStart)];
                    } else {
                        $i++;
                    }
                }
                if ($i < $len && $block[$i] === ']') {
                    $i++;
                }
                $lastArray = $parts;
                continue;
            }

            // Font name /F1
            if ($ch === '/') {
                $i++;
                $nameStart = $i;
                while ($i < $len && !ctype_space($block[$i]) && strpos('()<>[]{}/%', $block[$i]) === false) {
                    $i++;
                }
                $wordBuf = substr($block, $nameStart, $i - $nameStart);
                continue;
            }

            // Single-quote operator ' (next line + show string)
            if ($ch === "'") {
                $i++;
                $text .= "\n" . $lastOperand;
                continue;
            }

            // Double-quote operator " (set spacing, next line + show string)
            if ($ch === '"') {
                $i++;
                $text .= "\n" . $lastOperand;
                continue;
            }

            // Bare operator or number
            $start = $i;
            while ($i < $len && !ctype_space($block[$i]) && strpos('()<>[]{}/%\'"', $block[$i]) === false) {
                $i++;
            }
            $tok = substr($block, $start, $i - $start);
            if ($tok === '') {
                $i++;
                continue;
            }

            if ($tok === 'Tf') {
                if ($wordBuf !== '' && isset($aliasToCmap[$wordBuf])) {
                    $activeCmap = $aliasToCmap[$wordBuf];
                } else {
                    $activeCmap = [];
                }
            } elseif ($tok === 'Tj') {
                $text .= $lastOperand;
                $lastOperand = '';
            } elseif ($tok === 'TJ' && is_array($lastArray)) {
                foreach ($lastArray as $part) {
                    if ($part['t'] === 's') {
                        $text .= $part['v'];
                    } elseif ($part['t'] === 'n' && $part['v'] <= -120) {
                        $text .= ' ';
                    }
                }
                $lastArray = null;
            } elseif ($tok === 'T*' || $tok === 'Td' || $tok === 'TD' || $tok === 'Tm') {
                if ($text !== '' && substr($text, -1) !== "\n" && substr($text, -1) !== ' ') {
                    $text .= "\n";
                }
            }
        }

        return $text;
    }

    private static function readLiteralString(string $data, int &$i): string
    {
        $i++; // skip '('
        $len = strlen($data);
        $depth = 1;
        $out = '';

        while ($i < $len && $depth > 0) {
            $c = $data[$i];
            if ($c === '\\') {
                $i++;
                if ($i >= $len) {
                    break;
                }
                $esc = $data[$i];
                if ($esc === 'n') {
                    $out .= "\n";
                } elseif ($esc === 'r') {
                    $out .= "\r";
                } elseif ($esc === 't') {
                    $out .= "\t";
                } elseif ($esc === 'b' || $esc === 'f') {
                    $out .= ' ';
                } elseif ($esc === "\n" || $esc === "\r") {
                    // line continuation
                } elseif (ctype_digit($esc)) {
                    $oct = $esc;
                    for ($k = 0; $k < 2 && $i + 1 < $len && ctype_digit($data[$i + 1]); $k++) {
                        $i++;
                        $oct .= $data[$i];
                    }
                    $out .= chr(octdec($oct) & 0xFF);
                } else {
                    $out .= $esc;
                }
                $i++;
                continue;
            }
            if ($c === '(') {
                $depth++;
                $out .= $c;
            } elseif ($c === ')') {
                $depth--;
                if ($depth > 0) {
                    $out .= $c;
                }
            } else {
                $out .= $c;
            }
            $i++;
        }

        return self::ensureUtf8($out);
    }

    private static function readHexString(string $data, int &$i): string
    {
        $i++; // skip '<'
        $len = strlen($data);
        $hex = '';
        while ($i < $len && $data[$i] !== '>') {
            if (ctype_xdigit($data[$i])) {
                $hex .= $data[$i];
            }
            $i++;
        }
        if ($i < $len && $data[$i] === '>') {
            $i++;
        }
        if (strlen($hex) % 2 === 1) {
            $hex .= '0';
        }
        return strtoupper($hex);
    }

    private static function decodeHexOperand(string $hex, array $cmap): string
    {
        if ($hex === '') {
            return '';
        }

        // Apply ToUnicode CMap when present (try 4-hex CID first, then 2-hex)
        if (!empty($cmap)) {
            $out = '';
            $sampleKeyLen = strlen((string) array_key_first($cmap));
            $step = ($sampleKeyLen === 4) ? 4 : 2;
            $len = strlen($hex);
            for ($i = 0; $i < $len; $i += $step) {
                $code = substr($hex, $i, $step);
                if (isset($cmap[$code])) {
                    $out .= $cmap[$code];
                } elseif (strlen($code) === 4 && isset($cmap[substr($code, 2, 2)])) {
                    $out .= $cmap[substr($code, 2, 2)];
                } else {
                    $byteVal = hexdec($code);
                    if ($byteVal >= 32 && $byteVal <= 126) {
                        $out .= chr($byteVal);
                    }
                }
            }
            return $out;
        }

        // UTF-16BE BOM
        if (strpos($hex, 'FEFF') === 0) {
            return self::utf16HexToUtf8(substr($hex, 4));
        }

        $bin = hex2bin($hex);
        return $bin !== false ? self::ensureUtf8($bin) : '';
    }

    private static function utf16HexToUtf8(string $hex): string
    {
        if (strlen($hex) % 2 === 1) {
            $hex .= '0';
        }
        $out = '';
        $len = strlen($hex);
        if ($len === 2) {
            return self::codePointToUtf8(hexdec($hex));
        }
        for ($i = 0; $i < $len; $i += 4) {
            $chunk = substr($hex, $i, 4);
            $cp = hexdec($chunk);
            if ($cp >= 0xD800 && $cp <= 0xDBFF && $i + 4 < $len) {
                $low = hexdec(substr($hex, $i + 4, 4));
                if ($low >= 0xDC00 && $low <= 0xDFFF) {
                    $cp = 0x10000 + (($cp - 0xD800) << 10) + ($low - 0xDC00);
                    $i += 4;
                }
            }
            $out .= self::codePointToUtf8($cp);
        }
        return $out;
    }

    private static function codePointToUtf8(int $cp): string
    {
        if ($cp < 0x80) {
            return chr($cp);
        }
        if ($cp < 0x800) {
            return chr(0xC0 | ($cp >> 6)) . chr(0x80 | ($cp & 0x3F));
        }
        if ($cp < 0x10000) {
            return chr(0xE0 | ($cp >> 12)) . chr(0x80 | (($cp >> 6) & 0x3F)) . chr(0x80 | ($cp & 0x3F));
        }
        if ($cp <= 0x10FFFF) {
            return chr(0xF0 | ($cp >> 18))
                . chr(0x80 | (($cp >> 12) & 0x3F))
                . chr(0x80 | (($cp >> 6) & 0x3F))
                . chr(0x80 | ($cp & 0x3F));
        }
        return '';
    }

    private static function ensureUtf8(string $str): string
    {
        // Strip non-printable control characters except newline/tab
        $cleaned = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $str);
        if (function_exists('mb_check_encoding') && !mb_check_encoding($cleaned, 'UTF-8')) {
            if (function_exists('mb_convert_encoding')) {
                $cleaned = mb_convert_encoding($cleaned, 'UTF-8', 'ISO-8859-1');
            }
        }
        return $cleaned;
    }

    private static function normalizeText(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $lines = array_map(function ($line) {
            return trim(preg_replace('/[ \t]+/', ' ', $line));
        }, explode("\n", $text));

        $result = [];
        $blankCount = 0;
        foreach ($lines as $line) {
            if ($line === '') {
                $blankCount++;
                if ($blankCount <= 1) {
                    $result[] = '';
                }
            } else {
                $blankCount = 0;
                $result[] = $line;
            }
        }

        return trim(implode("\n", $result));
    }
}
