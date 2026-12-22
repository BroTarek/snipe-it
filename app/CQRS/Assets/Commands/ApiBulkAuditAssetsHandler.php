<?php

namespace App\CQRS\Assets\Commands;

use App\CQRS\Assets\Support\ApiAssetAuditSupport;
use App\CQRS\Assets\Support\ApiAssetUpdateSupport;
use App\CQRS\Contracts\CommandHandler;
use App\Models\Asset;
use Illuminate\Support\Facades\Gate;

class ApiBulkAuditAssetsHandler implements CommandHandler
{
    public function __construct(
        private readonly ApiAssetAuditSupport $auditSupport,
        private readonly ApiAssetUpdateSupport $updateSupport,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function handle(ApiBulkAuditAssetsCommand $command): array
    {
        $request = $command->request;
        $ids = array_values(array_unique(array_map('intval', (array) $request->input('ids', []))));

        if ($ids === []) {
            return [
                'status' => 'error',
                'messages' => ['ids' => [trans('validation.required', ['attribute' => 'ids'])]],
                'results' => [],
            ];
        }

        $assets = Asset::whereIn('id', $ids)->get()->keyBy('id');

        $results = [];
        $successCount = 0;
        $errorCount = 0;

        foreach ($ids as $id) {
            if (! $assets->has($id)) {
                $results[] = [
                    'id' => $id,
                    'status' => 'error',
                    'messages' => trans('admin/hardware/message.does_not_exist'),
                    'payload' => null,
                ];
                $errorCount++;

                continue;
            }

            $asset = $assets->get($id);

            if (! Gate::allows('audit', $asset)) {
                $results[] = [
                    'id' => $id,
                    'status' => 'error',
                    'messages' => trans('general.unauthorized'),
                    'payload' => null,
                ];
                $errorCount++;

                continue;
            }

            $result = $this->auditSupport->applyAudit($asset, $request);
            $row = $this->auditSupport->buildRowResult($id, $result);
            $results[] = $row;

            $row['status'] === 'success' ? $successCount++ : $errorCount++;
        }

        return $this->updateSupport->assembleBulkResponse($results, $successCount, $errorCount);
    }
}
