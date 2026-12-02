<?php

namespace App\Services\Analytics\Performance;

use App\Models\Holding;
use App\Models\InvestmentTransaction;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

class HistoricalQuantityService
{
    /**
     * @var array<string, Collection<int, InvestmentTransaction>>|null
     */
    private ?array $preloadedTransactions = null;

    /**
     * @param Collection<int, InvestmentTransaction> $transactions
     */
    public function preload(Collection $transactions): void
    {
        $grouped = [];

        foreach ($transactions as $transaction) {
            $key = $transaction->investment_account_id
                .'|'.($transaction->security_id ?? 'null');

            $grouped[$key] ??= collect();
            $grouped[$key]->push($transaction);
        }

        foreach ($grouped as $key => $rows) {
            $grouped[$key] = $rows
                ->sortByDesc(
                    fn (InvestmentTransaction $transaction): string =>
                        $transaction->transaction_date->format('Y-m-d')
                        .sprintf('%020d', $transaction->id)
                )
                ->values();
        }

        $this->preloadedTransactions = $grouped;
    }

    public function clearPreload(): void
    {
        $this->preloadedTransactions = null;
    }

    /**
     * Reconstruct the quantity owned for a holding on a given date.
     *
     * This starts with the current holding quantity and reverses
     * transactions that occurred after the requested date.
     */
    public function quantityOnDate(
        Holding $holding,
        CarbonInterface $date
    ): float {
        $quantity = (float) $holding->quantity;

        $transactions = $this->transactionsAfter(
            $holding,
            $date,
        );

        foreach ($transactions as $transaction) {
            $quantity = $this->reverseTransaction(
                currentQuantity: $quantity,
                transaction: $transaction,
            );
        }

        return max(0, round($quantity, 8));
    }

    /**
     * @return Collection<int, InvestmentTransaction>
     */
    private function transactionsAfter(
        Holding $holding,
        CarbonInterface $date,
    ): Collection {
        $day = $date->toDateString();

        if ($this->preloadedTransactions !== null) {
            $key = $holding->investment_account_id
                .'|'.($holding->security_id ?? 'null');

            return ($this->preloadedTransactions[$key] ?? collect())
                ->filter(
                    fn (InvestmentTransaction $transaction): bool =>
                        $transaction->transaction_date->toDateString() > $day
                )
                ->values();
        }

        return InvestmentTransaction::query()
            ->where(
                'investment_account_id',
                $holding->investment_account_id
            )
            ->where(
                'security_id',
                $holding->security_id
            )
            ->whereDate(
                'transaction_date',
                '>',
                $day
            )
            ->orderByDesc('transaction_date')
            ->orderByDesc('id')
            ->get();
    }

    private function reverseTransaction(
        float $currentQuantity,
        InvestmentTransaction $transaction
    ): float {
        $type = $this->normalizeType(
            $transaction->transaction_type
        );

        $quantity = abs(
            (float) ($transaction->quantity ?? 0)
        );

        return match ($type) {
            /*
             * A buy increased quantity after the historical date,
             * so reverse it by subtracting shares.
             */
            'buy',
            'purchase',
            'reinvestment',
            'dividend_reinvestment',
            'transfer_in',
            'security_transfer_in'
                => $currentQuantity - $quantity,

            /*
             * A sale reduced quantity after the historical date,
             * so reverse it by adding shares back.
             */
            'sell',
            'sale',
            'transfer_out',
            'security_transfer_out'
                => $currentQuantity + $quantity,

            /*
             * Stock splits require reversing the split ratio.
             * The ratio should be stored in metadata as split_ratio.
             *
             * Example:
             * 4-for-1 split => split_ratio = 4
             */
            'stock_split'
                => $this->reverseSplit(
                    currentQuantity: $currentQuantity,
                    transaction: $transaction,
                ),

            default => $currentQuantity,
        };
    }

    private function reverseSplit(
        float $currentQuantity,
        InvestmentTransaction $transaction
    ): float {
        $ratio = (float) data_get(
            $transaction->metadata,
            'split_ratio',
            1
        );

        if ($ratio <= 0) {
            return $currentQuantity;
        }

        return $currentQuantity / $ratio;
    }

    private function normalizeType(
        ?string $type
    ): string {
        return strtolower(
            trim(
                str_replace(
                    ['-', ' '],
                    '_',
                    $type ?? ''
                )
            )
        );
    }
}
