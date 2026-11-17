<?php

namespace App\Http\Requests\Dental;

use App\Enums\DentalAttachmentKind;
use App\Services\DentalAttachmentService;
use Illuminate\Validation\Rule;

class StoreAttachmentRequest extends DentalRequest
{
    protected string $ability = 'files';

    protected function prepareForValidation(): void
    {
        $this->blankToNull(['tooth', 'dental_plan_id', 'dental_plan_item_id', 'taken_on', 'signed_by', 'notes']);
    }

    public function rules(): array
    {
        $kind = DentalAttachmentKind::tryFrom((string) $this->input('kind'));

        return [
            'kind' => ['required', Rule::enum(DentalAttachmentKind::class)],
            'title' => ['required', 'string', 'max:150'],
            'file' => [$kind?->fileRequired() === false ? 'nullable' : 'required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:'.DentalAttachmentService::MAX_KB],
            'tooth' => $this->toothRule(),
            'taken_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'signed_by' => [$kind === DentalAttachmentKind::Consent ? 'required' : 'nullable', 'string', 'max:150'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'dental_plan_id' => $this->planRule(),
            'dental_plan_item_id' => $this->itemRule(),
        ];
    }

    public function messages(): array
    {
        return parent::messages() + [
            'file.required' => __('Choose a file to upload.'),
            'title.required' => __('Give the file a short title.'),
            'signed_by.required' => __('Write who gave the consent (the patient or a guardian).'),
            'taken_on.before_or_equal' => __('The date cannot be in the future.'),
        ];
    }
}
