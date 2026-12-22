<?php

namespace App\CQRS\Assets\Results;

use App\Models\Asset;
use App\Models\CheckoutAcceptance;
use Illuminate\Support\MessageBag;

class AssetCheckoutResult
{
    public function __construct(
        public readonly string $status,
        public readonly ?Asset $asset = null,
        public readonly ?string $errorMessage = null,
        public readonly ?MessageBag $errors = null,
        public readonly ?CheckoutAcceptance $signInPlaceAcceptance = null,
    ) {}
}
