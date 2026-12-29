<?php

namespace App\Services\Meta;

use App\Filament\Resources\MetaTemplateResource;
use App\Models\MetaSetting;
use App\Models\MetaTemplate;
use App\Models\User;
use Filament\Notifications\Actions\Action;
use Filament\Notifications\Notification;

/** Envia modelos para a Meta analisar e avisa os administradores quando a situação muda */
class TemplateManager
{
    /** Situações que não rendem aviso: a pessoa acabou de provocar */
    private const SILENT = ['PENDING', 'IN_APPEAL', 'PENDING_DELETION', 'DELETED', 'ARCHIVED', 'UNARCHIVED'];

    public static function submit(array $data): MetaTemplate
    {
        $payload = [
            'name' => $data['name'],
            'language' => $data['language'],
            'category' => $data['category'],
            'components' => TemplateComponents::fromForm($data),
        ];
        $result = (new MetaClient(MetaSetting::current()))->createTemplate($payload);

        $template = MetaTemplate::updateOrCreate(['meta_id' => (string) $result['id']], [
            ...$payload,
            'category' => $result['category'] ?? $payload['category'],
            'status' => 'PENDING',
        ]);
        // Às vezes a Meta decide na hora
        self::changeStatus($template, $result['status'] ?? 'PENDING');

        return $template->refresh();
    }

    /** Corrige um modelo recusado ou pausado, que volta para análise */
    public static function resubmit(MetaTemplate $template, array $data): void
    {
        $changes = ['category' => $data['category'], 'components' => TemplateComponents::fromForm($data)];
        (new MetaClient(MetaSetting::current()))->updateTemplate($template->meta_id, $changes);
        $template->update($changes + ['status' => 'PENDING', 'reason' => null, 'reviewed_at' => null]);
    }

    public static function delete(MetaTemplate $template): void
    {
        (new MetaClient(MetaSetting::current()))->deleteTemplate($template->meta_id, $template->name);
        $template->delete();
    }

    /** Traz tudo da Meta. Cobre avisos perdidos e modelos criados direto no Gerenciador. */
    public static function sync(): int
    {
        $setting = MetaSetting::current();
        $remote = (new MetaClient($setting))->templates();
        $ids = [];

        foreach ($remote as $item) {
            $ids[] = $id = (string) $item['id'];
            $details = [
                'name' => $item['name'],
                'language' => $item['language'],
                'category' => $item['category'] ?? '-',
                'components' => $item['components'] ?? [],
            ];

            if ($template = MetaTemplate::firstWhere('meta_id', $id)) {
                $template->update($details);
                self::changeStatus($template, $item['status'], $item['rejected_reason'] ?? null);
            } else {
                MetaTemplate::create($details + [
                    'meta_id' => $id,
                    'status' => $item['status'],
                    'reason' => self::reason($item['rejected_reason'] ?? null),
                ]);
            }
        }

        // Um modelo recém-enviado pode ainda não aparecer na lista
        MetaTemplate::whereNotIn('meta_id', $ids)->where('created_at', '<', now()->subHour())->delete();
        $setting->update(['synced_at' => now()]);

        return count($ids);
    }

    /** Só avisa quem conseguiu trocar a situação: a Meta pode repetir o mesmo aviso */
    public static function changeStatus(MetaTemplate $template, string $status, ?string $reason = null): void
    {
        $reason = self::reason($reason);
        $changed = MetaTemplate::whereKey($template->id)->where('status', '!=', $status)->update([
            'status' => $status,
            'reason' => $reason,
            'reviewed_at' => now(),
        ]);

        if ($changed && !in_array($status, self::SILENT, true)) {
            self::notify($template->refresh());
        }
    }

    private static function reason(?string $reason): ?string
    {
        return $reason && $reason !== 'NONE' ? mb_substr($reason, 0, 500) : null;
    }

    private static function notify(MetaTemplate $template): void
    {
        $color = MetaTemplate::statusColor($template->status);
        $notification = Notification::make()
            ->title("Modelo \"{$template->name}\": " . mb_strtolower(MetaTemplate::statusLabel($template->status)))
            ->body($template->reasonLabel() ?? ($color === 'success' ? 'A Meta aprovou o modelo.' : 'Veja os detalhes no Gerenciador do WhatsApp.'))
            ->icon($color === 'success' ? 'heroicon-o-check-circle' : 'heroicon-o-exclamation-triangle')
            ->iconColor($color)
            ->actions([Action::make('open')->label('Ver modelos')->url(MetaTemplateResource::getUrl(isAbsolute: false, panel: 'admin'))]);

        // Na hora, sem passar pela fila: o servidor pode não ter um processo de fila rodando
        foreach (User::role('admin')->get() as $admin) {
            try {
                $admin->notifyNow($notification->toDatabase());
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }
}
