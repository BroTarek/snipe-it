<?php

namespace App\CQRS\Assets\Commands;

use App\CQRS\Contracts\Command;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * @implements Command<array<string, mixed>>
 */
class ApiCheckinAssetCommand implements Command
{
    public function __construct(
        public readonly Request $request,
        public readonly int|string|null $assetId = null,
        public readonly ?string $tag = null,
        public readonly bool $resolveByBody = false,
        public readonly ?User $actor = null,
    ) {}
}
