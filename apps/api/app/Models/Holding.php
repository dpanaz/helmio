<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

class Holding extends Model
{
    protected $fillable = [
        'investment_account_id',
        'security_id',
        'quantity',
        'price',
        'market_value',
        'cost_basis',
        'unrealized_gain_loss',
        'portfolio_weight',
        'as_of_date',
        'metadata',
        'provider_position_id',
        'provider_synced_at',
        'provider_metadata',
    ];

    protected function casts(): array
    {
        return [
            'quantity' =>
                'decimal:8',

            'price' =>
                'decimal:6',

            'market_value' =>
                'decimal:2',

            'cost_basis' =>
                'decimal:2',

            'unrealized_gain_loss' =>
                'decimal:2',

            'portfolio_weight' =>
                'decimal:6',

            'as_of_date' =>
                'date',

            'metadata' =>
                'array',

            'provider_synced_at' =>
                'datetime',

            'provider_metadata' =>
                'array',
        ];
    }

    public function investmentAccount(): BelongsTo
    {
        return $this->belongsTo(
            InvestmentAccount::class
        );
    }

    public function security(): BelongsTo
    {
        return $this->belongsTo(
            Security::class
        );
    }

    /**
     * Current holdings for portfolio math.
     *
     * Sync writes a new row for each account, security, and as-of date.
     * Provider position ids are not a stable identity: the provider can
     * change them, and when a position id is missing the fallback hash
     * includes the payload index. Manual rows leave the id empty, so
     * each snapshot looked unique. Counting those rows lists one fund
     * once per sync and inflates totals.
     *
     * Keep the newest as-of date for each account, the same rule as
     * currentHoldings(), then one row per security on that date. Rows
     * with no as-of date are unsaved or synthetic and stay distinct.
     * Rows that are not linked to a security stay distinct too.
     *
     * @param  Collection<int, Holding>  $holdings
     * @return Collection<int, Holding>
     */
    public static function canonical(Collection $holdings): Collection
    {
        $latestDateByAccount = [];

        foreach ($holdings as $holding) {
            $accountId = (int) $holding->investment_account_id;
            $date = self::snapshotDate($holding);

            if (
                ! isset($latestDateByAccount[$accountId])
                || $date > $latestDateByAccount[$accountId]
            ) {
                $latestDateByAccount[$accountId] = $date;
            }
        }

        return $holdings
            ->filter(
                function (Holding $holding) use ($latestDateByAccount): bool {
                    $accountId = (int) $holding->investment_account_id;

                    return self::snapshotDate($holding)
                        === $latestDateByAccount[$accountId];
                },
            )
            ->sortByDesc(
                fn (Holding $holding): string => sprintf(
                    '%020d',
                    (int) $holding->id,
                ),
            )
            ->unique(
                function (Holding $holding): string {
                    $accountId = (int) $holding->investment_account_id;

                    if ($holding->as_of_date === null) {
                        return $accountId.':holding:'.$holding->id;
                    }

                    if ($holding->security_id !== null) {
                        return $accountId.':security:'.$holding->security_id;
                    }

                    if (filled($holding->provider_position_id)) {
                        return $accountId.':provider:'.$holding->provider_position_id;
                    }

                    return $accountId.':holding:'.$holding->id;
                },
            )
            ->values();
    }

    private static function snapshotDate(Holding $holding): string
    {
        return $holding->as_of_date?->format('Y-m-d') ?? '0000-00-00';
    }

    /**
     * Restrict a holdings query to the latest available holding snapshot
     * for each investment account.
     *
     * Historical Holding rows remain intact, but current portfolio
     * consumers can use this scope without accidentally summing multiple
     * daily snapshots together.
     */
    public function scopeCurrentSnapshot(
        Builder $query
    ): Builder {
        return $query->whereRaw(
            'holdings.as_of_date = (
                SELECT MAX(latest_holdings.as_of_date)
                FROM holdings AS latest_holdings
                WHERE latest_holdings.investment_account_id = holdings.investment_account_id
            )'
        );
    }
}