<?php

namespace App\Http\Requests;

use App\Models\Transaction;
use Illuminate\Foundation\Http\FormRequest;

class UpdateTransactionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $transaction = $this->route('transaction');

        $rules = [
            'tanggal' => ['required', 'date'],
            'item_id' => ['required', 'exists:items,id'],
            'jumlah' => ['required', 'integer', 'min:1'],
            'keterangan' => ['nullable', 'string'],
        ];

        if ($transaction instanceof Transaction && $transaction->tipe === 'masuk') {
            return $rules + [
                'location_id' => ['required', 'exists:locations,id'],
                'sumber_supplier' => ['nullable', 'string', 'max:255'],
                'no_dokumen' => ['nullable', 'string', 'max:255'],
            ];
        }

        if ($transaction instanceof Transaction && $transaction->tipe === 'keluar') {
            return $rules + [
                'location_id' => ['required', 'exists:locations,id'],
                'nama_pengambil' => ['required', 'string', 'max:255'],
                'keperluan' => ['nullable', 'string', 'max:255'],
            ];
        }

        return $rules + [
            'location_from_id' => ['required', 'exists:locations,id', 'different:location_to_id'],
            'location_to_id' => ['required', 'exists:locations,id'],
        ];
    }
}
