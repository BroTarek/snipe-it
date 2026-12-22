<?php

namespace App\CQRS\Assets\Queries;

use App\CQRS\Contracts\QueryHandler;
use App\Models\Asset;
use App\Models\Setting;
use App\View\Label;
use Illuminate\Support\Facades\Storage;

class GenerateAssetLabelsPdfHandler implements QueryHandler
{
    /**
     * @return array{
     *     status: string,
     *     http_status: int,
     *     pdf: ?string,
     *     message: string,
     *     error_payload: ?array<string, mixed>,
     * }
     */
    public function handle(GenerateAssetLabelsPdfQuery $query): array
    {
        if (empty($query->assetTags)) {
            return [
                'status' => 'error',
                'http_status' => 400,
                'pdf' => null,
                'message' => trans('admin/hardware/message.no_assets_selected'),
                'error_payload' => null,
            ];
        }

        $assetTags = collect($query->assetTags);
        $assets = Asset::whereIn('asset_tag', $assetTags)->get();

        if ($assets->isEmpty()) {
            return [
                'status' => 'error',
                'http_status' => 404,
                'pdf' => null,
                'message' => trans('admin/hardware/message.does_not_exist'),
                'error_payload' => null,
            ];
        }

        try {
            $settings = Setting::getSettings();
            $settings->label_logo = ($originalLogo = $settings->label_logo) && ! Storage::disk('public')->exists('/'.$originalLogo)
                ? null
                : $settings->label_logo;

            $label = (new Label)
                ->with('assets', $assets)
                ->with('settings', $settings)
                ->with('bulkedit', false)
                ->with('count', 0);

            $pdfContent = '';
            $label->render(function ($pdf) use (&$pdfContent) {
                $pdfContent = $pdf->Output('', 'S');

                return $pdf;
            });

            if (empty($pdfContent)) {
                throw new \Exception(trans('admin/labels/message.use_new_label_engine_for_api'));
            }

            return [
                'status' => 'success',
                'http_status' => 200,
                'pdf' => base64_encode($pdfContent),
                'message' => trans('admin/hardware/message.labels_generated'),
                'error_payload' => null,
            ];
        } catch (\Exception $e) {
            return [
                'status' => 'error',
                'http_status' => 500,
                'pdf' => null,
                'message' => trans('admin/hardware/message.error_generating_labels'),
                'error_payload' => [
                    'error_message' => $e->getMessage(),
                    'error_line' => $e->getLine(),
                    'error_file' => $e->getFile(),
                ],
            ];
        }
    }
}
