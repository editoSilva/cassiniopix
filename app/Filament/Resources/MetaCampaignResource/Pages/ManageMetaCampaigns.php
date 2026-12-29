<?php

namespace App\Filament\Resources\MetaCampaignResource\Pages;

use App\Filament\Resources\MetaCampaignResource;
use App\Models\MetaCampaign;
use App\Services\Meta\CampaignSender;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;

class ManageMetaCampaigns extends ManageRecords
{
    protected static string $resource = MetaCampaignResource::class;

    public function getSubheading(): ?string
    {
        return 'A política do WhatsApp não permite promover apostas no Brasil, mesmo com modelo aprovado. Denúncias podem bloquear o número e a BM.';
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Novo disparo')->icon('heroicon-o-paper-airplane')
                ->modalHeading('Novo disparo')->modalSubmitActionLabel('Começar a enviar')->createAnother(false)
                ->successNotificationTitle('Disparo criado. O envio começa em até 1 minuto, das 9h às 21h.')
                ->using(function (array $data, CreateAction $action): ?MetaCampaign {
                    set_time_limit(180);
                    $values = array_map(fn (int $number) => [
                        'source' => $data["source_{$number}"],
                        'text' => $data["text_{$number}"] ?? null,
                    ], MetaCampaignResource::variables($data['meta_template_id']));

                    try {
                        return CampaignSender::create([
                            'name' => $data['name'],
                            'contact_list_id' => $data['contact_list_id'],
                            'meta_template_id' => $data['meta_template_id'],
                            'phone_number_id' => $data['phone_number_id'],
                            'per_minute' => $data['per_minute'],
                            'created_by' => auth()->id(),
                        ], $values);
                    } catch (\RuntimeException $e) {
                        Notification::make()->title('O disparo não foi criado')->body($e->getMessage())->danger()->persistent()->send();
                        $action->halt();
                    }
                }),
        ];
    }
}
