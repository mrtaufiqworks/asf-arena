<?php
declare(strict_types=1);

namespace App\Core;

final class Response
{
    public int $status = 200;
    public array $headers = [];
    public string $body = '';
    /** @var callable|null */
    public $stream = null;
    public array $cookies = [];

    public static function html(string $html, int $status = 200): self
    {
        $r = new self();
        $r->status = $status;
        $r->body = $html;
        $r->headers['Content-Type'] = 'text/html; charset=utf-8';
        return $r;
    }

    public static function json(mixed $data, int $status = 200): self
    {
        $r = new self();
        $r->status = $status;
        $r->body = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR);
        $r->headers['Content-Type'] = 'application/json; charset=utf-8';
        return $r;
    }

    /** Only same-origin relative paths are accepted (open-redirect protection). */
    public static function redirect(string $path, int $status = 303): self
    {
        if (!preg_match('#^/(?![/\\\\])[^\r\n]*$#', $path)) {
            $path = '/';
        }
        $r = new self();
        $r->status = $status;
        $r->headers['Location'] = $path;
        return $r;
    }

    public static function download(string $content, string $filename, string $mime, bool $inline = false): self
    {
        $r = new self();
        $r->body = $content;
        $safe = preg_replace('/[^A-Za-z0-9._-]/', '_', $filename);
        $r->headers['Content-Type'] = $mime;
        $r->headers['Content-Disposition'] = ($inline ? 'inline' : 'attachment') . '; filename="' . $safe . '"';
        $r->headers['Cache-Control'] = 'private, no-store';
        $r->headers['X-Content-Type-Options'] = 'nosniff';
        return $r;
    }

    public function header(string $k, string $v): self
    {
        if (preg_match('/[\r\n]/', $k . $v)) {
            throw new \InvalidArgumentException('Header injection');
        }
        $this->headers[$k] = $v;
        return $this;
    }

    public function send(): void
    {
        if (!headers_sent()) {
            http_response_code($this->status);
            foreach ($this->headers as $k => $v) {
                header($k . ': ' . $v, true);
            }
        }
        if ($this->stream) {
            ($this->stream)();
            return;
        }
        echo $this->body;
    }
}
