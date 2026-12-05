<?php

namespace App\Services\Communications;

use App\Models\CommunicationChannel;

/** Read-only explanation of existing prerequisites; it never authorizes or sends. */
final class CommunicationChannelStatusService
{
    public function forTeam(int $teamId): array
    {
        $channels = CommunicationChannel::where('team_id', $teamId)->get()->keyBy('channel');

        return collect(['email' => 'Correo', 'sms' => 'SMS', 'whatsapp' => 'WhatsApp'])->map(function ($label, $key) use ($channels) {
            $channel = $channels->get($key);
            $sms = $key === 'sms' ? app(LabsMobileConfiguration::class)->presence() : null;
            $legacySms = $key === 'sms' && $channel
                && ($channel->provider !== 'labsmobile' || $channel->getRawOriginal('secret') !== null);
            $metaCredentials = $key === 'whatsapp' && filled($channel?->secret);
            $metaMismatch = $metaCredentials && ! $channel->metaSenderMatchesCredentials();
            $technical = match ($key) {
                'email' => app(EmailTransport::class)->configured() && filled($channel?->sender),
                'sms' => $sms['configured'] && ! $legacySms,
                'whatsapp' => $metaCredentials && ! $metaMismatch,
            };
            $environment = config('comunicaciones.send_enabled') === true
                && ($key !== 'sms' || config('comunicaciones.sms_send_enabled') === true);
            $approved = $channel?->eligibility === 'approved';
            $enabled = (bool) $channel?->enabled;
            $blockers = [];
            if ($legacySms) {
                $blockers[] = 'Retira la configuración SMS anterior con la limpieza de datos de prueba.';
            }
            if ($metaMismatch) {
                $blockers[] = 'El remitente de WhatsApp debe coincidir con el teléfono de las credenciales guardadas.';
            }
            if ($sms && ! $sms['credentials']) {
                $blockers[] = 'Falta configurar la conexión de LabsMobile en el entorno.';
            }
            if ($sms && ! $sms['sender']) {
                $blockers[] = 'Falta un remitente SMS válido en el entorno.';
            }
            if (! $sms && ! $technical && ! $metaMismatch) {
                $blockers[] = $key === 'email' ? 'Falta preparar el servicio de correo o su remitente.' : 'Falta completar la preparación técnica del canal.';
            }
            if (! $approved) {
                $blockers[] = $channel?->eligibility === 'rejected' ? 'El uso de este canal no está aprobado.' : 'Falta aprobar el canal para los avisos de la financiera.';
            }
            if (! $enabled) {
                $blockers[] = 'El canal está desactivado para este equipo.';
            }
            if (! $environment) {
                $blockers[] = $key === 'sms' && config('comunicaciones.send_enabled') === true
                    ? 'El entorno todavía no permite enviar SMS.' : 'El entorno no permite envíos externos.';
            }

            return [
                'channel' => $key, 'label' => $label,
                'description' => match ($key) {
                    'email' => 'Avisos de pago y recordatorios por correo.',
                    'sms' => 'Mensajes breves al teléfono autorizado del cliente.',
                    'whatsapp' => 'Avisos con plantillas aprobadas por Meta.',
                },
                'configured' => $technical, 'environment_enabled' => $environment,
                'team_enabled' => $enabled, 'approved' => $approved,
                'checked_at' => $channel?->checked_at,
                'status' => ! $technical ? 'Preparación pendiente' : (! $approved ? 'Revisión pendiente' : (! $enabled ? 'Desactivado en el equipo' : (! $environment ? 'Bloqueado por el entorno' : 'Preparado para las reglas'))),
                'severity' => $blockers ? 'secondary' : 'success',
                'blockers' => $blockers,
            ];
        })->values()->all();
    }
}
