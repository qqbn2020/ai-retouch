<?php

namespace App\Enums;

enum CapabilityCode: string
{
    case Cutout = 'cutout';
    case PortraitRetouch = 'portrait_retouch';
    case BodyShape = 'body_shape';
    case SkinTone = 'skin_tone';
    case ClothingReshape = 'clothing_reshape';
    case HairRemoval = 'hair_removal';
    case SeaRepair = 'sea_repair';
    case GrassRepair = 'grass_repair';
    case BeachRepair = 'beach_repair';
    case Composite = 'composite';
    case ColorMatch = 'color_match';
    case BackgroundReplace = 'background_replace';
    case Upscale = 'upscale';
    case Effect = 'effect';
    case IdPhoto = 'id_photo';

    public function label(): string
    {
        return match ($this) {
            self::Cutout => '智能抠图',
            self::PortraitRetouch => '人像修复',
            self::BodyShape => '美体美型',
            self::SkinTone => '肤色统一',
            self::ClothingReshape => '服装整形',
            self::HairRemoval => '一键去体毛',
            self::SeaRepair => '海景修复',
            self::GrassRepair => '草坪修复',
            self::BeachRepair => '沙滩修复',
            self::Composite => '图像合成',
            self::ColorMatch => 'AI 追色',
            self::BackgroundReplace => '一键换背景',
            self::Upscale => '图片放大',
            self::Effect => '一键特效',
            self::IdPhoto => '证件照',
        };
    }

    public function category(): string
    {
        return match ($this) {
            self::Cutout, self::BackgroundReplace, self::Composite => '基础',
            self::PortraitRetouch, self::BodyShape, self::SkinTone,
            self::ClothingReshape, self::HairRemoval, self::IdPhoto => '人像',
            self::SeaRepair, self::GrassRepair, self::BeachRepair => '场景',
            self::ColorMatch, self::Upscale, self::Effect => '特效',
        };
    }
}
