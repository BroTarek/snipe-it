<?php

namespace App\CQRS\Assets\Queries;

use App\CQRS\Contracts\QueryHandler;
use App\Enums\FileStorage;
use App\Models\Asset;
use App\Models\Setting;
use Com\Tecnick\Barcode\Barcode;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use TypeError;

class GetAssetBarcodeHandler implements QueryHandler
{
    /**
     * @return array{status: string, content: ?string, content_type: ?string}
     */
    public function handle(GetAssetBarcodeQuery $query): array
    {
        $settings = Setting::getSettings();
        $asset = Asset::withTrashed()->find($query->assetId);

        if (! $asset) {
            return ['status' => 'not_found', 'content' => null, 'content_type' => null];
        }

        Gate::authorize('view', $asset);

        if (! isset($asset->id, $asset->asset_tag)) {
            return ['status' => 'not_found', 'content' => null, 'content_type' => null];
        }

        $barcodeKey = FileStorage::Barcodes->publicPath().str_slug($settings->label2_1d_type).'-'.str_slug($asset->asset_tag).'.png';

        if (! Storage::disk('public')->exists($barcodeKey)) {
            $barcodeWidth = ($settings->labels_width - $settings->labels_display_sgutter) * 200.000000000001;
            $barcode = new Barcode;

            try {
                $barcodeObj = $barcode->getBarcodeObj($settings->label2_1d_type, $asset->asset_tag, ($barcodeWidth < 300 ? $barcodeWidth : 300), 50);
                Storage::disk('public')->put($barcodeKey, $barcodeObj->getPngData());
            } catch (\Exception|TypeError) {
                Log::debug('The barcode format is invalid.');

                return [
                    'status' => 'invalid_format',
                    'content' => Storage::disk('public')->get(FileStorage::Barcodes->publicPath().'invalid_barcode.gif'),
                    'content_type' => 'image/gif',
                ];
            }
        }

        return [
            'status' => 'ok',
            'content' => Storage::disk('public')->get($barcodeKey),
            'content_type' => 'image/png',
        ];
    }
}
