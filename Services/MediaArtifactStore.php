<?php

namespace App\Apps\CmsproAibase\Services;

use Throwable;

/**
 * AI 生成结果工件存储
 *
 * 图像 / 视频 / 音频的 base64 结果落盘到本地存储，调用日志只记录
 * 相对路径（artifact），日志详情页经受权限保护的端点回放预览——
 * 避免大体积 base64 撑爆日志表，又能从日志追溯生成结果。
 */
class MediaArtifactStore
{
    /** mime → 扩展名 */
    protected const EXT_MAP = [
        'image/png' => 'png',
        'image/jpeg' => 'jpg',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
        'video/mp4' => 'mp4',
        'video/webm' => 'webm',
        'audio/mpeg' => 'mp3',
        'audio/wav' => 'wav',
        'audio/x-wav' => 'wav',
        'audio/ogg' => 'ogg',
        'audio/mp4' => 'm4a',
        'audio/aac' => 'aac',
        'audio/flac' => 'flac',
    ];

    /** mime ← 扩展名（回放时按文件推断） */
    protected const MIME_MAP = [
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'webp' => 'image/webp',
        'gif' => 'image/gif',
        'mp4' => 'video/mp4',
        'webm' => 'video/webm',
        'mp3' => 'audio/mpeg',
        'wav' => 'audio/wav',
        'ogg' => 'audio/ogg',
        'm4a' => 'audio/mp4',
        'aac' => 'audio/aac',
        'flac' => 'audio/flac',
    ];

    /** 相对路径格式：YYYYMMDD/文件名.扩展名 */
    protected const RELATIVE_PATTERN = '#^\d{8}/[A-Za-z0-9._-]+\.[a-z0-9]{2,5}$#';

    public function __construct(protected string $basePath)
    {
    }

    /**
     * 默认实例：写入 storage/app/cmspro-aibase/artifacts
     */
    public static function default(): static
    {
        return new static(storage_path('app/cmspro-aibase/artifacts'));
    }

    /**
     * 保存 base64 结果
     *
     * @param string $b64 base64 内容
     * @param string $mime 媒体类型，决定扩展名；未识别的类型拒绝保存
     * @return string|null 相对路径（YYYYMMDD/name.ext），失败返回 null
     */
    public function save(string $b64, string $mime): ?string
    {
        $binary = base64_decode($b64, true);

        if ($binary === false || $binary === '') {
            return null;
        }

        $ext = static::EXT_MAP[strtolower(trim($mime))] ?? null;

        if ($ext === null) {
            return null;
        }

        try {
            $dir = date('Ymd');
            $fullDir = $this->basePath . '/' . $dir;

            if (! is_dir($fullDir) && ! mkdir($fullDir, 0755, true) && ! is_dir($fullDir)) {
                return null;
            }

            $name = date('His') . '-' . bin2hex(random_bytes(6)) . '.' . $ext;
            file_put_contents($fullDir . '/' . $name, $binary);

            return $dir . '/' . $name;
        } catch (Throwable) {
            // 磁盘故障不能影响调用本身：日志降级为「内容已省略」占位
            return null;
        }
    }

    /**
     * 解析相对路径为绝对路径与 mime
     *
     * 严格校验路径格式并 realpath 防目录穿越；
     *
     * @return array{path:string, mime:string}|null
     */
    public function resolve(string $relative): ?array
    {
        $relative = str_replace('\\', '/', trim($relative));

        if (preg_match(static::RELATIVE_PATTERN, $relative) !== 1) {
            return null;
        }

        $realBase = realpath($this->basePath);
        $realFile = realpath($this->basePath . '/' . $relative);

        if ($realBase === false || $realFile === false || ! str_starts_with($realFile, $realBase . DIRECTORY_SEPARATOR)) {
            return null;
        }

        $ext = strtolower(pathinfo($realFile, PATHINFO_EXTENSION));

        return [
            'path' => $realFile,
            'mime' => static::MIME_MAP[$ext] ?? 'application/octet-stream',
        ];
    }
}
