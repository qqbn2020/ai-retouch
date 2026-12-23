<?php

namespace Tests\Feature;

use App\Models\LabelConfig;
use App\Services\Compliance\AiContentLabeler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AiContentLabelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(\DatabaseSeeder::class);
    }

    private function makePng(int $width = 200, int $height = 120): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, imagecolorallocate($image, 240, 240, 240));
        ob_start();
        imagepng($image);
        $binary = ob_get_clean();
        imagedestroy($image);

        return $binary;
    }

    private function makeJpeg(int $width = 200, int $height = 120): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, imagecolorallocate($image, 240, 240, 240));
        ob_start();
        imagejpeg($image);
        $binary = ob_get_clean();
        imagedestroy($image);

        return $binary;
    }

    public function test_png_gets_explicit_watermark_and_implicit_text_chunks(): void
    {
        $source = 'uploads/1/batch/source.png';
        Storage::put($source, $this->makePng());
        $original = Storage::get($source);

        $result = app(AiContentLabeler::class)->label($source, 0, [
            'content_id' => 'image-42',
            'provider_code' => 'vendor_x',
        ]);

        $this->assertNotSame($source, $result);
        $labeled = Storage::get($result);
        $this->assertStringStartsWith("\x89PNG\r\n\x1a\n", $labeled);
        $this->assertNotSame($original, $labeled, '显式水印应改变图像像素');
        $this->assertStringContainsString('AIGC', $labeled);
        $this->assertStringContainsString('AIGCProvider', $labeled);
        $this->assertStringContainsString('vendor_x', $labeled);
        $this->assertStringContainsString('image-42', $labeled);
        $this->assertNotFalse(@getimagesizefromstring($labeled), '标识后仍为合法图片');
    }

    public function test_jpeg_gets_xmp_implicit_metadata(): void
    {
        $source = 'uploads/1/batch/source.jpg';
        Storage::put($source, $this->makeJpeg());

        $result = app(AiContentLabeler::class)->label($source, 0, ['content_id' => 'task-99']);

        $labeled = Storage::get($result);
        $this->assertStringStartsWith("\xFF\xD8", $labeled);
        $this->assertStringContainsString('http://ns.adobe.com/xap/1.0/', $labeled);
        $this->assertStringContainsString('AIGCContentId', $labeled);
        $this->assertStringContainsString('task-99', $labeled);
        $this->assertNotFalse(@getimagesizefromstring($labeled));
    }

    public function test_disabled_config_returns_original_path(): void
    {
        LabelConfig::whereNull('tenant_id')->update(['explicit_enabled' => false, 'implicit_enabled' => false]);
        $source = 'uploads/1/batch/source.png';
        Storage::put($source, $this->makePng());

        $result = app(AiContentLabeler::class)->label($source, 0);

        $this->assertSame($source, $result);
    }

    public function test_unreachable_result_degrades_gracefully(): void
    {
        $source = 'https://mock.local/results/fake.png';

        $result = app(AiContentLabeler::class)->label($source, 0);

        $this->assertSame($source, $result);
    }
}
