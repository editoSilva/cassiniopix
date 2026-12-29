<?php

namespace App\Filament\Pages;

use App\Services\Reports\UtmReport;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Form;
use Filament\Pages\Page;

class UtmReportPage extends Page
{
    use InteractsWithForms;

    protected static ?string $title = 'Campanhas (UTM)';

    protected static ?string $slug = 'campanhas-utm';

    protected static string $view = 'filament.reports.utm';

    public ?array $data = [];

    public static function canAccess(): bool
    {
        return auth()->user()->hasRole('admin');
    }

    public function mount(): void
    {
        $this->form->fill([
            'from' => now()->startOfMonth()->toDateString(),
            'to' => now()->toDateString(),
            'group' => 'campaign',
        ]);
    }

    public function form(Form $form): Form
    {
        return $form->schema([
            Section::make()->schema([
                DatePicker::make('from')->label('Cadastrados de')->live(),
                DatePicker::make('to')->label('Até')->live(),
                Select::make('group')->label('Agrupar por')->options(UtmReport::GROUPS)->selectablePlaceholder(false)->live(),
            ])->columns(3),
        ])->statePath('data');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('links')->label('Gerar link com UTM')->icon('heroicon-o-link')->url(UtmLinksPage::getUrl()),
        ];
    }

    protected function getViewData(): array
    {
        $group = $this->data['group'] ?? null;
        $group = is_string($group) && isset(UtmReport::GROUPS[$group]) ? $group : 'campaign';
        $to = CarbonImmutable::parse(($this->data['to'] ?? null) ?: 'now');
        $from = CarbonImmutable::parse(($this->data['from'] ?? null) ?: $to->startOfMonth());

        return [
            'columns' => UtmReport::columns($group),
            'rows' => UtmReport::build($from->startOfDay(), $to->endOfDay(), $group),
        ];
    }
}
