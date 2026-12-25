<?php

namespace App\Filament\Pages;

use App\Models\Setting;
use App\Services\Betting\Modules;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

class BettingModulesPage extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $title = 'Modalidades';

    protected static ?string $slug = 'modalidades';

    protected static string $view = 'filament.pages.betting-modules-page';

    public ?array $data = [];

    public static function canAccess(): bool
    {
        return auth()->user()->hasRole('admin');
    }

    public function mount(): void
    {
        $enabled = Modules::enabled();
        $this->form->fill(array_map(fn ($slug) => isset($enabled[$slug]), $this->slugs()));
    }

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                Section::make('Modalidades no site')
                    ->description('Desligar tira a modalidade do menu e da página inicial e bloqueia o acesso pelo link. Nada é apagado: ligue de novo quando quiser. O cassino não é afetado.')
                    ->schema(array_map(
                        fn ($slug) => Toggle::make($slug)
                            ->label(config("betting.modules.$slug.icon") . ' ' . config("betting.modules.$slug.name"))
                            ->helperText(config("betting.modules.$slug.text")),
                        array_values($this->slugs())
                    ))->columns(2),
            ])
            ->statePath('data');
    }

    public function submit(): void
    {
        if (env('APP_DEMO')) {
            Notification::make()
                ->title('Atenção')
                ->body('Você não pode realizar esta alteração na versão demo')
                ->danger()
                ->send();
            return;
        }

        $enabled = array_keys(array_filter($this->form->getState()));
        Setting::firstOrFail()->update(['betting_modules' => $enabled]);

        Notification::make()
            ->title('Modalidades atualizadas')
            ->body($enabled ? 'Ligadas: ' . implode(', ', array_column(Modules::enabled(), 'name')) : 'Todas desligadas. O site mostra só o cassino.')
            ->success()
            ->send();
    }

    /** slug => slug, na ordem do config */
    private function slugs(): array
    {
        $slugs = array_keys(config('betting.modules'));

        return array_combine($slugs, $slugs);
    }
}
