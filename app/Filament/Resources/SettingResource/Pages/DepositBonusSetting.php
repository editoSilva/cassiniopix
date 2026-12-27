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

class DepositBonusSetting extends Page implements HasForms
{
    use HasPageSidebar, InteractsWithForms;

    protected static string $resource = SettingResource::class;

    protected static string $view = 'filament.resources.setting-resource.pages.level-setting';

    public Setting $record;
    public ?array $data = [];

    public function getTitle(): string | Htmlable
    {
        return 'Bônus de depósito';
    }

    public function mount(): void
    {
        $this->record = Setting::first();
        $this->form->fill($this->record->only(['initial_bonus', 'second_deposit_bonus']));
    }

    public function save(): void
    {
        $this->record->update($this->form->getState());

        Notification::make()
            ->title('Bônus salvos')
            ->body('Valem para os próximos depósitos confirmados.')
            ->success()
            ->send();
    }

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                Section::make('Bônus de depósito')
                    ->description('Percentual do depósito que entra no saldo de bônus. Use 0 para desligar. O jogador precisa cumprir o Rollover Bônus, definido na página Rollover. Nesses depósitos o bônus não soma com o das promoções.')
                    ->schema([
                        self::percentInput('initial_bonus', 'Primeiro depósito'),
                        self::percentInput('second_deposit_bonus', 'Segundo depósito'),
                    ])->columns(2),
            ])
            ->statePath('data');
    }

    private static function percentInput(string $name, string $label): TextInput
    {
        return TextInput::make($name)
            ->label($label)
            ->suffix('%')
            ->integer()
            ->minValue(0)
            ->maxValue(1000)
            ->required();
    }
}
