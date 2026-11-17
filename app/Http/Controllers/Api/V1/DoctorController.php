<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\Api\DoctorResource;
use App\Models\Doctor;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class DoctorController extends ApiController
{
    /** Active doctors of the clinic, so an app can offer them when booking. Name and specialization only (no fees, phone or login). */
    public function index(): AnonymousResourceCollection
    {
        return DoctorResource::collection(Doctor::query()->active()->orderBy('name')->get(['id', 'name', 'specialization']));
    }
}
