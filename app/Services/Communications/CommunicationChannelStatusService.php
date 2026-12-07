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
            $emailService = $key === 'email' ? app(EmailTransport::class)->configured() : null;
            $emailSender = $key === 'email' && filled($channel?->sender);
            $sms = $key === 'sms' ? app(LabsMobileConfiguration::class)->presence() : null;
            $legacySms = $key === 'sms' && $channel
                && ($channel->provider !== 'labsmobile' || $channel->getRawOriginal('secret') !== null);
            $metaCredentials = $key === 'whatsapp' && filled($channel?->secret);
            $metaMismatch = $metaCredentials && ! $channel->metaSenderMatchesCredentials();
            $technical = match ($key) {
                'email' => $emailService && $emailSender,
                'sms' => $sms['configured'] && ! $legacySms,
                'whatsapp' => $metaCredentials && ! $metaMismatch,
            };
            $environment = config('comunicaciones.send_enabled') === true
                && ($key !== 'sms' || config('comunicaciones.sms_send_enabled') === true);
            $approved = $channel?->eligibility === 'approved';
            $rejected = $channel?->eligibility === 'rejected';
            $enabled = (bool) $channel?->enabled;

            $connectionBlockers = [];
            if ($key === 'email') {
                if (! $emailService) {
                    $connectionBlockers[] = 'Falta conectar el servicio de correo.';
                }
                if (! $emailSender) {
                    $connectionBlockers[] = 'Falta registrar el correo remitente.';
                }
            } elseif ($key === 'sms') {
                if ($legacySms) {
                    $connectionBlockers[] = 'Hay una configuración SMS anterior que debe retirarse antes de continuar.';
                }
                if (! $sms['credentials']) {
                    $connectionBlockers[] = 'Falta conectar el servicio de mensajes SMS.';
                }
                if (! $sms['sender']) {
                    $connectionBlockers[] = 'Falta configurar un remitente válido para los mensajes SMS.';
                }
            } elseif ($metaMismatch) {
                $connectionBlockers[] = 'El número remitente de WhatsApp debe coincidir con la cuenta conectada.';
            } elseif (! $technical) {
                $connectionBlockers[] = 'Falta conectar la cuenta de WhatsApp.';
            }

            $approvalBlocker = ! $approved
                ? ($rejected ? 'El uso de este canal no está aprobado.' : 'Falta aprobar el uso de este canal.')
                : null;
            $teamBlocker = ! $enabled ? 'El canal está desactivado en este equipo.' : null;
            $deliveryBlocker = ! $environment
                ? ($key === 'sms' && config('comunicaciones.send_enabled') === true
                    ? 'El envío de mensajes SMS aún no está habilitado en el sistema.'
                    : 'Los envíos a clientes están desactivados en el sistema.')
                : null;

            $blockers = array_values(array_filter([
                ...$connectionBlockers,
                $approvalBlocker,
                $teamBlocker,
                $deliveryBlocker,
            ]));

            $ready = $blockers === [];
            $currentStep = ! $technical
                ? 'connection'
                : (! $approved ? 'approval' : (! $enabled ? 'team' : 'delivery'));

            $connectionBlocked = ($key === 'sms') || ($key === 'email' && ! $emailService);
            $connectionDetail = match (true) {
                $technical => 'Servicio listo',
                $key === 'email' && ! $emailService && ! $emailSender => 'Falta servicio y remitente',
                $key === 'email' && ! $emailService => 'Falta conectar el servicio',
                $key === 'email' => 'Falta correo remitente',
                $key === 'sms' && $legacySms => 'Configuración anterior por retirar',
                $key === 'sms' && ! $sms['credentials'] && ! $sms['sender'] => 'Falta conexión y remitente',
                $key === 'sms' && ! $sms['credentials'] => 'Falta conectar el servicio',
                $key === 'sms' => 'Falta remitente válido',
                $metaMismatch => 'El número no coincide',
                default => 'Falta conectar la cuenta',
            };

            $approvalDetail = match (true) {
                $approved => 'Aprobado',
                $rejected => 'Uso rechazado',
                $channel?->eligibility === 'testing' => 'En preparación para pruebas',
                default => 'Falta aprobación',
            };

            $deliveryDetail = match (true) {
                $environment => 'Envíos permitidos',
                $key === 'sms' && config('comunicaciones.send_enabled') === true => 'SMS desactivados',
                default => 'Envíos desactivados',
            };

            $steps = [
                [
                    'key' => 'connection',
                    'title' => 'Conexión',
                    'icon' => 'pi pi-link',
                    'status' => $technical ? 'completed' : ($connectionBlocked ? 'blocked' : 'current'),
                    'current' => $currentStep === 'connection',
                    'detail' => $connectionDetail,
                ],
                [
                    'key' => 'approval',
                    'title' => 'Aprobación',
                    'icon' => 'pi pi-verified',
                    'status' => $approved ? 'completed' : ($rejected ? 'blocked' : ($currentStep === 'approval' ? 'current' : 'pending')),
                    'current' => $currentStep === 'approval',
                    'detail' => $approvalDetail,
                ],
                [
                    'key' => 'team',
                    'title' => 'Activación',
                    'icon' => 'pi pi-power-off',
                    'status' => $enabled ? 'completed' : ($currentStep === 'team' ? 'current' : 'pending'),
                    'current' => $currentStep === 'team',
                    'detail' => $enabled ? 'Activo en este equipo' : 'Desactivado en este equipo',
                ],
                [
                    'key' => 'delivery',
                    'title' => 'Envíos',
                    'icon' => 'pi pi-send',
                    'status' => $environment ? 'completed' : ($currentStep === 'delivery' ? 'blocked' : 'pending'),
                    'current' => $currentStep === 'delivery',
                    'detail' => $deliveryDetail,
                ],
            ];

            [$headline, $summary] = match (true) {
                $ready => [
                    'Canal listo para enviar avisos',
                    'La preparación del canal está completa. Cada aviso también requiere una regla activa y la autorización del cliente.',
                ],
                $currentStep === 'connection' => [
                    match (true) {
                        $key === 'sms' && $legacySms => 'Hay una configuración anterior pendiente de retirar',
                        $key === 'sms' && ! $sms['credentials'] => 'Falta conectar el servicio SMS',
                        $key === 'sms' => 'Falta un remitente SMS válido',
                        $key === 'email' && ! $emailService => 'Falta conectar el servicio de correo',
                        $key === 'email' => 'Falta registrar el correo remitente',
                        $metaMismatch => 'El número remitente no coincide',
                        default => 'Falta conectar WhatsApp',
                    },
                    implode(' ', $connectionBlockers),
                ],
                $currentStep === 'approval' => [
                    $rejected ? 'Uso del canal rechazado' : 'Falta aprobar el canal',
                    $rejected
                        ? 'El uso de este canal no está aprobado.'
                        : 'Falta aprobar el uso de este canal para enviar avisos.',
                ],
                $currentStep === 'team' => [
                    'Listo para activar en este equipo',
                    'Activa el canal para que este equipo pueda utilizarlo en sus reglas.',
                ],
                default => [
                    $key === 'sms' && config('comunicaciones.send_enabled') === true
                        ? 'Envíos SMS desactivados en el sistema'
                        : 'Envíos desactivados en el sistema',
                    $deliveryBlocker,
                ],
            };

            return [
                'channel' => $key,
                'label' => $label,
                'description' => match ($key) {
                    'email' => 'Avisos de pago y recordatorios por correo.',
                    'sms' => 'Mensajes breves al teléfono autorizado del cliente.',
                    'whatsapp' => 'Avisos con plantillas aprobadas de WhatsApp.',
                },
                'configured' => $technical,
                'environment_enabled' => $environment,
                'team_enabled' => $enabled,
                'approved' => $approved,
                'checked_at' => $channel?->checked_at,
                'status' => ! $technical
                    ? 'Conexión pendiente'
                    : (! $approved
                        ? ($rejected ? 'Uso rechazado' : 'Aprobación pendiente')
                        : (! $enabled
                            ? 'Desactivado en este equipo'
                            : (! $environment ? 'Envíos desactivados' : 'Listo para usar'))),
                'severity' => $ready ? 'success' : 'secondary',
                'ready' => $ready,
                'current_step' => $currentStep,
                'headline' => $headline,
                'summary' => $summary,
                'steps' => $steps,
                'blockers' => $blockers,
            ];
        })->values()->all();
    }
}
