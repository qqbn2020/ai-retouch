<?php

namespace App\Services\Compliance;

use App\Models\LabelConfig;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * AI 生成合成内容标识落地（显式 + 隐式）。
 *
 * 显式标识：在输出图片四角之一绘制半透明底纹与文字。
 * 隐式标识：PNG 写 tEXt chunk，JPEG 写 APP1/XMP 元数据段，
 *           字段键名由 label_configs.implicit_fields 定义。
 *
 * 无法读取或处理结果图时优雅降级返回原地址，不阻断修图主流程。
 */
class AiContentLabeler
{
    public function __construct(private readonly ?string $disk = null) {}

    /**
     * 对结果图添加显式与隐式标识，返回可访问的结果路径。
     *
     * @param  string  $resultUrl  结果图 URL 或 Storage 相对路径
     * @param  array{content_id?:string, provider_code?:string, task_no?:string}  $context
     */
    public function label(string $resultUrl, int $tenantId, array $context = []): string
    {
        if (! config('ai.label.enabled', true)) {
            return $resultUrl;
        }

        $config = $this->resolveConfig($tenantId);
        if (! $config || (! $config->explicit_enabled && ! $config->implicit_enabled)) {
            return $resultUrl;
        }

        if ($this->shouldSkip($resultUrl)) {
            return $resultUrl;
        }

        try {
            [$binary, $extension] = $this->loadImage($resultUrl);
            $mime = $extension === 'jpg' ? 'image/jpeg' : 'image/png';

            if ($config->explicit_enabled) {
                $binary = $this->applyExplicit($binary, $extension, $config);
            }

            if ($config->implicit_enabled) {
                $binary = $this->applyImplicit($binary, $extension, $config, $context, $tenantId);
            }

            $path = 'labeled/'.$tenantId.'/'.date('Ymd').'/'
                .hash('sha256', $resultUrl.json_encode($context)).'.'.$extension;

            Storage::disk($this->disk)->put($path, $binary);

            // 与 images.original_path / BatchController::readResult 保持一致，返回 Storage 相对路径
            return $path;
        } catch (Throwable $e) {
            Log::warning('AI 内容标识处理失败，已降级返回原结果', [
                'result_url' => $resultUrl,
                'tenant_id' => $tenantId,
                'error' => $e->getMessage(),
            ]);

            return $resultUrl;
        }
    }

    /** 租户专属配置优先，回退全局配置 */
    public function resolveConfig(int $tenantId): ?LabelConfig
    {
        return LabelConfig::where('tenant_id', $tenantId)->first()
            ?? LabelConfig::whereNull('tenant_id')->first();
    }

    private function shouldSkip(string $url): bool
    {
        foreach (config('ai.label.skip_hosts', ['mock.local']) as $host) {
            if (str_contains($url, $host)) {
                return true;
            }
        }

        return false;
    }

    /** @return array{0:string, 1:string} [二进制内容, png|jpg] */
    private function loadImage(string $source): array
    {
        if (str_starts_with($source, 'http://') || str_starts_with($source, 'https://')) {
            $response = Http::timeout(10)->get($source);
            if (! $response->successful()) {
                throw new RuntimeException('下载结果图失败：HTTP '.$response->status());
            }
            $binary = $response->body();
        } else {
            $disk = Storage::disk($this->disk);
            if (! $disk->exists($source)) {
                throw new RuntimeException('结果文件不存在：'.$source);
            }
            $binary = $disk->get($source);
        }

        $info = @getimagesizefromstring($binary);
        if ($info === false) {
            throw new RuntimeException('无法识别图片格式');
        }

        $extension = match ($info['mime'] ?? '') {
            'image/png' => 'png',
            'image/jpeg' => 'jpg',
            default => throw new RuntimeException('不支持的图片格式：'.($info['mime'] ?? 'unknown')),
        };

        return [$binary, $extension];
    }

    private function applyExplicit(string $binary, string $extension, LabelConfig $config): string
    {
        $image = $extension === 'png'
            ? @imagecreatefromstring($binary)
            : @imagecreatefromstring($binary);

        if (! $image) {
            throw new RuntimeException('GD 无法解析图片');
        }

        imagealphablending($image, true);
        imagesavealpha($image, true);

        $width = imagesx($image);
        $height = imagesy($image);
        $fontSize = max(12, min(48, (int) $config->explicit_font_size));
        $text = $config->explicit_text ?: 'AI生成合成';
        $fontPath = $this->findFont();
        $useTtf = $fontPath !== null;

        if ($useTtf) {
            $box = imagettfbbox($fontSize, 0, $fontPath, $text);
            $textWidth = max(1, abs($box[2] - $box[0]));
            $textHeight = max(1, abs($box[7] - $box[1]));
            $baselineOffset = (int) ($box[1] ?? 0);
        } else {
            // 内置字体不支持中文，回退英文文案
            $text = 'AI Generated';
            $scale = max(1, min(5, (int) round($fontSize / 6)));
            $textWidth = imagefontwidth($scale) * strlen($text);
            $textHeight = imagefontheight($scale);
            $baselineOffset = 0;
        }

        $padding = 10;
        $boxWidth = $textWidth + $padding * 2;
        $boxHeight = $textHeight + $padding * 2;
        [$x, $y] = $this->position(
            $config->explicit_position,
            $width,
            $height,
            $boxWidth,
            $boxHeight,
        );

        $bg = imagecolorallocatealpha($image, 0, 0, 0, 70);
        imagefilledrectangle($image, $x, $y, $x + $boxWidth, $y + $boxHeight, $bg);

        $rgb = $this->hexToRgb($config->explicit_color ?: '#FFFFFF');
        $fg = imagecolorallocatealpha($image, $rgb[0], $rgb[1], $rgb[2], 0);

        if ($useTtf) {
            imagettftext($image, $fontSize, 0, $x + $padding, $y + $padding + $textHeight - $baselineOffset, $fg, $fontPath, $text);
        } else {
            imagestring($image, $scale, $x + $padding, $y + $padding, $text, $fg);
        }

        ob_start();
        if ($extension === 'png') {
            imagepng($image);
        } else {
            imagejpeg($image, null, 92);
        }
        $result = ob_get_clean();
        imagedestroy($image);

        return $result;
    }

    /** @return array{0:int, 1:int} */
    private function position(string $position, int $width, int $height, int $boxWidth, int $boxHeight): array
    {
        $margin = 12;
        $right = max(0, $width - $boxWidth - $margin);
        $bottom = max(0, $height - $boxHeight - $margin);

        return match ($position) {
            'bottom_left' => [$margin, $bottom],
            'top_right' => [$right, $margin],
            'top_left' => [$margin, $margin],
            default => [$right, $bottom],
        };
    }

    private function applyImplicit(
        string $binary,
        string $extension,
        LabelConfig $config,
        array $context,
        int $tenantId,
    ): string {
        $fields = $config->implicit_fields ?? [];
        $attribute = (string) ($fields['attribute'] ?? 'AI生成合成');
        $providerKey = (string) ($fields['provider_code_field'] ?? 'AIGCProvider');
        $contentIdKey = (string) ($fields['content_id_field'] ?? 'AIGCContentId');

        $metadata = [
            $attribute === 'AI生成合成' ? 'AIGC' : 'AIGCAttribute' => $attribute,
            $providerKey => (string) ($context['provider_code'] ?? $config->provider_code ?? 'unknown'),
            $contentIdKey => (string) ($context['content_id'] ?? $context['task_no'] ?? 'tenant-'.$tenantId),
            'LabelVersion' => '1.0',
        ];

        return $extension === 'png'
            ? $this->injectPngTextChunks($binary, $metadata)
            : $this->injectJpegXmp($binary, $metadata);
    }

    /** 在 PNG IHDR 之后插入标准 tEXt chunk */
    private function injectPngTextChunks(string $binary, array $metadata): string
    {
        $signature = "\x89PNG\r\n\x1a\n";
        if (! str_starts_with($binary, $signature)) {
            throw new RuntimeException('非法 PNG 文件头');
        }

        $ihdrEnd = strlen($signature) + 4 + 4 + 13 + 4; // 签名 + 长度 + IHDR + 数据 + CRC
        $chunks = '';
        foreach ($metadata as $key => $value) {
            $data = preg_replace('/[^\x20-\x7E]/', '', (string) $key)."\0".mb_substr((string) $value, 0, 200);
            $chunks .= pack('N', strlen($data)).'tEXt'.$data.pack('N', crc32('tEXt'.$data));
        }

        return substr($binary, 0, $ihdrEnd).$chunks.substr($binary, $ihdrEnd);
    }

    /** 在 JPEG SOI 之后插入 APP1/XMP 段 */
    private function injectJpegXmp(string $binary, array $metadata): string
    {
        if (! str_starts_with($binary, "\xFF\xD8")) {
            throw new RuntimeException('非法 JPEG 文件头');
        }

        $xmp = "<?xpacket begin=\"\" id=\"W5M0MpCehiHzreSzNTczkc9d\"?>"
            .'<x:xmpmeta xmlns:x="adobe:ns:meta/">'
            .'<rdf:RDF xmlns:rdf="http://www.w3.org/1999/02/22-rdf-syntax-ns#">'
            .'<rdf:Description rdf:about="" xmlns:aigc="https://www.aigc.label/1.0/">';

        foreach ($metadata as $key => $value) {
            $safeKey = preg_replace('/[^A-Za-z0-9_]/', '', (string) $key);
            $safeVal = htmlspecialchars((string) $value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
            $xmp .= '<aigc:'.$safeKey.'>'.$safeVal.'</aigc:'.$safeKey.'>';
        }

        $xmp .= '</rdf:Description></rdf:RDF></x:xmpmeta><?xpacket end="w"?>';
        $payload = "http://ns.adobe.com/xap/1.0/\0".$xmp;
        $segment = "\xFF\xE1".pack('n', strlen($payload) + 2).$payload;

        return substr($binary, 0, 2).$segment.substr($binary, 2);
    }

    private function findFont(): ?string
    {
        $candidates = array_filter([
            config('ai.label.font_path'),
            'C:/Windows/Fonts/msyh.ttc',
            'C:/Windows/Fonts/simhei.ttf',
            '/usr/share/fonts/opentype/noto/NotoSansCJK-Regular.ttc',
            '/usr/share/fonts/truetype/wqy/wqy-microhei.ttc',
        ]);

        foreach ($candidates as $path) {
            if (is_string($path) && is_file($path)) {
                return $path;
            }
        }

        return null;
    }

    /** @return array{0:int, 1:int, 2:int} */
    private function hexToRgb(string $hex): array
    {
        $hex = ltrim($hex, '#');
        if (strlen($hex) !== 6) {
            return [255, 255, 255];
        }

        return [
            hexdec(substr($hex, 0, 2)),
            hexdec(substr($hex, 2, 2)),
            hexdec(substr($hex, 4, 2)),
        ];
    }
}
