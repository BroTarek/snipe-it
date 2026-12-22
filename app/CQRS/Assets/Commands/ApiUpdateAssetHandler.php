<?php

namespace App\CQRS\Assets\Commands;

use App\CQRS\Assets\Support\ApiAssetUpdateSupport;
use App\CQRS\Contracts\CommandHandler;

class ApiUpdateAssetHandler implements CommandHandler
{
    public function __construct(
        private readonly ApiAssetUpdateSupport $updater,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function handle(ApiUpdateAssetCommand $command): array
    {
        $result = $this->updater->applyUpdate($command->asset, $command->request, $command->actor);

        return $this->updater->formatSingleResponse($result);
    }
}
