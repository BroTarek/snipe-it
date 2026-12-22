<?php

namespace App\Providers;

use App\CQRS\Assets\Commands\ApiAuditAssetCommand;
use App\CQRS\Assets\Commands\ApiAuditAssetHandler;
use App\CQRS\Assets\Commands\ApiBulkAuditAssetsCommand;
use App\CQRS\Assets\Commands\ApiBulkAuditAssetsHandler;
use App\CQRS\Assets\Commands\ApiBulkUpdateAssetsCommand;
use App\CQRS\Assets\Commands\ApiBulkUpdateAssetsHandler;
use App\CQRS\Assets\Commands\ApiCheckinAssetCommand;
use App\CQRS\Assets\Commands\ApiCheckinAssetHandler;
use App\CQRS\Assets\Commands\ApiCheckoutAssetCommand;
use App\CQRS\Assets\Commands\ApiCheckoutAssetHandler;
use App\CQRS\Assets\Commands\ApiCreateAssetCommand;
use App\CQRS\Assets\Commands\ApiCreateAssetHandler;
use App\CQRS\Assets\Commands\ApiUpdateAssetCommand;
use App\CQRS\Assets\Commands\ApiUpdateAssetHandler;
use App\CQRS\Assets\Commands\AuditAssetCommand;
use App\CQRS\Assets\Commands\AuditAssetHandler;
use App\CQRS\Assets\Commands\BulkAuditAssetsCommand;
use App\CQRS\Assets\Commands\BulkAuditAssetsHandler;
use App\CQRS\Assets\Commands\BulkCancelAssetRequestsCommand;
use App\CQRS\Assets\Commands\BulkCancelAssetRequestsHandler;
use App\CQRS\Assets\Commands\BulkCheckinAssetsCommand;
use App\CQRS\Assets\Commands\BulkCheckinAssetsHandler;
use App\CQRS\Assets\Commands\BulkCheckoutAssetsCommand;
use App\CQRS\Assets\Commands\BulkCheckoutAssetsHandler;
use App\CQRS\Assets\Commands\BulkDeleteAssetsCommand;
use App\CQRS\Assets\Commands\BulkDeleteAssetsHandler;
use App\CQRS\Assets\Commands\BulkRestoreAssetsCommand;
use App\CQRS\Assets\Commands\BulkRestoreAssetsHandler;
use App\CQRS\Assets\Commands\BulkUpdateAssetsCommand;
use App\CQRS\Assets\Commands\BulkUpdateAssetsHandler;
use App\CQRS\Assets\Commands\CheckoutAssetCommand;
use App\CQRS\Assets\Commands\CheckoutAssetHandler;
use App\CQRS\Assets\Commands\CreateAssetsCommand;
use App\CQRS\Assets\Commands\CreateAssetsHandler;
use App\CQRS\Assets\Commands\DeleteAssetCommand;
use App\CQRS\Assets\Commands\DeleteAssetHandler;
use App\CQRS\Assets\Commands\RestoreAssetCommand;
use App\CQRS\Assets\Commands\RestoreAssetHandler;
use App\CQRS\Assets\Commands\UpdateAssetCommand;
use App\CQRS\Assets\Commands\UpdateAssetHandler;
use App\CQRS\Assets\Queries\FindAssetBySerialHandler;
use App\CQRS\Assets\Queries\FindAssetBySerialQuery;
use App\CQRS\Assets\Queries\FindAssetByTagHandler;
use App\CQRS\Assets\Queries\FindAssetByTagQuery;
use App\CQRS\Assets\Queries\GenerateAssetLabelsPdfHandler;
use App\CQRS\Assets\Queries\GenerateAssetLabelsPdfQuery;
use App\CQRS\Assets\Queries\GetApiAssetDetailHandler;
use App\CQRS\Assets\Queries\GetApiAssetDetailQuery;
use App\CQRS\Assets\Queries\GetAssetBarcodeHandler;
use App\CQRS\Assets\Queries\GetAssetBarcodeQuery;
use App\CQRS\Assets\Queries\GetAssetCheckoutFormHandler;
use App\CQRS\Assets\Queries\GetAssetCheckoutFormQuery;
use App\CQRS\Assets\Queries\GetAssetDetailHandler;
use App\CQRS\Assets\Queries\GetAssetDetailQuery;
use App\CQRS\Assets\Queries\GetAssetFormDataHandler;
use App\CQRS\Assets\Queries\GetAssetFormDataQuery;
use App\CQRS\Assets\Queries\GetAssetHistoryHandler;
use App\CQRS\Assets\Queries\GetAssetHistoryQuery;
use App\CQRS\Assets\Queries\GetAssetLicensesHandler;
use App\CQRS\Assets\Queries\GetAssetLicensesQuery;
use App\CQRS\Assets\Queries\GetAssetQrCodeHandler;
use App\CQRS\Assets\Queries\GetAssetQrCodeQuery;
use App\CQRS\Assets\Queries\GetAssetsBySerialHandler;
use App\CQRS\Assets\Queries\GetAssetsBySerialQuery;
use App\CQRS\Assets\Queries\GetAssetsByTagHandler;
use App\CQRS\Assets\Queries\GetAssetsByTagQuery;
use App\CQRS\Assets\Queries\GetAssetSelectlistHandler;
use App\CQRS\Assets\Queries\GetAssetSelectlistQuery;
use App\CQRS\Assets\Queries\GetBulkAuditFormHandler;
use App\CQRS\Assets\Queries\GetBulkAuditFormQuery;
use App\CQRS\Assets\Queries\GetBulkCheckinFormHandler;
use App\CQRS\Assets\Queries\GetBulkCheckinFormQuery;
use App\CQRS\Assets\Queries\GetBulkCheckoutFormHandler;
use App\CQRS\Assets\Queries\GetBulkCheckoutFormQuery;
use App\CQRS\Assets\Queries\GetBulkEditFormHandler;
use App\CQRS\Assets\Queries\GetBulkEditFormQuery;
use App\CQRS\Assets\Queries\ListAssetsHandler;
use App\CQRS\Assets\Queries\ListAssetsQuery;
use App\CQRS\Assets\Queries\ListAssignedAccessoriesHandler;
use App\CQRS\Assets\Queries\ListAssignedAccessoriesQuery;
use App\CQRS\Assets\Queries\ListAssignedAssetsHandler;
use App\CQRS\Assets\Queries\ListAssignedAssetsQuery;
use App\CQRS\Assets\Queries\ListAssignedComponentsHandler;
use App\CQRS\Assets\Queries\ListAssignedComponentsQuery;
use App\CQRS\Assets\Queries\ListRequestableAssetsHandler;
use App\CQRS\Assets\Queries\ListRequestableAssetsQuery;
use App\CQRS\Assets\Queries\PrepareBulkAssetActionHandler;
use App\CQRS\Assets\Queries\PrepareBulkAssetActionQuery;
use App\CQRS\Behaviors\LoggingBehavior;
use App\CQRS\Contracts\Mediator;
use App\CQRS\LaravelMediator;
use Illuminate\Support\ServiceProvider;

class CqrsServiceProvider extends ServiceProvider
{
    /**
     * Register the Mediator and CQRS command/query handler bindings.
     */
    public function register(): void
    {
        $this->app->singleton(Mediator::class, function ($app): LaravelMediator {
            return new LaravelMediator(
                container: $app,
                handlers: $this->handlerMap(),
                behaviors: [
                    LoggingBehavior::class,
                ],
            );
        });
    }

    /**
     * Explicit message-to-handler registry for the Asset CQRS domain.
     *
     * @return array<class-string, class-string>
     */
    protected function handlerMap(): array
    {
        return [
            // Commands (Write Side)
            CheckoutAssetCommand::class => CheckoutAssetHandler::class,
            BulkUpdateAssetsCommand::class => BulkUpdateAssetsHandler::class,
            BulkDeleteAssetsCommand::class => BulkDeleteAssetsHandler::class,
            BulkCheckoutAssetsCommand::class => BulkCheckoutAssetsHandler::class,
            BulkCheckinAssetsCommand::class => BulkCheckinAssetsHandler::class,
            BulkAuditAssetsCommand::class => BulkAuditAssetsHandler::class,
            BulkRestoreAssetsCommand::class => BulkRestoreAssetsHandler::class,
            CreateAssetsCommand::class => CreateAssetsHandler::class,
            UpdateAssetCommand::class => UpdateAssetHandler::class,
            DeleteAssetCommand::class => DeleteAssetHandler::class,
            RestoreAssetCommand::class => RestoreAssetHandler::class,
            AuditAssetCommand::class => AuditAssetHandler::class,
            BulkCancelAssetRequestsCommand::class => BulkCancelAssetRequestsHandler::class,
            ApiCreateAssetCommand::class => ApiCreateAssetHandler::class,
            ApiUpdateAssetCommand::class => ApiUpdateAssetHandler::class,
            ApiBulkUpdateAssetsCommand::class => ApiBulkUpdateAssetsHandler::class,
            ApiCheckoutAssetCommand::class => ApiCheckoutAssetHandler::class,
            ApiCheckinAssetCommand::class => ApiCheckinAssetHandler::class,
            ApiAuditAssetCommand::class => ApiAuditAssetHandler::class,
            ApiBulkAuditAssetsCommand::class => ApiBulkAuditAssetsHandler::class,

            // Queries (Read Side)
            GetAssetCheckoutFormQuery::class => GetAssetCheckoutFormHandler::class,
            PrepareBulkAssetActionQuery::class => PrepareBulkAssetActionHandler::class,
            GetBulkCheckoutFormQuery::class => GetBulkCheckoutFormHandler::class,
            GetBulkCheckinFormQuery::class => GetBulkCheckinFormHandler::class,
            GetBulkAuditFormQuery::class => GetBulkAuditFormHandler::class,
            GetBulkEditFormQuery::class => GetBulkEditFormHandler::class,
            GetAssetFormDataQuery::class => GetAssetFormDataHandler::class,
            GetAssetDetailQuery::class => GetAssetDetailHandler::class,
            FindAssetBySerialQuery::class => FindAssetBySerialHandler::class,
            FindAssetByTagQuery::class => FindAssetByTagHandler::class,
            GetAssetQrCodeQuery::class => GetAssetQrCodeHandler::class,
            GetAssetBarcodeQuery::class => GetAssetBarcodeHandler::class,
            ListAssetsQuery::class => ListAssetsHandler::class,
            GetAssetsByTagQuery::class => GetAssetsByTagHandler::class,
            GetAssetsBySerialQuery::class => GetAssetsBySerialHandler::class,
            GetApiAssetDetailQuery::class => GetApiAssetDetailHandler::class,
            GetAssetLicensesQuery::class => GetAssetLicensesHandler::class,
            GetAssetSelectlistQuery::class => GetAssetSelectlistHandler::class,
            ListRequestableAssetsQuery::class => ListRequestableAssetsHandler::class,
            ListAssignedAssetsQuery::class => ListAssignedAssetsHandler::class,
            ListAssignedAccessoriesQuery::class => ListAssignedAccessoriesHandler::class,
            ListAssignedComponentsQuery::class => ListAssignedComponentsHandler::class,
            GenerateAssetLabelsPdfQuery::class => GenerateAssetLabelsPdfHandler::class,
            GetAssetHistoryQuery::class => GetAssetHistoryHandler::class,
        ];
    }
}
