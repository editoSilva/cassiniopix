<?php

namespace App\Filament\Tables\Columns;

use Filament\Tables\Columns\ToggleColumn;

/**
 * Toggle que muda na hora e grava em segundo plano, sem redesenhar a tabela.
 * A página da tabela precisa usar o trait UpdatesColumnsWithoutRender.
 */
class FastToggleColumn extends ToggleColumn
{
    protected string $view = 'filament.tables.columns.fast-toggle-column';

    protected ?string $alsoTurnsOn = null;

    /**
     * Coluna que o servidor também liga quando esta é ligada, para a tela acompanhar
     */
    public function alsoTurnsOn(string $column): static
    {
        $this->alsoTurnsOn = $column;

        return $this;
    }

    public function getAlsoTurnsOn(): ?string
    {
        return $this->alsoTurnsOn;
    }
}
