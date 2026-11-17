<?php

namespace App\Http\Resources\Api;

use Illuminate\Http\Request;

/** The signed-in person: name, role, what they may do and where they work. No password hash, tokens, ids of the clinic or audit columns. @mixin \App\Models\User */
class UserResource extends ApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'role' => $this->role_name,
            'permissions' => $this->getAllPermissions()->pluck('name')->sort()->values()->all(),
            'doctor_id' => $this->doctorProfile?->id,
        ];
    }
}
