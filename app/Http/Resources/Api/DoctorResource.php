<?php

namespace App\Http\Resources\Api;

use App\Models\Doctor;
use Illuminate\Http\Request;

/** @mixin Doctor */
class DoctorResource extends ApiResource
{
    public function toArray(Request $request): array
    {
        return ['id' => $this->id, 'name' => $this->name, 'specialization' => $this->specialization];
    }
}
