<?php

namespace App\Http\Controllers\Assets;

use App\CQRS\Assets\Commands\BulkAuditAssetsCommand;
use App\CQRS\Assets\Commands\BulkCheckinAssetsCommand;
use App\CQRS\Assets\Commands\BulkCheckoutAssetsCommand;
use App\CQRS\Assets\Commands\BulkDeleteAssetsCommand;
use App\CQRS\Assets\Commands\BulkRestoreAssetsCommand;
use App\CQRS\Assets\Commands\BulkUpdateAssetsCommand;
use App\CQRS\Assets\Queries\GetBulkAuditFormQuery;
use App\CQRS\Assets\Queries\GetBulkCheckinFormQuery;
use App\CQRS\Assets\Queries\GetBulkCheckoutFormQuery;
use App\CQRS\Assets\Queries\GetBulkEditFormQuery;
use App\CQRS\Assets\Queries\PrepareBulkAssetActionQuery;
use App\CQRS\Assets\Support\BulkAssetSupport;
use App\CQRS\Contracts\Mediator;
use App\Helpers\Helper;
use App\Http\Controllers\Controller;
use App\Http\Requests\AssetCheckoutRequest;
use App\Http\Requests\UploadFileRequest;
use App\Models\Asset;
use App\Models\Setting;
use App\View\Label;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Log;

class BulkAssetsController extends Controller
{
    public function __construct(
        private readonly Mediator $mediator,
        private readonly BulkAssetSupport $bulkSupport,
    ) {}

    /**
     * Display the bulk action view (labels, delete, restore, edit) or redirect
     * to specialized bulk workflows (checkout, checkin, audit, maintenance).
     */
    public function edit(Request $request): View|RedirectResponse
    {
        $this->authorize('view', Asset::class);

        if (! $request->filled('ids')) {
            return redirect()->back()->with('error', trans('admin/hardware/message.update.no_assets_selected'));
        }

        $assetIds = $request->input('ids');

        if ($request->input('bulk_actions') === 'checkout') {
            $statusCheck = $this->hasUndeployableStatus($assetIds);
            if ($statusCheck && $statusCheck['status'] === true) {
                $assetTags = implode(', ', array_column($statusCheck['tags'], 'asset_tag'));
                $assetIds = $statusCheck['asset_ids'];

                session()->flash('warning', trans('admin/hardware/message.undeployable', ['asset_tags' => $assetTags]));
            }

            $request->session()->flashInput(['selected_assets' => $assetIds]);

            return redirect()->route('hardware.bulkcheckout.show');
        }

        if ($request->input('bulk_actions') === 'checkin') {
            if ($referer = Helper::sameOriginUrl($request->headers->get('referer'))) {
                redirect()->setIntendedUrl($referer);
            }
            $request->session()->flashInput(['selected_assets' => $assetIds]);

            return redirect()->route('hardware.bulkcheckin.show');
        }

        if ($request->input('bulk_actions') === 'audit') {
            $request->session()->flashInput(['selected_assets' => $assetIds]);

            return redirect()->route('hardware.bulk-audit.show');
        }

        if ($request->input('bulk_actions') === 'maintenance') {
            $request->session()->flashInput(['selected_assets' => $assetIds]);

            return redirect()->route('maintenances.create');
        }

        if ($safeReferer = Helper::sameOriginUrl(request()->headers->get('referer'))) {
            session(['bulk_back_url' => $safeReferer]);
        }

        $prepared = $this->mediator->query(new PrepareBulkAssetActionQuery(
            assetIds: $assetIds,
            sort: $request->input('sort'),
            order: $request->input('order'),
        ));

        $assets = $prepared['assets'];

        if ($assets->isEmpty()) {
            Log::debug('No assets were found for the provided IDs', ['ids' => $assetIds]);

            return redirect()->back()->with('error', trans('admin/hardware/message.update.assets_do_not_exist_or_are_invalid'));
        }

        if ($request->filled('bulk_actions')) {
            switch ($request->input('bulk_actions')) {
                case 'labels':
                    $this->authorize('view', Asset::class);

                    return (new Label)
                        ->with('assets', $assets)
                        ->with('settings', Setting::getSettings())
                        ->with('bulkedit', true)
                        ->with('count', 0);

                case 'delete':
                    $this->authorize('delete', Asset::class);
                    $assets->each(function (Asset $asset): void {
                        $this->authorize('delete', $asset);
                    });

                    return view('hardware/bulk-delete')->with('assets', $assets);

                case 'restore':
                    $this->authorize('update', Asset::class);
                    $restorable = Asset::withTrashed()->find($assetIds);
                    $restorable->each(function (Asset $asset): void {
                        $this->authorize('delete', $asset);
                    });

                    return view('hardware/bulk-restore')->with('assets', $restorable);

                case 'edit':
                    $this->authorize('update', Asset::class);

                    return view('hardware/bulk')
                        ->with('assets', $assetIds)
                        ->with('statuslabel_list', Helper::statusLabelList())
                        ->with('fieldsets', $prepared['fieldsets'])
                        ->with('fieldLabels', $prepared['field_labels'])
                        ->with('modelNames', $prepared['model_names']);
            }
        }

        return redirect()->back()->with('error', 'No action selected');
    }

    /**
     * Save bulk edits.
     */
    public function update(Request $request): RedirectResponse
    {
        $this->authorize('update', Asset::class);

        $bulkBackUrl = Helper::sameOriginUrl($request->session()->pull('bulk_back_url')) ?? route('hardware.index');

        $result = $this->mediator->send(new BulkUpdateAssetsCommand(
            request: $request,
            actor: auth()->user(),
        ));

        if ($result['status'] === 'validation_errors') {
            session()->put('bulkedit_ids', $result['asset_ids']);
            session()->put('bulk_asset_errors', $result['errors']);

            return redirect()
                ->route('hardware.index')
                ->with('bulk_asset_errors', $result['errors'])
                ->withInput();
        }

        return match ($result['status']) {
            'insufficient_permissions', 'no_assets_selected', 'status_not_found' => redirect($bulkBackUrl)->with('error', $result['error_message']),
            'success' => redirect($bulkBackUrl)->with('success', trans('admin/hardware/message.update.success')),
            default => redirect($bulkBackUrl)->with('warning', trans('admin/hardware/message.update.nothing_updated')),
        };
    }

    /**
     * Save bulk deleted.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $this->authorize('delete', Asset::class);

        $bulkBackUrl = Helper::sameOriginUrl($request->session()->pull('bulk_back_url')) ?? route('hardware.index');

        $result = $this->mediator->send(new BulkDeleteAssetsCommand(
            assetIds: $request->input('ids'),
        ));

        return match ($result['status']) {
            'nothing_updated' => redirect($bulkBackUrl)->with('error', trans('admin/hardware/message.delete.nothing_updated')),
            'assigned_to_error' => redirect($bulkBackUrl)->with('error', trans_choice('admin/hardware/message.delete.assigned_to_error', $result['assigned_count'], ['asset_tag' => $result['assigned_tags']])),
            default => redirect($bulkBackUrl)->with('success', trans('admin/hardware/message.delete.success')),
        };
    }

    /**
     * Show Bulk Checkout Page.
     */
    public function showCheckout(): View
    {
        $this->authorize('checkout', Asset::class);

        $selectedAssets = is_array(old('selected_assets')) ? old('selected_assets') : null;

        $result = $this->mediator->query(new GetBulkCheckoutFormQuery(
            selectedAssetIds: $selectedAssets,
        ));

        if ($result['assignable_ids'] !== null) {
            session()->flashInput(['selected_assets' => $result['assignable_ids']]);
        }

        return view('hardware/bulk-checkout', [
            'statusLabel_list' => $result['status_label_list'],
            'removed_assets' => $result['removed_assets'],
        ]);
    }

    /**
     * Process Multiple Checkout Request.
     */
    public function storeCheckout(AssetCheckoutRequest $request): RedirectResponse|ModelNotFoundException
    {
        Context::add('action', 'bulk_asset_checkout');

        $this->authorize('checkout', Asset::class);

        session()->put([
            'checkout_to_type' => $request->input('checkout_to_type'),
            'redirect_option' => $request->input('redirect_option', 'index'),
        ]);

        $result = $this->mediator->send(new BulkCheckoutAssetsCommand(
            request: $request,
            actor: auth()->user(),
        ));

        if (in_array($result['status'], ['already_checked_out', 'company_mismatch'], true)) {
            $request->session()->flashInput(['selected_assets' => $result['asset_ids']]);

            return redirect(route('hardware.bulkcheckout.show'))
                ->with('error', $result['error_message']);
        }

        if ($result['status'] === 'success') {
            $redirect = $request->input('redirect_option') === 'bulk_checkout'
                ? route('hardware.bulkcheckout.show')
                : route('hardware.index');

            return redirect()->to($redirect)->with('success', trans_choice('admin/hardware/message.multi-checkout.success', $result['asset_ids']));
        }

        return match ($result['status']) {
            'no_assets_selected' => redirect()->route('hardware.bulkcheckout.show')->withInput()->with('error', $result['error_message']),
            'self_checkout' => redirect()->back()->with('error', $result['error_message']),
            'errors' => redirect()->route('hardware.bulkcheckout.show')->withInput()
                ->with('error', trans_choice('admin/hardware/message.multi-checkout.error', $result['asset_ids']))
                ->withErrors($result['errors']),
            default => redirect()->route('hardware.bulkcheckout.show')->withInput()
                ->with('error', trans_choice('admin/hardware/message.multi-checkout.error', $request->input('selected_assets'))),
        };
    }

    /**
     * Show Bulk Checkin Page.
     */
    public function showCheckin(): View
    {
        $this->authorize('checkin', Asset::class);

        $selectedAssets = is_array(old('selected_assets')) ? old('selected_assets') : null;

        $result = $this->mediator->query(new GetBulkCheckinFormQuery(
            selectedAssetIds: $selectedAssets,
        ));

        if ($result['assigned_ids'] !== null) {
            session()->flashInput(['selected_assets' => $result['assigned_ids']]);
        }

        return view('hardware/bulk-checkin', [
            'statusLabel_list' => $result['status_label_list'],
            'removed_assets' => $result['removed_assets'],
        ]);
    }

    /**
     * Process Multiple Checkin Request.
     */
    public function storeCheckin(Request $request): RedirectResponse
    {
        $this->authorize('checkin', Asset::class);

        $result = $this->mediator->send(new BulkCheckinAssetsCommand(
            request: $request,
            actor: auth()->user(),
        ));

        return match ($result['status']) {
            'no_assets_selected', 'location_not_found' => redirect()->route('hardware.bulkcheckin.show')->withInput()->with('error', $result['error_message']),
            'success' => Helper::safeIntended(route('hardware.index'))->with('success', trans_choice('admin/hardware/message.multi-checkin.success', $result['asset_count'])),
            default => redirect()->route('hardware.bulkcheckin.show')->withInput()
                ->with('error', trans_choice('admin/hardware/message.multi-checkin.error', $result['asset_count']))
                ->withErrors($result['errors']),
        };
    }

    /**
     * Show the bulk-audit form.
     */
    public function showAudit(): View
    {
        $this->authorize('audit', Asset::class);

        $selectedAssets = is_array(old('selected_assets')) ? old('selected_assets') : null;

        $result = $this->mediator->query(new GetBulkAuditFormQuery(
            selectedAssetIds: $selectedAssets,
        ));

        return view('hardware/bulk-audit', [
            'next_audit_date' => $result['next_audit_date'],
            'sharedCompanyId' => $result['shared_company_id'],
            'hideLocationFields' => $result['hide_location_fields'],
        ]);
    }

    /**
     * Apply the audit to every selected asset.
     */
    public function storeAudit(UploadFileRequest $request): RedirectResponse
    {
        $this->authorize('audit', Asset::class);

        $result = $this->mediator->send(new BulkAuditAssetsCommand(
            request: $request,
        ));

        return match ($result['status']) {
            'no_assets_selected', 'location_not_found' => redirect()->route('hardware.bulk-audit.show')->withInput()->with('error', $result['error_message']),
            'success' => redirect()->route('hardware.index')
                ->with('success', trans_choice('admin/hardware/message.multi-audit.success', $result['succeeded'], ['count' => $result['succeeded']])),
            default => redirect()->route('hardware.bulk-audit.show')->withInput()
                ->with('error', trans_choice('admin/hardware/message.multi-audit.partial_error', count($result['errors']), ['success' => $result['succeeded'], 'failed' => count($result['errors'])]))
                ->withErrors($result['errors']),
        };
    }

    public function restore(Request $request): RedirectResponse
    {
        $this->authorize('delete', Asset::class);

        $result = $this->mediator->send(new BulkRestoreAssetsCommand(
            assetIds: $request->input('ids'),
        ));

        if ($result['status'] === 'nothing_updated') {
            return redirect()->route('hardware.index')->with('error', trans('admin/hardware/message.restore.nothing_updated'));
        }

        return redirect()->route('hardware.index')->with('success', trans('admin/hardware/message.restore.success'));
    }

    public function hasUndeployableStatus(array $asset_ids)
    {
        return $this->bulkSupport->findUndeployableAssets($asset_ids);
    }

    public function bulkEditForm(): View|RedirectResponse
    {
        $this->authorize('update', Asset::class);

        $assetIds = session()->pull('bulkedit_ids', []);

        if (empty($assetIds)) {
            return redirect()->route('hardware.index')->with('error', trans('admin/hardware/message.update.no_assets_selected'));
        }

        $result = $this->mediator->query(new GetBulkEditFormQuery(
            assetIds: $assetIds,
        ));

        if (! $result['found']) {
            return redirect()->route('hardware.index')->with('error', trans('admin/hardware/message.update.assets_do_not_exist_or_are_invalid'));
        }

        return view('hardware/bulk')
            ->with('assets', $result['asset_ids'])
            ->with('statuslabel_list', $result['statuslabel_list'])
            ->with('fieldsets', $result['fieldsets'])
            ->with('fieldLabels', $result['field_labels'])
            ->with('modelNames', $result['model_names']);
    }
}
