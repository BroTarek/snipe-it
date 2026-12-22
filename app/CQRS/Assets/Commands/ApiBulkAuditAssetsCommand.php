<?php

namespace App\CQRS\Assets\Commands;

use App\CQRS\Contracts\Command;
use App\Http\Requests\UploadFileRequest;

/**
 * @implements Command<array<string, mixed>>
 */
class ApiBulkAuditAssetsCommand implements Command
{
    public function __construct(
        public readonly UploadFileRequest $request,
    ) {}
}
