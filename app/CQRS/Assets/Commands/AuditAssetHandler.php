<?php

namespace App\CQRS\Assets\Commands;

use App\CQRS\Contracts\CommandHandler;
use App\Enums\FileStorage;
use App\Models\Asset;

class AuditAssetHandler implements CommandHandler
{
    /**
     * @return array{status: string, asset: Asset}
     */
    public function handle(AuditAssetCommand $command): array
    {
        $request = $command->request;
        $asset = $command->asset;

        $asset->next_audit_date = $request->input('next_audit_date');
        $asset->last_audit_date = date('Y-m-d H:i:s');

        if ($request->input('update_location') == '1') {
            $asset->location_id = $request->input('location_id');
        }

        $asset->custom_fill($request, false, 'display_audit');

        if ($asset->isInvalid()) {
            return ['status' => 'invalid', 'asset' => $asset];
        }

        if ($asset->isValid()) {
            $fileName = null;
            if ($request->hasFile('file.0')) {
                $fileName = $request->handleFile(FileStorage::Audits->privateStorageKey(), 'audit-'.$asset->id, $request->file('file.0'));
            }

            $asset->logAudit($request->input('note'), $request->input('location_id'), $fileName);

            return ['status' => 'success', 'asset' => $asset];
        }

        return ['status' => 'invalid', 'asset' => $asset];
    }
}
