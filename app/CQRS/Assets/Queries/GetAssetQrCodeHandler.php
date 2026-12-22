<?php

namespace App\CQRS\Assets\Queries;

use App\CQRS\Contracts\QueryHandler;
use App\Enums\FileStorage;
use App\Helpers\Helper;
use App\Models\Setting;
use Com\Tecnick\Barcode\Barcode;
use Illuminate\Support\Facades\Storage;

class GetAssetQrCodeHandler implements QueryHandler
{
    /**
     * @return array{status: string, content: ?string, content_type: ?string}
     */
    public function handle(GetAssetQrCodeQuery $query): array
    {
        $settings = Setting::getSettings();
        $asset = $query->asset;

        if ($settings->label2_2d_type === 'none') {
            return ['status' => 'disabled', 'content' => null, 'content_type' => null];
        }

        if (! isset($asset->id, $asset->asset_tag)) {
            return ['status' => 'invalid', 'content' => null, 'content_type' => null];
        }

        $size = Helper::barcodeDimensions($settings->label2_2d_type);
        $qrKey = FileStorage::Barcodes->publicPath().'qr-'.str_slug($asset->asset_tag).'-'.str_slug($asset->id).'.png';

        if (! Storage::disk('public')->exists($qrKey)) {
            $barcode = new Barcode;
            $barcodeObj = $barcode->getBarcodeObj($settings->label2_2d_type, route('hardware.show', $asset->id), $size['height'], $size['width'], 'black', [-2, -2, -2, -2]);
            Storage::disk('public')->put($qrKey, $barcodeObj->getPngData());
        }

        return [
            'status' => 'ok',
            'content' => Storage::disk('public')->get($qrKey),
            'content_type' => 'image/png',
        ];
    }
}
