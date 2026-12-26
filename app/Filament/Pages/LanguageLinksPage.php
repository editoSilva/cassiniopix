<?php

namespace App\Filament\Pages;

use App\Support\SiteLanguage;
use Filament\Pages\Page;

class LanguageLinksPage extends Page
{
    protected static ?string $title = 'Links por idioma';

    protected static ?string $slug = 'links-idioma';

    protected static string $view = 'filament.pages.language-links-page';

    public ?string $page = '';

    public static function canAccess(): bool
    {
        return auth()->user()->hasRole('admin');
    }

    public function getSubheading(): ?string
    {
        return 'Quem abre o link já vê o site no idioma escolhido, e a escolha fica salva no aparelho.';
    }

    /** @return array<string, array{name: string, flag: string, url: string}> */
    public function links(): array
    {
        $links = [];
        foreach (SiteLanguage::ALL as $code => $item) {
            $links[$code] = [
                'name' => $item['name'],
                'flag' => asset("assets/images/flags/{$item['flag']}.svg"),
                'url' => SiteLanguage::link($code, (string) $this->page),
            ];
        }

        return $links;
    }
}
