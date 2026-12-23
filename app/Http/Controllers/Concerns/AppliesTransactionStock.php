<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Transaction;
use App\Services\StockService;

trait AppliesTransactionStock
{
    protected function applyTransactionStock(array $data, string $type, bool $reverse, StockService $stocks): void
    {
        $itemId = (int) $data['item_id'];
        $quantity = (int) $data['jumlah'];

        if ($type === 'masuk') {
            $reverse
                ? $stocks->subtract($itemId, (int) $data['location_id'], $quantity)
                : $stocks->add($itemId, (int) $data['location_id'], $quantity);

            return;
        }

        if ($type === 'keluar') {
            $reverse
                ? $stocks->add($itemId, (int) $data['location_id'], $quantity)
                : $stocks->subtract($itemId, (int) $data['location_id'], $quantity);

            return;
        }

        $stocks->transfer(
            $itemId,
            (int) ($reverse ? $data['location_to_id'] : $data['location_from_id']),
            (int) ($reverse ? $data['location_from_id'] : $data['location_to_id']),
            $quantity,
        );
    }

    protected function transactionAttributes(Transaction $transaction): array
    {
        return [
            'item_id' => $transaction->item_id,
            'location_id' => $transaction->location_id,
            'location_from_id' => $transaction->location_from_id,
            'location_to_id' => $transaction->location_to_id,
            'jumlah' => $transaction->jumlah,
        ];
    }
}
