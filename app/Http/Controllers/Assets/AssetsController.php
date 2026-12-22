<?php

namespace App\Http\Controllers\Assets;

use App\CQRS\Assets\Commands\AuditAssetCommand;
use App\CQRS\Assets\Commands\BulkCancelAssetRequestsCommand;
use App\CQRS\Assets\Commands\CreateAssetsCommand;
use App\CQRS\Assets\Commands\DeleteAssetCommand;
use App\CQRS\Assets\Commands\RestoreAssetCommand;
use App\CQRS\Assets\Commands\UpdateAssetCommand;
use App\CQRS\Assets\Queries\FindAssetBySerialQuery;
use App\CQRS\Assets\Queries\FindAssetByTagQuery;
use App\CQRS\Assets\Queries\GetAssetBarcodeQuery;
use App\CQRS\Assets\Queries\GetAssetDetailQuery;
use App\CQRS\Assets\Queries\GetAssetFormDataQuery;
use App\CQRS\Assets\Queries\GetAssetQrCodeQuery;
use App\CQRS\Contracts\Mediator;
use App\Helpers\Helper;
use App\Http\Controllers\Controller;
use App\Http\Requests\CreateMultipleAssetRequest;
use App\Http\Requests\ImageUploadRequest;
use App\Http\Requests\UploadFileRequest;
use App\Models\Asset;
use App\Models\Company;
use App\Models\Setting;
use App\View\Label;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Thin HTTP controller for Asset web UI actions.
 * Delegates all domain reads and writes through the CQRS Mediator.
 */
class AssetsController extends Controller
{
    protected $qrCodeDimensions = ['height' => 3.5, 'width' => 3.5];

    protected $barCodeDimensions = ['height' => 2, 'width' => 22];

    public function __construct(
        private readonly Mediator $mediator,
    ) {
        $this->middleware('auth');
    }

    public function index(Request $request): View
    {
        $this->authorize('index', Asset::class);
        $companyId = $request->input('company_id');
        $company = is_scalar($companyId) ? Company::find($companyId) : null;

        return view('hardware/index')->with('company', $company);
    }

    public function create(Request $request): View
    {
        $this->authorize('create', Asset::class);

        $formData = $this->mediator->query(new GetAssetFormDataQuery(
            modelId: old('model_id', $request->input('model_id')),
        ));

        return view('hardware/edit')
            ->with('statuslabel_list', $formData['statuslabel_list'])
            ->with('item', new Asset)
            ->with('statuslabel_types', $formData['statuslabel_types'])
            ->with([
                'selected_model' => $formData['selected_model'],
                'fieldset' => $formData['fieldset'],
                'defaultValues' => $formData['defaultValues'],
            ]);
    }

    public function store(CreateMultipleAssetRequest $request): RedirectResponse
    {
        $this->authorize(Asset::class);

        $this->validate($request, ['asset_tags' => ['required', 'array']]);

        $result = $this->mediator->send(new CreateAssetsCommand(
            request: $request,
            actor: auth()->user(),
        ));

        if ($result['status'] === 'serial_errors') {
            return redirect()->back()
                ->withInput()
                ->withErrors($result['serial_errors']);
        }

        if ($result['status'] === 'target_not_found') {
            return redirect()->back()
                ->withInput()
                ->with('error', $result['error_message']);
        }

        if ($request->input('redirect_option') === 'back') {
            session()->put(['redirect_option' => 'index']);
        } else {
            session()->put(['redirect_option' => $request->input('redirect_option')]);
        }

        session()->put([
            'checkout_to_type' => $request->input('checkout_to_type'),
            'other_redirect' => 'model',
        ]);

        $asset = $result['asset'];
        $successes = $result['successes'];
        $failures = $result['failures'];

        if ($successes) {
            if ($failures) {
                $response = Helper::getRedirectOption($request, $asset->id, 'Assets')
                    ->with('success-unescaped', trans_choice('admin/hardware/message.create.multi_success_linked', $successes, ['links' => implode(', ', $successes)]))
                    ->with('warning', trans_choice('admin/hardware/message.create.partial_failure', $failures, ['failures' => implode('; ', $failures)]));
            } elseif (count($successes) === 1) {
                $response = Helper::getRedirectOption($request, $asset->id, 'Assets')
                    ->with('success-unescaped', trans('admin/hardware/message.create.success_linked', ['link' => route('hardware.show', $asset), 'id', 'tag' => e($asset->asset_tag)]));
            } else {
                $response = Helper::getRedirectOption($request, $asset->id, 'Assets')
                    ->with('success-unescaped', trans_choice('admin/hardware/message.create.multi_success_linked', $successes, ['links' => implode(', ', $successes)]));
            }

            if ($result['checkout_skipped_for_permission']) {
                $response->with('warning', trans('admin/hardware/message.create.checkout_skipped_no_permission'));
            }

            return $response;
        }

        return redirect()->back()->withInput()->withErrors($asset->getErrors());
    }

    public function edit(Asset $asset): View|RedirectResponse
    {
        $this->authorize($asset);
        if ($safeReferer = Helper::sameOriginUrl(url()->previous())) {
            session()->put('url.intended', $safeReferer);
        }

        $formData = $this->mediator->query(new GetAssetFormDataQuery(
            modelId: old('model_id', $asset->model_id),
        ));

        return view('hardware/edit')
            ->with([
                'selected_model' => $formData['selected_model'],
                'fieldset' => $formData['fieldset'],
                'defaultValues' => $formData['defaultValues'],
            ])
            ->with('item', $asset)
            ->with('statuslabel_list', $formData['statuslabel_list'])
            ->with('statuslabel_types', $formData['statuslabel_types']);
    }

    public function show(Asset $asset): View|RedirectResponse
    {
        $this->authorize('view', $asset);

        $detail = $this->mediator->query(new GetAssetDetailQuery($asset));

        return view('hardware/view', [
            'asset' => $detail['asset'],
            'qr_code' => $detail['qr_code'],
            'settings' => $detail['settings'],
        ])
            ->with('total_maintenance_cost', $detail['total_maintenance_cost'])
            ->with('total_asset_cost', $detail['total_asset_cost'])
            ->with('total_license_cost', $detail['total_license_cost'])
            ->with('total_accessory_cost', $detail['total_accessory_cost'])
            ->with('total_component_cost', $detail['total_component_cost'])
            ->with('total_cost_for_asset', $detail['total_cost_for_asset'])
            ->with('use_currency', $detail['use_currency'])
            ->with('audit_log', $detail['audit_log'])
            ->with('audit_custom_field_columns', $detail['audit_custom_field_columns']);
    }

    public function update(ImageUploadRequest $request, Asset $asset): RedirectResponse
    {
        $this->authorize($asset);

        session()->put([
            'redirect_option' => $request->input('redirect_option'),
            'checkout_to_type' => $request->input('checkout_to_type'),
            'other_redirect' => $request->input('redirect_option') === 'other_redirect' ? 'model' : null,
        ]);

        $result = $this->mediator->send(new UpdateAssetCommand(
            request: $request,
            asset: $asset,
            actor: auth()->user(),
        ));

        return match ($result['status']) {
            'serial_required_warning' => Helper::getRedirectOption($request, $asset->id, 'Assets')
                ->with('warning', $result['warning_message']),
            'success' => Helper::getRedirectOption($request, $asset->id, 'Assets')
                ->with('success', trans('admin/hardware/message.update.success')),
            default => redirect()->back()->withInput()->withErrors($result['asset']->getErrors()),
        };
    }

    public function destroy(Request $request, Asset $asset): RedirectResponse
    {
        $this->authorize('delete', $asset);

        $this->mediator->send(new DeleteAssetCommand(
            asset: $asset,
            actor: auth()->user(),
        ));

        return redirect()->route('hardware.index')->with('success', trans('admin/hardware/message.delete.success'));
    }

    public function getAssetBySerial(Request $request, $serial = null): RedirectResponse
    {
        $serial = $serial ?: $request->input('serial');
        $topsearch = ($request->input('topsearch') == 'true');

        $asset = $this->mediator->query(new FindAssetBySerialQuery($serial));

        if (! $asset) {
            return redirect()->route('hardware.index')->with('error', trans('admin/hardware/message.does_not_exist'));
        }

        $this->authorize('view', $asset);

        return redirect()->route('hardware.show', $asset->id)->with('topsearch', $topsearch);
    }

    public function getAssetByTag(Request $request, $tag = null): RedirectResponse
    {
        $tag = $tag ?: $request->input('assetTag');
        $topsearch = ($request->input('topsearch') == 'true');

        $asset = $this->mediator->query(new FindAssetByTagQuery($tag));

        if (! $asset) {
            return redirect()->route('hardware.index')
                ->with('search', $tag)
                ->with('warning', trans('admin/hardware/message.does_not_exist_var', ['asset_tag' => $tag]));
        }

        $this->authorize('view', $asset);

        return redirect()->route('hardware.show', $asset->id)->with('topsearch', $topsearch);
    }

    public function getQrCode(Asset $asset): Response|BinaryFileResponse|string|bool
    {
        $result = $this->mediator->query(new GetAssetQrCodeQuery($asset));

        return match ($result['status']) {
            'ok' => response($result['content'], 200, ['Content-type' => $result['content_type']]),
            'disabled' => false,
            default => 'That asset is invalid',
        };
    }

    public function getBarCode($assetId = null)
    {
        $result = $this->mediator->query(new GetAssetBarcodeQuery($assetId));

        return match ($result['status']) {
            'ok' => response($result['content'], 200, ['Content-type' => $result['content_type']]),
            'invalid_format' => response($result['content'])->header('Content-type', $result['content_type']),
            default => null,
        };
    }

    public function getLabel($assetId = null)
    {
        if (isset($assetId)) {
            $asset = Asset::find($assetId);
            $this->authorize('view', $asset);

            return (new Label)
                ->with('assets', collect([$asset]))
                ->with('settings', Setting::getSettings())
                ->with('template', request()->input('template'))
                ->with('offset', request()->input('offset'))
                ->with('bulkedit', false)
                ->with('count', 0);
        }
    }

    public function getClone(Asset $asset): View
    {
        $this->authorize('clone', $asset);

        $cloned = clone $asset;
        $cloned->id = null;
        $cloned->asset_tag = '';
        $cloned->serial = '';
        $cloned->assigned_to = '';
        $cloned->deleted_at = '';

        $formData = $this->mediator->query(new GetAssetFormDataQuery(
            modelId: old('model_id', $asset->model_id),
        ));

        return view('hardware/edit')
            ->with([
                'selected_model' => $formData['selected_model'],
                'fieldset' => $formData['fieldset'],
                'defaultValues' => $formData['defaultValues'],
            ])
            ->with('statuslabel_list', $formData['statuslabel_list'])
            ->with('statuslabel_types', $formData['statuslabel_types'])
            ->with('cloned_model', $asset)
            ->with('item', $cloned);
    }

    public function sortByName(array $recordA, array $recordB): int
    {
        return strcmp($recordB['Full Name'], $recordA['Full Name']);
    }

    public function getRestore($assetId = null)
    {
        $result = $this->mediator->send(new RestoreAssetCommand($assetId));

        return match ($result['status']) {
            'not_found' => redirect()->route('hardware.index')->with('error', trans('admin/hardware/message.does_not_exist')),
            'not_deleted' => redirect()->back()->with('error', trans('general.not_deleted', ['item_type' => trans('general.asset')])),
            'success' => $result['remaining_trashed_count'] > 0
                ? redirect()->back()->with('success', trans('admin/hardware/message.restore.success'))
                : redirect()->route('hardware.index')->with('success', trans('admin/hardware/message.restore.success')),
            default => redirect()->back()->with('error', trans('general.could_not_restore', ['item_type' => trans('general.asset'), 'error' => $result['first_error']])),
        };
    }

    public function quickScan()
    {
        $this->authorize('audit', Asset::class);
        $settings = Setting::getSettings();
        $dt = Carbon::now()->addMonths((int) $settings->audit_interval)->toDateString();

        return view('hardware/quickscan')->with('next_audit_date', $dt);
    }

    public function quickScanCheckin()
    {
        $this->authorize('checkin', Asset::class);

        return view('hardware/quickscan-checkin')->with('statusLabel_list', Helper::statusLabelList());
    }

    public function dueForAudit()
    {
        $this->authorize('audit', Asset::class);

        return view('hardware/audit-due');
    }

    public function dueForCheckin()
    {
        $this->authorize('checkin', Asset::class);

        return view('hardware/checkin-due');
    }

    public function audit(Asset $asset): View|RedirectResponse
    {
        $this->authorize('audit', Asset::class);
        $this->authorize('audit', $asset);
        $settings = Setting::getSettings();

        if ($asset->isInvalid()) {
            return redirect()->route('hardware.edit', $asset)->withErrors($asset->getErrors());
        }

        $dt = Carbon::now()->addMonths((int) $settings->audit_interval)->toDateString();

        return view('hardware/audit')
            ->with('asset', $asset)
            ->with('item', $asset)
            ->with('next_audit_date', $dt)
            ->with('locations_list');
    }

    public function auditStore(UploadFileRequest $request, Asset $asset)
    {
        $this->authorize('audit', Asset::class);
        $this->authorize('audit', $asset);

        session()->put('redirect_option', $request->input('redirect_option'));
        session()->put('other_redirect', 'audit');

        $result = $this->mediator->send(new AuditAssetCommand(
            request: $request,
            asset: $asset,
        ));

        if ($result['status'] === 'success') {
            return Helper::getRedirectOption($request, $asset->id, 'Assets')
                ->with('success', trans('admin/hardware/message.audit.success'));
        }

        return redirect()->back()->withInput()->withErrors($result['asset']->getErrors());
    }

    public function getRequestedIndex()
    {
        $this->authorize('canCheckoutAtLeastOneItemType');

        return view('hardware/requested');
    }

    public function bulkCancelRequests(Request $request): RedirectResponse
    {
        $this->authorize('canCheckoutAtLeastOneItemType');

        $result = $this->mediator->send(new BulkCancelAssetRequestsCommand(
            ids: $request->input('ids', []),
            actor: auth()->user(),
        ));

        return match ($result['status']) {
            'nothing_selected' => redirect()->route('requests.index')
                ->with('error', trans('general.bulk.delete.nothing_selected', [
                    'object_type' => trans('admin/hardware/general.requested'),
                ])),
            'no_active' => redirect()->route('requests.index')
                ->with('warning', trans('admin/hardware/message.requests.no_active')),
            default => redirect()->route('requests.index')
                ->with('success', trans('admin/hardware/message.requests.canceled')),
        };
    }
}
