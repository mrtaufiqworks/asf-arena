<?php
declare(strict_types=1);

namespace App\Core;

/** Plain-PHP templates in resources/views. All dynamic output must use e(). */
final class View
{
    public static array $shared = [];

    public static function render(string $template, array $data = [], ?string $layout = null): string
    {
        $content = self::renderFile($template, $data);
        if ($layout !== null) {
            return self::renderFile($layout, array_merge($data, ['content' => $content]));
        }
        return $content;
    }

    public static function partial(string $template, array $data = []): string
    {
        return self::renderFile($template, $data);
    }

    private static function renderFile(string $template, array $data): string
    {
        if (!preg_match('#^[a-z0-9_/-]+$#', $template)) {
            throw new \InvalidArgumentException('Bad template');
        }
        $file = ASF_BASE . '/resources/views/' . $template . '.php';
        if (!is_file($file)) {
            throw new \RuntimeException('Template missing: ' . $template);
        }
        $data = array_merge(self::$shared, $data);
        $render = static function (string $__file, array $__data): string {
            extract($__data, EXTR_SKIP);
            ob_start();
            try {
                include $__file;
            } catch (\Throwable $ex) {
                ob_end_clean();
                throw $ex;
            }
            return (string)ob_get_clean();
        };
        return $render($file, $data);
    }
}
