<?php

namespace App\Filament\Resources\ContactListResource\Pages;

use App\Filament\Resources\ContactListResource;
use App\Models\ContactList;
use App\Services\Whatsapp\ContactSheet;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Contracts\View\View;

class ManageContactLists extends ManageRecords
{
    protected static string $resource = ContactListResource::class;

    protected function getHeaderActions(): array
    {
        $download = fn (string $extension, string $label) => Action::make("example_{$extension}")->label($label)
            ->action(fn () => response()->streamDownload(fn () => ContactSheet::writeExample($extension), "modelo-lista.{$extension}"));

        return [
            ActionGroup::make([$download('xlsx', 'Excel (.xlsx)'), $download('csv', 'CSV')])
                ->label('Baixar planilha modelo')->icon('heroicon-o-arrow-down-tray')->color('gray')->button(),
            CreateAction::make()->label('Subir lista')->icon('heroicon-o-arrow-up-tray')
                ->modalHeading('Subir lista')->modalSubmitActionLabel('Subir')->createAnother(false)->successNotification(null)
                ->using(function (array $data, CreateAction $action): ?ContactList {
                    set_time_limit(180);
                    $file = $data['file'];
                    try {
                        $list = ContactSheet::import($file->getRealPath(), $file->getClientOriginalExtension(), [
                            'name' => $data['name'],
                            'consent_source' => $data['consent_source'],
                            'created_by' => auth()->id(),
                        ]);
                    } catch (\RuntimeException $e) {
                        Notification::make()->title('A lista não foi salva')->body($e->getMessage())->danger()->persistent()->send();
                        $action->halt();
                    }

                    $file->delete(); // a planilha tem dados pessoais e já foi lida
                    Notification::make()->title($list->contacts()->count() . ' contatos na lista')
                        ->body("Repetidos: {$list->import['repeated']}. Inválidos: {$list->import['invalid']}.")->success()->send();

                    return $list;
                }),
        ];
    }

    public function getFooter(): ?View
    {
        return view('filament.pages.contact-sheet-example', ['section' => true]);
    }
}
