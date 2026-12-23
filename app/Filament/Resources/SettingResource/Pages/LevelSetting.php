<?php

namespace App\Filament\Resources\SettingResource\Pages;

use App\Filament\Resources\SettingResource;
use App\Models\Setting;
use AymanAlhattami\FilamentPageWithSidebar\Traits\HasPageSidebar;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;

class LevelSetting extends Page implements HasForms
{
    use HasPageSidebar, InteractsWithForms;

    protected static string $resource = SettingResource::class;

    protected static string $view = 'filament.resources.setting-resource.pages.level-setting';

    public Setting $record;
    public ?array $data = [];

    public function getTitle(): string | Htmlable
    {
        return 'Comissão dos níveis';
    }

    public function mount(): void
    {
        $this->record = Setting::first();
        $this->form->fill($this->record->only(['perc_chefe', 'perc_gerente', 'perc_sub']));
    }

    public function save(): void
    {
        $data = $this->form->getState();

        if (array_sum($data) > 100) {
            Notification::make()
                ->title('A soma dos três níveis não pode passar de 100%')
                ->danger()
                ->send();
            return;
        }

        $this->record->update($data);

        Notification::make()
            ->title('Comissões salvas')
            ->body('Os novos percentuais valem para as próximas apostas.')
            ->success()
            ->send();
    }

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                Section::make('Comissão por nível')
                    ->description('Percentual sobre o lucro da casa (apostas menos prêmios) com os jogadores da equipe. Use 0 para desligar um nível. A comissão dos afiliados não muda.')
                    ->schema([
                        self::percentInput('perc_chefe', 'Chefe'),
                        self::percentInput('perc_gerente', 'Gerente'),
                        self::percentInput('perc_sub', 'Sub'),
                    ])->columns(3),
            ])
            ->statePath('data');
    }

    private static function percentInput(string $name, string $label): TextInput
    {
        return TextInput::make($name)
            ->label($label)
            ->suffix('%')
            ->numeric()
            ->step(0.01)
            ->minValue(0)
            ->maxValue(100)
            ->required();
    }
}
