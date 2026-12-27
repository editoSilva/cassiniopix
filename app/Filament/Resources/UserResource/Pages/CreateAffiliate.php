<?php

namespace App\Filament\Resources\UserResource\Pages;

use App\Filament\Resources\UserResource;
use App\Services\Affiliates\AffiliateAccount;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;

class CreateAffiliate extends CreateRecord
{
    protected static string $resource = UserResource::class;

    protected static ?string $title = 'Cadastrar afiliado';

    protected static ?string $breadcrumb = 'Cadastrar afiliado';

    protected static bool $canCreateAnother = false;

    public function form(Form $form): Form
    {
        return $form->schema([
            Section::make('Dados de acesso')
                ->description('O afiliado entra em ' . url('/affiliate') . ' com este e-mail e senha.')
                ->schema([
                    TextInput::make('name')->label('Nome')->required()->maxLength(191),
                    TextInput::make('email')->label('E-mail')->email()->required()->maxLength(191)
                        ->unique('users', 'email'),
                    UserResource::passwordInput(),
                    TextInput::make('phone')->label('Telefone')->maxLength(30),
                    TextInput::make('cpf')->label('CPF')->maxLength(20),
                ])->columns(3),
            Section::make('Comissão')
                ->description('Vale para os jogadores que se cadastrarem pelo link dele.')
                ->schema(UserResource::commissionInputs())
                ->columns(3),
            UserResource::teamSection(),
        ]);
    }

    protected function afterCreate(): void
    {
        AffiliateAccount::activate($this->record);
    }

    protected function getCreatedNotification(): ?Notification
    {
        return Notification::make()
            ->title('Afiliado cadastrado')
            ->body('Link de indicação: ' . AffiliateAccount::link($this->record))
            ->success()
            ->persistent();
    }

    protected function getRedirectUrl(): string
    {
        return UserResource::getUrl('index');
    }
}
