<?php

namespace App\Filament\Resources\MetaTemplateResource\Pages;

use App\Filament\Pages\MetaConnectPage;
use App\Filament\Resources\MetaTemplateResource;
use App\Models\MetaSetting;
use App\Services\Meta\TemplateManager;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;

class ManageMetaTemplates extends ManageRecords
{
    protected static string $resource = MetaTemplateResource::class;

    protected function getHeaderActions(): array
    {
        $connected = (bool) MetaSetting::current()->connected_at;

        return [
            Action::make('connect')->label('Conectar o app da Meta')->icon('heroicon-o-link')
                ->url(MetaConnectPage::getUrl())->visible(!$connected),
            Action::make('sync')->label('Atualizar da Meta')->icon('heroicon-o-arrow-path')->color('gray')->visible($connected)
                ->action(function () {
                    try {
                        $total = TemplateManager::sync();
                        Notification::make()->title("{$total} modelos conferidos")->success()->send();
                    } catch (\Throwable $e) {
                        Notification::make()->title('Não foi possível atualizar')->body($e->getMessage())->danger()->send();
                    }
                }),
            CreateAction::make()->label('Criar modelo')->visible($connected)
                ->modalHeading('Criar modelo')->modalSubmitActionLabel('Enviar para análise')->createAnother(false)
                ->successNotificationTitle('Modelo enviado para a Meta')
                ->using(fn (array $data, CreateAction $action) => MetaTemplateResource::attempt($action, fn () => TemplateManager::submit($data))),
        ];
    }
}
