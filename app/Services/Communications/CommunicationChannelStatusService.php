<?php

namespace App\Services\Communications;

use App\Models\CommunicationChannel;
use App\Services\Communications\Drivers\ChannelDriver;

/** Read-only explanation of existing prerequisites; it never authorizes or sends. */
final class CommunicationChannelStatusService
{
    public function __construct(private ChannelRegistry $channels) {}

    public function forTeam(int $teamId): array
    {
        $records = CommunicationChannel::where('team_id', $teamId)->get()->keyBy('channel');
        $environment = config('comunicaciones.send_enabled') === true;

        return array_map(function (ChannelDriver $driver) use ($records, $environment): array {
            $channel = $records->get($driver->key());
            $connection = $driver->connectionStatus($channel);
            $technical = $connection->configured;
            $approved = $channel?->eligibility === 'approved';
            $rejected = $channel?->eligibility === 'rejected';
            $enabled = (bool) $channel?->enabled;

            $approvalBlocker = ! $approved
                ? ($rejected ? 'El uso de este canal no está aprobado.' : 'Falta aprobar el uso de este canal.')
                : null;
            $teamBlocker = ! $enabled ? 'El canal está desactivado en este equipo.' : null;
            $deliveryBlocker = ! $environment
                ? 'Los envíos a clientes están desactivados en el sistema.'
                : null;

            $blockers = array_values(array_filter([
                ...$connection->blockers,
                $approvalBlocker,
                $teamBlocker,
                $deliveryBlocker,
            ]));

            $ready = $blockers === [];
            $currentStep = ! $technical
                ? 'connection'
                : (! $approved ? 'approval' : (! $enabled ? 'team' : 'delivery'));

            $approvalDetail = match (true) {
                $approved => 'Aprobado',
                $rejected => 'Uso rechazado',
                $channel?->eligibility === 'testing' => 'En preparación para pruebas',
                default => 'Falta aprobación',
            };

            $deliveryDetail = $environment ? 'Envíos permitidos' : 'Envíos desactivados';

            $steps = [
                [
                    'key' => 'connection',
                    'title' => 'Conexión',
                    'icon' => 'pi pi-link',
                    'status' => $technical ? 'completed' : ($connection->blockedWhenUnconfigured ? 'blocked' : 'current'),
                    'current' => $currentStep === 'connection',
                    'detail' => $connection->stepDetail,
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
                    $connection->headline,
                    implode(' ', $connection->blockers),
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
                    'Envíos desactivados en el sistema',
                    $deliveryBlocker,
                ],
            };

            return [
                'channel' => $driver->key(),
                'label' => $driver->label(),
                'description' => $driver->description(),
                'icon' => $driver->icon(),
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
        }, $this->channels->all());
    }
}
