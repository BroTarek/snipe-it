<?php

namespace App\CQRS\Assets\Commands;

use App\CQRS\Assets\Support\ApiAssetUpdateSupport;
use App\CQRS\Contracts\CommandHandler;
use App\Models\Asset;
use Illuminate\Support\Facades\Gate;

class ApiBulkUpdateAssetsHandler implements CommandHandler
{
    public function __construct(
        private readonly ApiAssetUpdateSupport $updater,
    ) {}

    /**
     * @return array{status: string, messages: string, results: array<int, array<string, mixed>>}
     */
    public function handle(ApiBulkUpdateAssetsCommand $command): array
    {
        $request = $command->request;
        $ids = array_values(array_unique(array_map('intval', (array) $request->input('ids', []))));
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

            if (! Gate::allows('update', $asset)) {
                $results[] = [
                    'id' => $id,
                    'status' => 'error',
                    'messages' => trans('general.unauthorized'),
                    'payload' => null,
                ];
                $errorCount++;

                continue;
            }

            $result = $this->updater->applyUpdate($asset, $request, $command->actor);
            $row = $this->updater->buildRowResult($id, $result);
            $results[] = $row;

            $row['status'] === 'success' ? $successCount++ : $errorCount++;
        }

        return $this->updater->assembleBulkResponse($results, $successCount, $errorCount);
    }
}
