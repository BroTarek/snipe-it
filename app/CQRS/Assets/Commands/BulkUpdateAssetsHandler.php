<?php

namespace App\CQRS\Assets\Commands;

use App\CQRS\Contracts\CommandHandler;
use App\Models\Asset;
use App\Models\AssetModel;
use App\Models\Company;
use App\Models\CustomField;
use App\Models\Statuslabel;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class BulkUpdateAssetsHandler implements CommandHandler
{
    /**
     * @return array{
     *     status: string,
     *     error_message: ?string,
     *     errors: array<string, list<string>>,
     *     asset_ids: array<int, int|string>,
     * }
     */
    public function handle(BulkUpdateAssetsCommand $command): array
    {
        $request = $command->request;
        $actor = $command->actor;

        if ($request->input('company_id') === 'clear' && ! $actor?->isSuperUser()) {
            return [
                'status' => 'insufficient_permissions',
                'error_message' => trans('general.insufficient_permissions'),
                'errors' => [],
                'asset_ids' => [],
            ];
        }

        $customFieldColumns = CustomField::pluck('db_column')->toArray();

        $nullCustomFieldsInputs = array_filter($request->all(), function ($key): bool {
            return strpos((string) $key, 'null_') === 0;
        }, ARRAY_FILTER_USE_KEY);

        $customFieldsToNull = [];
        foreach ($nullCustomFieldsInputs as $key => $value) {
            $customFieldsToNull[str_replace('null', '', (string) $key)] = $value;
        }

        if (! $request->filled('ids') || count((array) $request->input('ids')) === 0) {
            return [
                'status' => 'no_assets_selected',
                'error_message' => trans('admin/hardware/message.update.no_assets_selected'),
                'errors' => [],
                'asset_ids' => [],
            ];
        }

        $ids = (array) $request->input('ids');
        $assets = Asset::whereIn('id', $ids)->get();

        if (! $this->hasAnyUpdatableField($request, $customFieldColumns, $nullCustomFieldsInputs)) {
            return [
                'status' => 'nothing_updated',
                'error_message' => null,
                'errors' => [],
                'asset_ids' => $ids,
            ];
        }

        $hasErrors = 0;
        $errorArray = [];

        foreach ($assets as $asset) {
            $updateArray = [];

            foreach (['name', 'purchase_date', 'expected_checkin', 'requestable', 'supplier_id', 'warranty_months', 'next_audit_date', 'asset_eol_date', 'notes'] as $field) {
                if ($request->filled($field)) {
                    $updateArray[$field] = $request->input($field);
                }
            }

            foreach ($customFieldColumns as $customFieldColumn) {
                if ($request->filled($customFieldColumn)) {
                    $updateArray[$customFieldColumn] = $request->input($customFieldColumn);
                }
            }

            foreach (array_keys($customFieldsToNull) as $key) {
                if ($request->filled($key)) {
                    $updateArray[$key] = $request->input($key);
                }
            }

            if (! $asset->eol_explicit) {
                if ($request->filled('model_id')) {
                    $model = AssetModel::find($request->input('model_id'));
                    if ($model && $model->eol > 0) {
                        if ($request->filled('purchase_date')) {
                            $updateArray['asset_eol_date'] = Carbon::parse($request->input('purchase_date'))->addMonths($model->eol)->format('Y-m-d');
                        } else {
                            $updateArray['asset_eol_date'] = Carbon::parse($asset->purchase_date)->addMonths($model->eol)->format('Y-m-d');
                        }
                    } else {
                        $updateArray['asset_eol_date'] = null;
                    }
                } elseif ($request->filled('purchase_date') && ($asset->model->eol > 0)) {
                    $updateArray['asset_eol_date'] = Carbon::parse($request->input('purchase_date'))->addMonths($asset->model->eol)->format('Y-m-d');
                }
            }

            if ($request->input('null_name') == '1') {
                $updateArray['name'] = null;
            }

            if ($request->input('null_purchase_date') == '1') {
                $updateArray['purchase_date'] = null;
                if (! $asset->eol_explicit) {
                    $updateArray['asset_eol_date'] = null;
                }
            }

            if ($request->input('null_expected_checkin_date') == '1') {
                $updateArray['expected_checkin'] = null;
            }

            if ($request->input('null_next_audit_date') == '1') {
                $updateArray['next_audit_date'] = null;
            }

            if ($request->input('null_asset_eol_date') == '1') {
                $updateArray['asset_eol_date'] = null;
                if ($request->input('calc_eol') == '1') {
                    $updateArray['eol_explicit'] = 0;
                }
            }

            if ($request->input('null_notes') == '1') {
                $updateArray['notes'] = null;
            }

            if ($request->filled('purchase_cost')) {
                $updateArray['purchase_cost'] = $request->input('purchase_cost');
            }

            if ($request->filled('order_number')) {
                $updateArray['order_number'] = $request->input('order_number');
            }

            if ($request->filled('company_id')) {
                $updateArray['company_id'] = Company::getIdForCurrentUser($request->input('company_id'));
                if ($request->input('company_id') == 'clear') {
                    $updateArray['company_id'] = null;
                }
            }

            if ($request->filled('model_id')) {
                $updateArray['model_id'] = AssetModel::find($request->input('model_id'))->id;
            }

            if ($request->filled('status_id')) {
                try {
                    $updatedStatus = Statuslabel::findOrFail($request->input('status_id'));
                } catch (ModelNotFoundException) {
                    return [
                        'status' => 'status_not_found',
                        'error_message' => trans('admin/statuslabels/message.does_not_exist'),
                        'errors' => [],
                        'asset_ids' => $ids,
                    ];
                }

                $unassigned = $asset->assigned_to == '';
                $deployable = $updatedStatus->deployable == '1' && $asset->status?->deployable == '1';
                $pending = $updatedStatus->pending === 1;

                if ($unassigned || $deployable || $pending) {
                    $updateArray['status_id'] = $updatedStatus->id;
                }
            }

            if ($request->filled('rtd_location_id')) {
                $updateArray['rtd_location_id'] = $request->input('rtd_location_id');
            }
            if ($request->input('null_rtd_location_id') == '1') {
                $updateArray['rtd_location_id'] = null;
            }
            if ($request->filled('location_id')) {
                $updateArray['location_id'] = $request->input('location_id');
            }
            if ($request->input('null_location_id') == '1') {
                $updateArray['location_id'] = null;
            }

            if (array_key_exists('model_id', $updateArray)) {
                $asset->model_id = $updateArray['model_id'];
            }

            if ($asset->custom_fieldset) {
                $customValues = array_intersect_key($updateArray, array_flip($customFieldColumns));
                foreach ($customFieldsToNull as $column => $value) {
                    $customValues[$column] = null;
                }

                foreach ($asset->custom_fieldset->fields->where('field_encrypted', 1) as $field) {
                    if (array_key_exists($field->db_column, $customValues) && Gate::allows('admin')) {
                        $asset->{$field->db_column} = $customValues[$field->db_column];
                    }
                    unset($customValues[$field->db_column]);
                }

                $asset->custom_fill($customValues);
            }

            $updateArray = array_diff_key($updateArray, array_flip($customFieldColumns));

            if (! $asset->update($updateArray)) {
                foreach ($asset->getErrors()->toArray() as $key => $message) {
                    for ($x = 0; $x < count($message); $x++) {
                        $errorArray[$key][] = trans('general.asset').' '.$asset->id.': '.$message[$x];
                        $hasErrors++;
                    }
                }
            }
        }

        if ($hasErrors > 0) {
            return [
                'status' => 'validation_errors',
                'error_message' => null,
                'errors' => $errorArray,
                'asset_ids' => $ids,
            ];
        }

        return [
            'status' => 'success',
            'error_message' => null,
            'errors' => [],
            'asset_ids' => $ids,
        ];
    }

    /**
     * @param  array<int, string>  $customFieldColumns
     * @param  array<string, mixed>  $nullCustomFieldsInputs
     */
    private function hasAnyUpdatableField(Request $request, array $customFieldColumns, array $nullCustomFieldsInputs): bool
    {
        return $request->filled('name')
            || $request->filled('purchase_date')
            || $request->filled('expected_checkin')
            || $request->filled('supplier_id')
            || $request->filled('warranty_months')
            || $request->filled('rtd_location_id')
            || $request->filled('location_id')
            || $request->filled('null_rtd_location_id')
            || $request->filled('null_location_id')
            || $request->filled('requestable')
            || $request->filled('company_id')
            || $request->filled('status_id')
            || $request->filled('model_id')
            || $request->filled('notes')
            || $request->filled('next_audit_date')
            || $request->filled('asset_eol_date')
            || $request->filled('order_number')
            || $request->filled('purchase_cost')
            || $request->filled('null_name')
            || $request->filled('null_purchase_date')
            || $request->filled('null_expected_checkin_date')
            || $request->filled('null_next_audit_date')
            || $request->filled('null_asset_eol_date')
            || $request->filled('null_notes')
            || $request->anyFilled($customFieldColumns)
            || $request->anyFilled(array_keys($nullCustomFieldsInputs));
    }
}
