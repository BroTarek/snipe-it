<?php

namespace App\CQRS\Assets\Support;

use App\Helpers\Helper;
use App\Http\Requests\UpdateAssetRequest;
use App\Http\Transformers\AssetsTransformer;
use App\Models\Asset;
use App\Models\AssetModel;
use App\Models\Company;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class ApiAssetUpdateSupport
{
    public function __construct(
        private readonly AssetCheckoutTargetResolver $targetResolver,
    ) {}

    /**
     * @return array{
     *   success: bool,
     *   asset: Asset|null,
     *   message: string|null,
     *   errors: mixed,
     *   encrypted_field_warning: bool,
     *   error_response_key: string|null,
     * }
     */
    public function applyUpdate(Asset $asset, UpdateAssetRequest $request, ?User $actor): array
    {
        $validated = $request->validated();
        $asset->fill($validated);

        if ($request->has('model_id')) {
            $asset->model()->associate(AssetModel::find($validated['model_id']));
        }
        if ($request->has('company_id')) {
            $asset->company_id = Company::getIdForCurrentUser($validated['company_id']);
        }
        if ($request->has('rtd_location_id') && ! $request->has('location_id')) {
            $asset->location_id = $validated['rtd_location_id'];
        }
        if ($request->input('last_audit_date')) {
            $asset->last_audit_date = Carbon::parse($request->input('last_audit_date'))->startOfDay()->format('Y-m-d H:i:s');
        }

        if ($request->has('image_source')) {
            $request->offsetSet('image', $request->offsetGet('image_source'));
        }

        $request->handleImages($asset);
        $asset->custom_fill($request);
        $problemsUpdatingEncryptedCustomFields = $asset->hasSkippedEncryptedCustomFields();

        $target = $this->targetResolver->resolveApiTargetForMutation($request, $asset->id);
        $requestedCheckout = $request->filled('assigned_user')
            || $request->filled('assigned_asset')
            || $request->filled('assigned_location');

        if ($requestedCheckout && ! $target) {
            return $this->errorKeyResult('admin/hardware/message.does_not_exist');
        }

        if ($requestedCheckout && ! $asset->canCheckoutTo($target)) {
            return $this->errorKeyResult('general.error_user_company');
        }

        if ($requestedCheckout && ! Gate::allows('checkout', $asset)) {
            return $this->errorKeyResult('general.unauthorized');
        }

        if ($requestedCheckout && ! $asset->availableForCheckout()) {
            return $this->errorKeyResult('admin/hardware/message.checkout.not_available');
        }

        $updated = DB::transaction(function () use ($asset, $request, $target, $requestedCheckout, $actor): bool {
            if (! $asset->save()) {
                return false;
            }

            if ($requestedCheckout) {
                $locked = Asset::whereKey($asset->id)->lockForUpdate()->first();
                if (! $locked || ! $locked->availableForCheckout()) {
                    return false;
                }

                $assetName = $request->has('name') ? $request->input('name') : $asset->name;

                $location = null;
                if ($request->filled('assigned_user')) {
                    $location = $target->location_id;
                } elseif ($request->filled('assigned_asset')) {
                    $location = $target->location_id;
                } elseif ($request->filled('assigned_location')) {
                    $location = $target->id;
                }

                if (! $asset->checkOut($target, $actor, date('Y-m-d H:i:s'), '', 'Checked out on asset update', $assetName, $location)) {
                    return false;
                }

                if ($request->filled('assigned_asset')) {
                    Asset::where('assigned_type', Asset::class)
                        ->where('assigned_to', $asset->id)
                        ->update(['location_id' => $target->location_id]);
                }
            }

            return true;
        });

        if (! $updated) {
            return [
                'success' => false,
                'asset' => null,
                'message' => null,
                'errors' => $asset->getErrors(),
                'encrypted_field_warning' => false,
                'error_response_key' => null,
            ];
        }

        if ($asset->image) {
            $asset->image = $asset->getImageUrl();
        }

        return [
            'success' => true,
            'asset' => $asset,
            'message' => $problemsUpdatingEncryptedCustomFields
                ? 'admin/hardware/message.update.encrypted_warning'
                : 'admin/hardware/message.update.success',
            'errors' => null,
            'encrypted_field_warning' => $problemsUpdatingEncryptedCustomFields,
            'error_response_key' => null,
        ];
    }

    /**
     * @param  array<string, mixed>  $result
     * @return array<string, mixed>
     */
    public function formatSingleResponse(array $result): array
    {
        if (! empty($result['error_response_key'])) {
            return Helper::formatStandardApiResponse('error', null, trans($result['error_response_key']));
        }

        if (! $result['success']) {
            return Helper::formatStandardApiResponse('error', null, $result['errors']);
        }

        return Helper::formatStandardApiResponse('success', (new AssetsTransformer)->transformAssetForWrite($result['asset']), trans($result['message']));
    }

    /**
     * @param  array<string, mixed>  $result
     * @return array{id: int, status: mixed, messages: mixed, payload: mixed}
     */
    public function buildRowResult(int $id, array $result): array
    {
        $formatted = $this->formatSingleResponse($result);

        return [
            'id' => $id,
            'status' => $formatted['status'],
            'messages' => $formatted['messages'],
            'payload' => $formatted['payload'],
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $results
     * @return array{status: string, messages: string, results: array<int, array<string, mixed>>}
     */
    public function assembleBulkResponse(array $results, int $successCount, int $errorCount): array
    {
        $overallStatus = match (true) {
            $errorCount === 0 => 'success',
            $successCount === 0 => 'error',
            default => 'partial',
        };

        $message = match ($overallStatus) {
            'success' => trans_choice('admin/hardware/message.bulk_update.success', $successCount, ['count' => $successCount]),
            'partial' => trans('admin/hardware/message.bulk_update.partial', ['success' => $successCount, 'failed' => $errorCount]),
            'error' => trans('admin/hardware/message.bulk_update.error'),
        };

        return [
            'status' => $overallStatus,
            'messages' => $message,
            'results' => $results,
        ];
    }

    /**
     * @return array{
     *   success: bool,
     *   asset: null,
     *   message: null,
     *   errors: null,
     *   encrypted_field_warning: bool,
     *   error_response_key: string,
     * }
     */
    private function errorKeyResult(string $key): array
    {
        return [
            'success' => false,
            'asset' => null,
            'message' => null,
            'errors' => null,
            'encrypted_field_warning' => false,
            'error_response_key' => $key,
        ];
    }
}
