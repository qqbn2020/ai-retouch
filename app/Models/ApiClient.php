<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class ApiClient extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'tenant_id', 'name', 'app_key', 'app_secret_encrypted',
        'scopes', 'sandbox', 'status', 'last_used_at',
    ];

    protected $hidden = ['app_secret_encrypted'];

    protected function casts(): array
    {
        return [
            'scopes' => 'array',
            'sandbox' => 'boolean',
            'last_used_at' => 'datetime',
        ];
    }

    public function hasScope(string $scope): bool
    {
        return in_array('*', $this->scopes ?? [], true)
            || in_array($scope, $this->scopes ?? [], true);
    }
}
