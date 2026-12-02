<?php

namespace App\Services\Brokerage;

use App\Data\Brokerage\BrokeragePositionData;
use App\Models\Holding;
use App\Models\InvestmentAccount;
use App\Models\Security;
use Illuminate\Support\Collection;

/**
 * Annuity accounts often arrive from SnapTrade as a balance with no
 * positions. This records that contract value as a holding so it shows
 * up in the holdings list, portfolio total, and allocation.
 */
class AnnuityHoldingSync
{
    /**
     * @param  Collection<int, BrokeragePositionData>  $positions
     * @param  array<int, string>  $syncedPositionIds
     */
    public function ensureRepresented(
        InvestmentAccount $account,
        Collection $positions,
        float $providerTotal,
        string $asOfDate,
        array &$syncedPositionIds,
    ): void {
        $positionValue = round((float) $positions->sum(
            fn (BrokeragePositionData $position): float => $position->marketValue,
        ), 2);

        $cash = round((float) $account->cash_value, 2);
        $gap = round($providerTotal - $cash - $positionValue, 2);

        $unpricedAnnuities = $positions
            ->filter(fn (BrokeragePositionData $position): bool => $position->securityType === 'annuity'
                && $position->marketValue <= 0)
            ->values();

        if ($gap > 1 && $unpricedAnnuities->count() === 1) {
            $this->writeValue(
                $account,
                $unpricedAnnuities->first(),
                $gap,
                $asOfDate,
            );

            return;
        }

        if (! $this->isAnnuityAccount($account) || $providerTotal <= 1) {
            return;
        }

        $contractValue = $positionValue <= 1
            ? $providerTotal
            : $gap;

        if ($contractValue <= 1) {
            return;
        }

        if ($positionValue <= 1) {
            $account->cash_value = 0;
            $account->save();
        }

        $name = trim($account->name) !== ''
            ? $account->name
            : 'Annuity contract';

        $security = Security::query()->firstOrCreate(
            [
                'name' => $name,
                'security_type' => 'annuity',
                'symbol' => null,
            ],
            [
                'asset_class' => 'Annuity',
            ],
        );

        if ($security->asset_class === null || $security->asset_class === '') {
            $security->asset_class = 'Annuity';
            $security->save();
        }

        $positionId = 'annuity-balance-'.$account->id;

        $holding = Holding::query()
            ->where('investment_account_id', $account->id)
            ->where('provider_position_id', $positionId)
            ->whereDate('as_of_date', $asOfDate)
            ->first();

        if ($holding === null) {
            $holding = new Holding([
                'investment_account_id' => $account->id,
                'as_of_date' => $asOfDate,
            ]);
        }

        $holding->fill([
            'security_id' => $security->id,
            'provider_position_id' => $positionId,
            'quantity' => 1,
            'price' => $contractValue,
            'market_value' => $contractValue,
            'as_of_date' => $asOfDate,
            'provider_synced_at' => now(),
            'provider_metadata' => [
                'source' => 'annuity_account_balance',
                'provider_total' => $providerTotal,
            ],
        ]);
        $holding->save();

        $syncedPositionIds[] = $positionId;
    }

    public function isAnnuityAccount(InvestmentAccount $account): bool
    {
        if ($account->account_type === 'annuity') {
            return true;
        }

        $kind = strtolower((string) data_get($account->provider_metadata, 'kind', ''));
        $rawType = strtolower((string) data_get(
            $account->provider_metadata,
            'raw_type',
            data_get($account->provider_metadata, 'meta.type', ''),
        ));

        return str_contains(strtolower($account->name.' '.$kind.' '.$rawType), 'annuity');
    }

    private function writeValue(
        InvestmentAccount $account,
        BrokeragePositionData $position,
        float $value,
        string $asOfDate,
    ): void {
        $holding = Holding::query()
            ->where('investment_account_id', $account->id)
            ->where('provider_position_id', $position->providerPositionId)
            ->whereDate('as_of_date', $asOfDate)
            ->first();

        if ($holding === null) {
            return;
        }

        $quantity = (float) $holding->quantity > 0 ? (float) $holding->quantity : 1.0;

        $holding->fill([
            'quantity' => $quantity,
            'market_value' => $value,
            'price' => $value / $quantity,
        ])->save();

        $security = $holding->security;
        if ($security !== null && ($security->asset_class === null || $security->asset_class === '')) {
            $security->asset_class = 'Annuity';
            $security->save();
        }
    }
}
