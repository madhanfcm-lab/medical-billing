<?php

namespace App\Http\Requests\Doctors;

use App\Enums\Role;
use App\Models\Doctor;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/** Giving a doctor a login: create a new one, or link an existing doctor-role user who is not yet linked to another doctor. */
class DoctorLoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('users.manage');
    }

    public function rules(): array
    {
        if ($this->input('mode') === 'link') {
            return [
                'mode' => ['required', 'in:link'],
                'user_id' => ['required', 'integer', Rule::exists('users', 'id')->where(fn ($q) => $q->where('organization_id', $this->user()->organization_id)->whereNull('deleted_at'))],
            ];
        }

        return [
            'mode' => ['required', 'in:create'],
            'email' => ['required', 'email:rfc', 'max:255', 'lowercase', Rule::unique(User::class)],
            'password' => ['required', 'confirmed', Password::defaults()],
            'branches' => ['required', 'array', 'min:1'],
            'branches.*' => ['integer', org_exists('branches')->where('is_active', true)],
        ];
    }

    public function after(): array
    {
        return [function ($v) {
            if ($v->errors()->isNotEmpty()) {
                return;
            }
            /** @var Doctor $doctor */
            $doctor = $this->route('doctor');
            if ($doctor->user_id !== null) {
                $v->errors()->add('mode', __(':v1 already has a login.', ['v1' => $doctor->name]));

                return;
            }
            if ($this->input('mode') === 'link') {
                $u = User::query()->find($this->input('user_id'));
                if (! $u || ! $u->hasRole(Role::Doctor->value)) {
                    $v->errors()->add('user_id', __('Only a user with the Doctor role can be linked to a doctor.'));
                } elseif (Doctor::withTrashed()->where('user_id', $u->id)->exists()) {
                    $v->errors()->add('user_id', __('That login already belongs to another doctor.'));
                }
            }
        }];
    }

    public function messages(): array
    {
        return [
            'email.unique' => __('A user with this e-mail already exists.'), 'password.confirmed' => __('Password confirmation does not match.'),
            'branches.required' => __('Choose at least one branch this doctor works in.'),
        ];
    }
}
