<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** 开放平台上传的图片资产（独立于批次，供单任务接口引用）。 */
class OpenAsset extends Model
{
    protected $fillable = [
        'tenant_id', 'api_client_id', 'path', 'original_name',
        'sha256', 'mime_type', 'size_bytes', 'status',
    ];
}
