<?php

namespace App\Filament\Concerns;

use App\Services\Affiliates\TeamLevels;
use App\Services\Reports\LevelReport;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Form;

/** Relatório de jogos por nível, usado no /dash (todos) e no /affiliate (só a própria equipe) */
trait ShowsLevelReport
{
    use InteractsWithForms;

    public ?array $data = [];

    private array $reports = [];

    /** @return int[]|null null libera todos */
    abstract protected function allowedIds(): ?array;

    public function mount(): void
    {
        $this->form->fill([
            'from' => now()->startOfMonth()->toDateString(),
            'to' => now()->toDateString(),
        ]);
    }

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                Section::make()->schema([
                    DatePicker::make('from')->label('De')->live(),
                    DatePicker::make('to')->label('Até')->live(),
                    Select::make('level')->label('Nível')->placeholder('Todos')
                        ->options(array_reverse(TeamLevels::LEVELS))->live(),
                    Select::make('member')->label('Jogos da equipe de')->placeholder('Escolha')
                        ->options(fn () => array_map(fn ($member) => "{$member['name']} ({$member['level']})", $this->report()))
                        ->live(),
                ])->columns(4),
            ])
            ->statePath('data');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export')
                ->label('Exportar CSV')
                ->icon('heroicon-o-arrow-down-tray')
                ->action(fn () => response()->streamDownload(fn () => $this->writeCsv(), 'jogos-por-nivel.csv')),
        ];
    }

    protected function getViewData(): array
    {
        $selected = $this->report()[$this->data['member'] ?? 0] ?? null;

        return [
            'memberColumns' => ReportColumns::members(),
            'gameColumns' => ReportColumns::games(),
            'members' => $this->filtered(),
            'selected' => $selected['name'] ?? null,
            'games' => $selected['games'] ?? [],
        ];
    }

    private function filtered(): array
    {
        $level = TeamLevels::LEVELS[$this->data['level'] ?? ''] ?? null;

        return array_filter($this->report(), fn ($member) => !$level || $member['level'] === $level);
    }

    private function report(): array
    {
        $to = CarbonImmutable::parse(($this->data['to'] ?? null) ?: 'now');
        $from = CarbonImmutable::parse(($this->data['from'] ?? null) ?: $to->startOfMonth());

        return $this->reports[$from->toDateString() . $to->toDateString()]
            ??= LevelReport::build($from->startOfDay(), $to->endOfDay(), $this->allowedIds());
    }

    private function writeCsv(): void
    {
        $columns = ReportColumns::members();
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF"); // o Excel precisa disto para ler os acentos
        fputcsv($out, [...array_column($columns, 0), 'Jogo'], ';');

        foreach ($this->filtered() as $member) {
            fputcsv($out, [...$this->csvRow($columns, $member), 'TOTAL'], ';');
            foreach ($member['games'] as $game) {
                // A comissão não é calculada por jogo
                $row = ['commission' => null] + $game + $member;
                fputcsv($out, [...$this->csvRow($columns, $row), $this->csvText($game['game'])], ';');
            }
        }
        fclose($out);
    }

    private function csvRow(array $columns, array $row): array
    {
        $cells = [];
        foreach ($columns as $key => [, $type]) {
            $value = $row[$key] ?? null;
            $cells[] = match (true) {
                $value === null => '',
                $type === 'text' => $this->csvText($value),
                $type === 'int' => $value,
                default => number_format($value, 2, ',', ''),
            };
        }

        return $cells;
    }

    /** Um nome começando com "=" viraria fórmula na planilha */
    private function csvText(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) ? "'" . $value : $value;
    }
}
