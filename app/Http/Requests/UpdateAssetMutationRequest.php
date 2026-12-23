<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAssetMutationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $mutation = $this->route('mutation');

        return [
            'to_location_id' => [
                'required',
                'exists:locations,id',
                Rule::notIn([$mutation?->from_location_id]),
            ],
            'tanggal' => ['required', 'date'],
            'pj_baru' => ['nullable', 'string', 'max:255'],
            'keterangan' => ['nullable', 'string'],
        ];
    }

    public function messages(): array
    {
        return ['to_location_id.not_in' => 'Lokasi tujuan harus berbeda dari lokasi asal.'];
    }
}
