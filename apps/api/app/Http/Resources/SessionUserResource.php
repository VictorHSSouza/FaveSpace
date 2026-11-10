<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SessionUserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'name' => $this->name, 'email' => $this->email,
            'email_verified_at' => $this->email_verified_at,
            'username' => $this->username, 'bio' => $this->bio, 'avatar' => $this->avatar,
            'created_at' => $this->created_at, 'updated_at' => $this->updated_at,
            'permissions' => $this->getAllPermissions()->pluck('name')->sort()->values(),
        ];
    }
}
