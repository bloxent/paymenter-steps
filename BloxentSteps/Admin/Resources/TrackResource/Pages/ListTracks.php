<?php

namespace Paymenter\Extensions\Others\BloxentSteps\Admin\Resources\TrackResource\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Paymenter\Extensions\Others\BloxentSteps\Admin\Resources\TrackResource;

class ListTracks extends ListRecords
{
    protected static string $resource = TrackResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
