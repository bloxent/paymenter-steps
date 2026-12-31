<?php

namespace Paymenter\Extensions\Others\BloxentSteps\Admin\Resources\TrackResource\Pages;

use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Paymenter\Extensions\Others\BloxentSteps\Admin\Resources\TrackResource;

class EditTrack extends EditRecord
{
    protected static string $resource = TrackResource::class;

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()];
    }
}
