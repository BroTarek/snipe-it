<?php

namespace App\CQRS\Assets\Results;

use App\Models\Asset;
use App\Models\CheckoutRequest;
use Illuminate\Support\Collection;
use Illuminate\Support\MessageBag;

class AssetCheckoutFormResult
{
    /**
     * @param  array<int|string, string>  $statusLabelList
     * @param  Collection<int, CheckoutRequest>|null  $otherPendingRequests
     */
    public function __construct(
        public readonly string $status,
        public readonly Asset $asset,
        public readonly array $statusLabelList = [],
        public readonly ?CheckoutRequest $checkoutRequest = null,
        public readonly ?Collection $otherPendingRequests = null,
        public readonly ?MessageBag $errors = null,
    ) {}
}
