<?php

namespace App\Filament\Affiliate\Widgets;

use App\Models\AffiliateHistory;
use App\Models\Deposit;
use App\Models\User;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;
use Illuminate\Database\Eloquent\Builder;

class LatestAdminComissions extends BaseWidget
{
    protected static ?string $heading = 'Minhas Afiliações';

    protected static ?int $navigationSort = -1;

    protected int | string | array $columnSpan = 'full';

    /**
     * @param Table $table
     * @return Table
     */
    public function table(Table $table): Table
    {
        return $table
            ->query(User::query()
                ->where('inviter', auth()->id())
                ->select('users.*')
                ->selectSub(Deposit::whereColumn('user_id', 'users.id')->where('status', 1)->selectRaw('coalesce(sum(amount), 0)'), 'deposits_total')
                ->selectSub($this->commission('revshare'), 'revshare_total')
                ->selectSub($this->commission('cpa'), 'cpa_total'))
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label('Usuário'),
                Tables\Columns\TextColumn::make('email')
                    ->label('E-mail'),
                Tables\Columns\TextColumn::make('deposits_total')
                    ->label('Depósitos pagos')
                    ->money('BRL')
                    ->sortable(),
                Tables\Columns\TextColumn::make('revshare_total')
                    ->label('Comissão revshare')
                    ->money('BRL')
                    ->sortable(),
                Tables\Columns\TextColumn::make('cpa_total')
                    ->label('Comissão CPA')
                    ->money('BRL')
                    ->sortable(),
                Tables\Columns\TextColumn::make('created_at')
                    ->label('Cadastro')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
            ]);
    }

    private function commission(string $type): Builder
    {
        return AffiliateHistory::whereColumn('user_id', 'users.id')
            ->where('inviter', auth()->id())
            ->where('commission_type', $type)
            ->selectRaw('coalesce(sum(commission_paid), 0)');
    }

    /**
     * @return bool
     */
    public static function canView(): bool
    {
        return auth()->user()->hasRole('afiliado');
    }

}
