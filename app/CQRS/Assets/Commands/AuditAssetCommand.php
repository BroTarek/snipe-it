<?php

namespace App\CQRS\Assets\Commands;

use App\CQRS\Contracts\Command;
use App\Http\Requests\UploadFileRequest;
use App\Models\Asset;

/**
 * @implements Command<array{status: string, asset: Asset}>
 */
class AuditAssetCommand implements Command
{
    public function __construct(
        public readonly UploadFileRequest $request,
        public readonly Asset $asset,
    ) {}
}
