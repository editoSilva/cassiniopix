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
        $this->form->fill($this->record->only(['perc_chefe', 'perc_gerente', 'perc_sub', 'perc_promotor']));
    }

    public function save(): void
    {
        $data = $this->form->getState();

        if ($data['perc_promotor'] > $data['perc_sub']) {
            Notification::make()
                ->title('O percentual do Promotor não pode ser maior que o do Sub')
                ->body('A comissão do Promotor sai da parte do Sub.')
                ->danger()
                ->send();
            return;
        }

        // O Promotor já está dentro do percentual do Sub
        if ($data['perc_chefe'] + $data['perc_gerente'] + $data['perc_sub'] > 100) {
            Notification::make()
                ->title('A soma de Chefe, Gerente e Sub não pode passar de 100%')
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
                    ->description('Percentual sobre o lucro da casa (apostas menos prêmios) com os jogadores da equipe. Use 0 para desligar um nível. Quem tem comissão pessoal, definida em Usuários, não usa estes valores. A comissão do Promotor sai da parte do Sub: com Sub 5% e Promotor 4%, o Sub fica com 1% nos jogadores desse Promotor. A comissão dos afiliados não muda.')
                    ->schema([
                        self::percentInput('perc_chefe', 'Chefe'),
                        self::percentInput('perc_gerente', 'Gerente'),
                        self::percentInput('perc_sub', 'Sub'),
                        self::percentInput('perc_promotor', 'Promotor'),
                    ])->columns(4),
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
