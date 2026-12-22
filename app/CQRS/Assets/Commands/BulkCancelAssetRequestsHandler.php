<?php

namespace App\CQRS\Assets\Commands;

use App\CQRS\Contracts\CommandHandler;
use App\Models\Asset;
use App\Models\AssetModel;
use App\Models\CheckoutRequest;
use App\Models\Company;

class BulkCancelAssetRequestsHandler implements CommandHandler
{
    /**
     * @return array{status: string, canceled: int}
     */
    public function handle(BulkCancelAssetRequestsCommand $command): array
    {
        $ids = $command->ids;

        if (! is_array($ids) || empty($ids)) {
            return ['status' => 'nothing_selected', 'canceled' => 0];
        }

        $requests = CheckoutRequest::with('requestedItem', 'user')
            ->whereIn('id', $ids)
            ->whereNull('canceled_at')
            ->get();

        $user = $command->actor;
        $canceled = 0;

        foreach ($requests as $checkoutRequest) {
            $requestable = $checkoutRequest->itemRequested();

            if (! $requestable) {
                continue;
            }

            if (! Company::isCurrentUserHasAccess($requestable)) {
                continue;
            }

            if ($checkoutRequest->requestable_type === AssetModel::class
                && (! $checkoutRequest->user || ! Company::isCurrentUserHasAccess($checkoutRequest->user))
            ) {
                continue;
            }

            $permissionType = $checkoutRequest->requestable_type === AssetModel::class
                ? Asset::class
                : $checkoutRequest->requestable_type;

            if (! $user?->isSuperUser() && ! $user?->can('checkout', $permissionType)) {
                continue;
            }

            $affected = $requestable->cancelRequest($checkoutRequest->user_id);
            if ($affected > 0) {
                $canceled += $affected;
            }
        }

        return [
            'status' => $canceled === 0 ? 'no_active' : 'success',
            'canceled' => $canceled,
        ];
    }
}
