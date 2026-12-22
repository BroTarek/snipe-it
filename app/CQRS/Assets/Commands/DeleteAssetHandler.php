<?php

namespace App\CQRS\Assets\Commands;

use App\CQRS\Contracts\CommandHandler;

class DeleteAssetHandler implements CommandHandler
{
    public function handle(DeleteAssetCommand $command): bool
    {
        $asset = $command->asset;

        if ($asset->assignedTo) {
            $asset->checkIn($command->actor, 'Checkin on delete');
        }

        return (bool) $asset->delete();
    }
}
