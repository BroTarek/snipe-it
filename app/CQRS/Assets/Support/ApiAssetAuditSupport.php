<?php

namespace App\CQRS\Assets\Support;

use App\Enums\FileStorage;
use App\Helpers\Helper;
use App\Http\Requests\UploadFileRequest;
use App\Models\Asset;
use App\Models\Setting;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ApiAssetAuditSupport
{
    /**
     * @return array{
     *   success: bool,
     *   asset: Asset|null,
     *   payload: array<string, mixed>,
     *   message: string|null,
     *   errors: mixed,
     * }
     */
    public function applyAudit(Asset $asset, UploadFileRequest $request): array
    {
        $settings = Setting::getSettings();

        $dt = null;
        if (! is_null($settings->audit_interval)) {
            $dt = Carbon::now()->addMonths($settings->audit_interval)->toDateString();
        }

        $auditByField = $request->input('audit_by_field', 'asset_tag');
        $auditKey = $request->input('audit_key', null);

        $asset->next_audit_date = $dt;

        if ($request->filled('next_audit_date')) {
            $asset->next_audit_date = $request->input('next_audit_date');
        }

        if ($request->input('update_location') == '1') {
            $asset->location_id = $request->input('location_id');
        }

        $asset->last_audit_date = date('Y-m-d H:i:s');

        if ($request->input('clear_name') == '1') {
            $asset->name = null;
        }

        $payload = [
            'id' => $asset->id,
            'asset_tag' => e($asset->asset_tag),
            'audit_by_field' => e(Str::headline($auditByField)),
            'audit_key' => e($auditKey),
            'note' => $request->filled('note') ? e($request->input('note')) : null,
            'status_label' => e($asset->status?->display_name),
            'status_type' => $asset->status?->getStatuslabelType(),
            'next_audit_date' => Helper::getFormattedDateObject($asset->next_audit_date),
        ];

        if ($asset->custom_fieldset) {
            $payload['custom_fields'] = $asset->custom_fill($request, false, 'display_audit');
        }

        if ($asset->isInvalid()) {
            return [
                'success' => false,
                'asset' => $asset,
                'payload' => $payload,
                'message' => null,
                'errors' => $asset->getErrors(),
            ];
        }

        if ($asset->isValid()) {
            $fileName = null;
            if ($request->hasFile('file.0')) {
                $fileName = $request->handleFile(FileStorage::Audits->privateStorageKey(), 'audit-'.$asset->id, $request->file('file.0'));
                $payload['image'] = $fileName;
            }

            $asset->logAudit($request->input('note'), $request->input('location_id'), $fileName);

            return [
                'success' => true,
                'asset' => $asset,
                'payload' => $payload,
                'message' => 'admin/hardware/message.audit.success',
                'errors' => null,
            ];
        }

        return [
            'success' => false,
            'asset' => $asset,
            'payload' => $payload,
            'message' => null,
            'errors' => $asset->getErrors(),
        ];
    }

    public function resolveAssetFromBody(Request $request): ?Asset
    {
        $settings = Setting::getSettings();
        $auditByField = $request->input('audit_by_field', 'asset_tag');
        $auditKey = $request->input('audit_key', null);

        if ($settings->unique_serial == '1' && $auditByField === 'serial' && $auditKey) {
            return Asset::where('serial', '=', trim($auditKey))->first();
        }

        if ($auditByField === 'asset_tag' && $auditKey) {
            return Asset::where('asset_tag', '=', trim($auditKey))->first();
        }

        if ($auditByField === '2d_barcode' && $auditKey) {
            return $this->resolveAssetFrom2dBarcode(trim($auditKey), $settings);
        }

        if ($request->filled('asset_tag')) {
            return Asset::where('asset_tag', '=', $request->input('asset_tag'))->first();
        }

        return null;
    }

    /**
     * @return array{audit_by_field: string, audit_key: string}
     */
    public function failPayload(Request $request): array
    {
        return [
            'audit_by_field' => e(Str::headline($request->input('audit_by_field', 'asset_tag'))),
            'audit_key' => e($request->input('audit_key', null)),
        ];
    }

    /**
     * @param  array<string, mixed>  $result
     * @return array<string, mixed>
     */
    public function formatSingleResponse(array $result): array
    {
        if (! $result['success']) {
            return Helper::formatStandardApiResponse('error', $result['payload'], $result['errors']);
        }

        return Helper::formatStandardApiResponse('success', $result['payload'], trans($result['message']));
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

    private function resolveAssetFrom2dBarcode(string $scanned, Setting $settings): ?Asset
    {
        if (preg_match('~/hardware/(\d+)(?:[/?#]|$)~', $scanned, $m)) {
            return Asset::find((int) $m[1]);
        }

        if (preg_match('~/ht/([^/?#]+)~', $scanned, $m)) {
            return Asset::where('asset_tag', '=', urldecode($m[1]))->first();
        }

        $prefix = (string) ($settings->label2_2d_prefix ?? '');
        $value = ($prefix !== '' && str_starts_with($scanned, $prefix))
            ? substr($scanned, strlen($prefix))
            : $scanned;

        return match ($settings->label2_2d_target) {
            'plain_asset_id' => ctype_digit($value) ? Asset::find((int) $value) : null,
            'plain_asset_tag' => Asset::where('asset_tag', '=', $value)->first(),
            'plain_serial_number' => Asset::where('serial', '=', $value)->first(),
            default => null,
        };
    }
}
