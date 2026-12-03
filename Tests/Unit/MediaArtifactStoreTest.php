<?php

namespace App\Apps\CmsproAibase\Tests\Unit;

use App\Apps\CmsproAibase\Services\MediaArtifactStore;
use PHPUnit\Framework\TestCase;

/**
 * 生成结果工件存储测试
 *
 * 覆盖：保存回读往返、未识别 mime 拒绝、非法 b64 拒绝、目录穿越拦截、
 * 非工件目录内的真实文件拒绝。测试用独立临时目录，不污染正式存储。
 */
class MediaArtifactStoreTest extends TestCase
{
    protected string $dir;

    protected MediaArtifactStore $store;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = sys_get_temp_dir() . '/aibase-artifact-test-' . bin2hex(random_bytes(4));
        mkdir($this->dir, 0777, true);

        $this->store = new MediaArtifactStore($this->dir);
    }

    protected function tearDown(): void
    {
        // 递归清理临时目录：文件与目录分开处理，避免 rmdir 作用于文件产生 PHP 警告
        if (is_dir($this->dir)) {
            foreach (glob($this->dir . '/*/*') ?: [] as $file) {
                if (is_file($file)) {
                    @unlink($file);
                }
            }
            foreach (glob($this->dir . '/*') ?: [] as $entry) {
                if (is_file($entry)) {
                    @unlink($entry);
                } elseif (is_dir($entry)) {
                    @rmdir($entry);
                }
            }
            @rmdir($this->dir);
        }

        parent::tearDown();
    }

    public function test_png_保存与回读往返(): void
    {
        // 1x1 PNG
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', true);

        $relative = $this->store->save(base64_encode($png), 'image/png');

        $this->assertNotNull($relative);
        $this->assertMatchesRegularExpression('#^\d{8}/[A-Za-z0-9._-]+\.png$#', $relative);

        $resolved = $this->store->resolve($relative);

        $this->assertNotNull($resolved);
        $this->assertFileExists($resolved['path']);
        $this->assertSame('image/png', $resolved['mime']);
        $this->assertSame($png, file_get_contents($resolved['path']));
    }

    public function test_mp4_与音频扩展名映射(): void
    {
        $relative = $this->store->save(base64_encode('fake-video'), 'video/mp4');
        $this->assertMatchesRegularExpression('#\.mp4$#', (string) $relative);

        $audio = $this->store->save(base64_encode('fake-audio'), 'audio/mpeg');
        $this->assertMatchesRegularExpression('#\.mp3$#', (string) $audio);
    }

    public function test_未识别的mime拒绝保存(): void
    {
        $this->assertNull($this->store->save(base64_encode('data'), 'application/octet-stream'));
    }

    public function test_非法base64拒绝保存(): void
    {
        $this->assertNull($this->store->save('not-valid-base64!!!', 'image/png'));
        $this->assertNull($this->store->save(base64_encode(''), 'image/png'));
    }

    public function test_目录穿越路径被拒绝(): void
    {
        // 伪造一个工件目录之外的文件
        file_put_contents($this->dir . '/secret.txt', 'secret');

        $this->assertNull($this->store->resolve('../secret.txt'));
        $this->assertNull($this->store->resolve('..\\secret.txt'));
        $this->assertNull($this->store->resolve('secret.txt'));
    }

    public function test_不存在的路径返回null(): void
    {
        $this->assertNull($this->store->resolve('20260101/not-exist.mp4'));
    }
}
