<?php

namespace App\Http\Controllers;

use App\Enums\DocumentoPlantillaTipo;
use App\Http\Requests\GuardarDocumentoPlantillaRequest;
use App\Models\DocumentoPlantilla;
use App\Models\DocumentoPlantillaVersion;
use App\Services\Documentos\CatalogoVariablesDocumento;
use App\Services\Documentos\CompiladorPlantillaDocumento;
use App\Services\Documentos\DocumentoPlantillaVersionService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;

class DocumentoPlantillaController extends Controller implements HasMiddleware
{
    use AuthorizesRequests;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:read plantillas-documentos', only: ['index', 'preview']),
            new Middleware('permission:create plantillas-documentos', only: ['store']),
            new Middleware('permission:update plantillas-documentos', only: ['update']),
            new Middleware('permission:version plantillas-documentos', only: ['versionar']),
            new Middleware('permission:activate plantillas-documentos', only: ['activar']),
            new Middleware('permission:retire plantillas-documentos', only: ['retirar']),
        ];
    }

    public function index(CatalogoVariablesDocumento $catalogo, \Illuminate\Http\Request $request)
    {
        $this->authorize('viewAny', DocumentoPlantilla::class);

        return Inertia::render('Documentos/Plantillas/Index', [
            ...app(\App\Services\CatalogoListadoService::class)->plantillas($request),
            'tipos' => collect(DocumentoPlantillaTipo::cases())->map(fn ($type) => ['value' => $type->value, 'label' => $type->label()]),
            'variables' => collect(DocumentoPlantillaTipo::cases())->mapWithKeys(fn ($type) => [$type->value => $catalogo->forType($type)]),
        ]);
    }

    public function store(GuardarDocumentoPlantillaRequest $request, DocumentoPlantillaVersionService $service)
    {
        $this->authorize('create', DocumentoPlantilla::class);
        $template = $service->create($request->validated(), Auth::id());

        return redirect()->route('plantillas-documentos.index', ['plantilla_id' => $template->id])->with('success', 'Plantilla creada como borrador.');
    }

    public function update(GuardarDocumentoPlantillaRequest $request, DocumentoPlantilla $plantilla, DocumentoPlantillaVersion $version, DocumentoPlantillaVersionService $service)
    {
        $this->authorize('update', $plantilla);
        $service->update($plantilla, $version, $request->validated());

        return back()->with('success', 'Borrador guardado.');
    }

    public function versionar(DocumentoPlantilla $plantilla, DocumentoPlantillaVersion $version, DocumentoPlantillaVersionService $service)
    {
        $this->authorize('version', $plantilla);
        $new = $service->duplicate($plantilla, $version, Auth::id());

        return redirect()->route('plantillas-documentos.index', ['plantilla_id' => $plantilla->id, 'version_id' => $new->id])->with('success', "Versión {$new->numero} creada como borrador.");
    }

    public function activar(DocumentoPlantillaVersion $version, DocumentoPlantillaVersionService $service)
    {
        $this->authorize('activate', $version);
        $service->activate($version);

        return back()->with('success', 'Versión activada; su contenido quedó protegido contra cambios.');
    }

    public function retirar(DocumentoPlantillaVersion $version, DocumentoPlantillaVersionService $service)
    {
        $this->authorize('retire', $version);
        $service->retire($version);

        return back()->with('success', 'Versión retirada; el historial se conserva.');
    }

    public function preview(DocumentoPlantillaVersion $version, CompiladorPlantillaDocumento $compiler)
    {
        $version->loadMissing('plantilla');
        $this->authorize('view', $version->plantilla);

        return response()->json(app(\App\Services\Documentos\DocumentoHtmlPreview::class)->render($version->toArray()), 200, ['Cache-Control' => 'private, no-store']);
    }

    public function previewDraft(\App\Http\Requests\PreviewDocumentHtmlRequest $request, DocumentoPlantillaVersionService $versions)
    {
        $data = $request->validated();
        $content = $versions->content(DocumentoPlantillaTipo::from($data['tipo']), $data);

        return response()->json(app(\App\Services\Documentos\DocumentoHtmlPreview::class)->render($content), 200, ['Cache-Control' => 'private, no-store']);
    }

    public static function previewValues(): array
    {
        return [
            'documento.fecha_generacion' => '23/08/2026', 'empresa.razon_social' => 'Financiera Ejemplo, S.A. de C.V.',
            'solicitud.folio' => 'MTZ-SOL-000124', 'contrato.folio' => 'MTZ-CTO-000045',
            'cotizacion.folio' => 'MTZ-COT-000012', 'cotizacion.fecha_emision' => '20/12/2026',
            'cotizacion.destinatario' => 'María Ejemplo López', 'cotizacion.sucursal' => 'Matriz',
            'empresa.nombre_comercial' => 'Financiera Ejemplo', 'empresa.rfc' => 'FEX010101AB1',
            'empresa.telefono' => '+52 55 0000 0000', 'empresa.email' => 'contacto@ejemplo.test',
            'cliente.nombre_completo' => 'María Ejemplo López', 'cliente.rfc' => 'EILM900101AB1',
            'cliente.curp' => 'EILM900101MDFJPR01', 'cliente.fecha_nacimiento' => '01/01/1990',
            'cliente.telefono' => '+52 55 1111 2222', 'cliente.email' => 'cliente@ejemplo.test',
            'garantia.tipo' => 'Prendaria', 'garantia.descripcion' => 'Bien de prueba para previsualización',
            'garantia.valor_estimado' => '$25,000.00', 'garantia.moneda' => 'MXN',
            'garantia.propietario' => 'María Ejemplo López',
        ];
    }
}
