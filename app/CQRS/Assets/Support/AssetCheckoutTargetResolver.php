<?php

namespace App\CQRS\Assets\Support;

use App\Models\Asset;
use App\Models\Location;
use App\Models\SnipeModel;
use App\Models\User;
use Illuminate\Http\Request;

class AssetCheckoutTargetResolver
{
    public function resolveWebTarget(Request $request): SnipeModel
    {
        return match ($request->input('checkout_to_type')) {
            'location' => Location::findOrFail($request->input('assigned_location')),
            'asset' => Asset::findOrFail($request->input('assigned_asset')),
            default => User::findOrFail($request->input('assigned_user')),
        };
    }

    public function resolveApiTargetForMutation(Request $request, ?int $assetId = null): User|Asset|Location|null
    {
        if ($request->filled('assigned_user')) {
            return User::withoutGlobalScopes()->find($request->input('assigned_user'));
        }

        if ($request->filled('assigned_asset')) {
            return Asset::withoutGlobalScopes()->where('id', '!=', $assetId)->find($request->input('assigned_asset'));
        }

        if ($request->filled('assigned_location')) {
            return Location::withoutGlobalScopes()->find($request->input('assigned_location'));
        }

        return null;
    }

    public function applyLocationFromTarget(Asset $asset, SnipeModel $target, ?string $checkoutToType): Asset
    {
        switch ($checkoutToType) {
            case 'location':
                $asset->location_id = $target->id;
                Asset::where('assigned_type', Asset::class)
                    ->where('assigned_to', $asset->id)
                    ->update(['location_id' => $asset->location_id]);
                break;
            case 'asset':
                $asset->location_id = $target->rtd_location_id;
                if ($target->location_id != '') {
                    $asset->location_id = $target->location_id;
                }
                break;
            case 'user':
                $asset->location_id = $target->location_id;
                break;
        }

        return $asset;
    }
}
