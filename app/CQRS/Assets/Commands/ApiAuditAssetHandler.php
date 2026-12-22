<?php

namespace App\CQRS\Assets\Commands;

use App\CQRS\Assets\Support\ApiAssetAuditSupport;
use App\CQRS\Contracts\CommandHandler;
use App\Helpers\Helper;
use Illuminate\Support\Facades\Gate;

class ApiAuditAssetHandler implements CommandHandler
{
    public function __construct(
        private readonly ApiAssetAuditSupport $auditSupport,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function handle(ApiAuditAssetCommand $command): array
    {
        $request = $command->request;
        $resolvedAsset = $command->asset ?: $this->auditSupport->resolveAssetFromBody($request);

        if (! $resolvedAsset) {
            return Helper::formatStandardApiResponse(
                'error',
                $this->auditSupport->failPayload($request),
                trans('admin/hardware/message.does_not_exist'),
            );
        }

        Gate::authorize('audit', $resolvedAsset);

        $result = $this->auditSupport->applyAudit($resolvedAsset, $request);

        return $this->auditSupport->formatSingleResponse($result);
    }
}
