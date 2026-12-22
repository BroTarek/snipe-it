<?php

namespace App\Http\Controllers\Api;

use App\CQRS\Assets\Commands\ApiAuditAssetCommand;
use App\CQRS\Assets\Commands\ApiBulkAuditAssetsCommand;
use App\CQRS\Assets\Commands\ApiBulkUpdateAssetsCommand;
use App\CQRS\Assets\Commands\ApiCheckinAssetCommand;
use App\CQRS\Assets\Commands\ApiCheckoutAssetCommand;
use App\CQRS\Assets\Commands\ApiCreateAssetCommand;
use App\CQRS\Assets\Commands\ApiUpdateAssetCommand;
use App\CQRS\Assets\Commands\DeleteAssetCommand;
use App\CQRS\Assets\Commands\RestoreAssetCommand;
use App\CQRS\Assets\Queries\GenerateAssetLabelsPdfQuery;
use App\CQRS\Assets\Queries\GetApiAssetDetailQuery;
use App\CQRS\Assets\Queries\GetAssetHistoryQuery;
use App\CQRS\Assets\Queries\GetAssetLicensesQuery;
use App\CQRS\Assets\Queries\GetAssetsBySerialQuery;
use App\CQRS\Assets\Queries\GetAssetsByTagQuery;
use App\CQRS\Assets\Queries\GetAssetSelectlistQuery;
use App\CQRS\Assets\Queries\ListAssetsQuery;
use App\CQRS\Assets\Queries\ListAssignedAccessoriesQuery;
use App\CQRS\Assets\Queries\ListAssignedAssetsQuery;
use App\CQRS\Assets\Queries\ListAssignedComponentsQuery;
use App\CQRS\Assets\Queries\ListRequestableAssetsQuery;
use App\CQRS\Contracts\Mediator;
use App\Helpers\Helper;
use App\Http\Controllers\Controller;
use App\Http\Requests\AssetCheckoutRequest;
use App\Http\Requests\BulkUpdateAssetsRequest;
use App\Http\Requests\FilterRequest;
use App\Http\Requests\StoreAssetRequest;
use App\Http\Requests\UpdateAssetRequest;
use App\Http\Requests\UploadFileRequest;
use App\Http\Transformers\ActionlogsTransformer;
use App\Http\Transformers\AssetsTransformer;
use App\Http\Transformers\SelectlistTransformer;
use App\Models\Asset;
use App\Models\License;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/**
 * Thin REST API controller for Assets.
 * Delegates all queries and commands through the CQRS Mediator.
 */
class AssetsController extends Controller
{
    public function __construct(
        private readonly Mediator $mediator,
    ) {}

    public function index(FilterRequest $request, $action = null, $upcoming_status = null): JsonResponse|array
    {
        $isDepreciationReport = Route::currentRouteName() == 'api.depreciation-report.index';

        if ($isDepreciationReport) {
            $this->authorize('reports.view');
        } else {
            $this->authorize('index', Asset::class);
        }

        $result = $this->mediator->query(new ListAssetsQuery(
            request: $request,
            action: $action,
            upcomingStatus: $upcoming_status,
            isDepreciationReport: $isDepreciationReport,
        ));

        $transformer = $result['transformer'];

        return (new $transformer)->transformAssets($result['assets'], $result['total'], $request);
    }

    public function showByTag(Request $request, $tag): JsonResponse|array
    {
        $this->authorize('index', Asset::class);

        $includeDeleted = $request->input('deleted', 'false') == 'true';

        $result = $this->mediator->query(new GetAssetsByTagQuery(
            tag: (string) $tag,
            includeDeleted: $includeDeleted,
        ));

        if ($result['total'] > 0) {
            if (($result['total'] === 1) && ($request->input('deleted') != 'true')) {
                return (new AssetsTransformer)->transformAsset($result['assets']->first());
            }

            return (new AssetsTransformer)->transformAssets($result['assets'], $result['total']);
        }

        return response()->json(Helper::formatStandardApiResponse('error', null, trans('admin/hardware/message.does_not_exist')), 200);
    }

    public function showBySerial(Request $request, $serial): JsonResponse|array
    {
        $this->authorize('index', Asset::class);

        $result = $this->mediator->query(new GetAssetsBySerialQuery(
            serial: (string) $serial,
            includeDeleted: $request->input('deleted', 'false') == 'true',
            requestedOffset: $request->input('offset'),
        ));

        if ($result['assets']->count() > 0) {
            return (new AssetsTransformer)->transformAssets($result['assets'], $result['total']);
        }

        return response()->json(Helper::formatStandardApiResponse('error', null, trans('admin/hardware/message.does_not_exist')), 200);
    }

    public function show(Request $request, $id): JsonResponse|array
    {
        $asset = $this->mediator->query(new GetApiAssetDetailQuery($id));

        if ($asset) {
            $this->authorize('view', $asset);

            return (new AssetsTransformer)->transformAsset($asset, $request->input('components'));
        }

        return response()->json(Helper::formatStandardApiResponse('error', null, trans('admin/hardware/message.does_not_exist')), 200);
    }

    public function licenses(Asset $asset): array
    {
        $this->authorize('view', $asset);
        $this->authorize('view', License::class);

        $seats = $this->mediator->query(new GetAssetLicensesQuery($asset));

        return (new AssetsTransformer)->transformLicensesCheckedToAsset($seats, $seats->count());
    }

    public function selectlist(Request $request): array
    {
        $this->authorize('view.selectlists');

        $assets = $this->mediator->query(new GetAssetSelectlistQuery(
            request: $request,
            actor: auth()->user(),
        ));

        return (new SelectlistTransformer)->transformSelectlist($assets);
    }

    public function store(StoreAssetRequest $request): JsonResponse
    {
        $result = $this->mediator->send(new ApiCreateAssetCommand(
            request: $request,
            actor: auth()->user(),
        ));

        return match ($result['status']) {
            'success' => response()->json(Helper::formatStandardApiResponse(
                'success',
                (new AssetsTransformer)->transformAssetForWrite($result['asset']),
                $result['message'],
            )),
            'error' => response()->json(Helper::formatStandardApiResponse('error', null, $result['message'])),
            default => response()->json(Helper::formatStandardApiResponse('error', null, $result['errors']), 200),
        };
    }

    public function update(UpdateAssetRequest $request, Asset $asset): JsonResponse
    {
        $payload = $this->mediator->send(new ApiUpdateAssetCommand(
            asset: $asset,
            request: $request,
            actor: auth()->user(),
        ));

        return response()->json($payload);
    }

    public function bulkUpdate(BulkUpdateAssetsRequest $request): JsonResponse
    {
        $payload = $this->mediator->send(new ApiBulkUpdateAssetsCommand(
            request: $request,
            actor: auth()->user(),
        ));

        return response()->json($payload);
    }

    public function destroy($id): JsonResponse
    {
        $this->authorize('delete', Asset::class);

        $asset = Asset::find($id);
        if ($asset) {
            $this->authorize('delete', $asset);

            $this->mediator->send(new DeleteAssetCommand(
                asset: $asset,
                actor: auth()->user(),
            ));

            return response()->json(Helper::formatStandardApiResponse('success', null, trans('admin/hardware/message.delete.success')));
        }

        return response()->json(Helper::formatStandardApiResponse('error', null, trans('admin/hardware/message.does_not_exist')), 200);
    }

    public function restore(Request $request, $assetId = null): JsonResponse
    {
        $result = $this->mediator->send(new RestoreAssetCommand($assetId));

        return match ($result['status']) {
            'not_deleted' => response()->json(Helper::formatStandardApiResponse('error', trans('general.not_deleted', ['item_type' => trans('general.asset')])), 200),
            'success' => response()->json(Helper::formatStandardApiResponse('success', trans('admin/hardware/message.restore.success')), 200),
            'failed' => response()->json(Helper::formatStandardApiResponse('error', trans('general.could_not_restore', ['item_type' => trans('general.asset'), 'error' => $result['first_error']])), 200),
            default => response()->json(Helper::formatStandardApiResponse('error', null, trans('admin/hardware/message.does_not_exist')), 200),
        };
    }

    public function checkoutByTag(AssetCheckoutRequest $request, $tag): JsonResponse
    {
        $payload = $this->mediator->send(new ApiCheckoutAssetCommand(
            request: $request,
            assetTag: (string) $tag,
            actor: auth()->user(),
        ));

        return response()->json($payload, 200);
    }

    public function checkout(AssetCheckoutRequest $request, $asset_id): JsonResponse
    {
        $payload = $this->mediator->send(new ApiCheckoutAssetCommand(
            request: $request,
            assetId: $asset_id,
            actor: auth()->user(),
        ));

        return response()->json($payload);
    }

    public function checkin(Request $request, $asset_id): JsonResponse
    {
        $payload = $this->mediator->send(new ApiCheckinAssetCommand(
            request: $request,
            assetId: $asset_id,
            actor: auth()->user(),
        ));

        return response()->json($payload);
    }

    public function checkinByTag(Request $request, $tag = null): JsonResponse
    {
        $payload = $this->mediator->send(new ApiCheckinAssetCommand(
            request: $request,
            tag: $tag !== null ? (string) $tag : null,
            resolveByBody: true,
            actor: auth()->user(),
        ));

        return response()->json($payload);
    }

    public function audit(UploadFileRequest $request, ?Asset $asset = null): JsonResponse
    {
        $this->authorize('audit', Asset::class);

        $payload = $this->mediator->send(new ApiAuditAssetCommand(
            request: $request,
            asset: $asset,
        ));

        return response()->json($payload, 200);
    }

    public function bulkAudit(UploadFileRequest $request): JsonResponse
    {
        $this->authorize('audit', Asset::class);

        $payload = $this->mediator->send(new ApiBulkAuditAssetsCommand($request));

        return response()->json($payload);
    }

    public function requestable(Request $request): JsonResponse|array
    {
        $this->authorize('viewRequestable', Asset::class);

        $result = $this->mediator->query(new ListRequestableAssetsQuery($request));

        return (new AssetsTransformer)->transformRequestedAssets($result['assets'], $result['total']);
    }

    public function assignedAssets(Request $request, Asset $asset): JsonResponse|array
    {
        $this->authorize('view', Asset::class);
        $this->authorize('view', $asset);

        $result = $this->mediator->query(new ListAssignedAssetsQuery($asset));

        return (new AssetsTransformer)->transformAssets($result['assets'], $result['total']);
    }

    public function assignedAccessories(Request $request, Asset $asset): JsonResponse|array
    {
        $this->authorize('view', $asset);

        $result = $this->mediator->query(new ListAssignedAccessoriesQuery(
            asset: $asset,
            requestedOffset: $request->input('offset'),
        ));

        return (new AssetsTransformer)->transformCheckedoutAccessories($result['accessories'], $result['total']);
    }

    public function assignedComponents(Request $request, Asset $asset): JsonResponse|array
    {
        $this->authorize('view', $asset);

        $result = $this->mediator->query(new ListAssignedComponentsQuery(
            asset: $asset,
            request: $request,
        ));

        return (new AssetsTransformer)->transformCheckedoutComponents($result['components'], $result['total']);
    }

    public function getLabels(Request $request): JsonResponse
    {
        try {
            $this->authorize('view', Asset::class);

            $result = $this->mediator->query(new GenerateAssetLabelsPdfQuery(
                assetTags: $request->filled('asset_tags') ? $request->input('asset_tags') : null,
            ));

            if ($result['status'] === 'success') {
                return response()->json(Helper::formatStandardApiResponse('success', [
                    'pdf' => $result['pdf'],
                ], $result['message']));
            }

            return response()->json(
                Helper::formatStandardApiResponse('error', $result['error_payload'], $result['message']),
                $result['http_status'],
            );
        } catch (\Exception $e) {
            return response()->json(Helper::formatStandardApiResponse('error', [
                'error_message' => $e->getMessage(),
                'error_line' => $e->getLine(),
                'error_file' => $e->getFile(),
            ], $e->getMessage()), 500);
        }
    }

    public function history(Request $request, Asset $asset): JsonResponse|array
    {
        $this->authorize('history', $asset);

        $result = $this->mediator->query(new GetAssetHistoryQuery(
            asset: $asset,
            request: $request,
        ));

        return response()->json(
            (new ActionlogsTransformer)->transformActionlogs($result['history'], $result['total']),
            200,
            ['Content-Type' => 'application/json;charset=utf8'],
            JSON_UNESCAPED_UNICODE,
        );
    }
}
