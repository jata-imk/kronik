<?php

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\Activity;
use App\Models\CapturaComercial;
use App\Models\Cliente;
use App\Models\EmpresaConfiguracion;
use App\Models\Persona;
use App\Models\Sucursal;
use App\Models\User;
use App\Services\CapturaComercialService;
use App\Services\ClienteIdentidadService;
use App\Services\ClienteService;
use App\Services\ContactoComercial;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

if (! app()->environment('testing') || DB::connection()->getDriverName() !== 'mysql'
    || DB::connection()->getDatabaseName() !== 'kronik_test') {
    fwrite(STDERR, "Concurrencia requiere MariaDB aislada kronik_test.\n");
    exit(1);
}

if (($argv[1] ?? null) === 'worker') {
    [, , $directorio, $accion, $clienteId, $actorId, $correo] = $argv;
    config(['identidad-clientes.escritura_habilitada' => true]);
    Auth::setUser(User::findOrFail($actorId));
    if ($accion === 'aval') {
        $s = \App\Models\Solicitud::findOrFail($clienteId);
        touch($directorio.'/'.$accion.'-'.$actorId);
        try {
            app(\App\Services\ParticipantesService::class)->cambiar($s, Auth::user(), [
                'rol'=>'aval', 'persona_id'=>Persona::where('nombre','Aval de concurrencia')->sole()->id,
                'documento_id'=>$s->cliente->documentos()->sole()->id, 'lock_version'=>0,
            ],null,false);
        } catch (\Illuminate\Validation\ValidationException $e) {
            if ($s->fresh()->lock_version !== 1) throw $e;
        }
        exit(0);
    }
    if ($accion === 'convertir') {
        touch($directorio.'/'.$accion.'-'.$actorId);
        $datos = ['captura_id' => $clienteId, 'clave_creacion' => (string) Str::uuid()];
        $servicio = app(\App\Services\SolicitudService::class);
        $primera = $servicio->crear($datos, Auth::user());
        if ($primera->id !== $servicio->crear($datos, Auth::user())->id) {
            throw new RuntimeException('Se duplicó el borrador.');
        }
        exit(0);
    }
    if ($accion === 'participar') {
        $empresa = Cliente::findOrFail($clienteId);
        $datos = ['nombre'=>'Socio concurrente','tipo_persona'=>'fisica','rol'=>'accionista','email'=>$correo];
        $service = app(\App\Services\ClienteMoralService::class);
        $datos['revision'] = $service->buscar($empresa,$datos)['revision'];
        touch($directorio.'/'.$accion.'-'.$actorId);
        try {
            $service->guardar($empresa,'participacion',$datos);
        } catch (\Illuminate\Validation\ValidationException $e) {
            if (!isset($e->errors()['revision'])) {
                throw $e;
            }
        }
        exit(0);
    }
    if (in_array($accion, ['capturar', 'resolver'], true)) {
        touch($directorio.'/'.$accion.'-'.$actorId);
        $servicio = app(CapturaComercialService::class);
        if ($accion === 'capturar') {
            try {
                $servicio->crear(Auth::user(), [
                    'tipo_persona' => 'fisica', 'nombre' => 'Persona sintética', 'email' => $correo,
                    'operacion' => (string) Str::uuid(),
                ]);
            } catch (\Illuminate\Validation\ValidationException $e) {
                $servicio->crear(Auth::user(), ['tipo_persona' => 'fisica', 'nombre' => 'Persona sintética', 'email' => $correo, 'pendiente' => true, 'operacion' => (string) Str::uuid()]);
            }
        } else {
            $captura = CapturaComercial::findOrFail($clienteId);
            $actor = User::findOrFail($captura->capturista_id);
            $revision = $servicio->buscar($actor, $captura->getAttributes())['revision'];
            $servicio->resolver($actor, (int) $clienteId, ['accion' => 'distinta', 'revision' => $revision]);
        }
        exit(0);
    }
    $servicio = app(ClienteService::class);
    touch($directorio.'/'.$accion);
    if ($accion === 'relleno' || $accion === 'reintento') {
        $codigo = Artisan::call('clientes:identidad-rellenar', ['--hasta-id' => $clienteId, '--lote' => 1]);
        echo Artisan::output();
        exit($codigo);
    }
    if ($accion === 'editar') {
        $servicio->update(Cliente::findOrFail($clienteId), ['email' => $correo]);
        exit(0);
    }
    $servicio->store([...Cliente::factory()->make()->getAttributes(), 'email' => $correo,
        'datos_fiscales' => ['tipo_persona' => 'fisica', 'rfc' => 'XAXX010101000', 'curp' => 'PRUEBA'], 'direcciones' => []]);
    exit(0);
}

$procesos = [];
$directorio = storage_path('framework/testing/identidad-clientes-'.Str::uuid());
try {
    EmpresaConfiguracion::updateOrCreate(['singleton_key' => 'default'], [
        'estatus' => 'activa', 'tipo_persona' => 'fisica', 'razon_social' => 'Financiera de prueba',
        'rfc' => 'GODE561231GR8', 'email' => 'operacion@example.test', 'zona_horaria' => 'America/Mexico_City',
    ]);
    $sucursal = Sucursal::factory()->create(['activa' => true]);
    $actor = User::factory()->create(['is_super_admin' => true, 'current_sucursal_id' => $sucursal->id]);
    $cliente = Cliente::factory()->create(['sucursal_id' => $sucursal->id]);
    $correo = Str::uuid().'@example.test';
    mkdir($directorio, 0700, true);

    DB::transaction(function () use (&$procesos, $directorio, $cliente, $actor, $correo) {
        Cliente::whereKey($cliente->id)->lockForUpdate()->firstOrFail();
        foreach (['relleno', 'reintento', 'editar', 'crear'] as $accion) {
            $proceso = new Process([PHP_BINARY, __FILE__, 'worker', $directorio, $accion, (string) $cliente->id, (string) $actor->id, $correo], base_path());
            $proceso->setTimeout(60);
            $proceso->start();
            $procesos[] = $proceso;
        }
        $limite = microtime(true) + 20;
        while (count(glob($directorio.'/*')) < count($procesos)) {
            if (microtime(true) >= $limite) {
                throw new RuntimeException('Los procesos no alcanzaron la barrera de identidad.');
            }
            usleep(10000);
        }
    });

    foreach ($procesos as $proceso) {
        if ($proceso->wait() !== 0) {
            throw new RuntimeException('Falló una operación concurrente de identidad: '.$proceso->getErrorOutput().$proceso->getOutput());
        }
    }

    $expedientes = Cliente::where('email', $correo)->get();
    if ($expedientes->count() !== 2 || $expedientes->pluck('persona_id')->unique()->count() !== 2
        || Persona::whereIn('cliente_origen_id', $expedientes->modelKeys())->count() !== 2
        || ! $expedientes->every(fn (Cliente $expediente) => app(ClienteIdentidadService::class)->coincide($expediente))) {
        throw new RuntimeException('El alta, edición y relleno concurrentes deben conservar ambos expedientes y sus identidades.');
    }
    echo "Concurrencia de identidad aprobada: alta, edición y dos rellenos sobre MariaDB.\n";

    $revisores = collect(range(1, 2))->map(function () {
        $sucursal = Sucursal::factory()->create(['activa' => true]);
        $usuario = User::factory()->withPersonalTeam()->create(['is_super_admin' => true, 'current_sucursal_id' => $sucursal->id]);
        $usuario->forceFill(['current_team_id' => $usuario->ownedTeams()->firstOrFail()->id])->save();

        return $usuario;
    });
    $correoCaptura = Str::uuid().'@example.test';
    $correr = function (string $accion, int $capturaId) use ($revisores, $directorio, $correoCaptura, &$procesos) {
        $trabajos = DB::transaction(function () use ($accion, $capturaId, $revisores, $directorio, $correoCaptura, &$procesos) {
            ContactoComercial::bloquear();
            $trabajos = $revisores->map(function ($actor) use ($accion, $capturaId, $directorio, $correoCaptura, &$procesos) {
                $trabajo = new Process([PHP_BINARY, __FILE__, 'worker', $directorio, $accion, (string) $capturaId, (string) $actor->id, $correoCaptura], base_path());
                $trabajo->setTimeout(60);
                $trabajo->start();
                $procesos[] = $trabajo;

                return $trabajo;
            });
            $limite = microtime(true) + 20;
            while (count(glob($directorio.'/'.$accion.'-*')) < $revisores->count()) {
                if (microtime(true) >= $limite) {
                    throw new RuntimeException('Los procesos no alcanzaron la barrera comercial.');
                }
                usleep(10000);
            }

            return $trabajos;
        });
        foreach ($trabajos as $trabajo) {
            if ($trabajo->wait() !== 0) {
                throw new RuntimeException($trabajo->getErrorOutput().$trabajo->getOutput());
            }
        }
    };
    $empresa = Cliente::factory()->create(['sucursal_id'=>$sucursal->id]);
    $empresa->datosFiscales()->create(['tipo_persona'=>'moral','razon_social'=>'Empresa de concurrencia','rfc'=>'XAXX010101000']);
    $correr('participar',$empresa->id);
    if (DB::table('cliente_participaciones')->where('cliente_id',$empresa->id)->count() !== 1 ||
        Activity::where('event','cliente.participacion.creada')->where('subject_id',$empresa->id)->count() !== 1) {
        throw new RuntimeException('El alta concurrente de socios debe conservar una identidad y una actividad.');
    }

    $correr('capturar', 0);
    $captura = CapturaComercial::where('email', $correoCaptura)->where('estado', 'pendiente')->sole();
    $correr('resolver', $captura->id);
    if (CapturaComercial::where('email', $correoCaptura)->whereNotNull('persona_id')->distinct()->count('persona_id') !== 2
        || Activity::where('event', 'prospecto.vinculacion.resuelta')->where('subject_id', $captura->id)->count() !== 1) {
        throw new RuntimeException('Las capturas concurrentes deben resolver una sola vez y conservar identidades distintas.');
    }
    $captura->refresh();
    foreach ($revisores as $usuario) {
        $usuario->forceFill(['current_sucursal_id' => $captura->sucursal_id])->save();
        $usuario->sucursales()->syncWithoutDetaching([$captura->sucursal_id]);
    }
    $correr('convertir', $captura->id);
    if (\App\Models\Solicitud::where('persona_id', $captura->persona_id)->count() !== $revisores->count()
        || Activity::where('event', 'persona.convertida')->where('subject_id', $captura->persona_id)->count() !== 1) {
        throw new RuntimeException('Debe existir una sola conversión concurrente.');
    }
    $s = \App\Models\Solicitud::where('persona_id',$captura->persona_id)->firstOrFail();
    $titular = Cliente::factory()->create(['persona_id'=>$s->persona_id,'sucursal_id'=>$s->sucursal_id]);
    $s->update(['cliente_id'=>$titular->id]);
    $aval=Persona::create(['tipo_persona'=>'fisica','nombre'=>'Aval de concurrencia']);
    \App\Services\SucursalesPersona::vincular($aval->id,$s->sucursal_id);
    $path='testing/concurrencia/'.Str::uuid().'.pdf';
    \Illuminate\Support\Facades\Storage::disk('local')->put($path,'fixture');
    $titular->documentos()->create(['tipo'=>'adicional','version'=>1,'estado'=>'validado','es_actual'=>true,'disk'=>'local','path'=>$path]);
    $correr('aval',$s->id);
    if (DB::table('solicitud_participantes')->where('solicitud_id',$s->id)->count() !== 1 ||
        Activity::where('event','solicitud.participante_alta')->where('subject_id',$s->id)->count() !== 1) {
        throw new RuntimeException('La participación debe confirmarse una sola vez.');
    }
    echo "Concurrencia comercial aprobada: captura entre sucursales y resolución idempotente.\n";
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
} finally {
    foreach ($procesos as $proceso) {
        if ($proceso->isRunning()) {
            $proceso->stop(1);
        }
    }
    if (is_dir($directorio)) {
        foreach (glob($directorio.'/*') as $marca) {
            unlink($marca);
        }
        rmdir($directorio);
    }
}
