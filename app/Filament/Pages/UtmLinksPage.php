<?php

namespace App\Filament\Pages;

use App\Support\Utm;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Form;
use Filament\Pages\Page;

class UtmLinksPage extends Page
{
    use InteractsWithForms;

    /** A Meta troca as chaves pelos nomes reais em cada clique */
    private const META_ADS = 'utm_source=facebook&utm_medium=cpc&utm_campaign={{campaign.name}}&utm_term={{adset.name}}&utm_content={{ad.name}}';

    protected static ?string $title = 'Gerador de links UTM';

    protected static ?string $slug = 'links-utm';

    protected static string $view = 'filament.pages.utm-links-page';

    public ?array $data = [];

    public static function canAccess(): bool
    {
        return auth()->user()->hasRole('admin');
    }

    public function mount(): void
    {
        $this->form->fill(['utm_source' => 'facebook', 'utm_medium' => 'cpc']);
    }

    public function form(Form $form): Form
    {
        $field = fn (string $name, string $label, string $example) => TextInput::make($name)
            ->label($label)->placeholder($example)->maxLength(150)->live(debounce: 400);

        return $form->schema([
            Section::make('Dados do link')->schema([
                TextInput::make('page')->label('Página do site (opcional)')->maxLength(500)->live(debounce: 400)->columnSpanFull()
                    ->placeholder('Cole um link do site, como o de um afiliado. Em branco, vale a página inicial.'),
                $field('utm_source', 'Origem (utm_source)', 'facebook, instagram, google, whatsapp'),
                $field('utm_medium', 'Mídia (utm_medium)', 'cpc, stories, bio, grupo'),
                $field('utm_campaign', 'Campanha (utm_campaign)', 'bonus-janeiro'),
                $field('utm_term', 'Conjunto ou termo (utm_term)', 'homens-25-45'),
                $field('utm_content', 'Anúncio ou conteúdo (utm_content)', 'video-01'),
            ])->columns(2),
        ])->statePath('data');
    }

    protected function getViewData(): array
    {
        $page = $this->data['page'] ?? '';

        return ['links' => [
            'Link pronto' => [Utm::link(is_string($page) ? $page : '', $this->data ?? []), 'Use em bio, grupo, influencer ou qualquer lugar fora dos anúncios da Meta.'],
            'Anúncios do Facebook e Instagram' => [self::META_ADS, 'No Gerenciador de Anúncios, cole em Anúncio > Rastreamento > Parâmetros de URL. O nome da campanha, do conjunto e do anúncio entra sozinho.'],
        ]];
    }
}
