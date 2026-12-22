<?php

namespace App\CQRS\Assets\Commands;

use App\CQRS\Contracts\Command;
use App\Http\Requests\UploadFileRequest;

/**
 * @implements Command<array{
 *     status: string,
 *     succeeded: int,
 *     errors: array<int, mixed>,
 *     error_message: ?string,
 * }>
 */
class BulkAuditAssetsCommand implements Command
{
    public function __construct(
        public readonly UploadFileRequest $request,
    ) {}
}
