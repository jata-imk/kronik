<?php

namespace App\Services;

use App\Enums\ActivityEvent;
use App\Models\Cliente;
use App\Models\ClienteConsentimientoSic;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ClienteConsentimientoSicService
{
    public function __construct(
        private readonly ActivityLogService $activityLog,
    ) {}

    public function store(Cliente $cliente, array $data, UploadedFile $file, User $user): ClienteConsentimientoSic
    {
        $ids = $data['poderes'] ?? [];
        unset($data['poderes']);
        if ($cliente->esMoral()) {
            $data['firmantes_pm'] = $this->firmantes($cliente, $ids, Carbon::parse($data['otorgado_en'])->setTimezone(config('app.timezone'))->toDateString());
        }
        $disk = 'local';
        $path = $file->store("clientes/{$cliente->id}/consentimientos-sic", $disk);

        try {
            return DB::transaction(function () use ($cliente, $data, $file, $user, $disk, $path) {
                $consentimiento = $cliente->consentimientosSic()->create([
                    ...$data,
                    // The database datetime has no offset; preserve the browser's instant in the app timezone.
                    'otorgado_en' => Carbon::parse($data['otorgado_en'])->setTimezone(config('app.timezone')),
                    'registrado_por' => $user->id,
                    'evidencia_disk' => $disk,
                    'evidencia_path' => $path,
                    'evidencia_nombre_original' => $file->getClientOriginalName(),
                    'evidencia_mime_type' => $file->getMimeType(),
                    'evidencia_tamano_bytes' => $file->getSize(),
                ]);

                $this->activityLog->log(
                    event: ActivityEvent::ClientSicConsentCreated,
                    description: 'Consentimiento SIC registrado',
                    subject: $cliente,
                    metadata: [
                        'related' => ['type' => 'cliente_consentimiento_sic', 'id' => $consentimiento->id],
                        'state' => 'vigente',
                    ],
                    causer: $user,
                    teamId: $user->current_team_id,
                    sucursalId: $cliente->sucursal_id,
                    inheritActorContext: false,
                );

                return $consentimiento;
            });
        } catch (\Throwable $exception) {
            Storage::disk($disk)->delete($path);
            throw $exception;
        }
    }

    public function firmantes(Cliente $cliente, array $ids, string $fecha): array
    {
        $m = app(IntegracionMoralService::class)->leer($cliente, app(FechaEmpresa::class)->hoy()->toDateString());
        $poderes = $m['poderes']->whereIn('id', $ids)->where('acreditado', true)->filter(fn ($p) => ! $p->desde || $p->desde <= $fecha);
        if (! $ids || count($ids) !== $poderes->count()) {
            throw \Illuminate\Validation\ValidationException::withMessages(['poderes' => 'Selecciona los poderes vigentes de quienes firmaron la autorización empresarial.']);
        }

        return $poderes->map(fn ($p) => (array) $p)->values()->all();
    }

    public function revoke(ClienteConsentimientoSic $consentimiento, User $user): ClienteConsentimientoSic
    {
        return DB::transaction(function () use ($consentimiento, $user) {
            $consentimiento = ClienteConsentimientoSic::whereKey($consentimiento->id)->lockForUpdate()->firstOrFail();
            if ($consentimiento->revocado_en !== null) {
                return $consentimiento;
            }
            $consentimiento->update(['revocado_en' => now()]);

            $this->activityLog->log(
                event: ActivityEvent::ClientSicConsentRevoked,
                description: 'Consentimiento SIC revocado',
                subject: $consentimiento->cliente,
                metadata: [
                    'related' => ['type' => 'cliente_consentimiento_sic', 'id' => $consentimiento->id],
                    'state' => 'revocado',
                ],
                causer: $user,
                teamId: $user->current_team_id,
                sucursalId: $consentimiento->cliente->sucursal_id,
                inheritActorContext: false,
            );

            return $consentimiento->refresh();
        });
    }

    public function deleteFilesFor(Cliente $cliente): void
    {
        $files = $cliente->consentimientosSic()
            ->get(['evidencia_disk', 'evidencia_path']);
        DB::afterCommit(function () use ($files) {
            foreach ($files as $consentimiento) {
                Storage::disk($consentimiento->evidencia_disk)->delete($consentimiento->evidencia_path);
            }
        });
    }
}
