<?php

namespace App\Filament\Tables\Columns;

trait UpdatesColumnsWithoutRender
{
    /**
     * O FastToggleColumn já mostra o novo estado, então não precisa montar a tabela inteira de novo
     */
    public function updateTableColumnState(string $column, string $record, mixed $input): mixed
    {
        $this->skipRender();

        return parent::updateTableColumnState($column, $record, $input);
    }
}
