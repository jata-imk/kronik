<?php

namespace App\Services;

use App\Enums\ActivityEvent;
use App\Enums\ClienteDocumentoTipo;
use App\Enums\ProductoVersionEstado;
use App\Models\OriginacionPolitica;
use App\Models\ProductoVersion;
use App\Models\User;
use App\Support\Decimal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class OriginacionPoliticaService
{
    public function vigente(int $productoVersionId): ?OriginacionPolitica
    {
        return OriginacionPolitica::where('producto_version_id', $productoVersionId)->latest('numero')->first();
    }

    /**
     * Current policy of the most recent earlier version of the same product that has one.
     * Only offered while the target version still has no policy of its own.
     */
    public function origenHerencia(ProductoVersion $version): ?OriginacionPolitica
    {
        if ($this->vigente($version->id) !== null) {
            return null;
        }
        $anterior = $this->versionesAnterioresConPolitica($version)->orderByDesc('numero')->first();

        return $anterior ? $this->vigente($anterior->id)?->setRelation('productoVersion', $anterior) : null;
    }

    private function versionesAnterioresConPolitica(ProductoVersion $version): Builder
    {
        return ProductoVersion::where('producto_crediticio_id', $version->producto_crediticio_id)
            ->where('numero', '<', $version->numero)
            ->whereHas('politicaActual');
    }

    public static function reglas(): array
    {
        // Internal reference/folio is no longer captured for new policies (ADR 0049);
        // historical values stay in their immutable conditions.
        return [
            'version_anterior' => 'required|integer|min:0',
            'origen_politica_id' => 'nullable|integer|min:1',
            'modalidad' => ['required', Rule::in(['individual', 'dual'])],
            'sic' => ['required', Rule::in(['requerido', 'manual_permitido'])],
            'sic_apis' => ['exclude_unless:sic,requerido', 'required', 'array', 'min:1', 'max:3'],
            'sic_apis.*' => ['required', 'distinct', Rule::in(array_diff(array_keys(config('sic.servicios')), ['rcc_pm_v2']))],
            'sic_sin_score' => ['exclude_unless:sic,requerido', 'required', Rule::in(['bloquear', 'evaluacion_manual'])],
            'monto_maximo' => ['required', 'numeric', 'gt:0', 'regex:/^\d{1,12}(\.\d{1,2})?$/'],
            'reserva_dias' => 'nullable|integer|min:1|max:365',
            'vigencia_dias' => 'required|integer|min:1|max:365',
            'expediente' => 'sometimes|array',
            'expediente.*' => 'array:tipo,titular',
            'expediente.*.tipo' => 'required|string|max:64',
            'expediente.*.titular' => ['required', Rule::in(ConfiguracionExpedienteService::ROLES)],
            'documentos' => 'present|array|min:1|max:5',
            'pm_via' => 'sometimes|in:ninguna,manual,sic',
            'pm_sin_historial' => 'exclude_unless:pm_via,sic|required|in:bloquear,evaluacion_manual',
            'pm_manual' => 'sometimes|boolean',
            'documentos_pm' => 'sometimes|array|max:5',
            'documentos_pm.*' => ['string', 'distinct', Rule::in(array_keys(RequisitosOperacionService::DOCUMENTOS))],
            'respaldos' => 'sometimes|array|max:3',
            'respaldos.*' => ['string', 'distinct', Rule::in(array_keys(RequisitosOperacionService::RESPALDOS))],
            'documentos.*' => ['required', 'distinct', Rule::enum(ClienteDocumentoTipo::class)],
            'criterio_capacidad' => 'nullable|string|max:1000',
            'confirmacion' => 'accepted',
        ];
    }

    /**
     * Read contract shared by the product editor, the application form and the future stepper.
     */
    public function resumen(ProductoVersion $version, User $actor, ?string $nombre = null): array
    {
        $politica = $version->relationLoaded('politicaActual') ? $version->politicaActual : $this->vigente($version->id);
        $nombre ??= $version->producto->nombre;
        $retirada = $version->estado === ProductoVersionEstado::Retirada;
        $lee = Gate::forUser($actor)->allows('read productos-crediticios');
        $gestiona = $lee && Gate::forUser($actor)->allows('manage origination productos-crediticios') && ! $retirada;
        // The current policy is already known here: a single exists() query avoids repeating lookups per listed version.
        $herenciaDisponible = $gestiona && ! $politica && $this->versionesAnterioresConPolitica($version)->exists();

        return [
            'estado' => $politica ? 'vigente' : 'pendiente',
            'existe' => $politica !== null, 'numero' => $politica?->numero, 'politica_id' => $politica?->id,
            'version_retirada' => $retirada,
            'herencia_disponible' => $herenciaDisponible,
            'condiciones_resumen' => $lee && $politica && is_array($politica->condiciones)
                ? collect($politica->condiciones)->only(['modalidad', 'sic', 'monto_maximo', 'vigencia_dias', 'reserva_dias', 'documentos', 'documentos_pm', 'expediente', 'pm_manual', 'pm_via', 'pm_sin_historial', 'respaldos'])->all()
                : null,
            'mensaje' => $politica ? "Política vigente {$politica->numero}." : 'Política pendiente: puedes capturar y enviar solicitudes, pero cada solicitud enviada sin política deberá devolverse y reenviarse para incorporar la política a una nueva revisión antes de aprobarla.',
            'ubicacion' => "Productos crediticios › {$nombre} › Versión de producto {$version->numero} › Política de originación",
            'siguiente' => $gestiona ? 'Configura la política y envía una nueva revisión de la solicitud cuando corresponda.' : 'Solicita al administrador de productos la configuración o revisión de la política.',
            'accion' => $lee ? ['ruta' => 'originacion-politicas.show', 'parametros' => ['version' => $version->id, 'modo' => $gestiona && ! $politica ? 'nueva' : 'consulta'], 'etiqueta' => $gestiona && ! $politica ? 'Configurar política' : 'Consultar política'] : null,
        ];
    }

    public function crear(ProductoVersion $producto, array $data, User $actor): OriginacionPolitica
    {
        Gate::forUser($actor)->authorize('manage origination productos-crediticios');
        Gate::forUser($actor)->authorize('read productos-crediticios');
        $data = Validator::make($data, self::reglas())->validate();

        return DB::transaction(function () use ($producto, $data, $actor) {
            $producto = ProductoVersion::query()->lockForUpdate()->findOrFail($producto->id);
            if ($producto->estado === ProductoVersionEstado::Retirada) {
                throw ValidationException::withMessages(['politica' => 'No se pueden crear políticas en versiones retiradas. Su historia sigue disponible para consulta.']);
            }
            $vigente = $this->vigente($producto->id);
            if (($vigente?->numero ?? 0) !== (int) $data['version_anterior']) {
                throw ValidationException::withMessages(['politica' => 'La política cambió. Actualiza la página antes de guardar.']);
            }
            $origen = isset($data['origen_politica_id']) ? $this->validarOrigen($producto, (int) $data['origen_politica_id'], $vigente) : null;
            if (Decimal::compare((string) $data['monto_maximo'], $producto->monto_maximo) > 0
                || Decimal::compare((string) $data['monto_maximo'], $producto->monto_minimo) < 0) {
                $rango = $this->moneda($producto->monto_minimo).' a '.$this->moneda($producto->monto_maximo);
                throw ValidationException::withMessages(['monto_maximo' => $origen
                    ? 'El límite heredado ('.$this->moneda((string) $data['monto_maximo']).") está fuera del rango de esta versión ({$rango}). Ajústalo antes de guardar."
                    : "El límite debe estar dentro del rango de montos del producto ({$rango})."]);
            }
            unset($data['version_anterior'], $data['confirmacion'], $data['origen_politica_id']);
            $data['monto_maximo'] = Decimal::round((string) $data['monto_maximo']);
            $data['vigencia_dias'] = (int) $data['vigencia_dias'];
            if (isset($data['reserva_dias'])) {
                $data['reserva_dias'] = (int) $data['reserva_dias'];
            } else {
                unset($data['reserva_dias']);
            }
            $instrucciones = trim((string) ($data['criterio_capacidad'] ?? ''));
            $data['criterio_capacidad'] = $instrucciones === '' ? null : $instrucciones;
            if (isset($data['pm_via'])) {
                unset($data['pm_manual']);
            }
            if (in_array($data['pm_via'] ?? null, ['manual', 'sic'], true)) {
                $data['documentos_pm'] ??= [];
                sort($data['documentos_pm']);
            } elseif (! empty($data['pm_manual'])) {
                $data['pm_manual'] = true;
                if (! app(RequisitosOperacionService::class)->habilitada($data)) {
                    throw ValidationException::withMessages(['pm_manual' => 'Selecciona evaluación manual permitida para habilitar empresas en QA.']);
                }
                $data['documentos_pm'] ??= [];
                sort($data['documentos_pm']);
            } else {
                unset($data['pm_manual'], $data['documentos_pm']);
            }
            if (! empty($data['respaldos'])) {
                sort($data['respaldos']);
            } else {
                unset($data['respaldos']);
            }
            if (! empty($data['expediente'])) {
                \App\Models\EmpresaConfiguracion::where('singleton_key', 'default')->lockForUpdate()->first();
                $catalogo = app(ConfiguracionExpedienteService::class)->leer();
                foreach ($data['expediente'] as $r) {
                    if (! isset($catalogo['tipos'][$r['tipo']]) || in_array($r['tipo'], $catalogo['retirados']) || ! ConfiguracionExpedienteService::compatible($r['tipo'], $r['titular'])) {
                        throw ValidationException::withMessages(['expediente' => 'Revisa los tipos retirados o incompatibles con el titular.']);
                    }
                }
                $data['expediente'] = collect($data['expediente'])->unique(fn ($r) => $r['titular'].':'.$r['tipo'])->values()->all();
            }
            sort($data['documentos']);
            $politica = OriginacionPolitica::create([
                'producto_version_id' => $producto->id,
                'numero' => ($vigente?->numero ?? 0) + 1,
                'creada_por' => $actor->id, 'origen_politica_id' => $origen?->id, 'condiciones' => $data,
                'snapshot_hash' => hash('sha256', json_encode($data, JSON_THROW_ON_ERROR)),
            ]);
            $actividad = app(ActivityLogService::class)->log($origen ? ActivityEvent::OriginationPolicyInherited : ActivityEvent::OriginationPolicyCreated,
                $origen ? 'Política de originación heredada de otra versión' : 'Política de originación versionada', $producto->producto,
                ['related' => ['type' => 'originacion_politica', 'id' => $politica->id]], $actor);

            if (! $actividad) {
                throw ValidationException::withMessages(['politica' => 'No se pudo registrar la actividad de la política.']);
            }

            return $politica;
        });
    }

    private function validarOrigen(ProductoVersion $producto, int $origenId, ?OriginacionPolitica $vigente): OriginacionPolitica
    {
        if ($vigente !== null) {
            throw ValidationException::withMessages(['origen_politica_id' => 'Heredar solo aplica a la primera política de una versión. Una política nueva en esta versión parte de la vigente.']);
        }
        // Only the source offered by the page is accepted: the current policy of the most recent earlier version with one.
        $origen = $this->origenHerencia($producto);
        if ($origen === null || $origen->id !== $origenId) {
            throw ValidationException::withMessages(['origen_politica_id' => 'La política de origen debe ser la vigente de la versión anterior más reciente de este producto. Actualiza la página y vuelve a elegir el origen.']);
        }

        return $origen;
    }

    private function moneda(string $importe): string
    {
        return '$'.number_format((float) $importe, 2, '.', ',').' MXN';
    }
}
