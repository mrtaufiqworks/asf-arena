<?php
declare(strict_types=1);

namespace App\Security;

use App\Core\Env;
use App\Core\RuleException;

/**
 * Validates uploaded files by extension, size, real MIME (finfo), magic bytes and
 * structure; re-encodes images with GD (removes EXIF/metadata and any appended
 * payload). Never trusts the client-supplied name or type.
 *
 * Malware scanning: shared hosting generally offers no ClamAV API to PHP. If
 * CLAMSCAN_PATH is configured and executable, files are scanned; otherwise the
 * strict allowlist/re-encoding controls apply and the limitation is documented.
 */
final class UploadGuard
{
    public const POLICIES = [
        'document' => ['ext' => ['pdf', 'jpg', 'jpeg', 'png'], 'max' => 5 * 1024 * 1024],
        'image' => ['ext' => ['jpg', 'jpeg', 'png'], 'max' => 5 * 1024 * 1024],
        'logo' => ['ext' => ['jpg', 'jpeg', 'png'], 'max' => 5 * 1024 * 1024],
        'video' => ['ext' => ['mp4', 'mov', 'webm'], 'max' => 0],
    ];

    private const MIME = [
        'pdf' => ['application/pdf'],
        'jpg' => ['image/jpeg'], 'jpeg' => ['image/jpeg'],
        'png' => ['image/png'],
        'mp4' => ['video/mp4', 'application/mp4'], 'mov' => ['video/quicktime', 'video/mp4'],
        'webm' => ['video/webm', 'audio/webm'],
    ];

    /** Set false only by the automated test harness (files are not HTTP uploads there). */
    public static bool $requireHttpUpload = true;

    /**
     * @return array{data:string,mime:string,ext:string,size:int,sha256:string}
     */
    public static function accept(?array $file, string $policy): array
    {
        if (!$file) {
            throw new RuleException('upload.missing', [], 422);
        }
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new RuleException(($file['error'] ?? 0) === UPLOAD_ERR_INI_SIZE || ($file['error'] ?? 0) === UPLOAD_ERR_FORM_SIZE ? 'upload.too_large' : 'upload.failed', [], 422);
        }
        $tmp = (string)$file['tmp_name'];
        if (self::$requireHttpUpload && !is_uploaded_file($tmp)) {
            throw new RuleException('upload.failed', [], 422);
        }
        $p = self::POLICIES[$policy] ?? throw new \LogicException('policy');
        $max = $policy === 'video' ? Env::int('VIDEO_MAX_MB', 50) * 1024 * 1024 : $p['max'];
        $size = (int)filesize($tmp);
        if ($size <= 0 || $size > $max) {
            throw new RuleException('upload.too_large', ['mb' => (int)($max / 1048576)], 422);
        }
        $name = strtolower((string)($file['name'] ?? ''));
        if (preg_match('/\.(php\d?|phtml|phar|pht|cgi|pl|py|sh|exe|bat|cmd|js|html?|svg|htaccess|jsp|asp)(\.|$)/', $name)) {
            throw new RuleException('upload.type', [], 422);
        }
        $ext = pathinfo($name, PATHINFO_EXTENSION);
        if (!in_array($ext, $p['ext'], true)) {
            throw new RuleException('upload.type', [], 422);
        }
        $data = (string)file_get_contents($tmp);
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = (string)$finfo->buffer($data);
        if (!in_array($mime, self::MIME[$ext], true)) {
            throw new RuleException('upload.type', [], 422);
        }
        self::checkMagic($ext, $data);

        if ($ext === 'pdf') {
            self::checkPdf($data);
        } elseif (in_array($ext, ['jpg', 'jpeg', 'png'], true)) {
            [$data, $mime, $ext] = self::reencodeImage($data, $policy);
        }
        self::scan($tmp);
        return ['data' => $data, 'mime' => $mime, 'ext' => $ext === 'jpeg' ? 'jpg' : $ext, 'size' => strlen($data), 'sha256' => hash('sha256', $data)];
    }

    private static function checkMagic(string $ext, string $data): void
    {
        $ok = match ($ext) {
            'pdf' => str_starts_with($data, '%PDF-'),
            'jpg', 'jpeg' => str_starts_with($data, "\xFF\xD8\xFF"),
            'png' => str_starts_with($data, "\x89PNG\r\n\x1A\n"),
            'mp4', 'mov' => substr($data, 4, 4) === 'ftyp',
            'webm' => str_starts_with($data, "\x1A\x45\xDF\xA3"),
            default => false,
        };
        if (!$ok) {
            throw new RuleException('upload.type', [], 422);
        }
    }

    private static function checkPdf(string $data): void
    {
        if (!str_contains(substr($data, -2048), '%%EOF')) {
            throw new RuleException('upload.corrupt', [], 422);
        }
        // Active content is not needed for certificates/evidence: reject it.
        if (preg_match('#/(JavaScript|JS|Launch|EmbeddedFile|RichMedia|XFA)\b#', $data)) {
            throw new RuleException('upload.unsafe', [], 422);
        }
    }

    private static function reencodeImage(string $data, string $policy): array
    {
        $info = @getimagesizefromstring($data);
        if (!$info || $info[0] < 16 || $info[1] < 16 || $info[0] > 10000 || $info[1] > 10000 || $info[0] * $info[1] > 50_000_000) {
            throw new RuleException('upload.corrupt', [], 422);
        }
        $img = @imagecreatefromstring($data);
        if (!$img) {
            throw new RuleException('upload.corrupt', [], 422);
        }
        if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
            $exif = @exif_read_data('data://image/jpeg;base64,' . base64_encode($data));
            $o = (int)($exif['Orientation'] ?? 1);
            $img = match ($o) { 3 => imagerotate($img, 180, 0), 6 => imagerotate($img, -90, 0), 8 => imagerotate($img, 90, 0), default => $img };
        }
        $maxDim = $policy === 'logo' ? 800 : 1600;
        $w = imagesx($img);
        $h = imagesy($img);
        $scale = min(1, $maxDim / max($w, $h));
        $nw = max(1, (int)round($w * $scale));
        $nh = max(1, (int)round($h * $scale));
        $out = imagecreatetruecolor($nw, $nh);
        $keepAlpha = $policy === 'logo' && $info[2] === IMAGETYPE_PNG;
        if ($keepAlpha) {
            imagealphablending($out, false);
            imagesavealpha($out, true);
            imagefill($out, 0, 0, imagecolorallocatealpha($out, 0, 0, 0, 127));
        } else {
            imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
        }
        imagecopyresampled($out, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
        ob_start();
        if ($keepAlpha) {
            imagepng($out, null, 6);
            $mime = 'image/png';
            $ext = 'png';
        } else {
            imagejpeg($out, null, 85);
            $mime = 'image/jpeg';
            $ext = 'jpg';
        }
        $bin = (string)ob_get_clean();
        return [$bin, $mime, $ext];
    }

    private static function scan(string $path): void
    {
        $bin = Env::get('CLAMSCAN_PATH');
        if (!$bin || !is_executable($bin) || !function_exists('proc_open')) {
            return;
        }
        $proc = proc_open([$bin, '--no-summary', $path], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($proc)) {
            return;
        }
        stream_get_contents($pipes[1]);
        $code = proc_close($proc);
        if ($code === 1) {
            throw new RuleException('upload.unsafe', [], 422);
        }
    }

    public static function malwareScanningAvailable(): bool
    {
        $bin = Env::get('CLAMSCAN_PATH');
        return $bin && is_executable($bin);
    }
}
